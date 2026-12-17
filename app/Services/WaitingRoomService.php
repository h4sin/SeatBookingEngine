<?php

namespace App\Services;

use Illuminate\Support\Facades\Redis;

class WaitingRoomService
{
    private const WAITING_KEY = 'system:queue:waiting';
    private const ACTIVE_KEY = 'system:queue:active';

    private const LUA_ENTER_OR_CHECK = <<<'LUA'
local waitingKey = KEYS[1]
local activeKey = KEYS[2]
local visitorKey = ARGV[1]
local now = tonumber(ARGV[2])
local maxActive = tonumber(ARGV[3])
local passTtl = tonumber(ARGV[4])
local joinIfMissing = ARGV[5]

-- 1. Dọn các suất hoạt động đã hết hạn
redis.call('ZREMRANGEBYSCORE', activeKey, '-inf', now)

-- 2. Nếu khách đã có suất hoạt động -> gia hạn trượt (sliding TTL) và cho qua luôn
local activeExp = redis.call('ZSCORE', activeKey, visitorKey)
if activeExp then
    redis.call('ZADD', activeKey, now + passTtl, visitorKey)
    local totalWaiting = redis.call('ZCARD', waitingKey)
    local activeCount = redis.call('ZCARD', activeKey)
    return {1, 0, totalWaiting, activeCount, passTtl}
end

-- 3. Đưa vào hàng chờ nếu chưa có
if joinIfMissing == '1' and not redis.call('ZSCORE', waitingKey, visitorKey) then
    redis.call('ZADD', waitingKey, now, visitorKey)
end

-- 4. Nếu còn suất trống, tự động gọi người đầu hàng vào ngay
-- (Khi hệ thống không quá tải, khách mới vừa vào sẽ được cho qua tức thì)
local activeCount = redis.call('ZCARD', activeKey)
local openSlots = maxActive - activeCount
if openSlots > 0 then
    local nextVisitors = redis.call('ZRANGE', waitingKey, 0, openSlots - 1)
    for i = 1, #nextVisitors do
        redis.call('ZREM', waitingKey, nextVisitors[i])
        redis.call('ZADD', activeKey, now + passTtl, nextVisitors[i])
    end
end

-- 5. Trả trạng thái mới nhất
activeExp = redis.call('ZSCORE', activeKey, visitorKey)
local totalWaiting = redis.call('ZCARD', waitingKey)
activeCount = redis.call('ZCARD', activeKey)

if activeExp then
    return {1, 0, totalWaiting, activeCount, math.max(0, math.floor(tonumber(activeExp) - now))}
end

local rank = redis.call('ZRANK', waitingKey, visitorKey)
if rank then
    return {0, rank + 1, totalWaiting, activeCount, 0}
end

return {-1, 0, totalWaiting, activeCount, 0}
LUA;

    public function enter(string $visitorKey, ?int $userId = null): array
    {
        if ($userId !== null) {
            // Lưu ánh xạ user_id -> visitorKey để webhook thanh toán xong có thể nhả suất ngay
            Redis::setex("system:queue:user_visitor:{$userId}", 3600, $visitorKey);
        }

        return $this->evaluate($visitorKey, true);
    }

    public function leave(string $visitorKey): void
    {
        Redis::zrem(self::WAITING_KEY, $visitorKey);
        Redis::zrem(self::ACTIVE_KEY, $visitorKey);

        // Nhường suất ngay cho người đầu hàng chờ
        $this->evaluate('__promote__', false);
    }

    public function leaveByUserId(int $userId): void
    {
        $visitorKey = Redis::get("system:queue:user_visitor:{$userId}");
        if (is_string($visitorKey) && $visitorKey !== '') {
            $this->leave($visitorKey);
            Redis::del("system:queue:user_visitor:{$userId}");
        }
    }

    private function evaluate(string $visitorKey, bool $joinIfMissing): array
    {
        $maxActive = (int) config('booking.queue.max_active_users', 500);
        $passTtl = (int) config('booking.queue.pass_ttl_seconds', 600);
        $pollSeconds = (int) config('booking.queue.poll_interval_seconds', 3);

        if (! config('booking.queue.enabled', true)) {
            return [
                'status' => 'ADMITTED',
                'position' => 0,
                'total_waiting' => 0,
                'active_count' => 0,
                'max_active' => $maxActive,
                'pass_remaining_seconds' => $passTtl,
                'estimated_wait_seconds' => 0,
                'poll_after_seconds' => $pollSeconds,
            ];
        }

        $result = Redis::eval(
            self::LUA_ENTER_OR_CHECK,
            2,
            self::WAITING_KEY,
            self::ACTIVE_KEY,
            $visitorKey,
            sprintf('%.6f', microtime(true)),
            $maxActive,
            $passTtl,
            $joinIfMissing ? '1' : '0'
        );

        [$stateCode, $position, $totalWaiting, $activeCount, $passRemaining] = array_map('intval', $result);

        $status = match ($stateCode) {
            1 => 'ADMITTED',
            0 => 'WAITING',
            default => 'NOT_IN_QUEUE',
        };

        $estimatedWait = $position > 0
            ? (int) ceil(($position / max(1, $maxActive)) * 120)
            : 0;

        return [
            'status' => $status,
            'position' => $position,
            'total_waiting' => $totalWaiting,
            'active_count' => $activeCount,
            'max_active' => $maxActive,
            'pass_remaining_seconds' => $passRemaining,
            'estimated_wait_seconds' => $estimatedWait,
            'poll_after_seconds' => $position > 500 ? max(5, $pollSeconds) : $pollSeconds,
        ];
    }
}
