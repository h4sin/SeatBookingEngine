<template>
  <div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h1 class="text-2xl font-bold text-slate-900">Quản lý Sự kiện & Hạng vé</h1>
        <p class="text-sm text-slate-500">
          Tạo sự kiện, cấu hình sơ đồ ghế ma trận và bật/tắt trạng thái mở bán
        </p>
      </div>
      <Button label="Tạo sự kiện mới" icon="pi pi-plus" @click="openCreateDialog" />
    </div>

    <!-- Bộ lọc -->
    <div class="flex flex-wrap items-center gap-3 rounded-xl border border-slate-200 bg-white p-4">
      <InputText
        v-model="filters.keyword"
        placeholder="Tìm theo tên sự kiện hoặc địa điểm..."
        class="w-full sm:w-80"
        @keyup.enter="applyFilters"
      />
      <Select
        v-model="filters.status"
        :options="statusFilterOptions"
        option-label="label"
        option-value="value"
        class="w-full sm:w-56"
        @change="applyFilters"
      />
      <Button label="Lọc" icon="pi pi-search" severity="secondary" outlined @click="applyFilters" />
    </div>

    <!-- Bảng Sự kiện -->
    <div class="rounded-xl border border-slate-200 bg-white p-4">
      <DataTable
        :value="events"
        :loading="loading"
        :lazy="true"
        :paginator="true"
        :rows="perPage"
        :total-records="totalRecords"
        striped-rows
        size="small"
        @page="onPage"
      >
        <Column field="title" header="Sự kiện">
          <template #body="{ data }">
            <div class="font-semibold text-slate-800">{{ data.title }}</div>
            <div class="text-xs text-slate-500">{{ data.venue || 'Chưa cập nhật địa điểm' }}</div>
          </template>
        </Column>

        <Column header="Thời gian diễn ra">
          <template #body="{ data }">{{ formatDateTime(data.starts_at) }}</template>
        </Column>

        <Column header="Trạng thái">
          <template #body="{ data }">
            <Tag
              :value="metadata.getOption('event_status', data.status).label"
              :severity="metadata.getOption('event_status', data.status).severity"
            />
          </template>
        </Column>

        <Column header="Ghế (Trống / Giữ / Bán)">
          <template #body="{ data }">
            <div class="text-xs">
              <span class="font-semibold text-slate-700">{{ data.seat_summary?.total ?? 0 }}</span>
              tổng · <span class="text-emerald-600">{{ data.seat_summary?.available ?? 0 }}</span> /
              <span class="text-amber-600">{{ data.seat_summary?.held ?? 0 }}</span> /
              <span class="text-red-600">{{ data.seat_summary?.sold ?? 0 }}</span>
            </div>
          </template>
        </Column>

        <Column header="Thao tác" style="min-width: 17rem">
          <template #body="{ data }">
            <div class="flex flex-wrap items-center gap-1.5">
              <Button
                label="Sơ đồ ghế"
                icon="pi pi-th-large"
                size="small"
                severity="info"
                outlined
                @click="router.push({ name: 'admin.event-seats', params: { id: data.id } })"
              />
              <Button
                icon="pi pi-pencil"
                size="small"
                severity="secondary"
                outlined
                title="Chỉnh sửa"
                @click="openEditDialog(data)"
              />
              <Button
                v-if="data.status === 'DRAFT'"
                label="Mở bán"
                icon="pi pi-play"
                size="small"
                severity="success"
                @click="changeStatus(data, 'ON_SALE')"
              />
              <Button
                v-else-if="data.status === 'ON_SALE'"
                label="Đóng bán"
                icon="pi pi-stop"
                size="small"
                severity="danger"
                outlined
                @click="changeStatus(data, 'CLOSED')"
              />
              <Button
                v-else
                label="Mở lại"
                icon="pi pi-refresh"
                size="small"
                severity="secondary"
                outlined
                @click="changeStatus(data, 'ON_SALE')"
              />
            </div>
          </template>
        </Column>

        <template #empty>
          <div class="py-8 text-center text-sm text-slate-500">Chưa có sự kiện nào phù hợp.</div>
        </template>
      </DataTable>
    </div>

    <!-- Dialog Tạo / Sửa Sự kiện -->
    <Dialog
      v-model:visible="dialogVisible"
      :header="editingEventId ? 'Chỉnh sửa sự kiện' : 'Tạo sự kiện mới'"
      modal
      class="w-full max-w-2xl"
    >
      <form class="space-y-4" @submit.prevent="submitForm">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <div class="sm:col-span-2">
            <label class="mb-1 block text-sm font-medium text-slate-700">Tên sự kiện *</label>
            <InputText
              v-model="form.title"
              required
              class="w-full"
              placeholder="VD: Live Concert Hà Nội 2026"
            />
          </div>

          <div class="sm:col-span-2">
            <label class="mb-1 block text-sm font-medium text-slate-700">Địa điểm</label>
            <InputText
              v-model="form.venue"
              class="w-full"
              placeholder="VD: Cung Văn hóa Hữu nghị Việt Xô"
            />
          </div>

          <div>
            <label class="mb-1 block text-sm font-medium text-slate-700">Thời gian diễn ra *</label>
            <DatePicker
              v-model="form.starts_at"
              show-time
              hour-format="24"
              date-format="dd/mm/yy"
              show-icon
              show-button-bar
              fluid
              placeholder="Chọn ngày giờ diễn ra"
            />
          </div>

          <div class="grid grid-cols-2 gap-2">
            <div>
              <label class="mb-1 block text-sm font-medium text-slate-700">Tối đa ghế/lần</label>
              <InputNumber v-model="form.max_seats_per_hold" :min="1" :max="20" fluid />
            </div>
            <div>
              <label class="mb-1 block text-sm font-medium text-slate-700">TTL giữ (giây)</label>
              <InputNumber v-model="form.hold_ttl_seconds" :min="60" :max="1800" fluid />
            </div>
          </div>

          <div>
            <label class="mb-1 block text-sm font-medium text-slate-700">Bắt đầu mở bán</label>
            <DatePicker
              v-model="form.sale_starts_at"
              show-time
              hour-format="24"
              date-format="dd/mm/yy"
              show-icon
              show-button-bar
              fluid
              placeholder="Chọn giờ mở bán"
            />
          </div>

          <div>
            <label class="mb-1 block text-sm font-medium text-slate-700">Kết thúc mở bán</label>
            <DatePicker
              v-model="form.sale_ends_at"
              show-time
              hour-format="24"
              date-format="dd/mm/yy"
              show-icon
              show-button-bar
              fluid
              :min-date="form.sale_starts_at || undefined"
              placeholder="Chọn giờ kết thúc"
            />
          </div>

          <div class="sm:col-span-2">
            <label class="mb-1 block text-sm font-medium text-slate-700">Mô tả</label>
            <Textarea v-model="form.description" rows="2" class="w-full" />
          </div>
        </div>

        <!-- Danh sách Hạng vé (chỉ nhập khi tạo mới, khớp Admin\EventController::store) -->
        <div
          v-if="!editingEventId"
          class="space-y-2 rounded-lg border border-slate-200 bg-slate-50 p-4"
        >
          <div class="flex items-center justify-between">
            <span class="text-sm font-semibold text-slate-800">Cấu hình Hạng vé *</span>
            <Button
              label="Thêm hạng"
              icon="pi pi-plus"
              size="small"
              severity="secondary"
              text
              @click="addTierRow"
            />
          </div>

          <div
            v-for="(tier, idx) in form.ticket_tiers"
            :key="idx"
            class="grid grid-cols-12 items-center gap-2"
          >
            <div class="col-span-5">
              <InputText
                v-model="tier.name"
                required
                placeholder="Tên hạng (VIP...)"
                class="w-full"
                size="small"
              />
            </div>
            <div class="col-span-4">
              <InputNumber v-model="tier.price" :min="0" suffix=" ₫" fluid size="small" />
            </div>
            <div class="col-span-2 flex items-center justify-center">
              <input
                v-model="tier.color"
                type="color"
                class="h-8 w-12 cursor-pointer rounded border border-slate-300"
              />
            </div>
            <div class="col-span-1 text-right">
              <Button
                icon="pi pi-trash"
                severity="danger"
                text
                size="small"
                :disabled="form.ticket_tiers.length <= 1"
                @click="removeTierRow(idx)"
              />
            </div>
          </div>
        </div>

        <div class="flex justify-end gap-2 pt-2">
          <Button label="Hủy" severity="secondary" text @click="dialogVisible = false" />
          <Button
            type="submit"
            :label="editingEventId ? 'Lưu thay đổi' : 'Tạo & Cấu hình ghế'"
            icon="pi pi-check"
            :loading="saving"
          />
        </div>
      </form>
    </Dialog>
  </div>
