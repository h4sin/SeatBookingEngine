<?php

namespace App\Jobs;

use App\Enums\SeatHoldStatus;
use App\Services\SeatHoldService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ReleaseExpiredSeatHoldJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $seatHoldId) {}

    public function handle(SeatHoldService $service): void
    {
        $service->releaseHold($this->seatHoldId, SeatHoldStatus::EXPIRED);
    }
}
