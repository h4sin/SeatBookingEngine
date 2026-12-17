<?php

namespace App\Models;

use App\Enums\SeatHoldStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SeatHold extends Model
{
    protected $fillable = [
        'hold_token',
        'event_id',
        'user_id',
        'status',
        'expires_at',
        'released_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => SeatHoldStatus::class,
            'expires_at' => 'datetime',
            'released_at' => 'datetime',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(SeatHoldItem::class);
    }
}
