<?php

namespace App\Http\Controllers\Api;

use App\Enums\RoleName;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureQueueAdmitted;
use App\Services\WaitingRoomService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class QueueController extends Controller
{
    public function __construct(private readonly WaitingRoomService $waitingRoom) {}

    public function check(Request $request): JsonResponse
    {
        $user = $request->user('sanctum');

        if ($user && $user->hasAnyRole([RoleName::ADMIN->value, RoleName::MANAGER->value, RoleName::STAFF->value])) {
            return ApiResponse::success([
                'status' => 'ADMITTED',
                'position' => 0,
                'total_waiting' => 0,
                'active_count' => 0,
                'max_active' => (int) config('booking.queue.max_active_users', 500),
                'pass_remaining_seconds' => (int) config('booking.queue.pass_ttl_seconds', 600),
                'estimated_wait_seconds' => 0,
                'poll_after_seconds' => 3,
            ]);
        }

        $visitorKey = EnsureQueueAdmitted::resolveVisitorKey($request);

        return ApiResponse::success($this->waitingRoom->enter($visitorKey, $user?->id));
    }

    public function leave(Request $request): JsonResponse
    {
        $visitorKey = EnsureQueueAdmitted::resolveVisitorKey($request);
        $this->waitingRoom->leave($visitorKey);

        return ApiResponse::success(message: 'Đã rời khỏi hàng chờ.');
    }
}
