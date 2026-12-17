<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SeatResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ticket_tier_id' => $this->ticket_tier_id,
            'zone' => $this->zone,
            'row_label' => $this->row_label,
            'seat_number' => $this->seat_number,
            'seat_code' => $this->seat_code,
            'grid_x' => $this->grid_x,
            'grid_y' => $this->grid_y,
            'status' => $this->status->value,
            'held_until' => $this->held_until?->toIso8601String(),
            'version' => $this->version,
        ];
    }
}
