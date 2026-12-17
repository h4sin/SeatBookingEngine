import { createRouter, createWebHistory } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import { useQueueStore } from '@/stores/queue';

const router = createRouter({
  history: createWebHistory(),
  routes: [
    {
      path: '/',
      redirect: () => {
        const auth = useAuthStore();
        if (!auth.isAuthenticated) return '/login';
        return auth.canAccessAdmin ? '/admin/dashboard' : '/booking';
      },
    },
    {
      path: '/login',
      name: 'login',
      component: () => import('@/views/auth/LoginView.vue'),
      meta: { guestOnly: true },
    },
    {
      path: '/admin',
      component: () => import('@/layout/AdminLayout.vue'),
      meta: { requiresAuth: true, requiresAdmin: true },
      children: [
        {
          path: 'dashboard',
          name: 'admin.dashboard',
          component: () => import('@/views/admin/DashboardView.vue'),
        },
        {
          path: 'events',
          name: 'admin.events',
          component: () => import('@/views/admin/EventsView.vue'),
        },
        {
          path: 'events/:id/seats',
          name: 'admin.event-seats',
          component: () => import('@/views/admin/EventSeatsView.vue'),
        },
        {
          path: 'check-in',
          name: 'admin.checkin',
          component: () => import('@/views/admin/CheckInView.vue'),
        },
      ],
    },
    {
      path: '/waiting-room',
      name: 'waiting-room',
      component: () => import('@/views/WaitingRoomView.vue'),
      meta: { skipQueueGate: true },
    },
    {
      path: '/booking',
      component: () => import('@/layout/BookingLayout.vue'),
      meta: { requiresAuth: true },
      children: [
        {
          path: '',
          name: 'booking',
          component: () => import('@/views/booking/BookingView.vue'),
        },
      ],
    },
    {
      path: '/payment/vnpay-return',
      name: 'payment.vnpay-return',
      component: () => import('@/views/booking/VnPayReturnView.vue'),
    },
    {
      path: '/payment/:orderCode',
      name: 'payment',
      component: () => import('@/views/booking/PaymentView.vue'),
    },
    { path: '/:pathMatch(.*)*', redirect: '/' },
  ],
});

router.beforeEach(async (to) => {
  const auth = useAuthStore();

  if (to.meta.requiresAuth && !auth.isAuthenticated) {
    return { name: 'login', query: { redirect: to.fullPath } };
  }

  if (to.meta.guestOnly && auth.isAuthenticated) {
    return auth.canAccessAdmin ? { name: 'admin.dashboard' } : { name: 'booking' };
  }

  if (to.meta.requiresAdmin && !auth.canAccessAdmin) {
    return { name: 'booking' };
  }

  // Kiểm tra quá tải hệ thống cho mọi link khách hàng (Admin/Staff tự động đi thẳng)
  if (!to.meta.skipQueueGate && !auth.canAccessAdmin) {
    const queue = useQueueStore();
    try {
      const admitted = await queue.checkAccess();
      if (!admitted) {
        return { name: 'waiting-room', query: { redirect: to.fullPath } };
      }
    } catch {
      // Không chặn cứng nếu check tạm lỗi mạng
    }
  }

  return true;
});

export default router;
