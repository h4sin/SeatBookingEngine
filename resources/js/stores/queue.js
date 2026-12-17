import { ref } from 'vue';
import { defineStore } from 'pinia';
import { http } from '@/services/http';

export const useQueueStore = defineStore('queue', () => {
  const status = ref('IDLE'); // IDLE | WAITING | ADMITTED
  const position = ref(0);
  const totalWaiting = ref(0);
  const activeCount = ref(0);
  const maxActive = ref(0);
  const estimatedWaitSeconds = ref(0);
  const pollAfterSeconds = ref(3);
  const lastCheckedAt = ref(0);

  function applyState(data) {
    if (!data) return;
    status.value = data.status ?? 'WAITING';
    position.value = data.position ?? 0;
    totalWaiting.value = data.total_waiting ?? 0;
    activeCount.value = data.active_count ?? 0;
    maxActive.value = data.max_active ?? 0;
    estimatedWaitSeconds.value = data.estimated_wait_seconds ?? 0;
    pollAfterSeconds.value = data.poll_after_seconds ?? 3;
    lastCheckedAt.value = Date.now();
  }

  async function checkAccess(force = false) {
    // Nếu mới xác nhận ADMITTED trong vòng 30 giây gần đây thì không gọi thừa khi chuyển route
    if (!force && status.value === 'ADMITTED' && Date.now() - lastCheckedAt.value < 30000) {
      return true;
    }

    const res = await http.post('/queue/check');
    applyState(res.data.data);
    return status.value === 'ADMITTED';
  }

  async function leave() {
    try {
      await http.delete('/queue/leave');
    } finally {
      status.value = 'IDLE';
      lastCheckedAt.value = 0;
    }
  }

  return {
    status,
    position,
    totalWaiting,
    activeCount,
    maxActive,
    estimatedWaitSeconds,
    pollAfterSeconds,
    applyState,
    checkAccess,
    leave,
  };
});
