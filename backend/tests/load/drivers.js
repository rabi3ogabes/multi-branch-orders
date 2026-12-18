// k6 load test: drivers on shift posting their location every 5 seconds.
//
//   php artisan loadtest:prepare --customers=500 --drivers=300
//   k6 run -e BASE_URL=https://staging.example.com tests/load/drivers.js
//
// Env: BASE_URL (required), TOKENS_FILE (default ../../storage/app/loadtest/tokens.json,
// relative to this script), VUS (default 300 = one per prepared driver),
// DURATION (default 10m), INTERVAL_SECONDS (default 5).
// See docs/load-testing.md for the SLOs these thresholds encode.
import http from 'k6/http';
import { check, sleep } from 'k6';
import { SharedArray } from 'k6/data';
import { Trend } from 'k6/metrics';
import exec from 'k6/execution';

const BASE_URL = (__ENV.BASE_URL || '').replace(/\/+$/, '');
if (!BASE_URL) {
  throw new Error('Set BASE_URL, e.g. k6 run -e BASE_URL=https://staging.example.com tests/load/drivers.js');
}
const TOKENS_FILE = __ENV.TOKENS_FILE || '../../storage/app/loadtest/tokens.json';
const INTERVAL = parseFloat(__ENV.INTERVAL_SECONDS || '5');

const drivers = new SharedArray('drivers', () => {
  const list = JSON.parse(open(TOKENS_FILE)).drivers;
  if (!list || list.length === 0) {
    throw new Error(`No drivers in ${TOKENS_FILE}: run php artisan loadtest:prepare first`);
  }
  return list;
});
const VUS = parseInt(__ENV.VUS || String(Math.min(300, drivers.length)), 10);

const locationTime = new Trend('location_duration', true);

export const options = {
  scenarios: {
    drivers: {
      executor: 'constant-vus',
      vus: VUS,
      duration: __ENV.DURATION || '10m',
    },
  },
  thresholds: {
    http_req_failed: ['rate<0.01'],
    http_req_duration: ['p(95)<300'],
    location_duration: ['p(95)<300'],
  },
};

// Each VU is one driver, wandering ~10 m per ping from where it was placed.
const state = {};

export default function () {
  const driver = drivers[(exec.vu.idInTest - 1) % drivers.length];
  const me = (state[exec.vu.idInTest] ||= { lat: driver.lat, lng: driver.lng, heading: Math.floor(Math.random() * 360) });
  me.heading = (me.heading + Math.floor(Math.random() * 40) - 20 + 360) % 360;
  const rad = (me.heading * Math.PI) / 180;
  me.lat += (0.01 / 110.574) * Math.cos(rad);
  me.lng += (0.01 / (111.32 * Math.cos((me.lat * Math.PI) / 180))) * Math.sin(rad);

  const res = http.post(
    `${BASE_URL}/api/v1/driver/locations`,
    JSON.stringify({
      points: [{
        lat: Number(me.lat.toFixed(6)),
        lng: Number(me.lng.toFixed(6)),
        accuracy: 8,
        speed: 25,
        heading: me.heading,
        battery: 80,
        recorded_at: new Date().toISOString(),
      }],
    }),
    {
      headers: { Authorization: `Bearer ${driver.token}`, Accept: 'application/json', 'Content-Type': 'application/json' },
      tags: { name: 'driver_location' },
    },
  );
  locationTime.add(res.timings.duration);
  check(res, { 'location 200': (r) => r.status === 200 });

  sleep(INTERVAL);
}
