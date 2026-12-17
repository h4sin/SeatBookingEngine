<?php

namespace App\Console\Commands;

use App\Enums\EventStatus;
use App\Enums\RoleName;
use App\Enums\SeatStatus;
use App\Models\Event;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;

class PrepareLoadTestCommand extends Command
{
    protected $signature = 'loadtest:prepare {--users=50 : Số lượng user ảo cần tạo token}';

    protected $description = 'Tạo dữ liệu fixture (tokens, event_id, seat_ids) cho kịch bản k6 load test';

    public function handle(): int
    {
        $userCount = max(10, (int) $this->option('users'));

        $event = Event::query()
            ->where('status', EventStatus::ON_SALE->value)
            ->where(fn ($q) => $q->whereNull('sale_starts_at')->orWhere('sale_starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('sale_ends_at')->orWhere('sale_ends_at', '>=', now()))
            ->first();

        if (! $event) {
            $this->error('Không tìm thấy sự kiện nào đang ON_SALE. Hãy mở bán 1 sự kiện có sơ đồ ghế trước.');

            return self::FAILURE;
        }

        $availableSeats = $event->seats()
            ->where('status', SeatStatus::AVAILABLE->value)
            ->orderBy('id')
            ->limit(2)
            ->get();

        if ($availableSeats->count() < 2) {
            $this->error("Sự kiện [{$event->title}] cần ít nhất 2 ghế AVAILABLE để chạy đủ các kịch bản.");

            return self::FAILURE;
        }

        $this->info("Đang tạo/cập nhật {$userCount} tài khoản load test...");
        $passwordHash = Hash::make('LoadTest@123');
        $tokens = [];

        for ($i = 1; $i <= $userCount; $i++) {
            $email = sprintf('k6_user_%03d@seatbooking.test', $i);

            $user = User::firstOrCreate(
                ['email' => $email],
                ['name' => "K6 User {$i}", 'password' => $passwordHash]
            );

            if (! $user->hasRole(RoleName::CUSTOMER->value)) {
                $user->assignRole(RoleName::CUSTOMER->value);
            }

            // Xóa token k6 cũ để tránh phình bảng personal_access_tokens
            $user->tokens()->where('name', 'k6-loadtest')->delete();
            $tokens[] = $user->createToken('k6-loadtest')->plainTextToken;
        }

        $fixtureDir = base_path('load-tests');
        File::ensureDirectoryExists($fixtureDir);

        $fixture = [
            'base_url' => rtrim((string) config('app.url'), '/').'/api/v1',
            'webhook_secret' => (string) config('booking.payment.webhook_secret'),
            'event_id' => $event->id,
            'event_slug' => $event->slug,
            'race_seat_id' => $availableSeats[0]->id,
            'race_seat_code' => $availableSeats[0]->seat_code,
            'webhook_seat_id' => $availableSeats[1]->id,
            'webhook_seat_code' => $availableSeats[1]->seat_code,
            'tokens' => $tokens,
        ];

        $fixturePath = $fixtureDir.DIRECTORY_SEPARATOR.'k6-fixture.json';
        File::put($fixturePath, json_encode($fixture, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        $this->info("Đã xuất fixture thành công tại: {$fixturePath}");
        $this->line("Sự kiện: #{$event->id} ({$event->title})");
        $this->line("Ghế tranh chấp: #{$fixture['race_seat_id']} ({$fixture['race_seat_code']})");
        $this->line("Ghế test Webhook: #{$fixture['webhook_seat_id']} ({$fixture['webhook_seat_code']})");

        return self::SUCCESS;
    }
}
