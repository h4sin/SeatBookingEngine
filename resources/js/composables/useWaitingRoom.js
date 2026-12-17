import { onUnmounted, ref } from 'vue';
import { http } from '@/services/http';

export function useWaitingRoom() {
  const status = ref('IDLE'); // IDLE | WAITING | ADMITTED
  const position = ref(0);
  const totalWaiting = ref(0);
  const activeCount = ref(0);
  const maxActive = ref(0);
  const estimatedWaitSeconds = ref(0);
  const passRemainingSeconds = ref(0);
  const loading = ref(false);

  let currentEventId = null;
  let pollTimer = null;

  function stopPolling() {
    if (pollTimer) {
      clearTimeout(pollTimer);
      pollTimer = null;
    }
  }

  function applyState(data) {
    status.value = data.status;
    position.value = data.position;
    totalWaiting.value = data.total_waiting;
    activeCount.value = data.active_count;
    maxActive.value = data.max_active;
    estimatedWaitSeconds.value = data.estimated_wait_seconds;
    passRemainingSeconds.value = data.pass_remaining_seconds;
  }

  async function join(eventId) {
    stopPolling();
    currentEventId = eventId;
    loading.value = true;
    try {
      const res = await http.post(`/events/${eventId}/queue/join`);
      const data = res.data.data;
      applyState(data);
      if (data.status === 'WAITING') {
        scheduleNextPoll(data.poll_after_seconds);
      }
      return data.status === 'ADMITTED';
    } finally {
      loading.value = false;
    }
  }

  function scheduleNextPoll(baseSeconds = 3) {
    stopPolling();
    // Thêm random jitter 0..1000ms để tránh hàng chục nghìn client bắn cùng 1 giây
    const delayMs = baseSeconds * 1000 + Math.floor(Math.random() * 1000);
    pollTimer = setTimeout(async () => {
      if (!currentEventId) return;
      try {
        const res = await http.get(`/events/${currentEventId}/queue/status`);
        const data = res.data.data;
        applyState(data);
        if (data.status === 'WAITING') {
          scheduleNextPoll(data.poll_after_seconds);
        }
      } catch {
        scheduleNextPoll(5);
      }
    }, delayMs);
  }

  async function leave() {
    stopPolling();
    if (currentEventId) {
      try {
        await http.delete(`/events/${currentEventId}/queue/leave`);
      } catch {
        // Bỏ qua nếu đã thoát
      }
      currentEventId = null;
    }
    status.value = 'IDLE';
  }

  onUnmounted(stopPolling);

  return {
    status,
    position,
    totalWaiting,
    activeCount,
    maxActive,
    estimatedWaitSeconds,
    passRemainingSeconds,
    loading,
    join,
    leave,
  };
}
