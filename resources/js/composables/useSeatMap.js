import { computed, onUnmounted, ref } from 'vue';
import { http } from '@/services/http';
import { echo } from '@/services/echo';
import { useCountdown } from './useCountdown';

export function useSeatMap(onNotify) {
  const eventMeta = ref(null);
  const ticketTiers = ref([]);
  const seats = ref([]);
  const selectedSeatIds = ref([]);
  const activeHold = ref(null);
  const loading = ref(false);
  const submitting = ref(false);

  let subscribedEventId = null;

  const countdown = useCountdown(() => {
    if (activeHold.value) {
      clearSavedHoldToken(activeHold.value.event_id);
      activeHold.value = null;
      onNotify?.('warn', 'Hết thời gian giữ chỗ, ghế đã được giải phóng.');
    }
  });

  const tierMap = computed(() => {
    const map = new Map();
    for (const tier of ticketTiers.value) {
      map.set(tier.id, tier);
    }
    return map;
  });

  const activeHoldSeatIds = computed(() => new Set(activeHold.value?.seats.map((s) => s.id) ?? []));

  const selectedSeats = computed(() =>
    seats.value.filter((seat) => selectedSeatIds.value.includes(seat.id))
  );

  const selectedTotalAmount = computed(() =>
    selectedSeats.value.reduce(
      (sum, seat) => sum + (tierMap.value.get(seat.ticket_tier_id)?.price ?? 0),
      0
    )
  );

  const groupedZones = computed(() => {
    const zones = new Map();
    for (const seat of seats.value) {
      if (!zones.has(seat.zone)) zones.set(seat.zone, new Map());
      const rows = zones.get(seat.zone);
      if (!rows.has(seat.row_label)) rows.set(seat.row_label, []);
      rows.get(seat.row_label).push(seat);
    }

    return Array.from(zones.entries()).map(([zone, rowsMap]) => ({
      zone,
      rows: Array.from(rowsMap.entries()).map(([rowLabel, rowSeats]) => ({
        rowLabel,
        seats: [...rowSeats].sort((a, b) => a.grid_x - b.grid_x),
      })),
    }));
  });

  function holdStorageKey(eventId) {
    return `sb_active_hold_${eventId}`;
  }

  function clearSavedHoldToken(eventId) {
    sessionStorage.removeItem(holdStorageKey(eventId));
  }

  async function restoreActiveHold(eventId) {
    const savedToken = sessionStorage.getItem(holdStorageKey(eventId));
    if (!savedToken) return;

    try {
      const res = await http.get(`/holds/${savedToken}`);
      const hold = res.data.data;
      if (hold.status === 'ACTIVE' && hold.remaining_seconds > 0) {
        activeHold.value = hold;
        countdown.start(hold.remaining_seconds);
      } else {
        clearSavedHoldToken(eventId);
      }
    } catch {
      clearSavedHoldToken(eventId);
    }
  }

  async function loadSeatsBySlug(slug) {
    loading.value = true;
    selectedSeatIds.value = [];
    activeHold.value = null;
    countdown.reset();

    try {
      const res = await http.get(`/events/${slug}/seats`);
      const data = res.data.data;
      eventMeta.value = data.event;
      ticketTiers.value = data.ticket_tiers;
      seats.value = data.seats;

      subscribeRealtime(data.event.id);
      await restoreActiveHold(data.event.id);
    } finally {
      loading.value = false;
    }
  }

  function subscribeRealtime(eventId) {
    if (subscribedEventId === eventId) return;
    unsubscribeRealtime();
    subscribedEventId = eventId;

    echo.channel(`event.${eventId}`).listen('.seats.updated', (payload) => {
      const updatedSet = new Set(payload.seat_ids);

      seats.value = seats.value.map((seat) =>
        updatedSet.has(seat.id)
          ? { ...seat, status: payload.status, held_until: payload.held_until }
          : seat
      );

      if (payload.status !== 'AVAILABLE') {
        const takenCodes = [];
        selectedSeatIds.value = selectedSeatIds.value.filter((id) => {
          if (updatedSet.has(id) && !activeHoldSeatIds.value.has(id)) {
            const found = seats.value.find((s) => s.id === id);
            if (found) takenCodes.push(found.seat_code);
            return false;
          }
          return true;
        });

        if (takenCodes.length > 0) {
          onNotify?.('warn', `Ghế ${takenCodes.join(', ')} vừa được người khác giữ chỗ.`);
        }
      }
    });
  }

  function unsubscribeRealtime() {
    if (subscribedEventId !== null) {
      echo.leaveChannel(`event.${subscribedEventId}`);
      subscribedEventId = null;
    }
  }

  function toggleSeat(seat) {
    if (activeHold.value) {
      onNotify?.('info', 'Hãy hủy phiên giữ chỗ hiện tại trước khi đổi ghế.');
      return;
    }
    if (seat.status !== 'AVAILABLE') return;

    const idx = selectedSeatIds.value.indexOf(seat.id);
    if (idx >= 0) {
      selectedSeatIds.value.splice(idx, 1);
      return;
    }

    const limit = eventMeta.value?.max_seats_per_hold ?? 4;
    if (selectedSeatIds.value.length >= limit) {
      onNotify?.('warn', `Bạn chỉ được chọn tối đa ${limit} ghế mỗi lần giữ.`);
      return;
    }

    selectedSeatIds.value.push(seat.id);
  }

  async function holdSelectedSeats() {
    if (!eventMeta.value || selectedSeatIds.value.length === 0) return null;

    submitting.value = true;
    try {
      const res = await http.post(`/events/${eventMeta.value.id}/holds`, {
        seat_ids: selectedSeatIds.value,
      });
      const hold = res.data.data;
      activeHold.value = hold;
      selectedSeatIds.value = [];
      sessionStorage.setItem(holdStorageKey(eventMeta.value.id), hold.hold_token);
      countdown.start(hold.remaining_seconds);
      onNotify?.('success', 'Giữ chỗ thành công! Vui lòng thanh toán trước khi hết giờ.');
      return hold;
    } catch (err) {
      if (err?.status === 409) {
        const conflictIds = err?.errors?.conflict_seat_ids ?? [];
        if (conflictIds.length > 0) {
          const conflictSet = new Set(conflictIds);
          selectedSeatIds.value = selectedSeatIds.value.filter((id) => !conflictSet.has(id));
        }
        onNotify?.('error', err?.message || 'Ghế bạn chọn vừa có người giữ trước.');
      } else if (err?.status === 429) {
        onNotify?.(
          'warn',
          err?.message || 'Bạn thao tác quá nhanh, vui lòng thử lại sau vài giây.'
        );
      } else {
        onNotify?.('error', err?.message || 'Không thể giữ chỗ lúc này.');
      }
      return null;
    } finally {
      submitting.value = false;
    }
  }

  async function releaseCurrentHold() {
    if (!activeHold.value) return;

    submitting.value = true;
    try {
      const eventId = activeHold.value.event_id;
      await http.delete(`/holds/${activeHold.value.hold_token}`);
      clearSavedHoldToken(eventId);
      activeHold.value = null;
      countdown.reset();
      onNotify?.('info', 'Đã hủy giữ chỗ và giải phóng ghế.');
    } catch (err) {
      onNotify?.('error', err?.message || 'Không thể hủy giữ chỗ.');
    } finally {
      submitting.value = false;
    }
  }

  onUnmounted(unsubscribeRealtime);

  return {
    eventMeta,
    ticketTiers,
    tierMap,
    seats,
    groupedZones,
    selectedSeatIds,
    selectedSeats,
    selectedTotalAmount,
    activeHold,
    activeHoldSeatIds,
    countdown,
    loading,
    submitting,
    loadSeatsBySlug,
    toggleSeat,
    holdSelectedSeats,
    releaseCurrentHold,
  };
}
