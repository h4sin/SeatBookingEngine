import axios from 'axios';
import { APP_CONFIG } from '@/config/app.config';

const QUEUE_TOKEN_KEY = 'sb_queue_token';
let queueWaitHandler = null;

export function setQueueWaitHandler(handler) {
  queueWaitHandler = handler;
}

export function getOrCreateQueueToken() {
  let token = localStorage.getItem(QUEUE_TOKEN_KEY);
  if (!token) {
    token =
      typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function'
        ? crypto.randomUUID()
        : `${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 12)}`;
    localStorage.setItem(QUEUE_TOKEN_KEY, token);
  }
  return token;
}

export const http = axios.create({
  baseURL: APP_CONFIG.apiBaseUrl,
  timeout: APP_CONFIG.requestTimeoutMs,
  headers: {
    Accept: 'application/json',
    'Content-Type': 'application/json',
  },
});

http.interceptors.request.use((config) => {
  const token = localStorage.getItem(APP_CONFIG.storageKeys.accessToken);
  if (token) {
    config.headers.Authorization = `Bearer ${token}`;
  }
  config.headers['X-Queue-Token'] = getOrCreateQueueToken();
  return config;
});

http.interceptors.response.use(
  (response) => response,
  (error) => {
    const status = error.response?.status;
    const errorCode = error.response?.data?.error_code ?? 'NETWORK_ERROR';
    const errors = error.response?.data?.errors ?? null;

    if (status === 401) {
      localStorage.removeItem(APP_CONFIG.storageKeys.accessToken);
      localStorage.removeItem(APP_CONFIG.storageKeys.userProfile);
    }

    if (status === 429 && errorCode === 'QUEUE_NOT_ADMITTED' && queueWaitHandler) {
      queueWaitHandler(errors);
    }

    return Promise.reject({
      status: status ?? 0,
      errorCode,
      message: error.response?.data?.message ?? 'Không thể kết nối đến máy chủ',
      errors,
    });
  }
);
