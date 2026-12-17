import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import { APP_CONFIG } from '@/config/app.config';

window.Pusher = Pusher;

export const echo = new Echo({
  broadcaster: 'reverb',
  key: APP_CONFIG.reverb.key,
  wsHost: APP_CONFIG.reverb.host,
  wsPort: APP_CONFIG.reverb.port,
  wssPort: APP_CONFIG.reverb.port,
  forceTLS: APP_CONFIG.reverb.scheme === 'https',
  enabledTransports: ['ws', 'wss'],
});
