<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\EventStatus;
use App\Enums\SeatStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\EventResource;
use App\Models\Event;
use App\Support\ApiResponse;
use App\Support\ErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class EventController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Event::query()
            ->with('ticketTiers')
            ->withCount([
                'seats',
                'seats as available_seats_count' => fn ($q) => $q->where('status', SeatStatus::AVAILABLE->value),
                'seats as held_seats_count' => fn ($q) => $q->where('status', SeatStatus::HELD->value),
                'seats as sold_seats_count' => fn ($q) => $q->where('status', SeatStatus::SOLD->value),
                'seats as blocked_seats_count' => fn ($q) => $q->where('status', SeatStatus::BLOCKED->value),
            ])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('keyword'), function ($q) use ($request) {
                $kw = '%'.trim((string) $request->string('keyword')).'%';
                $q->where(fn ($sub) => $sub->where('title', 'ilike', $kw)->orWhere('venue', 'ilike', $kw));
            })
            ->latest('starts_at');

        $paginator = $query->paginate($request->integer('per_page', 15));
        $paginator->through(fn (Event $event) => new EventResource($event));

        return ApiResponse::paginated($paginator);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'venue' => ['nullable', 'string', 'max:255'],
            'starts_at' => ['required', 'date'],
            'sale_starts_at' => ['nullable', 'date'],
            'sale_ends_at' => ['nullable', 'date', 'after_or_equal:sale_starts_at'],
            'max_seats_per_hold' => ['nullable', 'integer', 'min:1', 'max:20'],
            'hold_ttl_seconds' => ['nullable', 'integer', 'min:60', 'max:1800'],
            'ticket_tiers' => ['required', 'array', 'min:1'],
            'ticket_tiers.*.name' => ['required', 'string', 'max:100', 'distinct'],
            'ticket_tiers.*.price' => ['required', 'numeric', 'min:0'],
            'ticket_tiers.*.color' => ['nullable', 'string', 'max:20'],
        ]);

        $event = DB::transaction(function () use ($validated, $request) {
            $slug = Str::slug($validated['title']).'-'.Str::lower(Str::random(5));

            $event = Event::create([
                'title' => $validated['title'],
                'slug' => $slug,
                'description' => $validated['description'] ?? null,
                'venue' => $validated['venue'] ?? null,
                'starts_at' => $validated['starts_at'],
                'sale_starts_at' => $validated['sale_starts_at'] ?? null,
                'sale_ends_at' => $validated['sale_ends_at'] ?? null,
                'status' => EventStatus::DRAFT,
                'max_seats_per_hold' => $validated['max_seats_per_hold'] ?? config('booking.max_seats_per_hold'),
                'hold_ttl_seconds' => $validated['hold_ttl_seconds'] ?? config('booking.hold_ttl_seconds'),
                'created_by' => $request->user()->id,
            ]);

            foreach ($validated['ticket_tiers'] as $index => $tier) {
                $event->ticketTiers()->create([
                    'name' => $tier['name'],
                    'price' => $tier['price'],
                    'color' => $tier['color'] ?? '#3B82F6',
                    'sort_order' => $index + 1,
                ]);
            }

            return $event->load('ticketTiers');
        });

        return ApiResponse::success(new EventResource($event), 'Tạo sự kiện thành công.', 201);
    }

    public function show(Event $event): JsonResponse
    {
        $event->load('ticketTiers')->loadCount([
            'seats',
            'seats as available_seats_count' => fn ($q) => $q->where('status', SeatStatus::AVAILABLE->value),
            'seats as held_seats_count' => fn ($q) => $q->where('status', SeatStatus::HELD->value),
            'seats as sold_seats_count' => fn ($q) => $q->where('status', SeatStatus::SOLD->value),
            'seats as blocked_seats_count' => fn ($q) => $q->where('status', SeatStatus::BLOCKED->value),
        ]);

        return ApiResponse::success(new EventResource($event));
    }

    public function update(Request $request, Event $event): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'venue' => ['nullable', 'string', 'max:255'],
            'starts_at' => ['sometimes', 'required', 'date'],
            'sale_starts_at' => ['nullable', 'date'],
            'sale_ends_at' => ['nullable', 'date', 'after_or_equal:sale_starts_at'],
            'max_seats_per_hold' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'hold_ttl_seconds' => ['sometimes', 'integer', 'min:60', 'max:1800'],
        ]);

        $event->update($validated);

        return ApiResponse::success(new EventResource($event->load('ticketTiers')), 'Cập nhật sự kiện thành công.');
    }

    public function updateStatus(Request $request, Event $event): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(EventStatus::values())],
        ]);

        $nextStatus = EventStatus::from($validated['status']);

        if ($nextStatus === EventStatus::ON_SALE && ! $event->seats()->exists()) {
            return ApiResponse::error(
                message: 'Cần sinh sơ đồ ghế trước khi chuyển sự kiện sang trạng thái mở bán.',
                errorCode: ErrorCode::VALIDATION_ERROR,
                status: 422
            );
        }

        $event->update(['status' => $nextStatus]);

        return ApiResponse::success(new EventResource($event->load('ticketTiers')), 'Cập nhật trạng thái thành công.');
    }
}
