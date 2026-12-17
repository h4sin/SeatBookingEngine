<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\SeatHoldStatus;
use App\Enums\SeatStatus;
use App\Events\SeatsStatusUpdated;
use App\Models\Order;
use App\Models\PaymentWebhookLog;
use App\Models\Seat;
use App\Models\SeatHold;
use App\Models\Ticket;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PaymentWebhookService
{
    public function __construct(
        private readonly SeatHoldService $seatHoldService,
        private readonly WaitingRoomService $waitingRoom,
    ) {}

    public function signPayload(string $rawPayload): string
    {
        return hash_hmac('sha256', $rawPayload, (string) config('booking.payment.webhook_secret'));
    }

    public function verifySignature(string $rawPayload, ?string $signature): bool
    {
        if (! $signature) {
            return false;
        }

        return hash_equals($this->signPayload($rawPayload), $signature);
    }

    /**
     * @return array{http_status: int, status: string, duplicate: bool, order_status: ?string, message: string}
     */
    public function handleVerifiedPayload(array $payload, array $headers = [], ?string $provider = null): array
    {
        $idempotencyKey = (string) ($payload['idempotency_key'] ?? '');
        $eventType = (string) ($payload['event_type'] ?? '');
        $orderCode = (string) ($payload['order_code'] ?? '');

        $orderPreview = Order::where('order_code', $orderCode)->first();

        // 1. Lớp Idempotency: dựa trực tiếp vào UNIQUE(idempotency_key) trên PostgreSQL
        try {
            $log = PaymentWebhookLog::create([
                'idempotency_key' => $idempotencyKey,
                'order_id' => $orderPreview?->id,
                'provider' => $provider ?? config('booking.payment.provider', 'mock_gateway'),
                'event_type' => $eventType,
                'payload' => $payload,
                'headers' => $headers,
                'status' => 'RECEIVED',
            ]);
        } catch (QueryException $e) {
            if ($e->getCode() === '23505') {
                return [
                    'http_status' => 200,
                    'status' => 'DUPLICATE_IGNORED',
                    'duplicate' => true,
                    'order_status' => $orderPreview?->status->value,
                    'message' => 'Webhook trùng lặp (idempotent) — đã bỏ qua an toàn.',
                ];
            }
            throw $e;
        }

        if (! $orderPreview) {
            $log->update([
                'status' => 'FAILED',
                'error_message' => "Không tìm thấy đơn hàng {$orderCode}.",
                'processed_at' => now(),
            ]);

            return [
                'http_status' => 404,
                'status' => 'ORDER_NOT_FOUND',
                'duplicate' => false,
                'order_status' => null,
                'message' => 'Không tìm thấy đơn hàng tương ứng.',
            ];
        }

        return match ($eventType) {
            'payment.succeeded' => $this->handleSuccess($orderPreview->id, $log),
            'payment.failed' => $this->handleFailure($orderPreview->id, $log),
            default => $this->handleUnknownEvent($log, $eventType),
        };
    }

    private function handleSuccess(int $orderId, PaymentWebhookLog $log): array
    {
        $postCommit = [
            'broadcast_sold' => false,
            'event_id' => null,
            'user_id' => null,
            'seat_ids' => [],
        ];

        $result = DB::transaction(function () use ($orderId, $log, &$postCommit): array {
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);

            if ($order->status === OrderStatus::PAID) {
                $log->update(['status' => 'IGNORED_ALREADY_PAID', 'processed_at' => now()]);

                return [
                    'http_status' => 200,
                    'status' => 'IGNORED_ALREADY_PAID',
                    'duplicate' => false,
                    'order_status' => OrderStatus::PAID->value,
                    'message' => 'Đơn hàng đã được thanh toán trước đó.',
                ];
            }

            $hold = $order->seat_hold_id
                ? SeatHold::query()->with('items')->lockForUpdate()->find($order->seat_hold_id)
                : null;

            $seatIds = $hold
                ? $hold->items->pluck('seat_id')->map(fn ($id) => (int) $id)->sort()->values()->all()
                : [];

            $seats = empty($seatIds)
                ? collect()
                : Seat::query()->whereIn('id', $seatIds)->orderBy('id')->lockForUpdate()->get();

            // Kiểm tra điều kiện hợp lệ để chốt ghế (phát hiện thanh toán trễ)
            $isLateOrLostSeats = $order->status !== OrderStatus::PENDING
                || ! $hold
                || $hold->status !== SeatHoldStatus::ACTIVE
                || $hold->expires_at->isPast()
                || $seats->count() !== count($seatIds)
                || $seats->contains(
                    fn (Seat $s) => $s->status !== SeatStatus::HELD || (int) $s->current_hold_id !== (int) $hold->id
                );

            if ($isLateOrLostSeats) {
                // TUYỆT ĐỐI KHÔNG ghi đè ghế — đánh dấu xung đột hoàn tiền
                $order->update([
                    'status' => OrderStatus::PAID_LATE_CONFLICT,
                    'refund_required' => true,
                    'paid_at' => now(),
                ]);

                $log->update([
                    'status' => 'LATE_CONFLICT',
                    'error_message' => 'Thanh toán đến sau khi phiên giữ chỗ hết hạn hoặc ghế đã thuộc về người khác.',
                    'processed_at' => now(),
                ]);

                return [
                    'http_status' => 200,
                    'status' => 'LATE_CONFLICT',
                    'duplicate' => false,
                    'order_status' => OrderStatus::PAID_LATE_CONFLICT->value,
                    'message' => 'Ghi nhận thanh toán trễ (PAID_LATE_CONFLICT) — đã đưa vào danh sách cần hoàn tiền.',
                ];
            }

            $now = now();

            // Chốt ghế sang SOLD
            Seat::query()
                ->whereIn('id', $seatIds)
                ->update([
                    'status' => SeatStatus::SOLD->value,
                    'current_hold_id' => null,
                    'held_until' => null,
                    'version' => DB::raw('version + 1'),
                    'updated_at' => $now,
                ]);

            // Chuyển hold sang CONVERTED
            $hold->update([
                'status' => SeatHoldStatus::CONVERTED,
                'released_at' => $now,
            ]);

            // Chốt đơn PAID
            $order->update([
                'status' => OrderStatus::PAID,
                'refund_required' => false,
                'paid_at' => $now,
            ]);

            // Sinh vé (bảo vệ tầng cuối bởi partial unique index tickets_active_event_seat_unique)
            $ticketRows = $hold->items->map(fn ($item) => [
                'ticket_code' => 'TKT-'.$order->event_id.'-'.Str::upper(Str::random(8)),
                'order_id' => $order->id,
                'event_id' => $order->event_id,
                'seat_id' => $item->seat_id,
                'user_id' => $order->user_id,
                'price' => $item->price_snapshot,
                'status' => 'ACTIVE',
                'issued_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all();

            Ticket::insert($ticketRows);

            $log->update([
                'status' => 'PROCESSED',
                'processed_at' => $now,
            ]);
            /** @var array{broadcast_sold: bool, event_id: int|null, user_id: int|null, seat_ids: array<int>} $postCommit */
            $postCommit = [
                'broadcast_sold' => true,
                'event_id' => $order->event_id,
                'user_id' => $order->user_id,
                'seat_ids' => $seatIds,
            ];

            return [
                'http_status' => 200,
                'status' => 'PROCESSED',
                'duplicate' => false,
                'order_status' => OrderStatus::PAID->value,
                'message' => 'Thanh toán thành công — đã chốt ghế SOLD và phát hành vé.',
            ];
        });

        if ($postCommit['broadcast_sold'] && $postCommit['event_id'] !== null && $postCommit['user_id'] !== null) {
            $eventId = (int) $postCommit['event_id'];
            $userId = (int) $postCommit['user_id'];

            broadcast(new SeatsStatusUpdated(
                eventId: $eventId,
                seatIds: $postCommit['seat_ids'],
                status: SeatStatus::SOLD,
                heldUntil: null,
            ));

            $this->waitingRoom->leaveByUserId($userId);
        }

        return $result;
    }

    private function handleFailure(int $orderId, PaymentWebhookLog $log): array
    {
        $holdIdToRelease = DB::transaction(function () use ($orderId, $log): ?int {
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);

            if ($order->status !== OrderStatus::PENDING) {
                $log->update(['status' => 'IGNORED_NON_PENDING', 'processed_at' => now()]);

                return null;
            }

            $order->update(['status' => OrderStatus::FAILED]);
            $log->update(['status' => 'PROCESSED', 'processed_at' => now()]);

            return $order->seat_hold_id;
        });

        if ($holdIdToRelease) {
            $this->seatHoldService->releaseHold($holdIdToRelease, SeatHoldStatus::RELEASED);
        }

        return [
            'http_status' => 200,
            'status' => 'PROCESSED',
            'duplicate' => false,
            'order_status' => OrderStatus::FAILED->value,
            'message' => 'Thanh toán thất bại — đã giải phóng ghế về AVAILABLE.',
        ];
    }

    private function handleUnknownEvent(PaymentWebhookLog $log, string $eventType): array
    {
        $log->update([
            'status' => 'IGNORED_UNKNOWN_EVENT',
            'error_message' => "Sự kiện không hỗ trợ: {$eventType}",
            'processed_at' => now(),
        ]);

        return [
            'http_status' => 200,
            'status' => 'IGNORED_UNKNOWN_EVENT',
            'duplicate' => false,
            'order_status' => null,
            'message' => 'Sự kiện webhook không được hỗ trợ.',
        ];
    }
}
