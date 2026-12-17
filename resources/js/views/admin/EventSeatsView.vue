<template>
  <div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div class="flex items-center gap-3">
        <Button
          icon="pi pi-arrow-left"
          severity="secondary"
          text
          @click="router.push({ name: 'admin.events' })"
        />
        <div>
          <div class="flex items-center gap-2">
            <h1 class="text-xl font-bold text-slate-900">
              {{ eventInfo?.title || 'Cấu hình sơ đồ ghế' }}
            </h1>
            <Tag
              v-if="eventInfo"
              :value="metadata.getOption('event_status', eventInfo.status).label"
              :severity="metadata.getOption('event_status', eventInfo.status).severity"
            />
          </div>
          <p class="text-xs text-slate-500">Tổng hiện có: {{ seats.length }} ghế</p>
        </div>
      </div>

      <div class="flex items-center gap-2">
        <Button
          v-if="eventInfo?.status === 'DRAFT'"
          label="Mở bán sự kiện (ON_SALE)"
          icon="pi pi-play"
          severity="success"
          :disabled="seats.length === 0"
          @click="publishEvent"
        />
      </div>
    </div>

    <!-- Trình sinh ma trận ghế -->
    <div class="rounded-xl border border-slate-200 bg-white p-5">
      <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <div>
          <h2 class="text-base font-semibold text-slate-900">Trình sinh sơ đồ ghế theo ma trận</h2>
          <p class="text-xs text-slate-500">
            Dự kiến sinh: <strong class="text-blue-600">{{ plannedSeatsCount }} ghế</strong>
          </p>
        </div>
        <Button
          label="Thêm khu vực"
          icon="pi pi-plus"
          size="small"
          severity="secondary"
          outlined
          @click="addZone"
        />
      </div>

      <div class="space-y-2.5">
        <div
          v-for="(z, idx) in zones"
          :key="idx"
          class="grid grid-cols-12 items-end gap-2 rounded-lg bg-slate-50 p-3"
        >
          <div class="col-span-12 sm:col-span-3">
            <label class="mb-1 block text-xs font-medium text-slate-600">Tên khu vực (Zone)</label>
            <InputText v-model="z.zone" placeholder="VIP / GOLD..." class="w-full" size="small" />
          </div>
          <div class="col-span-12 sm:col-span-4">
            <label class="mb-1 block text-xs font-medium text-slate-600">Hạng vé</label>
            <Select
              v-model="z.ticket_tier_id"
              :options="ticketTiers"
              option-label="name"
              option-value="id"
              placeholder="Chọn hạng vé"
              class="w-full"
              size="small"
            />
          </div>
          <div class="col-span-5 sm:col-span-2">
            <label class="mb-1 block text-xs font-medium text-slate-600">Số hàng</label>
            <InputNumber v-model="z.rows" :min="1" :max="50" fluid size="small" />
          </div>
          <div class="col-span-5 sm:col-span-2">
            <label class="mb-1 block text-xs font-medium text-slate-600">Số cột/hàng</label>
            <InputNumber v-model="z.cols" :min="1" :max="50" fluid size="small" />
          </div>
          <div class="col-span-2 text-right sm:col-span-1">
            <Button
              icon="pi pi-trash"
              severity="danger"
              text
              size="small"
              :disabled="zones.length <= 1"
              @click="removeZone(idx)"
            />
          </div>
        </div>
      </div>

      <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
        <label class="flex cursor-pointer items-center gap-2 text-sm text-slate-700">
          <Checkbox v-model="replaceExisting" binary />
          <span>Ghi đè sơ đồ cũ (chỉ hợp lệ khi chưa có ghế HELD hoặc SOLD)</span>
        </label>

        <Button
          label="Sinh sơ đồ ghế"
          icon="pi pi-bolt"
          :loading="generating"
          :disabled="zones.length === 0 || plannedSeatsCount === 0"
          @click="handleGenerateSeats"
        />
      </div>
    </div>

    <!-- Thanh công cụ Khóa / Mở khóa ghế -->
    <div
      class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-5 py-3"
    >
      <div class="text-sm text-slate-700">
        Đang chọn: <strong>{{ selectedSeatIds.length }}</strong> ghế
        <span class="ml-2 text-xs text-slate-500">
          ({{ selectedAvailableCount }} trống · {{ selectedBlockedCount }} đang khóa)
        </span>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <Button
          label="Khóa ghế (BLOCKED)"
          icon="pi pi-lock"
          size="small"
          severity="secondary"
          :disabled="selectedAvailableCount === 0"
          :loading="togglingBlock"
          @click="applyBlockToggle(true)"
        />
        <Button
          label="Mở khóa (AVAILABLE)"
          icon="pi pi-lock-open"
          size="small"
          severity="success"
          outlined
          :disabled="selectedBlockedCount === 0"
          :loading="togglingBlock"
          @click="applyBlockToggle(false)"
        />
        <Button
          v-if="selectedSeatIds.length > 0"
          label="Bỏ chọn"
          size="small"
          text
          severity="secondary"
          @click="selectedSeatIds = []"
        />
      </div>
    </div>

    <!-- Sơ đồ ghế dùng chung SeatMapCanvas -->
    <SeatMapCanvas
      mode="admin"
      :seats="seats"
      :ticket-tiers="ticketTiers"
      :selected-seat-ids="selectedSeatIds"
      :loading="loading"
      @seat-click="handleSeatClick"
    />
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import Button from 'primevue/button';
import Checkbox from 'primevue/checkbox';
import InputNumber from 'primevue/inputnumber';
import InputText from 'primevue/inputtext';
import Select from 'primevue/select';
import Tag from 'primevue/tag';
import { useToast } from 'primevue/usetoast';
import SeatMapCanvas from '@/components/SeatMapCanvas.vue';
import { http } from '@/services/http';
import { useMetadataStore } from '@/stores/metadata';

