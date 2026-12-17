<?php

namespace App\Support;

final class ErrorCode
{
    public const VALIDATION_ERROR = 'VALIDATION_ERROR';
    public const UNAUTHENTICATED = 'UNAUTHENTICATED';
    public const FORBIDDEN = 'FORBIDDEN';
    public const NOT_FOUND = 'NOT_FOUND';
    public const TOO_MANY_REQUESTS = 'TOO_MANY_REQUESTS';
    public const SEAT_CONFLICT = 'SEAT_CONFLICT';
    public const HOLD_EXPIRED = 'HOLD_EXPIRED';
    public const SEAT_LIMIT_EXCEEDED = 'SEAT_LIMIT_EXCEEDED';
    public const INVALID_WEBHOOK_SIGNATURE = 'INVALID_WEBHOOK_SIGNATURE';
    public const SERVER_ERROR = 'SERVER_ERROR';
    public const SEAT_UNAVAILABLE = 'SEAT_UNAVAILABLE';
    public const SEAT_LOCK_BUSY = 'SEAT_LOCK_BUSY';
    public const MAX_SEATS_EXCEEDED = 'MAX_SEATS_EXCEEDED';
    public const EVENT_NOT_ON_SALE = 'EVENT_NOT_ON_SALE';
    public const QUEUE_NOT_ADMITTED = 'QUEUE_NOT_ADMITTED';
    public const ORDER_INVALID = 'ORDER_INVALID';
    public const TICKET_NOT_FOUND = 'TICKET_NOT_FOUND';
    public const TICKET_ALREADY_USED = 'TICKET_ALREADY_USED';
    public const TICKET_INVALID_STATUS = 'TICKET_INVALID_STATUS';
    public const TICKET_WRONG_EVENT = 'TICKET_WRONG_EVENT';
}
