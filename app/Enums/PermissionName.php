<?php

namespace App\Enums;

enum PermissionName: string
{
    // Quản trị Sự kiện & Sơ đồ ghế
    case EVENTS_VIEW = 'events.view';
    case EVENTS_CREATE = 'events.create';
    case EVENTS_UPDATE = 'events.update';
    case EVENTS_PUBLISH = 'events.publish';
    case SEATS_GENERATE = 'seats.generate';
    case SEATS_BLOCK = 'seats.block';

    // Vận hành, Đơn hàng & Audit
    case DASHBOARD_VIEW = 'dashboard.view';
    case ORDERS_VIEW_ALL = 'orders.view_all';
    case ORDERS_RESOLVE_CONFLICT = 'orders.resolve_conflict';
    case WEBHOOK_LOGS_VIEW = 'webhook_logs.view';

    // Luồng Khách mua vé
    case SEATS_HOLD = 'seats.hold';
    case ORDERS_CREATE = 'orders.create';
    case TICKETS_VIEW_OWN = 'tickets.view_own';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
