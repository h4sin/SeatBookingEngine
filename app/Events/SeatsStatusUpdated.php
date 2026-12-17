<?php

namespace App\Events;

use App\Enums\SeatStatus;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class SeatsStatusUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @param  array<int>  $seatIds
     */
    public function __construct(
        public readonly int $eventId,
        public readonly array $seatIds,
        public readonly SeatStatus $status,
        public readonly ?string $heldUntil = null,
    ) {}

    public function broadcastOn(): array
    {
        return [
            new Channel("event.{$this->eventId}"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'seats.updated';
    }

    public function broadcastWith(): array
    {
        return [
            'event_id' => $this->eventId,
            'seat_ids' => $this->seatIds,
            'status' => $this->status->value,
            'held_until' => $this->heldUntil,
            'updated_at' => now()->toIso8601String(),
        ];
    }
}
