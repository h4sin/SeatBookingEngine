<?php

namespace App\Http\Controllers\Api;

use App\Enums\SeatHoldStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\SeatHoldResource;
use App\Models\Event;
use App\Models\SeatHold;
use App\Services\SeatHoldService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SeatHoldController extends Controller
{
    public function __construct(private readonly SeatHoldService $seatHoldService) {}

    public function store(Request $request, Event $event): JsonResponse
    {
        $validated = $request->validate([
            'seat_ids' => ['required', 'array', 'min:1'],
            'seat_ids.*' => ['required', 'integer', 'distinct'],
        ]);

        $hold = $this->seatHoldService->holdSeats(
            user: $request->user(),
            event: $event,
            rawSeatIds: $validated['seat_ids'],
        );

        return ApiResponse::success(
            data: new SeatHoldResource($hold),
            message: 'Giữ chỗ thành công.',
            status: 201
        );
    }

    public function show(Request $request, string $holdToken): JsonResponse
    {
        $hold = SeatHold::query()
            ->with(['items.seat.ticketTier'])
            ->where('hold_token', $holdToken)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        return ApiResponse::success(new SeatHoldResource($hold));
    }

    public function destroy(Request $request, string $holdToken): JsonResponse
    {
        $hold = SeatHold::query()
            ->where('hold_token', $holdToken)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        $this->seatHoldService->releaseHold($hold->id, SeatHoldStatus::RELEASED);

        return ApiResponse::success(message: 'Đã hủy giữ chỗ và giải phóng ghế.');
    }
}
