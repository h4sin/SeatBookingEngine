<template>
  <div class="flex min-h-screen items-center justify-center bg-slate-100 p-4">
    <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-7 shadow-sm">
      <div class="mb-6 text-center">
        <div
          class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-xl bg-blue-50 text-blue-600"
        >
          <i class="pi pi-ticket text-2xl" />
        </div>
        <h1 class="text-xl font-bold text-slate-900">Real-time Seat Booking</h1>
        <p class="mt-1 text-sm text-slate-500">Đăng nhập để đặt vé hoặc quản trị hệ thống</p>
      </div>

      <Message v-if="errorMessage" severity="error" :closable="false" class="mb-4">
        {{ errorMessage }}
      </Message>

      <form class="space-y-4" @submit.prevent="handleSubmit">
        <div>
          <label class="mb-1.5 block text-sm font-medium text-slate-700" for="email">Email</label>
          <InputText
            id="email"
            v-model="email"
            type="email"
            placeholder="customer@seatbooking.test"
            class="w-full"
            autocomplete="username"
          />
        </div>

        <div>
          <label class="mb-1.5 block text-sm font-medium text-slate-700" for="password"
            >Mật khẩu</label
          >
          <Password
            input-id="password"
            v-model="password"
            :feedback="false"
            toggle-mask
            fluid
            placeholder="••••••••"
            autocomplete="current-password"
          />
        </div>

        <div class="pt-1">
          <CloudflareTurnstile
            ref="turnstileRef"
            v-model="turnstileToken"
            @expired="errorMessage = 'Phiên xác minh captcha đã hết hạn, vui lòng thử lại.'"
            @error="errorMessage = 'Không thể tải Cloudflare Turnstile.'"
          />
        </div>

        <Button
          type="submit"
          label="Đăng nhập"
          icon="pi pi-sign-in"
          class="w-full"
          :loading="submitting"
          :disabled="!turnstileToken"
        />
      </form>

      <div class="mt-5 border-t border-slate-100 pt-4">
        <p class="mb-2 text-center text-xs text-slate-400">Điền nhanh tài khoản Demo</p>
        <div class="grid grid-cols-2 gap-2">
          <Button
            label="Demo Customer"
            severity="secondary"
            outlined
            size="small"
            @click="fillDemo('customer')"
          />
          <Button
            label="Demo Admin"
            severity="secondary"
            outlined
            size="small"
            @click="fillDemo('admin')"
          />
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import Button from 'primevue/button';
import InputText from 'primevue/inputtext';
import Message from 'primevue/message';
import Password from 'primevue/password';
import CloudflareTurnstile from '@/components/CloudflareTurnstile.vue';
import { useAuthStore } from '@/stores/auth';

const router = useRouter();
const route = useRoute();
const auth = useAuthStore();

const email = ref('');
const password = ref('');
const turnstileToken = ref('');
const turnstileRef = ref(null);
const submitting = ref(false);
const errorMessage = ref('');

function fillDemo(role) {
  email.value = role === 'admin' ? 'admin@seatbooking.test' : 'customer@seatbooking.test';
  password.value = 'password';
  errorMessage.value = '';
}

async function handleSubmit() {
  errorMessage.value = '';

  if (!email.value.trim() || !password.value) {
    errorMessage.value = 'Vui lòng nhập đầy đủ email và mật khẩu.';
    return;
  }

  if (!turnstileToken.value) {
    errorMessage.value = 'Vui lòng hoàn tất xác minh Cloudflare Turnstile.';
    return;
  }

  submitting.value = true;
  try {
    await auth.login({
      email: email.value.trim(),
      password: password.value,
      turnstile_token: turnstileToken.value,
    });

    const redirect = typeof route.query.redirect === 'string' ? route.query.redirect : null;
    if (redirect) {
      await router.replace(redirect);
    } else {
      await router.replace(auth.canAccessAdmin ? { name: 'admin.dashboard' } : { name: 'booking' });
    }
  } catch (err) {
    errorMessage.value = err?.message || 'Đăng nhập thất bại. Vui lòng thử lại.';
    turnstileRef.value?.reset();
  } finally {
    submitting.value = false;
  }
}
</script>
