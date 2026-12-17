<template>
  <div class="flex min-h-screen bg-slate-100">
    <aside class="flex w-64 shrink-0 flex-col border-r border-slate-200 bg-white">
      <div class="border-b border-slate-200 px-5 py-4">
        <div class="text-lg font-bold text-slate-900">SeatBooking Admin</div>
        <div class="text-xs text-slate-500">Real-time Operations</div>
      </div>

      <nav class="flex-1 space-y-1 p-3">
        <RouterLink
          to="/admin/dashboard"
          class="flex items-center gap-2.5 rounded-lg px-3 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-100"
          active-class="bg-blue-50 text-blue-700"
        >
          <i class="pi pi-chart-bar" />
          <span>Dashboard Giám sát</span>
        </RouterLink>

        <RouterLink
          to="/admin/events"
          class="flex items-center gap-2.5 rounded-lg px-3 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-100"
          active-class="bg-blue-50 text-blue-700"
        >
          <i class="pi pi-calendar" />
          <span>Quản lý Sự kiện</span>
        </RouterLink>

        <RouterLink
          to="/booking"
          class="flex items-center gap-2.5 rounded-lg px-3 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-100"
          active-class="bg-blue-50 text-blue-700"
        >
          <i class="pi pi-ticket" />
          <span>Màn hình Đặt vé (Preview)</span>
        </RouterLink>

        <RouterLink
          to="/admin/check-in"
          class="flex items-center gap-2.5 rounded-lg px-3 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-100"
          active-class="bg-blue-50 text-blue-700"
        >
          <i class="pi pi-qrcode" />
          <span>Soát vé Check-in QR</span>
        </RouterLink>
      </nav>

      <div class="border-t border-slate-200 p-4">
        <div class="mb-2 flex items-center justify-between gap-2">
          <div class="truncate text-sm font-medium text-slate-800">{{ auth.user?.name }}</div>
          <Tag :value="auth.user?.roles[0] ?? 'staff'" severity="info" />
        </div>
        <Button
          label="Đăng xuất"
          icon="pi pi-sign-out"
          severity="secondary"
          outlined
          size="small"
          class="w-full"
          @click="handleLogout"
        />
      </div>
    </aside>

    <main class="flex-1 overflow-y-auto p-6">
      <RouterView />
    </main>
  </div>
</template>

<script setup>
import { useRouter } from 'vue-router';
import Button from 'primevue/button';
import Tag from 'primevue/tag';
import { useAuthStore } from '@/stores/auth';

const router = useRouter();
const auth = useAuthStore();

async function handleLogout() {
  await auth.logout();
  router.push({ name: 'login' });
}
</script>
