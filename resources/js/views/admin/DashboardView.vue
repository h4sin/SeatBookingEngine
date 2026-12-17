<template>
  <div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h1 class="text-2xl font-bold text-slate-900">Dashboard Giám sát</h1>
        <p class="text-sm text-slate-500">
          Theo dõi sức chứa sự kiện, doanh thu VNPAY, đơn xung đột cần hoàn tiền và nhật ký Webhook
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <Tag
          v-if="waitingRoom.enabled"
          :value="`Phòng chờ: ${waitingRoom.active_count}/${waitingRoom.max_active} hoạt động · ${waitingRoom.waiting_count} đang đợi`"
          :severity="waitingRoom.waiting_count > 0 ? 'warn' : 'info'"
          icon="pi pi-users"
        />
        <Button
          label="Làm mới"
          icon="pi pi-refresh"
          severity="secondary"
          outlined
          size="small"
          :loading="loading"
          @click="loadDashboard"
        />
      </div>
    </div>

    <!-- 4 KPI Cards (100% API thật) -->
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
      <div class="rounded-xl border border-slate-200 bg-white p-4">
        <div class="text-xs font-medium text-slate-500">Tổng ghế / Tỷ lệ lấp đầy</div>
        <div class="mt-2 flex items-baseline justify-between">
          <span class="text-2xl font-bold text-slate-900">{{ totals.total }}</span>
          <Tag :value="occupancyRate" severity="info" />
        </div>
        <div class="mt-1 text-xs text-slate-500">
          Còn trống: {{ totals.available }} · Khóa: {{ totals.blocked }}
        </div>
      </div>

      <div class="rounded-xl border border-slate-200 bg-white p-4">
        <div class="text-xs font-medium text-slate-500">Đang giữ chỗ / Đã bán</div>
        <div class="mt-2 flex items-baseline gap-3">
          <span class="text-2xl font-bold text-amber-600">{{ totals.held }}</span>
          <span class="text-slate-300">/</span>
          <span class="text-2xl font-bold text-emerald-600">{{ totals.sold }}</span>
        </div>
        <div class="mt-1 text-xs text-slate-500">HELD đang đếm ngược / SOLD đã chốt</div>
      </div>

      <div class="rounded-xl border border-slate-200 bg-white p-4">
        <div class="flex items-center justify-between">
          <span class="text-xs font-medium text-slate-500">Doanh thu ghi nhận (PAID)</span>
          <Tag :value="`${kpi.paid_orders_count} đơn`" severity="success" />
        </div>
        <div class="mt-2 text-2xl font-bold text-blue-700">
          {{ formatCurrency(kpi.total_revenue) }}
        </div>
        <div class="mt-1 text-xs text-slate-500">
          Đã phát hành {{ kpi.issued_tickets_count }} vé điện tử
        </div>
      </div>

      <div
        :class="[
          'rounded-xl border p-4',
          kpi.pending_refund_count > 0
            ? 'border-red-200 bg-red-50/50'
            : 'border-slate-200 bg-white',
        ]"
      >
        <div class="flex items-center justify-between">
          <span
            :class="[
              'text-xs font-medium',
              kpi.pending_refund_count > 0 ? 'text-red-700' : 'text-slate-500',
            ]"
          >
            Đơn thanh toán trễ cần hoàn tiền
          </span>
          <Tag
            :value="kpi.pending_refund_count > 0 ? 'Cần xử lý' : 'An toàn'"
            :severity="kpi.pending_refund_count > 0 ? 'danger' : 'success'"
          />
        </div>
        <div
          :class="[
            'mt-2 text-2xl font-bold',
            kpi.pending_refund_count > 0 ? 'text-red-600' : 'text-slate-900',
          ]"
        >
          {{ kpi.pending_refund_count }}
        </div>
        <div class="mt-1 text-xs text-slate-500">
          Tổng cần hoàn:
          <strong class="text-red-600">{{ formatCurrency(kpi.pending_refund_amount) }}</strong>
        </div>
      </div>
    </div>

    <!-- Bảng Sự kiện -->
    <div class="rounded-xl border border-slate-200 bg-white p-5">
      <div class="mb-3 flex items-center justify-between">
        <h2 class="text-base font-semibold text-slate-900">Tình trạng mở bán theo sự kiện</h2>
        <Button
          label="Quản lý sự kiện"
          icon="pi pi-arrow-right"
          icon-pos="right"
          severity="secondary"
          text
          size="small"
          @click="router.push({ name: 'admin.events' })"
        />
      </div>

      <DataTable :value="events" :loading="loading" striped-rows size="small">
        <Column field="title" header="Sự kiện">
          <template #body="{ data }">
            <div class="font-semibold text-slate-800">{{ data.title }}</div>
            <div class="text-xs text-slate-500">{{ data.venue || '—' }}</div>
          </template>
        </Column>

        <Column header="Trạng thái">
          <template #body="{ data }">
            <Tag :value="data.status" :severity="eventStatusSeverity(data.status)" />
          </template>
        </Column>

        <Column header="Trống">
          <template #body="{ data }">{{ data.seat_summary?.available ?? 0 }}</template>
        </Column>

        <Column header="Đang giữ">
          <template #body="{ data }">
            <span class="font-medium text-amber-600">{{ data.seat_summary?.held ?? 0 }}</span>
          </template>
        </Column>

        <Column header="Đã bán">
          <template #body="{ data }">
            <span class="font-medium text-emerald-600">{{ data.seat_summary?.sold ?? 0 }}</span>
          </template>
        </Column>

        <Column header="Doanh thu">
          <template #body="{ data }">
            <span class="font-semibold text-slate-800">{{ formatCurrency(data.revenue) }}</span>
          </template>
        </Column>

        <Column header="Sơ đồ">
          <template #body="{ data }">
            <Button
              icon="pi pi-th-large"
              size="small"
              severity="info"
              text
              title="Xem sơ đồ ghế"
              @click="router.push({ name: 'admin.event-seats', params: { id: data.id } })"
            />
          </template>
        </Column>

        <template #empty>
          <div class="py-6 text-center text-sm text-slate-500">
            Chưa có sự kiện nào trong hệ thống.
          </div>
        </template>
      </DataTable>
    </div>

    <!-- Cảnh báo Late Payment & Webhook Audit Log -->
    <div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
      <!-- Bảng PAID_LATE_CONFLICT -->
      <div class="rounded-xl border border-slate-200 bg-white p-5">
        <div class="mb-3 flex items-center justify-between">
          <h2 class="text-base font-semibold text-slate-900">
            Cảnh báo Thanh toán trễ (PAID_LATE_CONFLICT)
          </h2>
          <Tag
            :value="`${kpi.pending_refund_count} chờ hoàn`"
            :severity="kpi.pending_refund_count > 0 ? 'danger' : 'secondary'"
          />
        </div>

        <DataTable :value="lateConflicts" :loading="loading" size="small" striped-rows>
          <Column header="Đơn hàng / Khách">
            <template #body="{ data }">
              <div class="font-mono text-xs font-semibold text-slate-800">
                {{ data.order_code }}
              </div>
              <div class="text-xs text-slate-500">{{ data.customer_email || '—' }}</div>
              <div class="text-[11px] text-slate-400">Ghế: {{ data.seat_codes }}</div>
            </template>
          </Column>

          <Column header="Số tiền">
            <template #body="{ data }">
              <div class="font-semibold text-slate-800">{{ formatCurrency(data.amount) }}</div>
              <div class="text-[11px] text-slate-400">{{ formatDateTime(data.paid_at) }}</div>
            </template>
          </Column>

          <Column header="Xử lý hoàn tiền">
            <template #body="{ data }">
              <Button
                v-if="data.refund_required"
                label="Đã hoàn tiền"
                icon="pi pi-check"
                size="small"
                severity="danger"
                outlined
                :loading="resolvingOrderId === data.id"
                @click="resolveRefund(data)"
              />
              <Tag v-else value="Đã hoàn tiền" severity="success" icon="pi pi-check-circle" />
            </template>
          </Column>

          <template #empty>
            <div class="py-6 text-center text-sm text-slate-500">
              Không có đơn hàng thanh toán trễ nào.
            </div>
          </template>
        </DataTable>
      </div>

      <!-- Bảng Webhook Audit Log -->
      <div class="rounded-xl border border-slate-200 bg-white p-5">
        <div class="mb-3 flex items-center justify-between">
          <h2 class="text-base font-semibold text-slate-900">Webhook / IPN Audit Log</h2>
          <Tag :value="`${webhookLogs.length} bản ghi mới nhất`" severity="secondary" />
        </div>

        <DataTable :value="webhookLogs" :loading="loading" size="small" striped-rows>
          <Column header="Đơn / Nguồn">
            <template #body="{ data }">
              <div class="flex items-center gap-1.5">
                <span class="font-mono text-xs font-semibold text-slate-800">
                  {{ data.order_code }}
                </span>
                <Tag :value="data.provider" severity="info" />
              </div>
              <div
                class="max-w-[210px] truncate font-mono text-[11px] text-slate-400"
                :title="data.idempotency_key"
              >
                {{ data.idempotency_key }}
              </div>
            </template>
          </Column>

          <Column header="Loại / Thời gian">
            <template #body="{ data }">
              <div class="text-xs font-medium text-slate-700">{{ data.event_type }}</div>
              <div class="text-[11px] text-slate-400">{{ formatDateTime(data.processed_at) }}</div>
            </template>
          </Column>

          <Column header="Kết quả">
            <template #body="{ data }">
              <div class="flex items-center gap-1.5">
                <Tag :value="data.status" :severity="webhookStatusSeverity(data.status)" />
                <Button
                  icon="pi pi-eye"
                  size="small"
                  severity="secondary"
                  text
                  title="Xem payload"
                  @click="openLogDetail(data)"
                />
              </div>
            </template>
          </Column>

          <template #empty>
            <div class="py-6 text-center text-sm text-slate-500">
              Chưa ghi nhận giao dịch webhook nào.
            </div>
          </template>
        </DataTable>
      </div>
    </div>

    <!-- Dialog xem chi tiết Payload Webhook -->
    <Dialog
      v-model:visible="logDialogVisible"
      :header="selectedLog ? `Chi tiết Webhook — ${selectedLog.order_code}` : 'Chi tiết Webhook'"
      modal
      class="w-full max-w-xl"
    >
      <div v-if="selectedLog" class="space-y-3 text-sm">
        <div class="grid grid-cols-2 gap-2 rounded-lg bg-slate-50 p-3 text-xs">
          <div>
            <span class="text-slate-500">Provider:</span>
            <strong class="ml-1">{{ selectedLog.provider }}</strong>
          </div>
          <div>
            <span class="text-slate-500">Trạng thái:</span>
            <strong class="ml-1">{{ selectedLog.status }}</strong>
          </div>
          <div class="col-span-2 break-all">
            <span class="text-slate-500">Idempotency Key:</span>
            <code class="ml-1 text-blue-700">{{ selectedLog.idempotency_key }}</code>
          </div>
          <div v-if="selectedLog.error_message" class="col-span-2 text-red-600">
            Lỗi: {{ selectedLog.error_message }}
          </div>
        </div>

        <pre class="max-h-72 overflow-auto rounded-lg bg-slate-900 p-3 text-xs text-emerald-300">{{
          JSON.stringify(selectedLog.payload, null, 2)
        }}</pre>
      </div>
    </Dialog>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import Button from 'primevue/button';
