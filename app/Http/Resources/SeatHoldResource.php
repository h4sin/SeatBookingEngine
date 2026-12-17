<?php

namespace App\Http\Resources;

use App\Enums\SeatHoldStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SeatHoldResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $remainingSeconds = $this->status === SeatHoldStatus::ACTIVE
            ? max(0, (int) now()->diffInSeconds($this->expires_at, false))
            : 0;

        return [
            'id' => $this->id,
            'hold_token' => $this->hold_token,
            'event_id' => $this->event_id,
            'status' => $this->status->value,
            'expires_at' => $this->expires_at->toIso8601String(),
            'remaining_seconds' => $remainingSeconds,
            'total_amount' => (float) $this->items->sum('price_snapshot'),
            'seats' => $this->items->map(fn ($item) => [
                'id' => $item->seat->id,
                'seat_code' => $item->seat->seat_code,
                'zone' => $item->seat->zone,
                'row_label' => $item->seat->row_label,
                'seat_number' => $item->seat->seat_number,
                'ticket_tier_id' => $item->seat->ticket_tier_id,
                'tier_name' => $item->seat->ticketTier?->name,
                'price' => (float) $item->price_snapshot,
            ])->values(),
            'server_time' => now()->toIso8601String(),
        ];
    }
}
