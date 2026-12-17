<?php

namespace App\Exceptions;

use App\Support\ErrorCode;
use Exception;

class SeatConflictException extends Exception
{
    /**
     * @param  array<int>  $conflictSeatIds
     */
    public function __construct(
        string $message,
        public readonly array $conflictSeatIds = [],
        public readonly string $errorCode = ErrorCode::SEAT_CONFLICT,
    ) {
        parent::__construct($message, 409);
    }
}
