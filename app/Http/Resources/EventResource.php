<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EventResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'description' => $this->description,
            'venue' => $this->venue,
            'starts_at' => $this->starts_at?->toIso8601String(),
            'sale_starts_at' => $this->sale_starts_at?->toIso8601String(),
            'sale_ends_at' => $this->sale_ends_at?->toIso8601String(),
            'status' => $this->status->value,
            'max_seats_per_hold' => $this->max_seats_per_hold,
            'hold_ttl_seconds' => $this->hold_ttl_seconds,
            'ticket_tiers' => TicketTierResource::collection($this->whenLoaded('ticketTiers')),
            'seat_summary' => $this->when(
                isset($this->seats_count),
                fn () => [
                    'total' => (int) ($this->seats_count ?? 0),
                    'available' => (int) ($this->available_seats_count ?? 0),
                    'held' => (int) ($this->held_seats_count ?? 0),
                    'sold' => (int) ($this->sold_seats_count ?? 0),
                    'blocked' => (int) ($this->blocked_seats_count ?? 0),
                ]
            ),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