import Column from 'primevue/column';
import DataTable from 'primevue/datatable';
import Dialog from 'primevue/dialog';
import Tag from 'primevue/tag';
import { useToast } from 'primevue/usetoast';
import { http } from '@/services/http';
import { formatCurrency, formatDateTime } from '@/utils/formatters';

const router = useRouter();
const toast = useToast();

const loading = ref(false);
const resolvingOrderId = ref(null);

const events = ref([]);
const lateConflicts = ref([]);
const webhookLogs = ref([]);
const kpi = ref({
  total_revenue: 0,
  paid_orders_count: 0,
  issued_tickets_count: 0,
  pending_refund_count: 0,
  pending_refund_amount: 0,
});
const waitingRoom = ref({
  enabled: false,
  active_count: 0,
  waiting_count: 0,
  max_active: 0,
});

const logDialogVisible = ref(false);
const selectedLog = ref(null);

const totals = computed(() =>
  events.value.reduce(
    (acc, ev) => {
      const s = ev.seat_summary;
      if (!s) return acc;
      acc.total += s.total;
      acc.available += s.available;
      acc.held += s.held;
      acc.sold += s.sold;
      acc.blocked += s.blocked;
      return acc;
    },
    { total: 0, available: 0, held: 0, sold: 0, blocked: 0 }
  )
);

