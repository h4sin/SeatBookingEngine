<?php

namespace App\Enums;

use App\Enums\Concerns\HasMetadata;

enum EventStatus: string
{
    use HasMetadata;

    case DRAFT = 'DRAFT';
    case ON_SALE = 'ON_SALE';
    case CLOSED = 'CLOSED';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Nháp',
            self::ON_SALE => 'Đang mở bán',
            self::CLOSED => 'Đã đóng',
        };
    }

    public function severity(): string
    {
        return match ($this) {
            self::DRAFT => 'secondary',
            self::ON_SALE => 'success',
            self::CLOSED => 'danger',
        };
    }
}
