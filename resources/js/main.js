import { createApp } from 'vue';
import { createPinia } from 'pinia';
import PrimeVue from 'primevue/config';
import Aura from '@primeuix/themes/aura';
import ToastService from 'primevue/toastservice';
import ConfirmationService from 'primevue/confirmationservice';
import { setQueueWaitHandler } from '@/services/http';
import { useQueueStore } from '@/stores/queue';

import App from './App.vue';
import router from './router';

const app = createApp(App);

setQueueWaitHandler((queueData) => {
  const queue = useQueueStore();
  queue.applyState(queueData);
  if (router.currentRoute.value.name !== 'waiting-room') {
    router.push({
      name: 'waiting-room',
      query: { redirect: router.currentRoute.value.fullPath },
    });
  }
});

app.use(createPinia());
app.use(router);
app.use(PrimeVue, {
  theme: {
    preset: Aura,
    options: {
      darkModeSelector: '.app-dark',
    },
  },
});
app.use(ToastService);
app.use(ConfirmationService);

app.mount('#app');
