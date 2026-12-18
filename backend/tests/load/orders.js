// k6 load test: customers quoting, ordering and following their order.
//
//   php artisan loadtest:prepare --customers=500 --drivers=300
//   k6 run -e BASE_URL=https://staging.example.com tests/load/orders.js
//
// Env: BASE_URL (required), TOKENS_FILE (default ../../storage/app/loadtest/tokens.json,
// relative to this script), VUS (default 500), DURATION (default 10m),
// POLLS (tracking polls per order, default 12), POLL_SECONDS (default 5).
// See docs/load-testing.md for the SLOs these thresholds encode.
import http from 'k6/http';
import { check, sleep } from 'k6';
import { SharedArray } from 'k6/data';
import { Counter, Trend } from 'k6/metrics';
import exec from 'k6/execution';

const BASE_URL = (__ENV.BASE_URL || '').replace(/\/+$/, '');
if (!BASE_URL) {
  throw new Error('Set BASE_URL, e.g. k6 run -e BASE_URL=https://staging.example.com tests/load/orders.js');
}
const TOKENS_FILE = __ENV.TOKENS_FILE || '../../storage/app/loadtest/tokens.json';
const VUS = parseInt(__ENV.VUS || '500', 10);
const POLLS = parseInt(__ENV.POLLS || '12', 10);
const POLL_SECONDS = parseFloat(__ENV.POLL_SECONDS || '5');

const customers = new SharedArray('customers', () => {
  const list = JSON.parse(open(TOKENS_FILE)).customers;
  if (!list || list.length === 0) {
    throw new Error(`No customers in ${TOKENS_FILE}: run php artisan loadtest:prepare first`);
  }
  return list;
});

const quoteTime = new Trend('quote_duration', true);
const placeTime = new Trend('place_order_duration', true);
const trackTime = new Trend('track_duration', true);
const ordersPlaced = new Counter('orders_placed');

export const options = {
  scenarios: {
    customers: {
      executor: 'ramping-vus',
      startVUs: 0,
      stages: [
        { duration: '1m', target: VUS },
        { duration: __ENV.DURATION || '10m', target: VUS },
        { duration: '30s', target: 0 },
      ],
      gracefulRampDown: '30s',
    },
  },
  thresholds: {
    http_req_failed: ['rate<0.01'],
    http_req_duration: ['p(95)<300'],
    quote_duration: ['p(95)<300'],
    place_order_duration: ['p(95)<300'],
    track_duration: ['p(95)<300'],
  },
};

function uuid() {
  return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
    const r = (Math.random() * 16) | 0;
    return (c === 'x' ? r : (r & 0x3) | 0x8).toString(16);
  });
}

export default function () {
  // One account per VU, so per-user rate limits apply as they would in real life.
  const customer = customers[(exec.vu.idInTest - 1) % customers.length];
  const headers = {
    Authorization: `Bearer ${customer.token}`,
    Accept: 'application/json',
    'Content-Type': 'application/json',
    'Accept-Language': Math.random() < 0.3 ? 'ar' : 'en',
  };
  const cart = {
    brand_id: customer.target.brand_id,
    type: 'delivery',
    lat: customer.target.lat,
    lng: customer.target.lng,
    items: customer.target.items,
  };

  // 1. The cart screen asks for a quote a couple of times while the customer edits.
  for (let i = 0; i < 2; i++) {
    const quote = http.post(`${BASE_URL}/api/v1/orders/quote`, JSON.stringify(cart), { headers, tags: { name: 'quote' } });
    quoteTime.add(quote.timings.duration);
    check(quote, { 'quote 200': (r) => r.status === 200 });
    sleep(1 + Math.random() * 2);
  }

  // 2. Checkout.
  const placed = http.post(
    `${BASE_URL}/api/v1/orders`,
    JSON.stringify({
      ...cart,
      payment_method: 'cash',
      address: { label: 'Load test', street: 'Load Test St', building: '1', directions: 'k6' },
    }),
    { headers: { ...headers, 'Idempotency-Key': uuid() }, tags: { name: 'place_order' } },
  );
  placeTime.add(placed.timings.duration);
  const ok = check(placed, { 'order 201': (r) => r.status === 201 });
  if (!ok) {
    sleep(5);
    return;
  }
  ordersPlaced.add(1);
  const code = placed.json('data.code');

  // 3. The tracking screen polls the order.
  for (let i = 0; i < POLLS; i++) {
    sleep(POLL_SECONDS);
    const track = http.get(`${BASE_URL}/api/v1/orders/${code}`, { headers, tags: { name: 'track' } });
    trackTime.add(track.timings.duration);
    check(track, { 'track 200': (r) => r.status === 200 });
  }

  // 4. Some time before the next order (stays under the 10 orders/min checkout limit).
  sleep(5 + Math.random() * 10);
}
