<?php

namespace App\Services;

use App\Enums\SeatStatus;
use App\Models\Event;
use App\Models\Seat;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SeatGeneratorService
{
    /**
     * @param  array<int, array{zone: string, ticket_tier_id: int, rows: int, cols: int}>  $zones
     */
    public function generate(Event $event, array $zones, bool $replaceExisting = false): int
    {
        return DB::transaction(function () use ($event, $zones, $replaceExisting) {
            $hasLockedSeats = $event->seats()
                ->whereIn('status', [SeatStatus::HELD->value, SeatStatus::SOLD->value])
                ->exists();

            if ($hasLockedSeats) {
                throw ValidationException::withMessages([
                    'seats' => ['Không thể sinh lại sơ đồ vì sự kiện đã có ghế đang giữ chỗ hoặc đã bán.'],
                ]);
            }

            $validTierIds = $event->ticketTiers()->pluck('id')->all();

            if ($replaceExisting) {
                $event->seats()->delete();
            } elseif ($event->seats()->exists()) {
                throw ValidationException::withMessages([
                    'seats' => ['Sự kiện đã có sơ đồ ghế. Bật tùy chọn replace_existing để tạo lại.'],
                ]);
            }

            $now = now();
            $rowsToInsert = [];
            $globalRowIndex = 0;

            foreach ($zones as $zoneConfig) {
                if (! in_array((int) $zoneConfig['ticket_tier_id'], $validTierIds, true)) {
                    throw ValidationException::withMessages([
                        'zones' => ['Hạng vé không thuộc sự kiện này.'],
                    ]);
                }

                $zoneName = strtoupper(trim($zoneConfig['zone']));
                $rowCount = (int) $zoneConfig['rows'];
                $colCount = (int) $zoneConfig['cols'];

                for ($r = 0; $r < $rowCount; $r++) {
                    $rowLabel = $this->indexToRowLabel($globalRowIndex);

                    for ($c = 1; $c <= $colCount; $c++) {
                        $rowsToInsert[] = [
                            'event_id' => $event->id,
                            'ticket_tier_id' => (int) $zoneConfig['ticket_tier_id'],
                            'zone' => $zoneName,
                            'row_label' => $rowLabel,
                            'seat_number' => $c,
                            'seat_code' => sprintf('%s-%s%02d', $zoneName, $rowLabel, $c),
                            'grid_x' => $c,
                            'grid_y' => $globalRowIndex + 1,
                            'status' => SeatStatus::AVAILABLE->value,
                            'version' => 1,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }

                    $globalRowIndex++;
                }
            }

            foreach (array_chunk($rowsToInsert, 500) as $chunk) {
                Seat::insert($chunk);
            }

            return count($rowsToInsert);
        });
    }

    private function indexToRowLabel(int $index): string
    {
        $label = '';
        $num = $index;

        do {
            $label = chr(65 + ($num % 26)).$label;
            $num = intdiv($num, 26) - 1;
        } while ($num >= 0);

        return $label;
    }
}
