<?php

namespace App\Http\Controllers\Api;

use App\Enums\EventStatus;
use App\Enums\SeatStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\EventResource;
use App\Http\Resources\SeatResource;
use App\Http\Resources\TicketTierResource;
use App\Models\Event;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicEventController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $paginator = Event::query()
            ->where('status', EventStatus::ON_SALE->value)
            ->with('ticketTiers')
            ->withCount([
                'seats',
                'seats as available_seats_count' => fn ($q) => $q->where('status', SeatStatus::AVAILABLE->value),
                'seats as held_seats_count' => fn ($q) => $q->where('status', SeatStatus::HELD->value),
                'seats as sold_seats_count' => fn ($q) => $q->where('status', SeatStatus::SOLD->value),
                'seats as blocked_seats_count' => fn ($q) => $q->where('status', SeatStatus::BLOCKED->value),
            ])
            ->orderBy('starts_at')
            ->paginate($request->integer('per_page', 12));

        $paginator->through(fn (Event $event) => new EventResource($event));

        return ApiResponse::paginated($paginator);
    }

    public function show(string $slug): JsonResponse
    {
        $event = Event::query()
            ->where('slug', $slug)
            ->where('status', EventStatus::ON_SALE->value)
            ->with('ticketTiers')
            ->withCount([
                'seats',
                'seats as available_seats_count' => fn ($q) => $q->where('status', SeatStatus::AVAILABLE->value),
                'seats as held_seats_count' => fn ($q) => $q->where('status', SeatStatus::HELD->value),
                'seats as sold_seats_count' => fn ($q) => $q->where('status', SeatStatus::SOLD->value),
                'seats as blocked_seats_count' => fn ($q) => $q->where('status', SeatStatus::BLOCKED->value),
            ])
            ->firstOrFail();

        return ApiResponse::success(new EventResource($event));
    }

    public function seats(string $slug): JsonResponse
    {
        $event = Event::query()
            ->where('slug', $slug)
            ->where('status', EventStatus::ON_SALE->value)
            ->with('ticketTiers')
            ->firstOrFail();

        $seats = $event->seats()
            ->orderBy('grid_y')
            ->orderBy('grid_x')
            ->get();

        return ApiResponse::success([
            'event' => [
                'id' => $event->id,
                'title' => $event->title,
                'slug' => $event->slug,
                'max_seats_per_hold' => $event->max_seats_per_hold,
                'hold_ttl_seconds' => $event->hold_ttl_seconds,
            ],
            'ticket_tiers' => TicketTierResource::collection($event->ticketTiers),
            'seats' => SeatResource::collection($seats),
            'server_time' => now()->toIso8601String(),
        ]);
    }
}
