<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SeatHoldItem extends Model
{
    protected $fillable = [
        'seat_hold_id',
        'seat_id',
        'price_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'price_snapshot' => 'decimal:2',
        ];
    }

    public function seatHold(): BelongsTo
    {
        return $this->belongsTo(SeatHold::class);
    }

    public function seat(): BelongsTo
    {
        return $this->belongsTo(Seat::class);
    }
}
