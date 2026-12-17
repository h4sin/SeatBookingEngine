<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PaymentWebhookService;
use App\Support\ApiResponse;
use App\Support\ErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentWebhookController extends Controller
{
    public function __construct(private readonly PaymentWebhookService $webhookService) {}

    public function handle(Request $request): JsonResponse
    {
        $rawBody = $request->getContent();
        $signature = $request->header('X-Webhook-Signature');

        if (! $this->webhookService->verifySignature($rawBody, $signature)) {
            return ApiResponse::error(
                message: 'Chữ ký HMAC-SHA256 không hợp lệ.',
                errorCode: ErrorCode::INVALID_WEBHOOK_SIGNATURE,
                status: 401
            );
        }

        $validated = $request->validate([
            'idempotency_key' => ['required', 'string', 'max:120'],
            'event_type' => ['required', 'string', 'in:payment.succeeded,payment.failed'],
            'order_code' => ['required', 'string', 'max:40'],
            'amount' => ['nullable', 'numeric'],
        ]);

        $result = $this->webhookService->handleVerifiedPayload(
            payload: $validated,
            headers: ['X-Webhook-Signature' => $signature]
        );

        return ApiResponse::success($result, $result['message'], $result['http_status']);
    }
}
