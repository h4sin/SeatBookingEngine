<?php

use App\Enums\PermissionName;
use App\Http\Controllers\Api\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Api\Admin\EventController as AdminEventController;
use App\Http\Controllers\Api\Admin\SeatController as AdminSeatController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\MetadataController;
use App\Http\Controllers\Api\MockPaymentController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\PaymentWebhookController;
use App\Http\Controllers\Api\PublicEventController;
use App\Http\Controllers\Api\QueueController;
use App\Http\Controllers\Api\SeatHoldController;
use App\Http\Controllers\Api\TicketController;
use App\Http\Controllers\Api\VnPayController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // Metadata dùng chung cho FE
    Route::get('/metadata', [MetadataController::class, 'index']);

    // Auth
    Route::prefix('auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register']);
        Route::post('/login', [AuthController::class, 'login']);

        Route::middleware('auth:sanctum')->group(function () {
            Route::get('/me', [AuthController::class, 'me']);
            Route::post('/logout', [AuthController::class, 'logout']);
        });
    });

    // webhook payment
    Route::post('/webhooks/payment', [PaymentWebhookController::class, 'handle']);
    // IPN công khai cho server VNPay gọi vào (xác thực bằng vnp_SecureHash)
    Route::get('/webhooks/vnpay-ipn', [VnPayController::class, 'ipn']);

    // Phòng chờ toàn hệ thống (không yêu cầu đăng nhập để kiểm tra được ở mọi link)
    Route::post('/queue/check', [QueueController::class, 'check']);
    Route::delete('/queue/leave', [QueueController::class, 'leave']);

    // Public Booking Portal
    Route::middleware('queue.admitted')->group(function () {
        Route::get('/events', [PublicEventController::class, 'index']);
        Route::get('/events/{slug}', [PublicEventController::class, 'show']);
        Route::get('/events/{slug}/seats', [PublicEventController::class, 'seats']);
    });

    // Admin Back-office (Spatie Permission)
    Route::prefix('admin')->middleware('auth:sanctum')->group(function () {
        Route::get('/dashboard', [AdminDashboardController::class, 'overview'])
            ->middleware('permission:'.PermissionName::EVENTS_VIEW->value);

        Route::patch('/orders/{order}/resolve-refund', [AdminDashboardController::class, 'markRefunded'])
            ->middleware('permission:'.PermissionName::EVENTS_UPDATE->value);

        Route::get('/events', [AdminEventController::class, 'index'])
            ->middleware('permission:'.PermissionName::EVENTS_VIEW->value);

        Route::post('/events', [AdminEventController::class, 'store'])
            ->middleware('permission:'.PermissionName::EVENTS_CREATE->value);

        Route::get('/events/{event}', [AdminEventController::class, 'show'])
            ->middleware('permission:'.PermissionName::EVENTS_VIEW->value);

        Route::put('/events/{event}', [AdminEventController::class, 'update'])
            ->middleware('permission:'.PermissionName::EVENTS_UPDATE->value);

        Route::patch('/events/{event}/status', [AdminEventController::class, 'updateStatus'])
            ->middleware('permission:'.PermissionName::EVENTS_PUBLISH->value);

        Route::get('/events/{event}/seats', [AdminSeatController::class, 'index'])
            ->middleware('permission:'.PermissionName::EVENTS_VIEW->value);

        Route::post('/events/{event}/seats/generate', [AdminSeatController::class, 'generate'])
            ->middleware('permission:'.PermissionName::SEATS_GENERATE->value);

        Route::patch('/events/{event}/seats/block', [AdminSeatController::class, 'toggleBlock'])
            ->middleware('permission:'.PermissionName::SEATS_BLOCK->value);

        Route::get('/events/{event}/check-in/summary', [AdminCheckInController::class, 'summary'])
            ->middleware('role:admin|manager|staff');

        Route::post('/check-in', [AdminCheckInController::class, 'scan'])
            ->middleware('role:admin|manager|staff');
    });

    // Luồng Khách mua vé
    Route::middleware('auth:sanctum')->group(function () {
        // Nhóm chịu kiểm soát tải phòng chờ
        Route::middleware('queue.admitted')->group(function () {
            Route::post('/events/{event}/holds', [SeatHoldController::class, 'store'])
                ->middleware(['permission:'.PermissionName::SEATS_HOLD->value, 'throttle:seat-hold']);
            Route::post('/orders', [OrderController::class, 'store'])
                ->middleware('permission:'.PermissionName::ORDERS_CREATE->value);
            Route::post('/payments/vnpay/create', [VnPayController::class, 'createPaymentUrl'])
                ->middleware('permission:'.PermissionName::ORDERS_CREATE->value);
        });

        // Các thao tác hủy/xem lại/nhận kết quả thanh toán không bị chặn bởi phòng chờ
        Route::get('/holds/{holdToken}', [SeatHoldController::class, 'show'])
            ->middleware('permission:'.PermissionName::SEATS_HOLD->value);
        Route::delete('/holds/{holdToken}', [SeatHoldController::class, 'destroy'])
            ->middleware('permission:'.PermissionName::SEATS_HOLD->value);
        Route::get('/orders/{orderCode}', [OrderController::class, 'show'])
            ->middleware('permission:'.PermissionName::ORDERS_CREATE->value);
        Route::get('/payments/vnpay/return', [VnPayController::class, 'handleReturn'])
            ->middleware('permission:'.PermissionName::ORDERS_CREATE->value);
        Route::post('/mock-payments/{orderCode}/trigger', [MockPaymentController::class, 'simulate'])
            ->middleware('permission:'.PermissionName::ORDERS_CREATE->value);
        Route::get('/tickets/me', [TicketController::class, 'myTickets'])
            ->middleware('permission:'.PermissionName::TICKETS_VIEW_OWN->value);
    });
});
