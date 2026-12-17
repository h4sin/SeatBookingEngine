<template>
  <div class="space-y-5">
    <!-- Thanh chuyển đổi nhanh: Đặt vé / Vé đã mua -->
    <div
      class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-3"
    >
      <div class="flex items-center gap-2">
        <button
          type="button"
          :class="[
            'flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold transition',
            activeTab === 'booking'
              ? 'bg-blue-600 text-white shadow-sm'
              : 'text-slate-600 hover:bg-slate-100',
          ]"
          @click="switchTab('booking')"
        >
          <i class="pi pi-th-large" />
          <span>Chọn ghế & Đặt vé</span>
        </button>

        <button
          type="button"
          :class="[
            'flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold transition',
            activeTab === 'tickets'
              ? 'bg-blue-600 text-white shadow-sm'
              : 'text-slate-600 hover:bg-slate-100',
          ]"
          @click="switchTab('tickets')"
        >
          <i class="pi pi-qrcode" />
          <span>Vé đã mua</span>
          <span
            :class="[
              'rounded-full px-2 py-0.5 text-xs font-bold',
              activeTab === 'tickets' ? 'bg-white/20 text-white' : 'bg-blue-100 text-blue-700',
            ]"
          >
            {{ myTickets.length }}
          </span>
        </button>
      </div>

      <div class="flex items-center gap-2 text-xs text-slate-500">
        <span class="inline-block h-2.5 w-2.5 rounded-full bg-emerald-500" />
        <span>Đồng bộ thời gian thực (Reverb)</span>
      </div>
    </div>

    <!-- ==================== TAB 1: CHỌN GHẾ & ĐẶT VÉ ==================== -->
    <template v-if="activeTab === 'booking'">
      <!-- Thanh chọn sự kiện -->
      <div
        class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-slate-200 bg-white p-4"
      >
        <div class="flex flex-1 flex-wrap items-center gap-3">
          <span class="text-sm font-semibold text-slate-700">Sự kiện đang mở bán:</span>
          <Select
            v-model="selectedSlug"
            :options="events"
            option-label="title"
            option-value="slug"
            placeholder="Chọn sự kiện"
            class="w-full sm:w-80"
            :loading="loadingEvents"
            :disabled="Boolean(activeHold)"
          />
        </div>

        <Button
          v-if="currentEventTickets.length > 0"
          :label="`Bạn đã có ${currentEventTickets.length} vé sự kiện này`"
          icon="pi pi-ticket"
          severity="success"
          outlined
          size="small"
          @click="switchTab('tickets', true)"
        />
      </div>

      <div class="grid grid-cols-1 gap-5 lg:grid-cols-12">
        <!-- Sơ đồ ghế -->
        <div class="lg:col-span-8">
          <SeatMapCanvas
            mode="booking"
            :seats="seats"
            :ticket-tiers="ticketTiers"
            :selected-seat-ids="selectedSeatIds"
            :held-seat-ids="Array.from(activeHoldSeatIds)"
            :loading="loadingSeats"
            @seat-click="toggleSeat"
          />
        </div>

        <!-- Cột phải: Tóm tắt giữ chỗ + Khối theo dõi vé đã mua -->
        <div class="space-y-4 lg:col-span-4">
          <div class="sticky top-20 space-y-4">
            <div class="rounded-xl border border-slate-200 bg-white p-5">
              <!-- Trạng thái 1: Đang có phiên giữ chỗ ACTIVE -->
              <template v-if="activeHold">
                <div class="mb-4 flex items-center justify-between">
                  <h2 class="text-base font-bold text-slate-900">Đang giữ chỗ</h2>
                  <Tag
                    :value="countdown.formatted.value"
                    :severity="countdown.remainingSeconds.value <= 60 ? 'danger' : 'warn'"
                    icon="pi pi-clock"
                  />
                </div>

                <div class="space-y-2">
                  <div
                    v-for="seat in activeHold.seats"
                    :key="seat.id"
                    class="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-2 text-sm"
                  >
                    <div>
                      <span class="font-semibold text-slate-800">{{ seat.seat_code }}</span>
                      <span class="ml-1.5 text-xs text-slate-500">{{ seat.tier_name }}</span>
                    </div>
                    <span class="font-medium text-slate-700">{{ formatMoney(seat.price) }}</span>
                  </div>
                </div>

                <Divider />

                <div class="mb-4 flex items-center justify-between text-base font-bold">
                  <span>Tổng cộng</span>
                  <span class="text-blue-600">{{ formatMoney(activeHold.total_amount) }}</span>
                </div>

                <div class="space-y-2">
                  <Button
                    label="Tiến hành thanh toán"
                    icon="pi pi-credit-card"
                    class="w-full"
                    :loading="checkingOut"
                    :disabled="submitting || countdown.remainingSeconds.value <= 0"
                    @click="handleCheckout"
                  />
                  <Button
                    label="Hủy giữ chỗ"
                    icon="pi pi-times"
                    severity="secondary"
                    outlined
                    class="w-full"
                    :loading="submitting"
                    :disabled="checkingOut"
                    @click="releaseCurrentHold"
                  />
                </div>
              </template>

              <!-- Trạng thái 2: Đang chọn ghế trước khi bấm Giữ chỗ -->
              <template v-else>
                <div class="mb-3 flex items-center justify-between">
                  <h2 class="text-base font-bold text-slate-900">Ghế đã chọn</h2>
                  <span class="text-xs text-slate-500">
                    Tối đa {{ eventMeta?.max_seats_per_hold ?? 4 }} ghế
                  </span>
                </div>

                <div
                  v-if="selectedSeats.length === 0"
                  class="rounded-lg bg-slate-50 py-8 text-center text-sm text-slate-500"
                >
                  Nhấp vào các ghế trống trên sơ đồ để chọn vé.
                </div>

                <div v-else class="space-y-2">
                  <div
                    v-for="seat in selectedSeats"
                    :key="seat.id"
                    class="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-2 text-sm"
                  >
                    <div>
                      <span class="font-semibold text-slate-800">{{ seat.seat_code }}</span>
                      <span class="ml-1.5 text-xs text-slate-500">
                        {{ tierMap.get(seat.ticket_tier_id)?.name }}
                      </span>
                    </div>
                    <span class="font-medium text-slate-700">
                      {{ formatMoney(tierMap.get(seat.ticket_tier_id)?.price ?? 0) }}
                    </span>
                  </div>
                </div>

                <Divider />

                <div class="mb-4 flex items-center justify-between text-base font-bold">
                  <span>Tạm tính</span>
                  <span class="text-blue-600">{{ formatMoney(selectedTotalAmount) }}</span>
                </div>

                <Button
                  label="Giữ chỗ ngay (5 phút)"
                  icon="pi pi-lock"
                  class="w-full"
                  :disabled="selectedSeats.length === 0"
                  :loading="submitting"
                  @click="holdSelectedSeats"
                />
              </template>
            </div>

            <!-- Khối theo dõi nhanh vé đã mua của sự kiện hiện tại -->
            <div
              v-if="currentEventTickets.length > 0"
              class="rounded-xl border border-emerald-200 bg-emerald-50/40 p-4"
            >
              <div class="mb-2.5 flex items-center justify-between">
                <span class="text-sm font-bold text-emerald-900">
                  Vé đã mua của bạn ({{ currentEventTickets.length }})
                </span>
                <Button label="Xem tất cả" text size="small" @click="switchTab('tickets', true)" />
              </div>

              <div class="space-y-2">
                <div
                  v-for="ticket in currentEventTickets.slice(0, 4)"
                  :key="ticket.id"
                  class="flex items-center justify-between rounded-lg border border-emerald-100 bg-white px-3 py-2 text-xs"
                >
                  <div>
                    <div class="font-bold text-slate-800">{{ ticket.seat?.seat_code }}</div>
                    <div class="font-mono text-[11px] text-slate-500">{{ ticket.ticket_code }}</div>
                  </div>
                  <Button
                    label="QR"
                    icon="pi pi-qrcode"
                    size="small"
                    severity="secondary"
                    outlined
                    @click="openQrPreview(ticket)"
                  />
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </template>

    <!-- ==================== TAB 2: DANH SÁCH VÉ ĐÃ MUA ==================== -->
    <template v-else>
      <div class="space-y-4">
        <div
          class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-4"
        >
          <div class="flex flex-wrap items-center gap-2">
            <Button
              :label="`Tất cả sự kiện (${myTickets.length})`"
              size="small"
              :severity="!onlyCurrentEvent ? 'primary' : 'secondary'"
              :outlined="onlyCurrentEvent"
              @click="onlyCurrentEvent = false"
            />
            <Button
              v-if="eventMeta"
              :label="`Chỉ ${eventMeta.title} (${currentEventTickets.length})`"
              size="small"
              :severity="onlyCurrentEvent ? 'primary' : 'secondary'"
              :outlined="!onlyCurrentEvent"
              @click="onlyCurrentEvent = true"
            />
          </div>

          <Button
            label="Làm mới"
            icon="pi pi-refresh"
            severity="secondary"
            outlined
            size="small"
            :loading="loadingTickets"
            @click="loadMyTickets"
          />
        </div>

        <div v-if="loadingTickets" class="flex justify-center py-14">
          <ProgressSpinner style="width: 40px; height: 40px" />
        </div>

        <div
          v-else-if="displayedTickets.length === 0"
          class="rounded-xl border border-slate-200 bg-white py-14 text-center"
        >
          <i class="pi pi-ticket text-4xl text-slate-300" />
          <p class="mt-3 text-sm text-slate-500">
            {{
              onlyCurrentEvent
                ? 'Bạn chưa mua vé nào cho sự kiện này.'
                : 'Bạn chưa có vé nào được phát hành.'
            }}
          </p>
          <Button
            label="Quay lại chọn ghế"
            icon="pi pi-arrow-left"
            class="mt-4"
            size="small"
            @click="switchTab('booking')"
          />
        </div>

        <div v-else class="grid grid-cols-1 gap-4 md:grid-cols-2">
          <div
            v-for="ticket in displayedTickets"
            :key="ticket.id"
            class="flex items-center justify-between gap-4 rounded-xl border border-slate-200 bg-white p-5 shadow-sm"
          >
            <div class="min-w-0 flex-1 space-y-1.5">
              <div class="flex flex-wrap items-center gap-2">
                <Tag :value="ticket.seat?.tier_name || 'Standard'" severity="info" />
                <Tag
                  :value="ticket.status === 'USED' ? 'Đã check-in' : ticket.status"
                  :severity="ticket.status === 'USED' ? 'secondary' : 'success'"
                />
              </div>

              <h3 class="truncate text-base font-bold text-slate-900">
                {{ ticket.event?.title }}
              </h3>

              <div class="text-xs text-slate-500">
                {{ ticket.event?.venue || 'Chưa cập nhật địa điểm' }} ·
                {{ formatDateTime(ticket.event?.starts_at) }}
              </div>

              <div class="pt-1 text-sm">
                Ghế:
                <strong class="text-blue-700">{{ ticket.seat?.seat_code }}</strong>
                <span class="mx-2 text-slate-300">|</span>
                Giá: <strong>{{ formatMoney(ticket.price) }}</strong>
              </div>

              <div class="font-mono text-xs text-slate-500">
                Mã vé: {{ ticket.ticket_code }}
                <span v-if="ticket.order_code" class="ml-2 text-slate-400">
                  ({{ ticket.order_code }})
                </span>
              </div>
            </div>

            <button
              v-if="ticket.qrDataUrl"
              type="button"
              title="Nhấp để phóng to mã QR"
              class="shrink-0 cursor-pointer rounded-lg border border-slate-200 bg-white p-1.5 transition hover:border-blue-400"
              @click="openQrPreview(ticket)"
            >
              <img :src="ticket.qrDataUrl" :alt="ticket.ticket_code" class="h-28 w-28" />
            </button>
          </div>
        </div>
      </div>
    </template>

    <!-- Dialog phóng to QR khi check-in -->
    <Dialog
      v-model:visible="qrDialogVisible"
      :header="previewTicket ? `Vé ${previewTicket.seat?.seat_code}` : 'Mã QR Check-in'"
      modal
      class="w-full max-w-sm"
    >
      <div v-if="previewTicket" class="flex flex-col items-center space-y-3 text-center">
        <div class="text-sm font-semibold text-slate-800">{{ previewTicket.event?.title }}</div>
        <img
          v-if="previewTicket.qrDataUrl"
          :src="previewTicket.qrDataUrl"
          :alt="previewTicket.ticket_code"
          class="h-56 w-56 rounded-lg border border-slate-200 p-2"
        />
        <div class="font-mono text-sm font-bold text-blue-700">{{ previewTicket.ticket_code }}</div>
        <div class="text-xs text-slate-500">
          Ghế {{ previewTicket.seat?.seat_code }} · {{ previewTicket.seat?.tier_name }} ·
          {{ formatMoney(previewTicket.price) }}
        </div>
      </div>
    </Dialog>
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import QRCode from 'qrcode';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import Divider from 'primevue/divider';
import ProgressSpinner from 'primevue/progressspinner';
import Select from 'primevue/select';
import Tag from 'primevue/tag';
import { useToast } from 'primevue/usetoast';
import { http } from '@/services/http';
import { useSeatMap } from '@/composables/useSeatMap';
import SeatMapCanvas from '@/components/SeatMapCanvas.vue';
import { formatDateTime } from '@/utils/formatters';

