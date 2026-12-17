<template>
  <div class="space-y-6">
    <!-- Header & chọn sự kiện cổng soát -->
    <div class="flex flex-wrap items-center justify-between gap-4">
      <div>
        <h1 class="text-2xl font-bold text-slate-900">Soát vé Check-in QR</h1>
        <p class="text-sm text-slate-500">
          Quét mã QR bằng camera, tải ảnh QR hoặc nhập mã vé (hỗ trợ máy quét barcode USB)
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <Select
          v-model="selectedEventId"
          :options="events"
          option-label="title"
          option-value="id"
          placeholder="Chọn sự kiện tại cổng"
          class="w-full sm:w-80"
          :loading="loadingEvents"
        />
        <Button
          icon="pi pi-refresh"
          severity="secondary"
          outlined
          title="Làm mới thống kê"
          :loading="loadingSummary"
          @click="loadSummary"
        />
      </div>
    </div>

    <!-- Thanh KPI tiến độ Check-in -->
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
      <div class="rounded-xl border border-slate-200 bg-white p-4">
        <div class="text-xs font-medium text-slate-500">Tổng vé hợp lệ đã phát hành</div>
        <div class="mt-1.5 text-2xl font-bold text-slate-900">{{ stats.total_tickets }}</div>
      </div>

      <div class="rounded-xl border border-emerald-200 bg-emerald-50/40 p-4">
        <div class="flex items-center justify-between">
          <span class="text-xs font-medium text-emerald-700">Đã check-in</span>
          <Tag :value="`${stats.rate_percent}%`" severity="success" />
        </div>
        <div class="mt-1.5 text-2xl font-bold text-emerald-700">{{ stats.checked_in }}</div>
      </div>

      <div class="rounded-xl border border-slate-200 bg-white p-4">
        <div class="text-xs font-medium text-slate-500">Chưa vào cổng</div>
        <div class="mt-1.5 text-2xl font-bold text-amber-600">{{ stats.remaining }}</div>
      </div>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
      <!-- Cột trái: Bộ quét QR & Nhập mã -->
      <div class="space-y-4 lg:col-span-5">
        <div class="rounded-xl border border-slate-200 bg-white p-5 space-y-4">
          <h2 class="text-base font-semibold text-slate-900">1. Nhập hoặc bắn mã vé</h2>

          <form class="flex gap-2" @submit.prevent="submitManualCode">
            <InputText
              ref="manualInputRef"
              v-model="manualCode"
              placeholder="VD: TKT-1-AB12CD34"
              class="flex-1 font-mono uppercase"
              autocomplete="off"
            />
            <Button
              type="submit"
              label="Soát vé"
              icon="pi pi-check"
              :loading="scanning"
              :disabled="!manualCode.trim()"
            />
          </form>

          <Divider />

          <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-base font-semibold text-slate-900">2. Quét mã QR</h2>
            <div class="flex items-center gap-2">
              <Button
                v-if="!cameraRunning"
                label="Mở Camera"
                icon="pi pi-camera"
                size="small"
                @click="startCamera"
              />
              <Button
                v-else
                label="Tắt Camera"
                icon="pi pi-stop-circle"
                size="small"
                severity="danger"
                outlined
                @click="stopCamera"
              />
              <Button
                label="Tải ảnh QR"
                icon="pi pi-image"
                size="small"
                severity="secondary"
                outlined
                @click="triggerImageUpload"
              />
              <input
                ref="fileInputRef"
                type="file"
                accept="image/*"
                class="hidden"
                @change="handleQrImageFile"
              />
            </div>
          </div>

          <div
            id="qr-reader-region"
            class="overflow-hidden rounded-lg border border-dashed border-slate-300 bg-slate-50"
            :class="cameraRunning ? 'min-h-[260px]' : 'py-10 text-center text-xs text-slate-400'"
          >
            <span v-if="!cameraRunning">
              Bấm "Mở Camera" để quét trực tiếp hoặc "Tải ảnh QR" để kiểm thử bằng ảnh chụp màn hình.
            </span>
          </div>

          <!-- Container ẩn phục vụ giải mã file ảnh QR -->
          <div id="qr-file-decoder" class="hidden" />
        </div>

        <!-- Khung kết quả soát vé gần nhất -->
        <div
          v-if="lastScanResult"
          :class="[
            'rounded-xl border-2 p-5 transition',
            lastScanResult.ok
              ? 'border-emerald-500 bg-emerald-50'
              : 'border-red-500 bg-red-50',
          ]"
        >
          <div class="flex items-start gap-3">
            <i
              :class="[
                'text-3xl',
                lastScanResult.ok
                  ? 'pi pi-check-circle text-emerald-600'
                  : 'pi pi-times-circle text-red-600',
              ]"
            />
            <div class="min-w-0 flex-1 space-y-1">
              <div
                :class="[
                  'text-base font-bold',
                  lastScanResult.ok ? 'text-emerald-900' : 'text-red-900',
                ]"
              >
                {{ lastScanResult.ok ? 'VÉ HỢP LỆ — CHO PHÉP VÀO CỔNG' : 'TỪ CHỐI CHECK-IN' }}
              </div>
              <p class="text-sm text-slate-700">{{ lastScanResult.message }}</p>

              <div
                v-if="lastScanResult.ticket"
                class="mt-3 grid grid-cols-2 gap-2 rounded-lg bg-white/80 p-3 text-xs"
              >
                <div>
                  <span class="text-slate-500">Mã vé:</span>
                  <div class="font-mono font-bold text-slate-900">
                    {{ lastScanResult.ticket.ticket_code }}
                  </div>
                </div>
                <div>
                  <span class="text-slate-500">Ghế / Hạng:</span>
                  <div class="font-bold text-blue-700">
                    {{ lastScanResult.ticket.seat_code }} ({{ lastScanResult.ticket.tier_name }})
                  </div>
                </div>
                <div class="col-span-2">
                  <span class="text-slate-500">Khách hàng:</span>
                  <span class="ml-1 font-medium text-slate-800">
                    {{ lastScanResult.ticket.customer_name }} ({{ lastScanResult.ticket.customer_email }})
                  </span>
                </div>
                <div v-if="lastScanResult.ticket.checked_in_at" class="col-span-2 text-slate-500">
                  Giờ soát: <strong>{{ formatDateTime(lastScanResult.ticket.checked_in_at) }}</strong>
                  · Nhân viên: <strong>{{ lastScanResult.ticket.checked_in_by || '—' }}</strong>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Cột phải: Lịch sử vừa Check-in -->
      <div class="lg:col-span-7">
        <div class="rounded-xl border border-slate-200 bg-white p-5">
          <div class="mb-3 flex items-center justify-between">
            <h2 class="text-base font-semibold text-slate-900">Lịch sử check-in gần nhất</h2>
            <Tag :value="`${recentLogs.length} lượt`" severity="info" />
          </div>

          <DataTable :value="recentLogs" :loading="loadingSummary" striped-rows size="small">
            <Column header="Mã vé / Ghế">
              <template #body="{ data }">
                <div class="font-mono text-xs font-bold text-slate-800">{{ data.ticket_code }}</div>
                <div class="text-xs text-blue-700">
                  Ghế {{ data.seat_code }} · {{ data.tier_name }}
                </div>
              </template>
            </Column>

            <Column header="Khách hàng">
              <template #body="{ data }">
                <div class="text-xs font-medium text-slate-800">{{ data.customer_name }}</div>
                <div class="text-[11px] text-slate-400">{{ data.customer_email }}</div>
              </template>
            </Column>

            <Column header="Thời gian soát">
              <template #body="{ data }">
                <div class="text-xs text-slate-700">{{ formatDateTime(data.checked_in_at) }}</div>
                <div class="text-[11px] text-slate-400">bởi {{ data.checked_in_by || '—' }}</div>
              </template>
            </Column>

            <template #empty>
              <div class="py-8 text-center text-sm text-slate-500">
                Chưa có vé nào được check-in cho sự kiện này.
              </div>
            </template>
          </DataTable>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { Html5Qrcode } from 'html5-qrcode';
