import { computed, ref } from 'vue';
import { defineStore } from 'pinia';
import { APP_CONFIG } from '@/config/app.config';
import { http } from '@/services/http';

function loadSavedUser() {
  const raw = localStorage.getItem(APP_CONFIG.storageKeys.userProfile);
  if (!raw) return null;
  try {
    return JSON.parse(raw);
  } catch {
    return null;
  }
}

export const useAuthStore = defineStore('auth', () => {
  const token = ref(localStorage.getItem(APP_CONFIG.storageKeys.accessToken));
  const user = ref(loadSavedUser());

  const isAuthenticated = computed(() => Boolean(token.value && user.value));
  const canAccessAdmin = computed(() =>
    (user.value?.roles ?? []).some((r) => ['admin', 'manager', 'staff'].includes(r))
  );

  function hasPermission(permission) {
    if (user.value?.roles?.includes('admin')) return true;
    return user.value?.permissions?.includes(permission) ?? false;
  }

  function persistSession(accessToken, profile) {
    token.value = accessToken;
    user.value = profile;
    localStorage.setItem(APP_CONFIG.storageKeys.accessToken, accessToken);
    localStorage.setItem(APP_CONFIG.storageKeys.userProfile, JSON.stringify(profile));
  }

  function clearSession() {
    token.value = null;
    user.value = null;
    localStorage.removeItem(APP_CONFIG.storageKeys.accessToken);
    localStorage.removeItem(APP_CONFIG.storageKeys.userProfile);
  }

  async function login(payload) {
    const res = await http.post('/auth/login', payload);
    persistSession(res.data.data.token, res.data.data.user);
    return res.data.data.user;
  }

  async function fetchMe() {
    if (!token.value) return null;
    try {
      const res = await http.get('/auth/me');
      user.value = res.data.data;
      localStorage.setItem(APP_CONFIG.storageKeys.userProfile, JSON.stringify(res.data.data));
      return res.data.data;
    } catch {
      clearSession();
      return null;
    }
  }

  async function logout() {
    try {
      if (token.value) await http.post('/auth/logout');
    } finally {
      clearSession();
    }
  }

  return {
    token,
    user,
    isAuthenticated,
    canAccessAdmin,
    hasPermission,
    login,
    fetchMe,
    logout,
  };
});