const route = useRoute();
const router = useRouter();
const toast = useToast();

const activeTab = ref(route.query.tab === 'tickets' ? 'tickets' : 'booking');
const events = ref([]);
const selectedSlug = ref(null);
const loadingEvents = ref(false);
const checkingOut = ref(false);

// State danh sách vé đã mua
const myTickets = ref([]);
const loadingTickets = ref(false);
const onlyCurrentEvent = ref(false);
const qrDialogVisible = ref(false);
const previewTicket = ref(null);

const {
  eventMeta,
  ticketTiers,
  tierMap,
  seats,
  selectedSeatIds,
  selectedSeats,
  selectedTotalAmount,
  activeHold,
  activeHoldSeatIds,
  countdown,
  loading: loadingSeats,
  submitting,
  loadSeatsBySlug,
  toggleSeat,
  holdSelectedSeats,
  releaseCurrentHold,
} = useSeatMap((severity, detail) => {
  toast.add({ severity, summary: 'Thông báo', detail, life: 3500 });
});

const currentEventTickets = computed(() => {
  if (!eventMeta.value) return [];
  return myTickets.value.filter(
    (t) =>
      (t.event?.slug && t.event.slug === eventMeta.value.slug) ||
      (t.event?.title && t.event.title === eventMeta.value.title)
  );
});

