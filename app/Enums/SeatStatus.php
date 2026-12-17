<?php

namespace App\Enums;

use App\Enums\Concerns\HasMetadata;

enum SeatStatus: string
{
    use HasMetadata;

    case AVAILABLE = 'AVAILABLE';
    case HELD = 'HELD';
    case SOLD = 'SOLD';
    case BLOCKED = 'BLOCKED';

    public function label(): string
    {
        return match ($this) {
            self::AVAILABLE => 'Còn trống',
            self::HELD => 'Đang giữ chỗ',
            self::SOLD => 'Đã bán',
            self::BLOCKED => 'Khóa quản trị',
        };
    }

    public function severity(): string
    {
        return match ($this) {
            self::AVAILABLE => 'success',
            self::HELD => 'warn',
            self::SOLD => 'danger',
            self::BLOCKED => 'secondary',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::AVAILABLE => '#22C55E',
            self::HELD => '#F59E0B',
            self::SOLD => '#EF4444',
            self::BLOCKED => '#64748B',
        };
    }
}
