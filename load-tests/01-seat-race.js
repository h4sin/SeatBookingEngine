import http from 'k6/http';
import { check } from 'k6';
import { Counter } from 'k6/metrics';

const fixture = JSON.parse(open('./k6-fixture.json'));
const VUS = fixture.tokens.length;

const holdSuccess = new Counter('seat_hold_success');
const holdConflict = new Counter('seat_hold_conflict');
const holdUnexpected = new Counter('seat_hold_unexpected');

export const options = {
  scenarios: {
    race_single_seat: {
      executor: 'per-vu-iterations',
      vus: VUS,
      iterations: 1,
      maxDuration: '30s',
    },
  },
  thresholds: {
    // Bắt buộc đúng 1 người thắng và 0 lỗi bất thường (500 / 429)
    seat_hold_success: ['count==1'],
    seat_hold_conflict: [`count==${VUS - 1}`],
    seat_hold_unexpected: ['count==0'],
  },
};

export default function () {
  const token = fixture.tokens[__VU - 1];
  const url = `${fixture.base_url}/events/${fixture.event_id}/holds`;

  const payload = JSON.stringify({
    seat_ids: [fixture.race_seat_id],
  });

  const res = http.post(url, payload, {
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
      Authorization: `Bearer ${token}`,
      'X-Queue-Token': `k6-race-vu-${__VU}`,
    },
  });

  if (res.status === 201 || res.status === 200) {
    holdSuccess.add(1);
  } else if (res.status === 409) {
    holdConflict.add(1);
  } else {
    holdUnexpected.add(1);
    console.error(`VU ${__VU} unexpected status=${res.status} body=${res.body}`);
  }

  check(res, {
    'status is 201 (winner) or 409 (conflict)': (r) => r.status === 201 || r.status === 409,
  });

  if (__VU === 1) {
    console.log(`VU 1 response: status=${res.status} body=${res.body}`);
  }
}
