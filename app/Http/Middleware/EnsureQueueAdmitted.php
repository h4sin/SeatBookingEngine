<?php

namespace App\Http\Middleware;

use App\Enums\RoleName;
use App\Services\WaitingRoomService;
use App\Support\ApiResponse;
use App\Support\ErrorCode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureQueueAdmitted
{
    public function __construct(private readonly WaitingRoomService $waitingRoom) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('booking.queue.enabled', true)) {
            return $next($request);
        }

        $user = $request->user();

        // Admin / Manager / Staff luôn đi thẳng để vận hành hệ thống
        if ($user && $user->hasAnyRole([RoleName::ADMIN->value, RoleName::MANAGER->value, RoleName::STAFF->value])) {
            return $next($request);
        }

        $visitorKey = $this->resolveVisitorKey($request);
        $queueState = $this->waitingRoom->enter($visitorKey, $user?->id);

        if ($queueState['status'] !== 'ADMITTED') {
            return ApiResponse::error(
                message: 'Hệ thống đang có lượng truy cập lớn. Bạn đã được chuyển vào phòng chờ.',
                errorCode: ErrorCode::QUEUE_NOT_ADMITTED,
                status: 429,
                errors: $queueState
            );
        }

        return $next($request);
    }

    public static function resolveVisitorKey(Request $request): string
    {
        $token = trim((string) $request->header('X-Queue-Token', ''));
        if ($token !== '' && strlen($token) <= 80) {
            return 'token:'.$token;
        }

        if ($request->user()) {
            return 'user:'.$request->user()->id;
        }

        return 'ip:'.$request->ip();
    }
}
