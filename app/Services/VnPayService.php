<?php

namespace App\Services;

use App\Models\Order;

class VnPayService
{
    public function buildPaymentUrl(Order $order, string $clientIp, ?string $bankCode = null): string
    {
        $tmnCode = (string) config('services.vnpay.tmn_code');
        $hashSecret = (string) config('services.vnpay.hash_secret');
        $vnpUrl = (string) config('services.vnpay.url');
        $returnUrl = (string) config('services.vnpay.return_url');

        $nowVn = now('Asia/Ho_Chi_Minh');

        // Đồng bộ hạn thanh toán trên cổng VNPay với mốc expires_at của phiên giữ chỗ
        $expireVn = ($order->expires_at && $order->expires_at->isFuture())
            ? $order->expires_at->copy()->timezone('Asia/Ho_Chi_Minh')
            : $nowVn->copy()->addMinutes(15);

        $ip = ($clientIp === '::1' || $clientIp === '') ? '127.0.0.1' : $clientIp;

        $inputData = [
            'vnp_Version' => '2.1.0',
            'vnp_TmnCode' => $tmnCode,
            'vnp_Amount' => (int) round(((float) $order->total_amount) * 100),
            'vnp_Command' => 'pay',
            'vnp_CreateDate' => $nowVn->format('YmdHis'),
            'vnp_CurrCode' => 'VND',
            'vnp_IpAddr' => $ip,
            'vnp_Locale' => 'vn',
            'vnp_OrderInfo' => 'Thanh toan don hang '.$order->order_code,
            'vnp_OrderType' => 'other',
            'vnp_ReturnUrl' => $returnUrl,
            'vnp_TxnRef' => $order->order_code,
            'vnp_ExpireDate' => $expireVn->format('YmdHis'),
        ];

        if (! empty($bankCode)) {
            $inputData['vnp_BankCode'] = $bankCode;
        }

        ksort($inputData);

        $query = '';
        $hashData = '';
        $i = 0;

        foreach ($inputData as $key => $value) {
            $encodedKey = urlencode((string) $key);
            $encodedVal = urlencode((string) $value);

            if ($i === 1) {
                $hashData .= '&'.$encodedKey.'='.$encodedVal;
            } else {
                $hashData .= $encodedKey.'='.$encodedVal;
                $i = 1;
            }

            $query .= $encodedKey.'='.$encodedVal.'&';
        }

        $secureHash = hash_hmac('sha512', $hashData, $hashSecret);

        return $vnpUrl.'?'.$query.'vnp_SecureHash='.$secureHash;
    }

    public function verifySignature(array $queryParams): bool
    {
        $secureHash = (string) ($queryParams['vnp_SecureHash'] ?? '');
        if ($secureHash === '') {
            return false;
        }

        $inputData = [];
        foreach ($queryParams as $key => $value) {
            if (str_starts_with((string) $key, 'vnp_') && ! in_array($key, ['vnp_SecureHash', 'vnp_SecureHashType'], true)) {
                $inputData[$key] = $value;
            }
        }

        ksort($inputData);

        $hashData = '';
        $i = 0;
        foreach ($inputData as $key => $value) {
            $encodedKey = urlencode((string) $key);
            $encodedVal = urlencode((string) $value);

            if ($i === 1) {
                $hashData .= '&'.$encodedKey.'='.$encodedVal;
            } else {
                $hashData .= $encodedKey.'='.$encodedVal;
                $i = 1;
            }
        }

        $expectedHash = hash_hmac('sha512', $hashData, (string) config('services.vnpay.hash_secret'));

        return hash_equals($expectedHash, $secureHash);
    }

    public function isPaymentSuccess(array $queryParams): bool
    {
        $responseCode = (string) ($queryParams['vnp_ResponseCode'] ?? '');
        $transactionStatus = (string) ($queryParams['vnp_TransactionStatus'] ?? '00');

        return $responseCode === '00' && $transactionStatus === '00';
    }

    /**
     * Chuẩn hóa dữ liệu VNPay thành payload chung cho PaymentWebhookService.
     * Dùng chung khóa idempotency_key giữa Return URL và IPN URL để đảm bảo chỉ xử lý đúng 1 lần.
     */
    public function toWebhookPayload(array $queryParams): array
    {
        $orderCode = (string) ($queryParams['vnp_TxnRef'] ?? '');
        $transactionNo = (string) ($queryParams['vnp_TransactionNo'] ?? '0');
        $responseCode = (string) ($queryParams['vnp_ResponseCode'] ?? '99');

        return [
            'idempotency_key' => "vnpay:{$orderCode}:{$transactionNo}:{$responseCode}",
            'event_type' => $this->isPaymentSuccess($queryParams) ? 'payment.succeeded' : 'payment.failed',
            'order_code' => $orderCode,
            'amount' => isset($queryParams['vnp_Amount']) ? ((int) $queryParams['vnp_Amount']) / 100 : 0,
            'vnp_bank_code' => $queryParams['vnp_BankCode'] ?? null,
            'vnp_transaction_no' => $transactionNo,
            'vnp_response_code' => $responseCode,
            'vnp_pay_date' => $queryParams['vnp_PayDate'] ?? null,
        ];
    }
}