const displayedTickets = computed(() =>
  onlyCurrentEvent.value ? currentEventTickets.value : myTickets.value
);

function formatMoney(amount) {
  return new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND' }).format(
    Number(amount || 0)
  );
}

function switchTab(tab, filterCurrent = false) {
  activeTab.value = tab;
  if (tab === 'tickets') {
    onlyCurrentEvent.value = filterCurrent;
    loadMyTickets();
  }
  router.replace({
    name: 'booking',
    query: tab === 'tickets' ? { tab: 'tickets' } : {},
  });
}

function openQrPreview(ticket) {
  previewTicket.value = ticket;
  qrDialogVisible.value = true;
}

async function loadMyTickets() {
  loadingTickets.value = true;
  try {
    const res = await http.get('/tickets/me');
    const rows = res.data.data ?? [];

    myTickets.value = await Promise.all(
      rows.map(async (t) => ({
        ...t,
        qrDataUrl: await QRCode.toDataURL(t.ticket_code, { width: 220, margin: 1 }),
      }))
    );
  } catch (err) {
    toast.add({
      severity: 'error',
      summary: 'Không tải được vé',
      detail: err?.message || 'Vui lòng thử lại.',
      life: 3500,
    });
  } finally {
    loadingTickets.value = false;
  }
}

