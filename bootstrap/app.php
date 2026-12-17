<?php

use App\Exceptions\SeatConflictException;
use App\Http\Middleware\EnsureQueueAdmitted;
use App\Support\ApiResponse;
use App\Support\ErrorCode;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Exceptions\UnauthorizedException;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
            'queue.admitted' => EnsureQueueAdmitted::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (UnauthorizedException $e, Request $request) {
            if ($request->is('api/*')) {
                return ApiResponse::error(
                    message: 'Bạn không có quyền thực hiện thao tác này.',
                    errorCode: ErrorCode::FORBIDDEN,
                    status: 403
                );
            }
        });

        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->is('api/*')) {
                return ApiResponse::error(
                    message: $e->validator->errors()->first() ?: 'Dữ liệu đầu vào không hợp lệ.',
                    errorCode: ErrorCode::VALIDATION_ERROR,
                    status: 422,
                    errors: $e->errors()
                );
            }
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*')) {
                return ApiResponse::error(
                    message: 'Phiên đăng nhập không hợp lệ hoặc đã hết hạn.',
                    errorCode: ErrorCode::UNAUTHENTICATED,
                    status: 401
                );
            }
        });

        $exceptions->render(function (UnauthorizedException $e, Request $request) {
            if ($request->is('api/*')) {
                return ApiResponse::error(
                    message: 'Bạn không có quyền thực hiện thao tác này.',
                    errorCode: ErrorCode::FORBIDDEN,
                    status: 403
                );
            }
        });

        $exceptions->render(function (ModelNotFoundException|NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return ApiResponse::error(
                    message: 'Không tìm thấy tài nguyên yêu cầu.',
                    errorCode: ErrorCode::NOT_FOUND,
                    status: 404
                );
            }
        });

        $exceptions->render(function (SeatConflictException $e, Request $request) {
            if ($request->is('api/*')) {
                return ApiResponse::error(
                    message: $e->getMessage(),
                    errorCode: $e->errorCode,
                    status: 409,
                    errors: empty($e->conflictSeatIds) ? null : ['conflict_seat_ids' => $e->conflictSeatIds]
                );
            }
        });

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if ($request->is('api/*')) {
                return ApiResponse::error(
                    message: 'Bạn thao tác quá nhanh, vui lòng thử lại sau vài giây.',
                    errorCode: ErrorCode::TOO_MANY_REQUESTS,
                    status: 429
                );
            }
        });
    })
    ->create();