import Button from 'primevue/button';
import Column from 'primevue/column';
import DataTable from 'primevue/datatable';
import Divider from 'primevue/divider';
import InputText from 'primevue/inputtext';
import Select from 'primevue/select';
import Tag from 'primevue/tag';
import { useToast } from 'primevue/usetoast';
import { http } from '@/services/http';
import { formatDateTime } from '@/utils/formatters';

const toast = useToast();

const events = ref([]);
const selectedEventId = ref(null);
const loadingEvents = ref(false);
const loadingSummary = ref(false);

const stats = ref({
  total_tickets: 0,
  checked_in: 0,
  remaining: 0,
  rate_percent: 0,
});
const recentLogs = ref([]);

const manualCode = ref('');
const manualInputRef = ref(null);
const fileInputRef = ref(null);
const scanning = ref(false);
const lastScanResult = ref(null);

// Camera scanner state
const cameraRunning = ref(false);
let html5Qr = null;
let lastScannedCode = '';
let lastScannedAt = 0;

async function loadEvents() {
  loadingEvents.value = true;
  try {
    const res = await http.get('/admin/events', { params: { per_page: 50 } });
    events.value = res.data.data ?? [];
    if (events.value.length > 0 && !selectedEventId.value) {
      const onSale = events.value.find((e) => e.status === 'ON_SALE');
      selectedEventId.value = onSale ? onSale.id : events.value[0].id;
    }
  } finally {
    loadingEvents.value = false;
  }
}

