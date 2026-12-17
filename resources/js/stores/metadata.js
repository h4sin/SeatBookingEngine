import { ref } from 'vue';
import { defineStore } from 'pinia';
import { http } from '@/services/http';

const FALLBACK_ENUMS = {
  event_status: [
    { value: 'DRAFT', label: 'Nháp', severity: 'secondary' },
    { value: 'ON_SALE', label: 'Đang mở bán', severity: 'success' },
    { value: 'CLOSED', label: 'Đã đóng', severity: 'danger' },
  ],
  seat_status: [
    { value: 'AVAILABLE', label: 'Còn trống', severity: 'success', color: '#22C55E' },
    { value: 'HELD', label: 'Đang giữ chỗ', severity: 'warn', color: '#F59E0B' },
    { value: 'SOLD', label: 'Đã bán', severity: 'danger', color: '#EF4444' },
    { value: 'BLOCKED', label: 'Khóa quản trị', severity: 'secondary', color: '#64748B' },
  ],
};

export const useMetadataStore = defineStore('metadata', () => {
  const loaded = ref(false);
  const booking = ref({ hold_ttl_seconds: 300, max_seats_per_hold: 4, currency: 'VND' });
  const enums = ref({ ...FALLBACK_ENUMS });

  async function load() {
    if (loaded.value) return;
    try {
      const res = await http.get('/metadata');
      const data = res.data.data;
      if (data?.booking) booking.value = data.booking;
      if (data?.enums) enums.value = { ...FALLBACK_ENUMS, ...data.enums };
      loaded.value = true;
    } catch {
      // Giữ fallback để UI vẫn hoạt động
    }
  }

  function getOption(group, value) {
    return (
      (enums.value[group] ?? []).find((item) => item.value === value) ?? {
        value,
        label: value,
        severity: 'secondary',
        color: null,
      }
    );
  }

  return { loaded, booking, enums, load, getOption };
});
