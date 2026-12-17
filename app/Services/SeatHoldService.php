<?php

namespace App\Services;

use App\Enums\EventStatus;
use App\Enums\OrderStatus;
use App\Enums\SeatHoldStatus;
use App\Enums\SeatStatus;
use App\Events\SeatsStatusUpdated;
use App\Exceptions\SeatConflictException;
use App\Jobs\ReleaseExpiredSeatHoldJob;
use App\Models\Event;
use App\Models\Seat;
use App\Models\SeatHold;
use App\Models\SeatHoldItem;
use App\Models\User;
use App\Support\ErrorCode;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SeatHoldService
{
    /**
     * @param  array<int>  $rawSeatIds
     */
    public function holdSeats(User $user, Event $event, array $rawSeatIds): SeatHold
    {
        $this->ensureEventIsOnSale($event);

        // Loại trùng & sắp xếp ID tăng dần để triệt tiêu deadlock khi 2 người chọn giao nhau
        $seatIds = array_values(array_unique(array_map('intval', $rawSeatIds)));
        sort($seatIds, SORT_NUMERIC);

        $maxSeats = $event->max_seats_per_hold ?: (int) config('booking.max_seats_per_hold', 4);
        if (count($seatIds) > $maxSeats) {
            throw new SeatConflictException(
                "Bạn chỉ được giữ tối đa {$maxSeats} ghế cho sự kiện này.",
                [],
                ErrorCode::MAX_SEATS_EXCEEDED
            );
        }

        $lockTtl = (int) config('booking.lock_timeout_seconds', 10);
        $locks = [];

        try {
            // Lớp 1: Distributed Lock trên Redis theo thứ tự ID tăng dần
            foreach ($seatIds as $seatId) {
                $lock = Cache::store('redis')->lock("seat:lock:{$event->id}:{$seatId}", $lockTtl);

                try {
                    $lock->block(2);
                    $locks[] = $lock;
                } catch (LockTimeoutException) {
                    throw new SeatConflictException(
                        'Một số ghế đang được người khác thao tác, vui lòng thử lại.',
                        [$seatId],
                        ErrorCode::SEAT_LOCK_BUSY
                    );
                }
            }

            // Lớp 2: DB Transaction + Pessimistic Row Lock (FOR UPDATE)
            $hold = DB::transaction(function () use ($user, $event, $seatIds, $maxSeats): SeatHold {
                $currentlyHeldCount = SeatHoldItem::query()
                    ->whereHas('seatHold', function ($q) use ($event, $user) {
                        $q->where('event_id', $event->id)
                            ->where('user_id', $user->id)
                            ->where('status', SeatHoldStatus::ACTIVE->value)
                            ->where('expires_at', '>', now());
                    })
                    ->count();

                if (($currentlyHeldCount + count($seatIds)) > $maxSeats) {
                    throw new SeatConflictException(
                        "Bạn đang giữ {$currentlyHeldCount} ghế. Tổng số ghế giữ không được vượt quá {$maxSeats}.",
                        [],
                        ErrorCode::MAX_SEATS_EXCEEDED
                    );
                }

                $seats = Seat::query()
                    ->with('ticketTier:id,name,price')
                    ->where('event_id', $event->id)
                    ->whereIn('id', $seatIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                if ($seats->count() !== count($seatIds)) {
                    $missingIds = array_values(array_diff($seatIds, $seats->pluck('id')->all()));
                    throw new SeatConflictException(
                        'Một số ghế không thuộc sự kiện này.',
                        $missingIds,
                        ErrorCode::SEAT_UNAVAILABLE
                    );
                }

                // All-or-Nothing: chỉ cần 1 ghế không AVAILABLE -> từ chối toàn bộ
                $conflictIds = $seats
                    ->filter(fn (Seat $seat) => $seat->status !== SeatStatus::AVAILABLE)
                    ->pluck('id')
                    ->values()
                    ->all();

                if (! empty($conflictIds)) {
                    throw new SeatConflictException(
                        'Một hoặc nhiều ghế bạn chọn vừa bị người khác giữ hoặc không khả dụng.',
                        $conflictIds,
                        ErrorCode::SEAT_UNAVAILABLE
                    );
                }

                $ttlSeconds = $event->hold_ttl_seconds ?: (int) config('booking.hold_ttl_seconds', 300);
                $now = now();
                $expiresAt = $now->copy()->addSeconds($ttlSeconds);

                $hold = SeatHold::create([
                    'hold_token' => (string) Str::uuid(),
                    'event_id' => $event->id,
                    'user_id' => $user->id,
                    'status' => SeatHoldStatus::ACTIVE,
                    'expires_at' => $expiresAt,
                ]);

                SeatHoldItem::insert(
                    $seats->map(fn (Seat $seat) => [
                        'seat_hold_id' => $hold->id,
                        'seat_id' => $seat->id,
                        'price_snapshot' => $seat->ticketTier->price,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ])->all()
                );

                Seat::query()
                    ->whereIn('id', $seatIds)
                    ->update([
                        'status' => SeatStatus::HELD->value,
                        'current_hold_id' => $hold->id,
                        'held_until' => $expiresAt,
                        'version' => DB::raw('version + 1'),
                        'updated_at' => $now,
                    ]);

                return $hold->load(['items.seat.ticketTier']);
            });
        } finally {
            foreach (array_reverse($locks) as $lock) {
                $lock->release();
            }
        }

        // Sau khi commit thành công: hẹn job tự nhả + phát WebSocket
        ReleaseExpiredSeatHoldJob::dispatch($hold->id)->delay($hold->expires_at);

        broadcast(new SeatsStatusUpdated(
            eventId: $event->id,
            seatIds: $seatIds,
            status: SeatStatus::HELD,
            heldUntil: $hold->expires_at->toIso8601String(),
        ));

        return $hold;
    }

    public function releaseHold(int $holdId, SeatHoldStatus $targetStatus = SeatHoldStatus::RELEASED): bool
    {
        $releasedData = DB::transaction(function () use ($holdId, $targetStatus): ?array {
            $hold = SeatHold::query()->lockForUpdate()->find($holdId);

            if (! $hold || $hold->status !== SeatHoldStatus::ACTIVE) {
                return null;
            }

            if ($targetStatus === SeatHoldStatus::EXPIRED && $hold->expires_at->isFuture()) {
                return null;
            }

            $releasedSeatIds = Seat::query()
                ->where('current_hold_id', $hold->id)
                ->where('status', SeatStatus::HELD->value)
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id')
                ->all();

            $now = now();

            if (! empty($releasedSeatIds)) {
                Seat::query()
                    ->whereIn('id', $releasedSeatIds)
                    ->update([
                        'status' => SeatStatus::AVAILABLE->value,
                        'current_hold_id' => null,
                        'held_until' => null,
                        'version' => DB::raw('version + 1'),
                        'updated_at' => $now,
                    ]);
            }

            $hold->update([
                'status' => $targetStatus,
                'released_at' => $now,
            ]);

            if ($targetStatus === SeatHoldStatus::EXPIRED) {
                DB::table('orders')
                    ->where('seat_hold_id', $hold->id)
                    ->where('status', OrderStatus::PENDING->value)
                    ->update([
                        'status' => OrderStatus::EXPIRED->value,
                        'updated_at' => $now,
                    ]);
            }

            return [
                'event_id' => $hold->event_id,
                'seat_ids' => $releasedSeatIds,
            ];
        });

        if (! $releasedData) {
            return false;
        }

        if (! empty($releasedData['seat_ids'])) {
            broadcast(new SeatsStatusUpdated(
                eventId: $releasedData['event_id'],
                seatIds: $releasedData['seat_ids'],
                status: SeatStatus::AVAILABLE,
                heldUntil: null,
            ));
        }

        return true;
    }

    public function releaseAllExpiredHolds(): int
    {
        $expiredIds = SeatHold::query()
            ->where('status', SeatHoldStatus::ACTIVE->value)
            ->where('expires_at', '<=', now())
            ->pluck('id');

        $count = 0;
        foreach ($expiredIds as $holdId) {
            if ($this->releaseHold($holdId, SeatHoldStatus::EXPIRED)) {
                $count++;
            }
        }

        return $count;
    }

    private function ensureEventIsOnSale(Event $event): void
    {
        if ($event->status !== EventStatus::ON_SALE) {
            throw new SeatConflictException('Sự kiện hiện chưa mở bán.', [], ErrorCode::EVENT_NOT_ON_SALE);
        }

        $now = now();
        if ($event->sale_starts_at && $now->lt($event->sale_starts_at)) {
            throw new SeatConflictException('Chưa tới thời gian mở bán.', [], ErrorCode::EVENT_NOT_ON_SALE);
        }
        if ($event->sale_ends_at && $now->gt($event->sale_ends_at)) {
            throw new SeatConflictException('Đã hết thời gian mở bán.', [], ErrorCode::EVENT_NOT_ON_SALE);
        }
    }
}
