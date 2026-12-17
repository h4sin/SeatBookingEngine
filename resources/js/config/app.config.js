export const APP_CONFIG = {
  apiBaseUrl: import.meta.env.VITE_API_BASE_URL || '/api/v1',
  requestTimeoutMs: 15000,
  storageKeys: {
    accessToken: 'sb_access_token',
    userProfile: 'sb_user_profile',
  },
  reverb: {
    key: import.meta.env.VITE_REVERB_APP_KEY || '',
    host: import.meta.env.VITE_REVERB_HOST || 'localhost',
    port: Number(import.meta.env.VITE_REVERB_PORT || 8080),
    scheme: import.meta.env.VITE_REVERB_SCHEME || 'http',
  },
  turnstile: {
    siteKey: import.meta.env.VITE_TURNSTILE_SITE_KEY || '1x00000000000000000000AA',
  },
  bookingDefaults: {
    holdTtlSeconds: 300,
    maxSeatsPerHold: 4,
    currency: 'VND',
  },
};
