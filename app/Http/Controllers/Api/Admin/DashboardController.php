<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\OrderStatus;
use App\Enums\SeatStatus;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Order;
use App\Models\PaymentWebhookLog;
use App\Models\Ticket;
use App\Support\ApiResponse;
use App\Support\ErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redis;

class DashboardController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        // 1. Doanh thu & số đơn PAID gom theo từng sự kiện (không phụ thuộc relation Event::orders)
        $revenueByEvent = Order::query()
            ->where('status', OrderStatus::PAID->value)
            ->selectRaw('event_id, COALESCE(SUM(total_amount), 0) as revenue, COUNT(*) as paid_orders')
            ->groupBy('event_id')
            ->get()
            ->keyBy('event_id');

        // 2. Danh sách sự kiện kèm thống kê ghế + doanh thu thực tế
        $events = Event::query()
            ->withCount([
                'seats',
                'seats as available_seats_count' => fn ($q) => $q->where('status', SeatStatus::AVAILABLE->value),
                'seats as held_seats_count' => fn ($q) => $q->where('status', SeatStatus::HELD->value),
                'seats as sold_seats_count' => fn ($q) => $q->where('status', SeatStatus::SOLD->value),
                'seats as blocked_seats_count' => fn ($q) => $q->where('status', SeatStatus::BLOCKED->value),
            ])
            ->latest('starts_at')
            ->limit(20)
            ->get()
            ->map(function (Event $ev) use ($revenueByEvent) {
                $rev = $revenueByEvent->get($ev->id);

                return [
                    'id' => $ev->id,
                    'title' => $ev->title,
                    'slug' => $ev->slug,
                    'venue' => $ev->venue,
                    'status' => $ev->status->value,
                    'starts_at' => $ev->starts_at?->toIso8601String(),
                    'paid_orders' => (int) ($rev->paid_orders ?? 0),
                    'revenue' => (float) ($rev->revenue ?? 0),
                    'seat_summary' => [
                        'total' => (int) $ev->seats_count,
                        'available' => (int) $ev->available_seats_count,
                        'held' => (int) $ev->held_seats_count,
                        'sold' => (int) $ev->sold_seats_count,
                        'blocked' => (int) $ev->blocked_seats_count,
                    ],
                ];
            })
            ->values();

        // 3. KPI tổng hợp từ bảng orders & tickets
        $totalRevenue = (float) Order::query()
            ->where('status', OrderStatus::PAID->value)
            ->sum('total_amount');

        $paidOrdersCount = (int) Order::query()
            ->where('status', OrderStatus::PAID->value)
            ->count();

        $issuedTicketsCount = (int) Ticket::query()
            ->where('status', 'ACTIVE')
            ->count();

        $pendingRefundQuery = Order::query()
            ->where('status', OrderStatus::PAID_LATE_CONFLICT->value)
            ->where('refund_required', true);

        $pendingRefundCount = (int) (clone $pendingRefundQuery)->count();
        $pendingRefundAmount = (float) (clone $pendingRefundQuery)->sum('total_amount');

        // 4. Danh sách đơn thanh toán trễ (ưu tiên đơn chưa hoàn tiền lên đầu)
        $lateConflicts = Order::query()
            ->with(['user:id,name,email', 'event:id,title', 'seatHold.items.seat:id,seat_code'])
            ->where('status', OrderStatus::PAID_LATE_CONFLICT->value)
            ->orderByDesc('refund_required')
            ->latest('paid_at')
            ->limit(20)
            ->get()
            ->map(function (Order $order) {
                $seatCodes = $order->seatHold
                    ? $order->seatHold->items
                        ->map(fn ($item) => $item->seat?->seat_code)
                        ->filter()
                        ->implode(', ')
                    : '';

                return [
                    'id' => $order->id,
                    'order_code' => $order->order_code,
                    'customer_name' => $order->user?->name,
                    'customer_email' => $order->user?->email,
                    'event_title' => $order->event?->title,
                    'seat_codes' => $seatCodes !== '' ? $seatCodes : '—',
                    'amount' => (float) $order->total_amount,
                    'status' => $order->status->value,
                    'refund_required' => (bool) $order->refund_required,
                    'paid_at' => $order->paid_at?->toIso8601String(),
                ];
            })
            ->values();

        // 5. Nhật ký Webhook / IPN (VNPay & Mock Gateway)
        $webhookLogs = PaymentWebhookLog::query()
            ->with('order:id,order_code')
            ->latest('id')
            ->limit(25)
            ->get()
            ->map(fn (PaymentWebhookLog $log) => [
                'id' => $log->id,
                'idempotency_key' => $log->idempotency_key,
                'provider' => $log->provider,
                'order_code' => $log->order?->order_code ?? ($log->payload['order_code'] ?? '—'),
                'event_type' => $log->event_type,
                'status' => $log->status,
                'error_message' => $log->error_message,
                'payload' => $log->payload,
                'processed_at' => ($log->processed_at ?? $log->created_at)?->toIso8601String(),
            ])
            ->values();

        return ApiResponse::success([
            'kpi' => [
                'total_revenue' => $totalRevenue,
                'paid_orders_count' => $paidOrdersCount,
                'issued_tickets_count' => $issuedTicketsCount,
                'pending_refund_count' => $pendingRefundCount,
                'pending_refund_amount' => $pendingRefundAmount,
            ],
            'waiting_room' => $this->getWaitingRoomSnapshot(),
            'events' => $events,
            'late_conflicts' => $lateConflicts,
            'webhook_logs' => $webhookLogs,
        ]);
    }

    public function markRefunded(Order $order): JsonResponse
    {
        if ($order->status !== OrderStatus::PAID_LATE_CONFLICT) {
            return ApiResponse::error(
                message: 'Chỉ xử lý hoàn tiền cho đơn hàng ở trạng thái PAID_LATE_CONFLICT.',
                errorCode: ErrorCode::ORDER_INVALID,
                status: 422
            );
        }

        if (! $order->refund_required) {
            return ApiResponse::success([
                'id' => $order->id,
                'order_code' => $order->order_code,
                'refund_required' => false,
            ], 'Đơn hàng này đã được đánh dấu hoàn tiền trước đó.');
        }

        $order->update(['refund_required' => false]);

        return ApiResponse::success([
            'id' => $order->id,
            'order_code' => $order->order_code,
            'refund_required' => false,
        ], "Đã xác nhận hoàn tiền cho đơn {$order->order_code}.");
    }

    private function getWaitingRoomSnapshot(): array
    {
        $enabled = (bool) config('booking.queue.enabled', false);
        $maxActive = (int) config('booking.queue.max_active_users', 500);

        if (! $enabled) {
            return [
                'enabled' => false,
                'active_count' => 0,
                'waiting_count' => 0,
                'max_active' => $maxActive,
            ];
        }

        try {
            $counts = Redis::eval(
                "redis.call('ZREMRANGEBYSCORE', KEYS[2], '-inf', tonumber(ARGV[1])) return {redis.call('ZCARD', KEYS[2]), redis.call('ZCARD', KEYS[1])}",
                2,
                'system:queue:waiting',
                'system:queue:active',
                sprintf('%.6f', microtime(true))
            );

            return [
                'enabled' => true,
                'active_count' => (int) ($counts[0] ?? 0),
                'waiting_count' => (int) ($counts[1] ?? 0),
                'max_active' => $maxActive,
            ];
        } catch (\Throwable) {
            return [
                'enabled' => true,
                'active_count' => 0,
                'waiting_count' => 0,
                'max_active' => $maxActive,
            ];
        }
    }
}
