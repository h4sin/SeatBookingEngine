import http from 'k6/http';
import crypto from 'k6/crypto';
import { check } from 'k6';
import { Counter } from 'k6/metrics';

const fixture = JSON.parse(open('./k6-fixture.json'));

const processedCount = new Counter('webhook_processed');
const duplicateCount = new Counter('webhook_duplicate_ignored');
const failedCount = new Counter('webhook_failed');

export const options = {
  scenarios: {
    duplicate_webhook_storm: {
      executor: 'per-vu-iterations',
      vus: 30,
      iterations: 1,
      maxDuration: '30s',
    },
  },
  thresholds: {
    webhook_processed: ['count==1'],
    webhook_duplicate_ignored: ['count==29'],
    webhook_failed: ['count==0'],
  },
};

export function setup() {
  const token = fixture.tokens[0];
  const headers = {
    'Content-Type': 'application/json',
    Accept: 'application/json',
    Authorization: `Bearer ${token}`,
    'X-Queue-Token': 'k6-webhook-setup',
  };

  // 1. Giữ ghế dành riêng cho bài test Webhook
  const holdRes = http.post(
    `${fixture.base_url}/events/${fixture.event_id}/holds`,
    JSON.stringify({ seat_ids: [fixture.webhook_seat_id] }),
    { headers }
  );

  if (holdRes.status !== 201 && holdRes.status !== 200) {
    throw new Error(`Không tạo được hold trong setup(): ${holdRes.status} ${holdRes.body}`);
  }

  const holdToken = holdRes.json('data.hold_token');

  // 2. Tạo đơn hàng PENDING
  const orderRes = http.post(
    `${fixture.base_url}/orders`,
    JSON.stringify({ hold_token: holdToken }),
    { headers }
  );

  if (orderRes.status !== 201 && orderRes.status !== 200) {
    throw new Error(`Không tạo được order trong setup(): ${orderRes.status} ${orderRes.body}`);
  }

  return {
    orderCode: orderRes.json('data.order_code'),
    amount: orderRes.json('data.total_amount'),
    idempotencyKey: `k6_wh_${Date.now()}`,
  };
}

export default function (data) {
  const rawBody = JSON.stringify({
    idempotency_key: data.idempotencyKey,
    event_type: 'payment.succeeded',
    order_code: data.orderCode,
    amount: data.amount,
  });

  const signature = crypto.hmac('sha256', fixture.webhook_secret, rawBody, 'hex');

  const res = http.post(`${fixture.base_url}/webhooks/payment`, rawBody, {
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
      'X-Webhook-Signature': signature,
    },
  });

  const status = res.status === 200 ? res.json('data.status') : null;

  if (status === 'PROCESSED') {
    processedCount.add(1);
  } else if (status === 'DUPLICATE_IGNORED') {
    duplicateCount.add(1);
  } else {
    failedCount.add(1);
    console.error(`VU ${__VU} unexpected status=${res.status} body=${res.body}`);
  }

  check(res, {
    'HTTP 200': (r) => r.status === 200,
    'PROCESSED or DUPLICATE_IGNORED': () =>
      status === 'PROCESSED' || status === 'DUPLICATE_IGNORED',
  });
}
