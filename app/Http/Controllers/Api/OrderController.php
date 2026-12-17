<?php

namespace App\Http\Controllers\Api;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\OrderService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function __construct(private readonly OrderService $orderService) {}

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'hold_token' => ['required', 'uuid'],
        ]);

        $order = $this->orderService->createFromHold($request->user(), $validated['hold_token']);

        return ApiResponse::success($this->formatOrder($order), 'Tạo đơn hàng thành công.', 201);
    }

    public function show(Request $request, string $orderCode): JsonResponse
    {
        $order = Order::query()
            ->with(['event', 'seatHold.items.seat.ticketTier', 'tickets.seat.ticketTier'])
            ->where('order_code', $orderCode)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        return ApiResponse::success($this->formatOrder($order));
    }

    private function formatOrder(Order $order): array
    {
        $remainingSeconds = $order->status === OrderStatus::PENDING && $order->expires_at
            ? max(0, (int) now()->diffInSeconds($order->expires_at, false))
            : 0;

        $seats = $order->seatHold
            ? $order->seatHold->items->map(fn ($item) => [
                'id' => $item->seat->id,
                'seat_code' => $item->seat->seat_code,
                'zone' => $item->seat->zone,
                'tier_name' => $item->seat->ticketTier?->name,
                'price' => (float) $item->price_snapshot,
            ])->values()
            : [];

        return [
            'id' => $order->id,
            'order_code' => $order->order_code,
            'event' => [
                'id' => $order->event->id,
                'title' => $order->event->title,
                'slug' => $order->event->slug,
                'venue' => $order->event->venue,
                'starts_at' => $order->event->starts_at?->toIso8601String(),
            ],
            'total_amount' => (float) $order->total_amount,
            'currency' => $order->currency,
            'status' => $order->status->value,
            'refund_required' => $order->refund_required,
            'expires_at' => $order->expires_at?->toIso8601String(),
            'remaining_seconds' => $remainingSeconds,
            'paid_at' => $order->paid_at?->toIso8601String(),
            'seats' => $seats,
            'tickets_count' => $order->tickets->count(),
        ];
    }
}
