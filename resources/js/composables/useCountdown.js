import { computed, onUnmounted, ref } from 'vue';

export function useCountdown(onExpired) {
  const remainingSeconds = ref(0);
  const isRunning = ref(false);

  let deadlineMs = 0;
  let timer = null;

  const formatted = computed(() => {
    const mins = Math.floor(remainingSeconds.value / 60);
    const secs = remainingSeconds.value % 60;
    return `${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
  });

  function stop() {
    if (timer) {
      clearInterval(timer);
      timer = null;
    }
    isRunning.value = false;
  }

  function start(serverRemainingSeconds) {
    stop();

    if (serverRemainingSeconds <= 0) {
      remainingSeconds.value = 0;
      onExpired?.();
      return;
    }

    deadlineMs = Date.now() + serverRemainingSeconds * 1000;
    remainingSeconds.value = Math.ceil(serverRemainingSeconds);
    isRunning.value = true;

    timer = setInterval(() => {
      const left = Math.max(0, Math.ceil((deadlineMs - Date.now()) / 1000));
      remainingSeconds.value = left;

      if (left <= 0) {
        stop();
        onExpired?.();
      }
    }, 500);
  }

  function reset() {
    stop();
    remainingSeconds.value = 0;
  }

  onUnmounted(stop);

  return { remainingSeconds, formatted, isRunning, start, stop, reset };
}
