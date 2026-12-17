<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Ticket;
use App\Support\ApiResponse;
use App\Support\ErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CheckInController extends Controller
{
    /**
     * GET /api/v1/admin/events/{event}/check-in/summary
     */
    public function summary(Event $event): JsonResponse
    {
        $totalActiveAndUsed = Ticket::query()
            ->where('event_id', $event->id)
            ->whereIn('status', ['ACTIVE', 'USED'])
            ->count();

        $checkedInCount = Ticket::query()
            ->where('event_id', $event->id)
            ->where('status', 'USED')
            ->count();

        $recentLogs = Ticket::query()
            ->with([
                'user:id,name,email',
                'seat.ticketTier:id,name,color',
                'checkedInBy:id,name',
            ])
            ->where('event_id', $event->id)
            ->where('status', 'USED')
            ->latest('checked_in_at')
            ->limit(25)
            ->get()
            ->map(fn (Ticket $t) => $this->formatTicket($t))
            ->values();

        return ApiResponse::success([
            'event' => [
                'id' => $event->id,
                'title' => $event->title,
                'venue' => $event->venue,
                'starts_at' => $event->starts_at?->toIso8601String(),
            ],
            'stats' => [
                'total_tickets' => $totalActiveAndUsed,
                'checked_in' => $checkedInCount,
                'remaining' => max(0, $totalActiveAndUsed - $checkedInCount),
                'rate_percent' => $totalActiveAndUsed > 0
                    ? round(($checkedInCount / $totalActiveAndUsed) * 100, 1)
                    : 0,
            ],
            'recent_logs' => $recentLogs,
        ]);
    }

    /**
     * POST /api/v1/admin/check-in
     */
    public function scan(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ticket_code' => ['required', 'string', 'max:60'],
            'event_id' => ['nullable', 'integer', 'exists:events,id'],
        ]);

        $ticketCode = strtoupper(trim($validated['ticket_code']));
        $expectedEventId = isset($validated['event_id']) ? (int) $validated['event_id'] : null;
        $staffId = $request->user()->id;

        $outcome = DB::transaction(function () use ($ticketCode, $expectedEventId, $staffId): array {
            $ticket = Ticket::query()
                ->where('ticket_code', $ticketCode)
                ->lockForUpdate()
                ->first();

            if (! $ticket) {
                return [
                    'ok' => false,
                    'http_status' => 404,
                    'error_code' => ErrorCode::TICKET_NOT_FOUND,
                    'message' => "Không tìm thấy vé với mã {$ticketCode}.",
                    'ticket' => null,
                ];
            }

            $ticket->load([
                'event:id,title,venue,starts_at',
                'user:id,name,email',
                'seat.ticketTier:id,name,color',
                'checkedInBy:id,name',
            ]);

            if ($expectedEventId !== null && (int) $ticket->event_id !== $expectedEventId) {
                return [
                    'ok' => false,
                    'http_status' => 422,
                    'error_code' => ErrorCode::TICKET_WRONG_EVENT,
                    'message' => "Vé thuộc sự kiện khác ({$ticket->event?->title}).",
                    'ticket' => $this->formatTicket($ticket),
                ];
            }

            if ($ticket->status === 'USED') {
                $timeStr = $ticket->checked_in_at
                    ? $ticket->checked_in_at->format('H:i:s d/m/Y')
                    : 'trước đó';
                $staffName = $ticket->checkedInBy?->name ?? 'nhân viên';

                return [
                    'ok' => false,
                    'http_status' => 409,
                    'error_code' => ErrorCode::TICKET_ALREADY_USED,
                    'message' => "Vé đã được soát lúc {$timeStr} bởi {$staffName}.",
                    'ticket' => $this->formatTicket($ticket),
                ];
            }

            if ($ticket->status !== 'ACTIVE') {
                return [
                    'ok' => false,
                    'http_status' => 422,
                    'error_code' => ErrorCode::TICKET_INVALID_STATUS,
                    'message' => "Vé không hợp lệ để check-in (trạng thái: {$ticket->status}).",
                    'ticket' => $this->formatTicket($ticket),
                ];
            }

            $ticket->update([
                'status' => 'USED',
                'checked_in_at' => now(),
                'checked_in_by' => $staffId,
            ]);

            $ticket->refresh()->load([
                'event:id,title,venue,starts_at',
                'user:id,name,email',
                'seat.ticketTier:id,name,color',
                'checkedInBy:id,name',
            ]);

            return [
                'ok' => true,
                'http_status' => 200,
                'message' => "Check-in thành công — Ghế {$ticket->seat?->seat_code}.",
                'ticket' => $this->formatTicket($ticket),
            ];
        });

        if (! $outcome['ok']) {
            return ApiResponse::error(
                message: $outcome['message'],
                errorCode: $outcome['error_code'],
                status: $outcome['http_status'],
                errors: $outcome['ticket'] ? ['ticket' => $outcome['ticket']] : null
            );
        }

        return ApiResponse::success($outcome['ticket'], $outcome['message']);
    }

    private function formatTicket(Ticket $ticket): array
    {
        return [
            'id' => $ticket->id,
            'ticket_code' => $ticket->ticket_code,
            'status' => $ticket->status,
            'price' => (float) $ticket->price,
            'event_id' => $ticket->event_id,
            'event_title' => $ticket->event?->title,
            'seat_code' => $ticket->seat?->seat_code,
            'zone' => $ticket->seat?->zone,
            'tier_name' => $ticket->seat?->ticketTier?->name,
            'customer_name' => $ticket->user?->name,
            'customer_email' => $ticket->user?->email,
            'checked_in_at' => $ticket->checked_in_at?->toIso8601String(),
            'checked_in_by' => $ticket->checkedInBy?->name,
        ];
    }
}
