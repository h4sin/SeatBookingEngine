<template>
  <div ref="containerRef" class="flex min-h-[65px] items-center justify-center" />
</template>

<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { APP_CONFIG } from '@/config/app.config';

const props = defineProps({
  modelValue: {
    type: String,
    default: '',
  },
  siteKey: {
    type: String,
    default: () => APP_CONFIG.turnstile.siteKey,
  },
  theme: {
    type: String,
    default: 'light',
  },
});

const emit = defineEmits(['update:modelValue', 'expired', 'error']);

const containerRef = ref(null);
let widgetId = null;

function loadTurnstileScript() {
  if (window.turnstile) return Promise.resolve();

  return new Promise((resolve, reject) => {
    const existing = document.getElementById('cf-turnstile-script');
    if (existing) {
      existing.addEventListener('load', () => resolve(), { once: true });
      existing.addEventListener(
        'error',
        () => reject(new Error('Không thể tải Cloudflare Turnstile')),
        { once: true }
      );
      return;
    }

    const script = document.createElement('script');
    script.id = 'cf-turnstile-script';
    script.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
    script.async = true;
    script.defer = true;
    script.onload = () => resolve();
    script.onerror = () => reject(new Error('Không thể tải Cloudflare Turnstile'));
    document.head.appendChild(script);
  });
}

async function mountWidget() {
  await loadTurnstileScript();
  if (!containerRef.value || !window.turnstile) return;

  widgetId = window.turnstile.render(containerRef.value, {
    sitekey: props.siteKey,
    theme: props.theme,
    callback: (token) => emit('update:modelValue', token),
    'expired-callback': () => {
      emit('update:modelValue', '');
      emit('expired');
    },
    'error-callback': () => {
      emit('update:modelValue', '');
      emit('error');
    },
  });
}

function reset() {
  emit('update:modelValue', '');
  if (widgetId && window.turnstile) {
    window.turnstile.reset(widgetId);
  }
}

defineExpose({ reset });

onMounted(() => {
  mountWidget().catch(() => emit('error'));
});

onBeforeUnmount(() => {
  if (widgetId && window.turnstile) {
    window.turnstile.remove(widgetId);
    widgetId = null;
  }
});
</script>
