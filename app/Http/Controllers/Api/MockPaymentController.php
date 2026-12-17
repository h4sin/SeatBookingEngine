<?php

namespace App\Http\Controllers\Api;

use App\Enums\SeatHoldStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\SeatHold;
use App\Services\PaymentWebhookService;
use App\Services\SeatHoldService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class MockPaymentController extends Controller
{
    public function __construct(
        private readonly PaymentWebhookService $webhookService,
        private readonly SeatHoldService $seatHoldService,
    ) {}

    public function simulate(Request $request, string $orderCode): JsonResponse
    {
        $validated = $request->validate([
            'scenario' => ['required', 'string', 'in:success,failed,duplicate,late_payment'],
        ]);

        $order = Order::query()
            ->where('order_code', $orderCode)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        $scenario = $validated['scenario'];

        // Kịch bản 4: Cho hold hết hạn và nhả ghế trước khi webhook SUCCESS tới
        if ($scenario === 'late_payment' && $order->seat_hold_id) {
            SeatHold::where('id', $order->seat_hold_id)->update(['expires_at' => now()->subSeconds(5)]);
            $this->seatHoldService->releaseHold($order->seat_hold_id, SeatHoldStatus::EXPIRED);
        }

        $eventType = $scenario === 'failed' ? 'payment.failed' : 'payment.succeeded';
        $idempotencyKey = 'wh_mock_'.Str::uuid();
        $repeatCount = $scenario === 'duplicate' ? 3 : 1;

        $attempts = [];
        for ($i = 1; $i <= $repeatCount; $i++) {
            $payload = [
                'idempotency_key' => $idempotencyKey,
                'event_type' => $eventType,
                'order_code' => $order->order_code,
                'amount' => (float) $order->total_amount,
                'simulated_scenario' => $scenario,
            ];

            $raw = json_encode($payload, JSON_THROW_ON_ERROR);
            $signature = $this->webhookService->signPayload($raw);

            // Kiểm tra chữ ký y hệt luồng Webhook thật
            $verified = $this->webhookService->verifySignature($raw, $signature);
            $result = $verified
                ? $this->webhookService->handleVerifiedPayload($payload, ['X-Webhook-Signature' => $signature])
                : ['status' => 'INVALID_SIGNATURE', 'duplicate' => false, 'message' => 'Sai chữ ký'];

            $attempts[] = [
                'attempt' => $i,
                'idempotency_key' => $idempotencyKey,
                'signature_preview' => substr($signature, 0, 16).'...',
                ...$result,
            ];
        }

        return ApiResponse::success([
            'scenario' => $scenario,
            'order_status' => $order->fresh()->status->value,
            'refund_required' => $order->fresh()->refund_required,
            'attempts' => $attempts,
        ], 'Đã thực thi kịch bản thanh toán giả lập.');
    }
}