</template>

<script setup>
import { onMounted, reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import Button from 'primevue/button';
import Column from 'primevue/column';
import DataTable from 'primevue/datatable';
import Dialog from 'primevue/dialog';
import InputNumber from 'primevue/inputnumber';
import InputText from 'primevue/inputtext';
import Select from 'primevue/select';
import Tag from 'primevue/tag';
import Textarea from 'primevue/textarea';
import DatePicker from 'primevue/datepicker';
import { useToast } from 'primevue/usetoast';
import { http } from '@/services/http';
import { useMetadataStore } from '@/stores/metadata';
import { formatDateTime, formatDateForApi } from '@/utils/formatters';

const router = useRouter();
const toast = useToast();
const metadata = useMetadataStore();

const loading = ref(false);
const events = ref([]);
const totalRecords = ref(0);
const page = ref(1);
const perPage = ref(10);

const filters = reactive({
  keyword: '',
  status: null,
});

const statusFilterOptions = [
  { label: 'Tất cả trạng thái', value: null },
  { label: 'Nháp (DRAFT)', value: 'DRAFT' },
  { label: 'Đang mở bán (ON_SALE)', value: 'ON_SALE' },
  { label: 'Đã đóng (CLOSED)', value: 'CLOSED' },
];

// Dialog Tạo / Sửa sự kiện
const dialogVisible = ref(false);
const saving = ref(false);
const editingEventId = ref(null);

const form = reactive({
  title: '',
  venue: '',
  description: '',
  starts_at: null,
  sale_starts_at: null,
  sale_ends_at: null,
  max_seats_per_hold: 4,
  hold_ttl_seconds: 300,
  ticket_tiers: [],
});

function defaultTiers() {
  return [
    { name: 'VIP', price: 1500000, color: '#F59E0B' },
    { name: 'STANDARD', price: 500000, color: '#3B82F6' },
  ];
}

function openCreateDialog() {
  editingEventId.value = null;
  Object.assign(form, {
    title: '',
    venue: '',
    description: '',
    starts_at: '',
    sale_starts_at: '',
    sale_ends_at: '',
    max_seats_per_hold: metadata.booking.max_seats_per_hold ?? 4,
    hold_ttl_seconds: metadata.booking.hold_ttl_seconds ?? 300,
    ticket_tiers: defaultTiers(),
  });
  dialogVisible.value = true;
}

function openEditDialog(ev) {
  editingEventId.value = ev.id;
  Object.assign(form, {
    title: ev.title,
    venue: ev.venue ?? '',
    description: ev.description ?? '',
    starts_at: ev.starts_at ? new Date(ev.starts_at) : null,
    sale_starts_at: ev.sale_starts_at ? new Date(ev.sale_starts_at) : null,
    sale_ends_at: ev.sale_ends_at ? new Date(ev.sale_ends_at) : null,
    max_seats_per_hold: ev.max_seats_per_hold,
    hold_ttl_seconds: ev.hold_ttl_seconds,
    ticket_tiers: [],
  });
  dialogVisible.value = true;
}

function addTierRow() {
  form.ticket_tiers.push({ name: '', price: 300000, color: '#10B981' });
}

function removeTierRow(index) {
  if (form.ticket_tiers.length <= 1) return;
  form.ticket_tiers.splice(index, 1);
}

async function loadEvents() {
  loading.value = true;
  try {
    const params = { page: page.value, per_page: perPage.value };
    if (filters.keyword.trim()) params.keyword = filters.keyword.trim();
    if (filters.status) params.status = filters.status;

    const res = await http.get('/admin/events', { params });
    events.value = res.data.data ?? [];
    totalRecords.value = res.data.meta?.total ?? events.value.length;
  } catch (err) {
    toast.add({
      severity: 'error',
      summary: 'Lỗi',
      detail: err?.message || 'Không tải được danh sách sự kiện.',
      life: 3500,
    });
  } finally {
    loading.value = false;
  }
}

function onPage(event) {
  page.value = event.page + 1;
  perPage.value = event.rows;
  loadEvents();
}

function applyFilters() {
  page.value = 1;
  loadEvents();
}

async function submitForm() {
  if (!form.starts_at) {
    toast.add({
      severity: 'warn',
      summary: 'Thiếu thông tin',
      detail: 'Vui lòng chọn thời gian diễn ra sự kiện.',
      life: 3000,
    });
    return;
  }

  saving.value = true;
  try {
    const payload = {
      title: form.title.trim(),
      venue: form.venue.trim() || null,
      description: form.description.trim() || null,
      starts_at: formatDateForApi(form.starts_at),
      sale_starts_at: formatDateForApi(form.sale_starts_at),
      sale_ends_at: formatDateForApi(form.sale_ends_at),
      max_seats_per_hold: form.max_seats_per_hold,
      hold_ttl_seconds: form.hold_ttl_seconds,
    };
    if (editingEventId.value) {
      await http.put(`/admin/events/${editingEventId.value}`, payload);
      toast.add({
        severity: 'success',
        summary: 'Thành công',
        detail: 'Đã cập nhật sự kiện.',
        life: 3000,
      });
    } else {
      payload.ticket_tiers = form.ticket_tiers.map((t) => ({
        name: t.name.trim(),
        price: Number(t.price || 0),
        color: t.color || '#3B82F6',
      }));
      const res = await http.post('/admin/events', payload);
      toast.add({
        severity: 'success',
        summary: 'Thành công',
        detail: 'Đã tạo sự kiện mới. Hãy sinh sơ đồ ghế trước khi mở bán.',
        life: 4000,
      });
      dialogVisible.value = false;
      await router.push({ name: 'admin.event-seats', params: { id: res.data.data.id } });
      return;
    }

    dialogVisible.value = false;
    await loadEvents();
  } catch (err) {
    toast.add({
      severity: 'error',
      summary: 'Không thể lưu',
      detail: err?.message || 'Kiểm tra lại dữ liệu nhập.',
      life: 4000,
    });
  } finally {
    saving.value = false;
  }
}

async function changeStatus(ev, nextStatus) {
  try {
    await http.patch(`/admin/events/${ev.id}/status`, { status: nextStatus });
    toast.add({
      severity: 'success',
      summary: 'Đã chuyển trạng thái',
      detail: `${ev.title} → ${metadata.getOption('event_status', nextStatus).label}`,
      life: 3000,
    });
    await loadEvents();
  } catch (err) {
    toast.add({
      severity: 'error',
      summary: 'Không thể đổi trạng thái',
      detail: err?.message,
      life: 4000,
    });
  }
}

onMounted(loadEvents);
</script>
