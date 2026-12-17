<template>
  <div class="mx-auto max-w-2xl space-y-5">
    <div class="flex items-center justify-between">
      <Button
        label="Quay lại sơ đồ ghế"
        icon="pi pi-arrow-left"
        severity="secondary"
        text
        @click="router.push({ name: 'booking' })"
      />
      <Button
        label="Vé của tôi"
        icon="pi pi-qrcode"
        severity="info"
        outlined
        size="small"
        @click="router.push({ name: 'tickets' })"
      />
    </div>

    <div v-if="order" class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
          <div class="text-xs font-semibold tracking-wide text-blue-600 uppercase">
            Thanh toán đơn hàng
          </div>
          <h1 class="mt-1 text-xl font-bold text-slate-900">{{ order.order_code }}</h1>
          <p class="text-sm text-slate-600">{{ order.event.title }} · {{ order.event.venue }}</p>
        </div>

        <div class="flex items-center gap-2">
          <Tag
            v-if="order.status === 'PENDING'"
            :value="countdown.formatted.value"
            :severity="countdown.remainingSeconds.value <= 60 ? 'danger' : 'warn'"
            icon="pi pi-clock"
          />
          <Tag :value="order.status" :severity="statusSeverity(order.status)" />
        </div>
      </div>

      <Divider />

      <div class="space-y-2">
        <div
          v-for="seat in order.seats"
          :key="seat.id"
          class="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-2 text-sm"
        >
          <span>
            <strong>{{ seat.seat_code }}</strong>
            <span class="ml-2 text-xs text-slate-500">{{ seat.tier_name }}</span>
          </span>
          <span class="font-medium">{{ formatCurrency(seat.price) }}</span>
        </div>
      </div>

      <div class="mt-4 flex items-center justify-between text-lg font-bold">
        <span>Tổng thanh toán</span>
        <span class="text-blue-600">{{ formatCurrency(order.total_amount) }}</span>
      </div>

      <Divider />

      <template v-if="order.status === 'PENDING'">
        <div class="space-y-3">
          <div class="text-sm font-semibold text-slate-800">Phương thức thanh toán VNPay</div>
          <div class="space-y-2">
            <label
              v-for="method in paymentMethods"
              :key="method.value"
              class="flex cursor-pointer items-center gap-3 rounded-lg border border-slate-200 p-3 text-sm hover:bg-slate-50"
            >
              <RadioButton v-model="bankCode" :value="method.value" />
              <span class="text-slate-700">{{ method.label }}</span>
            </label>
          </div>
        </div>

        <div class="mt-5">
          <Button
            label="Thanh toán ngay qua VNPAY"
            icon="pi pi-credit-card"
            class="w-full"
            size="large"
            :loading="redirecting"
            @click="payWithVnPay"
          />
        </div>
      </template>

      <Message v-else-if="order.status === 'PAID'" severity="success" :closable="false">
        Đơn hàng đã thanh toán thành công. Bạn có thể xem mã QR tại trang
        <strong>Vé của tôi</strong>.
      </Message>

      <Message v-else-if="order.status === 'PAID_LATE_CONFLICT'" severity="error" :closable="false">
        Đơn hàng thanh toán sau khi hết thời hạn giữ chỗ và đã được đánh dấu cần hoàn tiền.
      </Message>

      <Message v-else severity="warn" :closable="false">
        Đơn hàng đang ở trạng thái <strong>{{ order.status }}</strong> và không thể thanh toán tiếp.
        Vui lòng chọn ghế lại.
      </Message>
    </div>
  </div>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import Button from 'primevue/button';
import Divider from 'primevue/divider';
import Message from 'primevue/message';
import RadioButton from 'primevue/radiobutton';
import Tag from 'primevue/tag';
import { useToast } from 'primevue/usetoast';
import { useCountdown } from '@/composables/useCountdown';
import { http } from '@/services/http';
import { formatCurrency } from '@/utils/formatters';

const route = useRoute();
const router = useRouter();
const toast = useToast();

const orderCode = String(route.params.orderCode);
const loading = ref(false);
const redirecting = ref(false);
const order = ref(null);
const bankCode = ref('');

const paymentMethods = [
  { value: '', label: 'Cổng thanh toán VNPAY (Tự chọn phương thức trên VNPAY)' },
  { value: 'NCB', label: 'Thẻ ATM nội địa — Ngân hàng NCB (Dùng thẻ test Sandbox)' },
  { value: 'VNPAYQR', label: 'Thanh toán qua ứng dụng hỗ trợ VNPAY-QR' },
  { value: 'INTCARD', label: 'Thẻ thanh toán quốc tế (Visa / MasterCard / JCB)' },
];

const countdown = useCountdown(() => {
  if (order.value?.status === 'PENDING') {
    loadOrder();
  }
});

function statusSeverity(status) {
  if (status === 'PAID') return 'success';
  if (status === 'PENDING') return 'warn';
  if (status === 'FAILED' || status === 'PAID_LATE_CONFLICT') return 'danger';
  return 'secondary';
}

async function loadOrder() {
  loading.value = true;
  try {
    const res = await http.get(`/orders/${orderCode}`);
    order.value = res.data.data;
    if (order.value.status === 'PENDING' && order.value.remaining_seconds > 0) {
      countdown.start(order.value.remaining_seconds);
    } else {
      countdown.stop();
    }
  } catch (err) {
    toast.add({
      severity: 'error',
      summary: 'Lỗi',
      detail: err?.message || 'Không tải được đơn hàng.',
      life: 4000,
    });
  } finally {
    loading.value = false;
  }
}

async function payWithVnPay() {
  if (!order.value) return;
  redirecting.value = true;
  try {
    const payload = { order_code: order.value.order_code };
    if (bankCode.value) payload.bank_code = bankCode.value;

    const res = await http.post('/payments/vnpay/create', payload);
    const paymentUrl = res.data.data?.payment_url;
    if (paymentUrl) {
      window.location.href = paymentUrl;
    }
  } catch (err) {
    toast.add({
      severity: 'error',
      summary: 'Không thể khởi tạo VNPay',
      detail: err?.message,
      life: 4000,
    });
    redirecting.value = false;
  }
}

onMounted(loadOrder);
</script>
