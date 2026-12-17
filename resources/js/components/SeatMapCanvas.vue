<template>
  <div class="rounded-xl border border-slate-200 bg-white p-5">
    <!-- Thanh chú thích & điều khiển Zoom/Pan -->
    <div
      class="mb-4 flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4 text-xs"
    >
      <div class="flex flex-wrap items-center gap-3">
        <div v-for="tier in ticketTiers" :key="tier.id" class="flex items-center gap-1.5">
          <span
            class="h-3.5 w-3.5 rounded border-2 bg-white"
            :style="{ borderColor: tier.color }"
          />
          <span class="font-medium text-slate-700">{{ tier.name }}</span>
          <span class="text-slate-500">({{ formatCurrency(tier.price) }})</span>
        </div>
      </div>

      <div class="flex items-center gap-1.5">
        <Button
          icon="pi pi-search-minus"
          severity="secondary"
          outlined
          size="small"
          aria-label="Thu nhỏ"
          @click="zoomOut"
        />
        <span class="w-12 text-center font-medium text-slate-600"
          >{{ Math.round(scale * 100) }}%</span
        >
        <Button
          icon="pi pi-search-plus"
          severity="secondary"
          outlined
          size="small"
          aria-label="Phóng to"
          @click="zoomIn"
        />
        <Button
          icon="pi pi-refresh"
          severity="secondary"
          text
          size="small"
          aria-label="Đặt lại góc nhìn"
          @click="resetView"
        />
      </div>
    </div>

    <!-- Chú thích trạng thái ghế -->
    <div class="mb-4 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-600">
      <div class="flex flex-wrap items-center gap-3">
        <span class="flex items-center gap-1"
          ><i class="inline-block h-3 w-3 rounded bg-blue-600" /> Đang chọn</span
        >
        <span v-if="mode === 'booking'" class="flex items-center gap-1">
          <i class="inline-block h-3 w-3 rounded bg-indigo-600" /> Bạn đang giữ
        </span>
        <span class="flex items-center gap-1"
          ><i class="inline-block h-3 w-3 rounded bg-amber-400" /> Đang giữ chỗ</span
        >
        <span class="flex items-center gap-1"
          ><i class="inline-block h-3 w-3 rounded bg-red-500" /> Đã bán</span
        >
        <span class="flex items-center gap-1"
          ><i class="inline-block h-3 w-3 rounded bg-slate-400" /> Khóa quản trị</span
        >
      </div>
      <span class="text-[11px] text-slate-400">Giữ chuột trái và kéo để di chuyển sơ đồ</span>
    </div>

    <div v-if="loading" class="flex justify-center py-16">
      <ProgressSpinner style="width: 40px; height: 40px" />
    </div>

    <div
      v-else-if="groupedZones.length === 0"
      class="rounded-lg bg-slate-50 py-14 text-center text-sm text-slate-500"
    >
      Chưa có sơ đồ ghế cho sự kiện này.
    </div>

    <!-- Vùng Viewport hỗ trợ Pan/Zoom -->
    <div
      v-else
      class="relative max-h-[560px] overflow-hidden rounded-lg border border-slate-100 bg-slate-50/70 p-6 select-none"
      :class="isDragging ? 'cursor-grabbing' : 'cursor-grab'"
      @mousedown="onPointerDown"
      @mousemove="onPointerMove"
      @mouseup="onPointerUp"
      @mouseleave="onPointerUp"
    >
      <div
        class="inline-block min-w-full origin-top transition-transform duration-75"
        :style="{ transform: `translate(${translate.x}px, ${translate.y}px) scale(${scale})` }"
      >
        <div
          class="mx-auto mb-6 max-w-md rounded-lg bg-slate-800 py-2 text-center text-xs font-semibold tracking-widest text-white"
        >
          SÂN KHẤU / STAGE
        </div>

        <div class="flex flex-col items-center space-y-6">
          <div v-for="zoneGroup in groupedZones" :key="zoneGroup.zone" class="space-y-2">
            <div class="text-center text-xs font-bold tracking-wide text-slate-500 uppercase">
              Khu vực {{ zoneGroup.zone }}
            </div>

            <div v-for="row in zoneGroup.rows" :key="row.rowLabel" class="flex items-center gap-2">
              <span class="w-6 shrink-0 text-right text-xs font-semibold text-slate-400">
                {{ row.rowLabel }}
              </span>
              <div class="flex flex-nowrap gap-1.5">
                <button
                  v-for="seat in row.seats"
                  :key="seat.id"
                  type="button"
                  :title="`${seat.seat_code} · ${tierMap.get(seat.ticket_tier_id)?.name ?? ''} (${formatCurrency(tierMap.get(seat.ticket_tier_id)?.price ?? 0)}) · ${seat.status}`"
                  :style="getSeatInlineStyle(seat)"
                  :class="[
                    'flex h-8 w-8 shrink-0 items-center justify-center rounded-md border text-[11px] font-semibold transition',
                    getSeatClasses(seat),
                  ]"
                  @click.stop="handleSeatClick(seat)"
                >
                  {{ seat.seat_number }}
                </button>
              </div>
              <span class="w-6 shrink-0 text-left text-xs font-semibold text-slate-400">
                {{ row.rowLabel }}
              </span>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, ref } from 'vue';
