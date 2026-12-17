<?php

namespace App\Http\Controllers\Api;

use App\Enums\RoleName;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\ErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
        ]);

        $user->assignRole(RoleName::CUSTOMER->value);

        $token = $user->createToken('web-spa')->plainTextToken;

        return ApiResponse::success(
            data: [
                'token' => $token,
                'user' => new UserResource($user),
            ],
            message: 'Đăng ký tài khoản thành công.',
            status: 201
        );
    }

    public function login(Request $request): JsonResponse
    {
        $rules = [
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ];

        if (config('services.turnstile.enabled')) {
            $rules['turnstile_token'] = ['required', 'string'];
        }

        $validated = $request->validate($rules);

        if (config('services.turnstile.enabled')) {
            $verify = Http::asForm()
                ->timeout(5)
                ->post(config('services.turnstile.verify_url'), [
                    'secret' => config('services.turnstile.secret'),
                    'response' => $validated['turnstile_token'],
                    'remoteip' => $request->ip(),
                ]);

            if (! $verify->successful() || ! $verify->json('success')) {
                return ApiResponse::error(
                    message: 'Xác minh Cloudflare Turnstile thất bại. Vui lòng thử lại.',
                    errorCode: ErrorCode::VALIDATION_ERROR,
                    status: 422
                );
            }
        }

        $user = User::where('email', $validated['email'])->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return ApiResponse::error(
                message: 'Email hoặc mật khẩu không chính xác.',
                errorCode: ErrorCode::UNAUTHENTICATED,
                status: 401
            );
        }

        $token = $user->createToken('web-spa')->plainTextToken;

        return ApiResponse::success(
            data: [
                'token' => $token,
                'user' => new UserResource($user),
            ],
            message: 'Đăng nhập thành công.'
        );
    }

    public function me(Request $request): JsonResponse
    {
        return ApiResponse::success(new UserResource($request->user()));
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return ApiResponse::success(message: 'Đăng xuất thành công.');
    }
}