const route = useRoute();
const router = useRouter();
const toast = useToast();
const metadata = useMetadataStore();

const eventId = Number(route.params.id);
const loading = ref(false);
const generating = ref(false);
const togglingBlock = ref(false);

const eventInfo = ref(null);
const ticketTiers = ref([]);
const seats = ref([]);
const selectedSeatIds = ref([]);

const replaceExisting = ref(false);
const zones = ref([]);

const plannedSeatsCount = computed(() =>
  zones.value.reduce((sum, z) => sum + Number(z.rows || 0) * Number(z.cols || 0), 0)
);

const selectedSeatObjects = computed(() => {
  const idSet = new Set(selectedSeatIds.value);
  return seats.value.filter((s) => idSet.has(s.id));
});

const selectedAvailableCount = computed(
  () => selectedSeatObjects.value.filter((s) => s.status === 'AVAILABLE').length
);

const selectedBlockedCount = computed(
  () => selectedSeatObjects.value.filter((s) => s.status === 'BLOCKED').length
);

function initDefaultZones() {
  if (zones.value.length > 0 || ticketTiers.value.length === 0) return;
  zones.value = ticketTiers.value.map((tier, idx) => ({
    zone: tier.name.toUpperCase().slice(0, 20),
    ticket_tier_id: tier.id,
    rows: idx === 0 ? 2 : 3,
    cols: idx === 0 ? 12 : 16,
  }));
}

function addZone() {
  zones.value.push({
    zone: `ZONE${zones.value.length + 1}`,
    ticket_tier_id: ticketTiers.value[0]?.id ?? null,
    rows: 2,
    cols: 10,
  });
}

function removeZone(index) {
  if (zones.value.length <= 1) return;
  zones.value.splice(index, 1);
}

async function loadSeatMap() {
  loading.value = true;
  selectedSeatIds.value = [];
  try {
    const res = await http.get(`/admin/events/${eventId}/seats`);
    const data = res.data.data;
    eventInfo.value = data.event;
    ticketTiers.value = data.ticket_tiers ?? [];
    seats.value = data.seats ?? [];
    initDefaultZones();
  } catch (err) {
    toast.add({
      severity: 'error',
      summary: 'Lỗi',
      detail: err?.message || 'Không tải được sơ đồ ghế.',
      life: 3500,
    });
  } finally {
    loading.value = false;
  }
}

async function handleGenerateSeats() {
  generating.value = true;
  try {
    const payload = {
      replace_existing: replaceExisting.value,
      zones: zones.value.map((z) => ({
        zone: z.zone.trim(),
        ticket_tier_id: z.ticket_tier_id,
        rows: Number(z.rows),
        cols: Number(z.cols),
      })),
    };
    const res = await http.post(`/admin/events/${eventId}/seats/generate`, payload);
    toast.add({
      severity: 'success',
      summary: 'Sinh sơ đồ thành công',
      detail: res.data.message || `Đã tạo ${res.data.data?.created_seats} ghế.`,
      life: 3500,
    });
    await loadSeatMap();
  } catch (err) {
    toast.add({
      severity: 'error',
      summary: 'Không thể sinh ghế',
      detail: err?.message,
      life: 4500,
    });
  } finally {
    generating.value = false;
  }
}

function handleSeatClick(seat) {
  const idx = selectedSeatIds.value.indexOf(seat.id);
  if (idx >= 0) {
    selectedSeatIds.value.splice(idx, 1);
  } else {
    selectedSeatIds.value.push(seat.id);
  }
}

async function applyBlockToggle(blocked) {
  if (selectedSeatIds.value.length === 0) return;
  togglingBlock.value = true;
  try {
    const res = await http.patch(`/admin/events/${eventId}/seats/block`, {
      seat_ids: selectedSeatIds.value,
      blocked,
    });
    toast.add({
      severity: 'success',
      summary: blocked ? 'Đã khóa ghế' : 'Đã mở khóa ghế',
      detail: res.data.message,
      life: 3000,
    });
    await loadSeatMap();
  } catch (err) {
    toast.add({ severity: 'error', summary: 'Thất bại', detail: err?.message, life: 4000 });
  } finally {
    togglingBlock.value = false;
  }
}

async function publishEvent() {
  try {
    await http.patch(`/admin/events/${eventId}/status`, { status: 'ON_SALE' });
    toast.add({
      severity: 'success',
      summary: 'Đã mở bán',
      detail: 'Sự kiện đã chuyển sang ON_SALE.',
      life: 3000,
    });
    await loadSeatMap();
  } catch (err) {
    toast.add({ severity: 'error', summary: 'Không thể mở bán', detail: err?.message, life: 4000 });
  }
}

onMounted(loadSeatMap);
</script>