const occupancyRate = computed(() => {
  if (totals.value.total === 0) return '0%';
  return `${Math.round(((totals.value.sold + totals.value.held) / totals.value.total) * 100)}%`;
});

function eventStatusSeverity(status) {
  if (status === 'ON_SALE') return 'success';
  if (status === 'CLOSED') return 'danger';
  return 'secondary';
}

function webhookStatusSeverity(status) {
  if (status === 'PROCESSED') return 'success';
  if (status === 'LATE_CONFLICT' || status === 'FAILED') return 'danger';
  return 'secondary';
}

function openLogDetail(log) {
  selectedLog.value = log;
  logDialogVisible.value = true;
}

async function loadDashboard() {
  loading.value = true;
  try {
    const res = await http.get('/admin/dashboard');
    const data = res.data.data ?? {};
    events.value = data.events ?? [];
    lateConflicts.value = data.late_conflicts ?? [];
    webhookLogs.value = data.webhook_logs ?? [];
    if (data.kpi) kpi.value = data.kpi;
    if (data.waiting_room) waitingRoom.value = data.waiting_room;
  } catch (err) {
    toast.add({
      severity: 'error',
      summary: 'Lỗi tải Dashboard',
      detail: err?.message || 'Không thể lấy dữ liệu giám sát.',
      life: 4000,
    });
  } finally {
    loading.value = false;
  }
}

async function resolveRefund(order) {
  resolvingOrderId.value = order.id;
  try {
    const res = await http.patch(`/admin/orders/${order.id}/resolve-refund`);
    toast.add({
      severity: 'success',
      summary: 'Hoàn tất hoàn tiền',
      detail: res.data.message || `Đã xác nhận hoàn tiền cho ${order.order_code}.`,
      life: 3500,
    });
    await loadDashboard();
  } catch (err) {
    toast.add({
      severity: 'error',
      summary: 'Không thể cập nhật',
      detail: err?.message || 'Vui lòng thử lại.',
      life: 4000,
    });
  } finally {
    resolvingOrderId.value = null;
  }
}

onMounted(loadDashboard);
</script>
