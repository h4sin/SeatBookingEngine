<?php

namespace App\Enums;

use App\Enums\Concerns\HasMetadata;

enum SeatHoldStatus: string
{
    use HasMetadata;

    case ACTIVE = 'ACTIVE';
    case CONVERTED = 'CONVERTED';
    case EXPIRED = 'EXPIRED';
    case RELEASED = 'RELEASED';

    public function label(): string
    {
        return match ($this) {
            self::ACTIVE => 'Đang giữ chỗ',
            self::CONVERTED => 'Đã chuyển đơn hàng',
            self::EXPIRED => 'Hết hạn',
            self::RELEASED => 'Đã hủy giữ chỗ',
        };
    }

    public function severity(): string
    {
        return match ($this) {
            self::ACTIVE => 'warn',
            self::CONVERTED => 'success',
            self::EXPIRED => 'secondary',
            self::RELEASED => 'info',
        };
    }
}