async function handleCheckout() {
  if (!activeHold.value || checkingOut.value) return;

  checkingOut.value = true;
  try {
    const res = await http.post('/orders', {
      hold_token: activeHold.value.hold_token,
    });

    const orderCode = res.data.data?.order_code;
    if (!orderCode) {
      throw new Error('Không nhận được mã đơn hàng từ máy chủ.');
    }

    await router.push({
      name: 'payment',
      params: { orderCode },
    });
  } catch (err) {
    toast.add({
      severity: 'error',
      summary: 'Không thể tạo đơn hàng',
      detail: err?.message || 'Phiên giữ chỗ có thể đã hết hạn, vui lòng chọn lại ghế.',
      life: 4000,
    });
  } finally {
    checkingOut.value = false;
  }
}

async function loadPublicEvents() {
  loadingEvents.value = true;
  try {
    const res = await http.get('/events');
    events.value = res.data.data ?? [];
    if (events.value.length > 0) {
      selectedSlug.value = events.value[0].slug;
    }
  } finally {
    loadingEvents.value = false;
  }
}

watch(
  () => route.query.tab,
  (tab) => {
    activeTab.value = tab === 'tickets' ? 'tickets' : 'booking';
    if (activeTab.value === 'tickets') {
      loadMyTickets();
    }
  }
);

watch(selectedSlug, (slug) => {
  if (slug) loadSeatsBySlug(slug);
});

onMounted(() => {
  loadPublicEvents();
  loadMyTickets();
});
</script>
