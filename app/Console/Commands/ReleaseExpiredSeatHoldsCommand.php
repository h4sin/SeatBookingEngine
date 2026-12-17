<?php

namespace App\Console\Commands;

use App\Services\SeatHoldService;
use Illuminate\Console\Command;

class ReleaseExpiredSeatHoldsCommand extends Command
{
    protected $signature = 'holds:release-expired';
    protected $description = 'Quét và nhả toàn bộ phiên giữ chỗ đã hết hạn';

    public function handle(SeatHoldService $service): int
    {
        $released = $service->releaseAllExpiredHolds();
        $this->info("Đã nhả {$released} phiên giữ chỗ hết hạn.");

        return self::SUCCESS;
    }
}
