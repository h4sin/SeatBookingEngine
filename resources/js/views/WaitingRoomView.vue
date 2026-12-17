<template>
  <div class="flex min-h-screen items-center justify-center bg-slate-100 p-4">
    <div
      class="w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-8 text-center shadow-sm"
    >
      <div
        class="mx-auto mb-4 flex h-16 w-16 items-center justify-center rounded-2xl bg-blue-50 text-blue-600"
      >
        <i class="pi pi-users text-3xl" />
      </div>

      <h1 class="text-2xl font-bold text-slate-900">Phòng chờ ảo (Virtual Waiting Room)</h1>
      <p class="mt-2 text-sm text-slate-500">
        Hệ thống đang ghi nhận lượng truy cập rất lớn ({{ queue.activeCount }}
        người đang thao tác). Vui lòng giữ nguyên trang này — bạn sẽ được tự động đưa vào ngay khi
        đến lượt.
      </p>

      <div class="mt-6">
        <ProgressBar mode="indeterminate" style="height: 6px" />
      </div>

      <div class="mt-6 grid grid-cols-3 gap-3 rounded-xl bg-slate-50 p-4">
        <div>
          <div class="text-xs text-slate-500">Số thứ tự</div>
          <div class="mt-1 text-2xl font-bold text-blue-600">#{{ queue.position || '—' }}</div>
        </div>
        <div>
          <div class="text-xs text-slate-500">Đang xếp hàng</div>
          <div class="mt-1 text-2xl font-bold text-slate-800">{{ queue.totalWaiting }}</div>
        </div>
        <div>
          <div class="text-xs text-slate-500">Ước tính chờ</div>
          <div class="mt-1 text-2xl font-bold text-slate-800">
            ~{{ queue.estimatedWaitSeconds }}s
          </div>
        </div>
      </div>

      <div class="mt-6 flex justify-center gap-3">
        <Button
          label="Kiểm tra lại ngay"
          icon="pi pi-refresh"
          size="small"
          severity="secondary"
          outlined
          :loading="checking"
          @click="pollOnce"
        />
      </div>
    </div>
  </div>
</template>

<script setup>
import { onMounted, onUnmounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import Button from 'primevue/button';
import ProgressBar from 'primevue/progressbar';
import { useQueueStore } from '@/stores/queue';

const route = useRoute();
const router = useRouter();
const queue = useQueueStore();

const checking = ref(false);
let pollTimer = null;

function stopPolling() {
  if (pollTimer) {
    clearTimeout(pollTimer);
    pollTimer = null;
  }
}

async function pollOnce() {
  checking.value = true;
  try {
    const admitted = await queue.checkAccess(true);
    if (admitted) {
      stopPolling();
      const target =
        typeof route.query.redirect === 'string' && route.query.redirect !== '/waiting-room'
          ? route.query.redirect
          : '/booking';
      await router.replace(target);
      return;
    }
  } catch {
    // Giữ nguyên hàng chờ và thử lại lượt sau
  } finally {
    checking.value = false;
  }

  const jitterMs = Math.floor(Math.random() * 1000);
  pollTimer = setTimeout(pollOnce, (queue.pollAfterSeconds || 3) * 1000 + jitterMs);
}

onMounted(pollOnce);
onUnmounted(stopPolling);
</script>
