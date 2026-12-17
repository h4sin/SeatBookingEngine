<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TicketController extends Controller
{
    public function myTickets(Request $request): JsonResponse
    {
        $tickets = Ticket::query()
            ->with(['event:id,title,slug,venue,starts_at', 'seat.ticketTier:id,name,color', 'order:id,order_code,paid_at'])
            ->where('user_id', $request->user()->id)
            ->latest('issued_at')
            ->get()
            ->map(fn (Ticket $t) => [
                'id' => $t->id,
                'ticket_code' => $t->ticket_code,
                'status' => $t->status,
                'price' => (float) $t->price,
                'issued_at' => $t->issued_at?->toIso8601String(),
                'order_code' => $t->order?->order_code,
                'event' => [
                    'title' => $t->event?->title,
                    'venue' => $t->event?->venue,
                    'starts_at' => $t->event?->starts_at?->toIso8601String(),
                ],
                'seat' => [
                    'seat_code' => $t->seat?->seat_code,
                    'zone' => $t->seat?->zone,
                    'row_label' => $t->seat?->row_label,
                    'seat_number' => $t->seat?->seat_number,
                    'tier_name' => $t->seat?->ticketTier?->name,
                    'tier_color' => $t->seat?->ticketTier?->color,
                ],
                'checked_in_at' => $t->checked_in_at?->toIso8601String(),
            ]);

        return ApiResponse::success($tickets);
    }
}