async function loadSummary() {
  if (!selectedEventId.value) return;
  loadingSummary.value = true;
  try {
    const res = await http.get(`/admin/events/${selectedEventId.value}/check-in/summary`);
    const data = res.data.data ?? {};
    if (data.stats) stats.value = data.stats;
    recentLogs.value = data.recent_logs ?? [];
  } catch (err) {
    toast.add({
      severity: 'error',
      summary: 'Lỗi',
      detail: err?.message || 'Không tải được dữ liệu check-in.',
      life: 3500,
    });
  } finally {
    loadingSummary.value = false;
  }
}

async function processCheckIn(rawCode) {
  const code = String(rawCode || '').trim().toUpperCase();
  if (!code || scanning.value) return;

  scanning.value = true;
  try {
    const payload = { ticket_code: code };
    if (selectedEventId.value) payload.event_id = selectedEventId.value;

    const res = await http.post('/admin/check-in', payload);
    lastScanResult.value = {
      ok: true,
      message: res.data.message || 'Check-in thành công.',
      ticket: res.data.data,
    };

    toast.add({
      severity: 'success',
      summary: 'Check-in thành công',
      detail: `${res.data.data?.seat_code} · ${res.data.data?.customer_name}`,
      life: 3000,
    });

    await loadSummary();
  } catch (err) {
    lastScanResult.value = {
      ok: false,
      message: err?.message || 'Vé không hợp lệ.',
      ticket: err?.errors?.ticket ?? null,
    };

    toast.add({
      severity: 'error',
      summary: 'Từ chối check-in',
      detail: err?.message || 'Mã vé không hợp lệ hoặc đã sử dụng.',
      life: 4000,
    });
  } finally {
    scanning.value = false;
  }
}

async function submitManualCode() {
  const code = manualCode.value.trim();
  if (!code) return;
  await processCheckIn(code);
  manualCode.value = '';
  await nextTick();
  manualInputRef.value?.$el?.focus();
}

async function startCamera() {
  if (cameraRunning.value) return;
  try {
    html5Qr = new Html5Qrcode('qr-reader-region');
    cameraRunning.value = true;

    await html5Qr.start(
      { facingMode: 'environment' },
      { fps: 10, qrbox: { width: 220, height: 220 } },
      async (decodedText) => {
        const now = Date.now();
        // Chống bắn lặp cùng 1 mã liên tục trong 3 giây khi khách vẫn giữ máy trước camera
        if (decodedText === lastScannedCode && now - lastScannedAt < 3000) {
          return;
        }
        lastScannedCode = decodedText;
        lastScannedAt = now;
        await processCheckIn(decodedText);
      }
    );
  } catch (err) {
    cameraRunning.value = false;
    html5Qr = null;
    toast.add({
      severity: 'warn',
      summary: 'Không mở được Camera',
      detail:
        'Trình duyệt cần HTTPS và quyền camera. Bạn vẫn có thể dùng "Tải ảnh QR" hoặc nhập mã vé.',
      life: 5000,
    });
  }
}

async function stopCamera() {
  if (!html5Qr) return;
  try {
    await html5Qr.stop();
    await html5Qr.clear();
  } catch {
    // Bỏ qua nếu camera đã dừng
  } finally {
    html5Qr = null;
    cameraRunning.value = false;
  }
}

function triggerImageUpload() {
  fileInputRef.value?.click();
}

async function handleQrImageFile(event) {
  const file = event.target.files?.[0];
  if (!file) return;

  try {
    const fileScanner = new Html5Qrcode('qr-file-decoder');
    const decodedText = await fileScanner.scanFile(file, false);
    fileScanner.clear();
    await processCheckIn(decodedText);
  } catch {
    toast.add({
      severity: 'error',
      summary: 'Không đọc được mã QR',
      detail: 'Ảnh không chứa mã QR rõ nét, vui lòng thử ảnh khác.',
      life: 3500,
    });
  } finally {
    event.target.value = '';
  }
}

watch(selectedEventId, () => {
  lastScanResult.value = null;
  loadSummary();
});

onMounted(loadEvents);
onUnmounted(stopCamera);
</script>
