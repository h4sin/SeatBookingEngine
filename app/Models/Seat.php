<?php

namespace App\Models;

use App\Enums\SeatStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Seat extends Model
{
    protected $fillable = [
        'event_id',
        'ticket_tier_id',
        'zone',
        'row_label',
        'seat_number',
        'seat_code',
        'grid_x',
        'grid_y',
        'status',
        'current_hold_id',
        'held_until',
        'version',
    ];

    protected function casts(): array
    {
        return [
            'status' => SeatStatus::class,
            'seat_number' => 'integer',
            'grid_x' => 'integer',
            'grid_y' => 'integer',
            'held_until' => 'datetime',
            'version' => 'integer',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function ticketTier(): BelongsTo
    {
        return $this->belongsTo(TicketTier::class);
    }
}
