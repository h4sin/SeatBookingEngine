<template>
  <div class="min-h-screen bg-slate-50">
    <header class="sticky top-0 z-20 border-b border-slate-200 bg-white/95 backdrop-blur">
      <div class="mx-auto flex max-w-7xl items-center justify-between px-4 py-3">
        <div class="flex items-center gap-2.5">
          <i class="pi pi-ticket text-xl text-blue-600" />
          <span class="text-lg font-bold text-slate-900">Seat Booking Engine</span>
        </div>

        <div class="flex items-center gap-3">
          <Button
            v-if="auth.canAccessAdmin"
            label="Về trang Admin"
            icon="pi pi-sliders-h"
            severity="secondary"
            text
            size="small"
            @click="router.push({ name: 'admin.dashboard' })"
          />
          <span class="hidden text-sm text-slate-600 sm:inline">{{ auth.user?.name }}</span>
          <Button
            label="Đăng xuất"
            icon="pi pi-sign-out"
            severity="secondary"
            outlined
            size="small"
            @click="handleLogout"
          />
        </div>
      </div>
    </header>

    <main class="mx-auto max-w-7xl px-4 py-5">
      <RouterView />
    </main>
  </div>
</template>

<script setup>
import { useRouter } from 'vue-router';
import Button from 'primevue/button';
import { useAuthStore } from '@/stores/auth';

const router = useRouter();
const auth = useAuthStore();

async function handleLogout() {
  await auth.logout();
  router.push({ name: 'login' });
}
</script>
