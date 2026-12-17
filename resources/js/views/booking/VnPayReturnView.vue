<template>
  <div class="mx-auto max-w-xl py-8">
    <div class="rounded-2xl border border-slate-200 bg-white p-7 text-center shadow-sm">
      <div v-if="loading" class="space-y-3 py-8">
        <ProgressSpinner style="width: 44px; height: 44px" />
        <p class="text-sm text-slate-500">Đang xác thực chữ ký giao dịch từ VNPAY...</p>
      </div>

      <template v-else-if="errorMessage">
        <i class="pi pi-times-circle text-5xl text-red-500" />
        <h1 class="mt-3 text-xl font-bold text-slate-900">Xác thực thanh toán thất bại</h1>
        <Message severity="error" :closable="false" class="mt-4 text-left">{{
          errorMessage
        }}</Message>
        <div class="mt-6">
          <Button
            label="Về màn hình đặt vé"
            icon="pi pi-arrow-left"
            @click="router.push({ name: 'booking' })"
          />
        </div>
      </template>

      <template v-else-if="result">
        <template v-if="result.order_status === 'PAID'">
          <i class="pi pi-check-circle text-5xl text-emerald-500" />
          <h1 class="mt-3 text-xl font-bold text-slate-900">Thanh toán VNPAY thành công!</h1>
          <p class="mt-1 text-sm text-slate-500">
            Đã phát hành {{ result.tickets_count }} vé điện tử cho đơn {{ result.order_code }}.
          </p>
        </template>

        <template v-else-if="result.order_status === 'PAID_LATE_CONFLICT'">
          <i class="pi pi-exclamation-triangle text-5xl text-amber-500" />
          <h1 class="mt-3 text-xl font-bold text-slate-900">Thanh toán trễ (Xung đột giữ chỗ)</h1>
          <Message severity="error" :closable="false" class="mt-4 text-left">
            Giao dịch VNPAY đã trừ tiền sau khi hết thời gian giữ ghế. Hệ thống đã ghi nhận cờ
            <strong>refund_required</strong> để Admin hoàn tiền cho bạn.
          </Message>
        </template>

        <template v-else>
          <i class="pi pi-times-circle text-5xl text-red-500" />
          <h1 class="mt-3 text-xl font-bold text-slate-900">Thanh toán không thành công</h1>
          <p class="mt-1 text-sm text-slate-500">
            Mã phản hồi VNPAY: <strong>{{ result.vnp_response_code }}</strong>. Ghế đã được giải
            phóng về trạng thái trống.
          </p>
        </template>

        <div class="mt-5 space-y-2 rounded-xl bg-slate-50 p-4 text-left text-sm">
          <div class="flex justify-between">
            <span class="text-slate-500">Mã đơn hàng</span>
            <span class="font-semibold">{{ result.order_code }}</span>
          </div>
          <div class="flex justify-between">
            <span class="text-slate-500">Sự kiện</span>
            <span class="font-medium">{{ result.event_title }}</span>
          </div>
          <div class="flex justify-between">
            <span class="text-slate-500">Số tiền</span>
            <span class="font-semibold text-blue-600">{{
              formatCurrency(result.total_amount)
            }}</span>
          </div>
          <div class="flex justify-between">
            <span class="text-slate-500">Mã GD VNPAY</span>
            <span class="font-mono">{{ result.vnp_transaction_no || '—' }}</span>
          </div>
          <div class="flex justify-between">
            <span class="text-slate-500">Trạng thái đơn</span>
            <Tag
              :value="result.order_status"
              :severity="result.order_status === 'PAID' ? 'success' : 'danger'"
            />
          </div>
        </div>

        <div class="mt-6 flex flex-wrap justify-center gap-3">
          <Button
            v-if="result.order_status === 'PAID'"
            label="Xem Vé của tôi (QR)"
            icon="pi pi-qrcode"
            @click="router.push({ name: 'booking', query: { tab: 'tickets' } })"
          />
          <Button
            label="Quay lại đặt vé"
            icon="pi pi-ticket"
            severity="secondary"
            outlined
            @click="router.push({ name: 'booking' })"
          />
        </div>
      </template>
    </div>
  </div>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import Button from 'primevue/button';
import Message from 'primevue/message';
import ProgressSpinner from 'primevue/progressspinner';
import Tag from 'primevue/tag';
import { http } from '@/services/http';
import { formatCurrency } from '@/utils/formatters';

const route = useRoute();
const router = useRouter();

const loading = ref(true);
const errorMessage = ref('');
const result = ref(null);

async function verifyReturn() {
  loading.value = true;
  errorMessage.value = '';
  try {
    const res = await http.get('/payments/vnpay/return', { params: route.query });
    result.value = res.data.data;

    // Xóa hold_token lưu tạm khi đơn đã rời trạng thái PENDING
    if (result.value?.event_id && result.value?.order_status !== 'PENDING') {
      sessionStorage.removeItem(`sb_active_hold_${result.value.event_id}`);
    }
  } catch (err) {
    errorMessage.value = err?.message || 'Không thể xác thực giao dịch VNPay.';
  } finally {
    loading.value = false;
  }
}

onMounted(verifyReturn);
</script>
