<?php

return [
    'hold_ttl_seconds' => (int) env('BOOKING_HOLD_TTL_SECONDS', 300),
    'max_seats_per_hold' => (int) env('BOOKING_MAX_SEATS_PER_HOLD', 4),
    'lock_timeout_seconds' => (int) env('BOOKING_LOCK_TIMEOUT_SECONDS', 10),
    'currency' => env('BOOKING_CURRENCY', 'VND'),

    'queue' => [
        'enabled' => (bool) env('BOOKING_QUEUE_ENABLED', true),
        // Đặt 1 hoặc 2 lúc demo trên máy để mở 2 tab thấy ngay màn hình xếp hàng; thực tế đặt 500-2000
        'max_active_users' => (int) env('BOOKING_QUEUE_MAX_ACTIVE_USERS', 2),
        'pass_ttl_seconds' => (int) env('BOOKING_QUEUE_PASS_TTL_SECONDS', 600),
        'poll_interval_seconds' => (int) env('BOOKING_QUEUE_POLL_INTERVAL', 3),
    ],

    'payment' => [
        'provider' => 'mock_gateway',
        'webhook_secret' => env('PAYMENT_WEBHOOK_SECRET', 'local-dev-hmac-secret-key'),
    ],
];
