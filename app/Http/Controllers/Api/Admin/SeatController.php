<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\SeatStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\SeatResource;
use App\Http\Resources\TicketTierResource;
use App\Models\Event;
use App\Services\SeatGeneratorService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SeatController extends Controller
{
    public function __construct(private readonly SeatGeneratorService $seatGenerator) {}

    public function index(Event $event): JsonResponse
    {
        $event->load('ticketTiers');
        $seats = $event->seats()
            ->orderBy('grid_y')
            ->orderBy('grid_x')
            ->get();

        return ApiResponse::success([
            'event' => [
                'id' => $event->id,
                'title' => $event->title,
                'slug' => $event->slug,
                'status' => $event->status->value,
                'max_seats_per_hold' => $event->max_seats_per_hold,
                'hold_ttl_seconds' => $event->hold_ttl_seconds,
            ],
            'ticket_tiers' => TicketTierResource::collection($event->ticketTiers),
            'seats' => SeatResource::collection($seats),
        ]);
    }

    public function generate(Request $request, Event $event): JsonResponse
    {
        $validated = $request->validate([
            'replace_existing' => ['sometimes', 'boolean'],
            'zones' => ['required', 'array', 'min:1'],
            'zones.*.zone' => ['required', 'string', 'max:30', 'distinct'],
            'zones.*.ticket_tier_id' => ['required', 'integer', 'exists:ticket_tiers,id'],
            'zones.*.rows' => ['required', 'integer', 'min:1', 'max:50'],
            'zones.*.cols' => ['required', 'integer', 'min:1', 'max:50'],
        ]);

        $createdCount = $this->seatGenerator->generate(
            event: $event,
            zones: $validated['zones'],
            replaceExisting: (bool) ($validated['replace_existing'] ?? false)
        );

        return ApiResponse::success(
            data: ['created_seats' => $createdCount],
            message: "Đã sinh thành công {$createdCount} ghế.",
            status: 201
        );
    }

    public function toggleBlock(Request $request, Event $event): JsonResponse
    {
        $validated = $request->validate([
            'seat_ids' => ['required', 'array', 'min:1'],
            'seat_ids.*' => ['integer'],
            'blocked' => ['required', 'boolean'],
        ]);

        $fromStatus = $validated['blocked'] ? SeatStatus::AVAILABLE->value : SeatStatus::BLOCKED->value;
        $toStatus = $validated['blocked'] ? SeatStatus::BLOCKED->value : SeatStatus::AVAILABLE->value;

        $updated = $event->seats()
            ->whereIn('id', $validated['seat_ids'])
            ->where('status', $fromStatus)
            ->update([
                'status' => $toStatus,
                'updated_at' => now(),
            ]);

        return ApiResponse::success(
            data: ['updated_count' => $updated],
            message: "Đã cập nhật trạng thái cho {$updated} ghế."
        );
    }
}
