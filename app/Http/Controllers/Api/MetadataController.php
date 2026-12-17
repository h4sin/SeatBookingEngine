<?php

namespace App\Http\Controllers\Api;

use App\Enums\EventStatus;
use App\Enums\OrderStatus;
use App\Enums\RoleName;
use App\Enums\SeatHoldStatus;
use App\Enums\SeatStatus;
use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class MetadataController extends Controller
{
    public function index(): JsonResponse
    {
        return ApiResponse::success([
            'booking' => [
                'hold_ttl_seconds' => config('booking.hold_ttl_seconds', 300),
                'max_seats_per_hold' => config('booking.max_seats_per_hold', 4),
                'currency' => config('booking.currency', 'VND'),
            ],
            'enums' => [
                'seat_status' => SeatStatus::toMetadata(),
                'event_status' => EventStatus::toMetadata(),
                'order_status' => OrderStatus::toMetadata(),
                'roles' => RoleName::toMetadata(),
                'seat_hold_status' => SeatHoldStatus::toMetadata()
            ],
            'server_time' => now()->toIso8601String(),
        ]);
    }
}
