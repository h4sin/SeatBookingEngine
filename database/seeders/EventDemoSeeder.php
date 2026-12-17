<?php

namespace Database\Seeders;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\User;
use App\Services\SeatGeneratorService;
use Illuminate\Database\Seeder;

class EventDemoSeeder extends Seeder
{
    public function run(SeatGeneratorService $seatGenerator): void
    {
        $admin = User::where('email', 'admin@seatbooking.test')->first();

        $event = Event::firstOrCreate(
            ['slug' => 'live-concert-ha-noi-2026'],
            [
                'title' => 'Live Concert Hà Nội 2026',
                'description' => 'Sự kiện mẫu để kiểm thử sơ đồ ghế và tranh chấp đặt vé đồng thời.',
                'venue' => 'Cung Văn hóa Hữu nghị Việt Xô',
                'starts_at' => now()->addDays(14)->setTime(20, 0),
                'sale_starts_at' => now()->subHour(),
                'sale_ends_at' => now()->addDays(13),
                'status' => EventStatus::ON_SALE,
                'max_seats_per_hold' => 4,
                'hold_ttl_seconds' => 300,
                'created_by' => $admin?->id,
            ]
        );

        $vip = $event->ticketTiers()->firstOrCreate(
            ['name' => 'VIP'],
            ['price' => 1500000, 'color' => '#F59E0B', 'sort_order' => 1]
        );
        $gold = $event->ticketTiers()->firstOrCreate(
            ['name' => 'GOLD'],
            ['price' => 950000, 'color' => '#3B82F6', 'sort_order' => 2]
        );
        $standard = $event->ticketTiers()->firstOrCreate(
            ['name' => 'STANDARD'],
            ['price' => 500000, 'color' => '#10B981', 'sort_order' => 3]
        );

        if (! $event->seats()->exists()) {
            $seatGenerator->generate($event, [
                ['zone' => 'VIP', 'ticket_tier_id' => $vip->id, 'rows' => 2, 'cols' => 12],
                ['zone' => 'GOLD', 'ticket_tier_id' => $gold->id, 'rows' => 3, 'cols' => 16],
                ['zone' => 'STANDARD', 'ticket_tier_id' => $standard->id, 'rows' => 3, 'cols' => 16],
            ]);
        }
    }
}
