import http from 'k6/http';
import { check } from 'k6';
import { Counter } from 'k6/metrics';

const fixture = JSON.parse(open('./k6-fixture.json'));
const MAX_ACTIVE = Number(__ENV.MAX_ACTIVE || 10);
const TOTAL_VISITORS = 100;

const admittedCount = new Counter('queue_admitted');
const waitingCount = new Counter('queue_waiting');
const errorCount = new Counter('queue_errors');

export const options = {
  scenarios: {
    waiting_room_burst: {
      executor: 'per-vu-iterations',
      vus: TOTAL_VISITORS,
      iterations: 1,
      maxDuration: '30s',
    },
  },
  thresholds: {
    queue_admitted: [`count==${MAX_ACTIVE}`],
    queue_waiting: [`count==${TOTAL_VISITORS - MAX_ACTIVE}`],
    queue_errors: ['count==0'],
    http_req_duration: ['p(95)<500'],
  },
};

export default function () {
  const res = http.post(`${fixture.base_url}/queue/check`, null, {
    headers: {
      Accept: 'application/json',
      'X-Queue-Token': `k6-visitor-${Date.now()}-${__VU}`,
    },
  });

  if (res.status !== 200) {
    errorCount.add(1);
    console.error(`VU ${__VU} status=${res.status} body=${res.body}`);
    return;
  }

  const queueStatus = res.json('data.status');
  if (queueStatus === 'ADMITTED') {
    admittedCount.add(1);
  } else if (queueStatus === 'WAITING') {
    waitingCount.add(1);
  } else {
    errorCount.add(1);
  }

  check(res, {
    'HTTP 200': (r) => r.status === 200,
    'valid queue state': () => queueStatus === 'ADMITTED' || queueStatus === 'WAITING',
  });
}