import Button from 'primevue/button';
import ProgressSpinner from 'primevue/progressspinner';
import { formatCurrency } from '@/utils/formatters';

const props = defineProps({
  seats: { type: Array, default: () => [] },
  ticketTiers: { type: Array, default: () => [] },
  selectedSeatIds: { type: Array, default: () => [] },
  heldSeatIds: { type: Array, default: () => [] },
  mode: { type: String, default: 'booking' }, // 'booking' | 'admin'
  loading: { type: Boolean, default: false },
});

const emit = defineEmits(['seat-click']);

// Trạng thái Zoom & Pan cơ bản
const scale = ref(1);
const translate = ref({ x: 0, y: 0 });
const isDragging = ref(false);
let dragStart = { x: 0, y: 0 };
let movedDuringDrag = false;

const tierMap = computed(() => {
  const map = new Map();
  for (const tier of props.ticketTiers) map.set(tier.id, tier);
  return map;
});

const selectedSet = computed(() => new Set(props.selectedSeatIds));
const heldSet = computed(() => new Set(props.heldSeatIds));

const groupedZones = computed(() => {
  const zones = new Map();
  for (const seat of props.seats) {
    if (!zones.has(seat.zone)) zones.set(seat.zone, new Map());
    const rows = zones.get(seat.zone);
    if (!rows.has(seat.row_label)) rows.set(seat.row_label, []);
    rows.get(seat.row_label).push(seat);
  }

  return Array.from(zones.entries()).map(([zone, rowsMap]) => ({
    zone,
    rows: Array.from(rowsMap.entries()).map(([rowLabel, rowSeats]) => ({
      rowLabel,
      seats: [...rowSeats].sort((a, b) => a.grid_x - b.grid_x),
    })),
  }));
});

function zoomIn() {
  scale.value = Math.min(1.8, Number((scale.value + 0.15).toFixed(2)));
}

function zoomOut() {
  scale.value = Math.max(0.55, Number((scale.value - 0.15).toFixed(2)));
}

function resetView() {
  scale.value = 1;
  translate.value = { x: 0, y: 0 };
}

function onPointerDown(e) {
  if (e.button !== 0) return;
  isDragging.value = true;
  movedDuringDrag = false;
  dragStart = { x: e.clientX - translate.value.x, y: e.clientY - translate.value.y };
}

function onPointerMove(e) {
  if (!isDragging.value) return;
  const nextX = e.clientX - dragStart.x;
  const nextY = e.clientY - dragStart.y;
  if (Math.abs(nextX - translate.value.x) > 3 || Math.abs(nextY - translate.value.y) > 3) {
    movedDuringDrag = true;
  }
  translate.value = { x: nextX, y: nextY };
}

function onPointerUp() {
  isDragging.value = false;
}

function canClickSeat(seat) {
  if (props.mode === 'admin') {
    return seat.status === 'AVAILABLE' || seat.status === 'BLOCKED';
  }
  return seat.status === 'AVAILABLE';
}

function handleSeatClick(seat) {
  if (movedDuringDrag || !canClickSeat(seat)) return;
  emit('seat-click', seat);
}

function getSeatClasses(seat) {
  if (heldSet.value.has(seat.id)) {
    return 'bg-indigo-600 text-white border-indigo-700 ring-2 ring-indigo-300';
  }
  if (selectedSet.value.has(seat.id)) {
    return 'bg-blue-600 text-white border-blue-700 scale-105 shadow-sm ring-2 ring-blue-300';
  }
  if (seat.status === 'AVAILABLE') {
    return 'bg-white text-slate-800 hover:bg-blue-50 cursor-pointer';
  }
  if (seat.status === 'HELD') {
    return 'bg-amber-400 text-amber-950 border-amber-500 cursor-not-allowed opacity-90';
  }
  if (seat.status === 'SOLD') {
    return 'bg-red-500 text-white border-red-600 cursor-not-allowed opacity-85';
  }
  return props.mode === 'admin'
    ? 'bg-slate-400 text-white border-slate-500 hover:bg-slate-500 cursor-pointer'
    : 'bg-slate-300 text-slate-500 border-slate-400 cursor-not-allowed';
}

function getSeatInlineStyle(seat) {
  if (seat.status !== 'AVAILABLE' || selectedSet.value.has(seat.id) || heldSet.value.has(seat.id)) {
    return {};
  }
  const tier = tierMap.value.get(seat.ticket_tier_id);
  return {
    borderColor: tier?.color ?? '#3B82F6',
    borderWidth: '2px',
  };
}
</script>
