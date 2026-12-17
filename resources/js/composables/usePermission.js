import { useAuthStore } from '@/stores/auth';

export function usePermission() {
  const authStore = useAuthStore();

  const can = (permission) => {
    const roles = authStore.roles ?? authStore.user?.roles ?? [];
    const permissions = authStore.permissions ?? authStore.user?.permissions ?? [];

    if (roles.includes('admin')) return true;
    return permissions.includes(permission);
  };

  const canAny = (permissions = []) => {
    return permissions.some((p) => can(p));
  };

  return { can, canAny };
}
