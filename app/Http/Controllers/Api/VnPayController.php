<?php

namespace App\Http\Controllers\Api;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\PaymentWebhookService;
use App\Services\VnPayService;
use App\Support\ApiResponse;
use App\Support\ErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VnPayController extends Controller
{
    public function __construct(
        private readonly VnPayService $vnpay,
        private readonly PaymentWebhookService $webhookService,
    ) {}

    /**
     * POST /api/v1/payments/vnpay/create
     */
    public function createPaymentUrl(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_code' => ['required', 'string', 'max:40'],
            'bank_code' => ['nullable', 'string', 'in:VNPAYQR,VNBANK,INTCARD,NCB'],
        ]);

        $order = Order::query()
            ->where('order_code', $validated['order_code'])
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        if ($order->status !== OrderStatus::PENDING) {
            return ApiResponse::error(
                message: 'Đơn hàng không ở trạng thái chờ thanh toán.',
                errorCode: ErrorCode::ORDER_INVALID,
                status: 409
            );
        }

        if ($order->expires_at && $order->expires_at->isPast()) {
            return ApiResponse::error(
                message: 'Đơn hàng đã hết thời hạn giữ chỗ.',
                errorCode: ErrorCode::HOLD_EXPIRED,
                status: 409
            );
        }

        $paymentUrl = $this->vnpay->buildPaymentUrl(
            order: $order,
            clientIp: (string) $request->ip(),
            bankCode: $validated['bank_code'] ?? null
        );

        return ApiResponse::success([
            'order_code' => $order->order_code,
            'payment_url' => $paymentUrl,
        ], 'Tạo liên kết thanh toán VNPay thành công.');
    }

    /**
     * GET /api/v1/webhooks/vnpay-ipn (Public — server VNPay gọi trực tiếp)
     */
    public function ipn(Request $request): JsonResponse
    {
        $query = $request->query();

        if (! $this->vnpay->verifySignature($query)) {
            return response()->json(['RspCode' => '97', 'Message' => 'Invalid signature']);
        }

        $orderCode = (string) ($query['vnp_TxnRef'] ?? '');
        $order = Order::where('order_code', $orderCode)->first();

        if (! $order) {
            return response()->json(['RspCode' => '01', 'Message' => 'Order not found']);
        }

        $expectedAmount = (int) round(((float) $order->total_amount) * 100);
        if ((int) ($query['vnp_Amount'] ?? 0) !== $expectedAmount) {
            return response()->json(['RspCode' => '04', 'Message' => 'Invalid amount']);
        }

        $result = $this->webhookService->handleVerifiedPayload(
            payload: $this->vnpay->toWebhookPayload($query),
            headers: ['source' => 'vnpay_ipn'],
            provider: 'vnpay'
        );

        if ($result['duplicate'] || $result['status'] === 'IGNORED_ALREADY_PAID') {
            return response()->json(['RspCode' => '02', 'Message' => 'Order already confirmed']);
        }

        return response()->json(['RspCode' => '00', 'Message' => 'Confirm Success']);
    }

    /**
     * GET /api/v1/payments/vnpay/return (Vue SPA gửi query string VNPay về để xác thực)
     */
    public function handleReturn(Request $request): JsonResponse
    {
        $query = $request->query();

        if (! $this->vnpay->verifySignature($query)) {
            return ApiResponse::error(
                message: 'Chữ ký trả về từ VNPay không hợp lệ.',
                errorCode: ErrorCode::INVALID_WEBHOOK_SIGNATURE,
                status: 400
            );
        }

        $orderCode = (string) ($query['vnp_TxnRef'] ?? '');
        $order = Order::query()
            ->with(['event:id,title,venue,starts_at', 'tickets.seat'])
            ->where('order_code', $orderCode)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        $expectedAmount = (int) round(((float) $order->total_amount) * 100);
        if ((int) ($query['vnp_Amount'] ?? 0) !== $expectedAmount) {
            return ApiResponse::error(
                message: 'Số tiền thanh toán không khớp với đơn hàng.',
                errorCode: ErrorCode::ORDER_INVALID,
                status: 400
            );
        }

        $processResult = null;

        // Trên local dev (không có IPN public), xử lý idempotent ngay khi Return URL về
        if (config('services.vnpay.process_on_return')) {
            $processResult = $this->webhookService->handleVerifiedPayload(
                payload: $this->vnpay->toWebhookPayload($query),
                headers: ['source' => 'vnpay_return'],
                provider: 'vnpay'
            );
            $order->refresh()->load(['event:id,title,venue,starts_at', 'tickets.seat']);
        }

        return ApiResponse::success([
            'order_code' => $order->order_code,
            'event_id' => $order->event_id,
            'event_title' => $order->event?->title,
            'order_status' => $order->status->value,
            'refund_required' => $order->refund_required,
            'total_amount' => (float) $order->total_amount,
            'vnp_response_code' => (string) ($query['vnp_ResponseCode'] ?? ''),
            'vnp_transaction_no' => (string) ($query['vnp_TransactionNo'] ?? ''),
            'vnp_bank_code' => $query['vnp_BankCode'] ?? null,
            'tickets_count' => $order->tickets->count(),
            'webhook_result' => $processResult,
        ]);
    }
}
