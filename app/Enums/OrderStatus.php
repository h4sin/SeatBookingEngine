<?php

namespace App\Enums;

use App\Enums\Concerns\HasMetadata;

enum OrderStatus: string
{
    use HasMetadata;

    case PENDING = 'PENDING';
    case PAID = 'PAID';
    case FAILED = 'FAILED';
    case EXPIRED = 'EXPIRED';
    case PAID_LATE_CONFLICT = 'PAID_LATE_CONFLICT';

    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'Chờ thanh toán',
            self::PAID => 'Đã thanh toán',
            self::FAILED => 'Thất bại',
            self::EXPIRED => 'Hết hạn',
            self::PAID_LATE_CONFLICT => 'Thanh toán trễ (Xung đột)',
        };
    }

    public function severity(): string
    {
        return match ($this) {
            self::PENDING => 'warn',
            self::PAID => 'success',
            self::FAILED => 'danger',
            self::EXPIRED => 'secondary',
            self::PAID_LATE_CONFLICT => 'danger',
        };
    }
}
