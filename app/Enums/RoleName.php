<?php

namespace App\Enums;

use App\Enums\Concerns\HasMetadata;

enum RoleName: string
{
    use HasMetadata;

    case ADMIN = 'admin';
    case MANAGER = 'manager';
    case STAFF = 'staff';
    case CUSTOMER = 'customer';

    public function label(): string
    {
        return match ($this) {
            self::ADMIN => 'Quản trị hệ thống',
            self::MANAGER => 'Quản lý sự kiện',
            self::STAFF => 'Vận hành & Đối soát',
            self::CUSTOMER => 'Khách mua vé',
        };
    }

    public function severity(): string
    {
        return match ($this) {
            self::ADMIN => 'danger',
            self::MANAGER => 'info',
            self::STAFF => 'warn',
            self::CUSTOMER => 'secondary',
        };
    }
}
