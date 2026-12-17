<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\SeatHoldStatus;
use App\Exceptions\SeatConflictException;
use App\Models\Order;
use App\Models\SeatHold;
use App\Models\User;
use App\Support\ErrorCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrderService
{
    public function createFromHold(User $user, string $holdToken): Order
    {
        return DB::transaction(function () use ($user, $holdToken): Order {
            $hold = SeatHold::query()
                ->with(['items.seat.ticketTier', 'event'])
                ->where('hold_token', $holdToken)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if (! $hold) {
                throw new SeatConflictException('Phiên giữ chỗ không tồn tại.', [], ErrorCode::HOLD_EXPIRED);
            }

            // Nếu đã có đơn PENDING cho hold này thì trả lại luôn (tránh tạo đơn trùng)
            $existing = Order::query()
                ->where('seat_hold_id', $hold->id)
                ->where('status', OrderStatus::PENDING->value)
                ->first();

            if ($existing && $hold->status === SeatHoldStatus::ACTIVE && $hold->expires_at->isFuture()) {
                return $existing->load(['event', 'seatHold.items.seat.ticketTier', 'tickets.seat']);
            }

            if ($hold->status !== SeatHoldStatus::ACTIVE || $hold->expires_at->isPast()) {
                throw new SeatConflictException(
                    'Phiên giữ chỗ đã hết hạn hoặc đã được xử lý.',
                    [],
                    ErrorCode::HOLD_EXPIRED
                );
            }

            $totalAmount = $hold->items->sum('price_snapshot');

            $order = Order::create([
                'order_code' => 'ORD-'.now()->format('Ymd').'-'.Str::upper(Str::random(6)),
                'event_id' => $hold->event_id,
                'user_id' => $user->id,
                'seat_hold_id' => $hold->id,
                'total_amount' => $totalAmount,
                'currency' => config('booking.currency', 'VND'),
                'status' => OrderStatus::PENDING,
                'refund_required' => false,
                'expires_at' => $hold->expires_at,
            ]);

            return $order->load(['event', 'seatHold.items.seat.ticketTier', 'tickets.seat']);
        });
    }
}
