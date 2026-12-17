# Load testing and the day simulation

Two tools check that the platform holds up before a launch or a big campaign.

- **`php artisan simulate:day`** runs a whole trading day through the real
  domain code on a simulated clock. It checks that every automation fires.
  It needs no servers and is part of the test suite.
- **k6 load tests** (`backend/tests/load/*.js`) put production-like traffic
  on a deployed copy of the platform and check its response times.

## Service levels (SLOs)

| What | Target |
| --- | --- |
| API latency, every endpoint under test | p95 < 300 ms |
| Failed requests (HTTP errors and timeouts) | < 1% |
| Orders accepted without a human tap | ≥ 90% (more auto-accept branches raise it) |
| Placed → accepted | p50 < 60 s |
| Delivered on time (against the promised time) | ≥ 90% |

The k6 scripts enforce the first two as thresholds. k6 exits non-zero when
either is missed. `simulate:day` prints the last three as KPIs. Its pass/fail
covers the automations, not the KPI targets: a deliberately rough simulated
day (late kitchens, a dead phone, an unwatched tablet) will miss them.

## 1. Day simulation

```sh
cd backend
php artisan simulate:day                          # 120 orders, demo company, rolled back
php artisan simulate:day --orders=300 --seed=42   # replay a given day
php artisan simulate:day --orders=60 --keep -v    # keep the data, show every event
```

| Option | Meaning |
| --- | --- |
| `--orders=` | Orders over the day (minimum 10). The order window is 1.5 min per order, from 40 min to 12 h. |
| `--seed=` | Random seed, printed at the start, so a failing day can be replayed. |
| `--company=` | Company id or slug. The default is the demo company `saffron-table` (`php artisan db:seed`). |
| `--dry-run` | The default. The day runs in a database transaction that is rolled back, with an in-memory cache. |
| `--keep` | Commit the day: orders, ratings, alerts and campaign messages stay. Useful for dashboard demos. |

The simulation never runs when `APP_ENV=production`. Push and WhatsApp go to the
log, mail is kept in memory, broadcasts are off and queued work runs inline.
It works on SQLite and PostgreSQL.

### What happens during the day

The day starts at the next lunch service (12:30 local, tomorrow). It moves in
10-second steps, or 60-second steps when nothing is moving. Each service runs
on its production cadence:

- the acceptance monitor and the dispatcher, every step;
- the SLA monitor, every minute;
- the rating-request and welcome triggers, every 5 minutes;
- anomaly detection, every 10 minutes.

Simulated drivers take offers, ride to the branch and deliver with the OTP.
Kitchen tablets accept 20–50 s after an order arrives at manual branches, then
cook and mark orders ready.

On top of normal orders across every brand and branch, the day includes these
scenarios:

- **Overload burst.** The biggest auto-accept branch loses most of its kitchen
  capacity for 25 minutes while a burst of orders lands. Busy mode has to kick
  in, and new quotes have to carry the busy-mode extra minutes.
- **Unattended tablet.** Nobody answers one branch's tablet. The order is
  escalated to the manager, then rerouted to a sister branch, or cancelled with
  an apology voucher.
- **Rejections and cancellations.** One branch rejects some orders as out of
  stock. Some customers cancel before acceptance.
- **Dead phone.** A driver on the way to the branch stops reporting. The
  dispatcher has to take the trip back and hand it to another driver.
- **Late kitchens.** Some orders are ready 12–18 minutes late. The SLA alert
  must fire, and the on-time KPI shows the cost.
- **Ratings.** About half of customers rate 10 minutes after delivery, and the
  first rating is 2 stars. That triggers the low-rating alert.

### The checklist

| Check | Passes when |
| --- | --- |
| Auto-accept | An order went straight to the kitchen (system actor). |
| Auto-dispatch | Every delivered delivery order rode on a dispatcher trip, with no manual step. |
| Acceptance escalation | An unaccepted order reached the branch manager. |
| Unaccepted reroute or apology | The order was rerouted, or cancelled with an apology. |
| Busy mode under load | The overload guard switched the burst branch to busy, and orders quoted while it was busy carry the extra minutes. |
| Driver reassignment | The silent driver's trip was withdrawn (`driver_offline`) and delivered by someone else. |
| Late-order SLA alerts | A late order raised an SLA alert. |
| Control tower alerts | HQ's control tower recorded alerts for the day. |
| Anomaly detection run | The detector ran without errors (it raises nothing on a healthy day). |
| Marketing triggers | Rating-request and welcome triggers reached the simulated customers. |
| Loyalty points on delivery | Delivered orders earned points. |
| Rejections and cancellations | Both were recorded. |
| Ratings and low-rating alert | Ratings came in and the poor one alerted the manager. |
| Every order finished | Every order reached a final state. |

The command exits with code 1 if any check fails. `tests/Feature/Performance/SimulateDayTest.php`
runs a 12-order day in CI and requires every check to pass.

## 2. k6 load tests

### Prerequisites

- [k6](https://k6.io/docs/get-started/installation/) on the machine that
  generates the load. Use a separate box, not the app server.
- A **staging** copy of the platform with production-sized infrastructure:
  - the same PHP-FPM/Octane worker count;
  - PostgreSQL + PostGIS;
  - Redis for the cache, queue and driver GEO index;
  - Horizon running.
- Rate limits are per user (`api` 180/min, `quote` 60/min, checkout 10/min).
  The scripts stay under them with one account per virtual user. Do not put
  every virtual user on one token.

### Prepare the accounts

On the staging server:

```sh
cd backend
php artisan loadtest:prepare --customers=500 --drivers=300
```

This creates `Load Customer N` (`+96650996NNNN`) and `Load Driver N`
(`+96650995NNNN`) in the demo company. To use a different company, pass
`--company=slug`. Drivers are put on shift near the branches.

Each customer also gets a delivery target: a point inside a branch zone and
a cart that can actually be ordered. The tokens and targets are written to
`storage/app/loadtest/tokens.json`. The file is mode 0600; copy it to the k6
machine. The command is safe to re-run: it reuses the accounts and revokes
their earlier load-test tokens.

The command refuses to run when `APP_ENV=production`. `--force` exists only
for a staging copy that runs with production settings. Never point the load
tests at the live platform: they place real orders that branches would see.

### Run

```sh
cd backend
k6 run -e BASE_URL=https://staging.example.com tests/load/orders.js
k6 run -e BASE_URL=https://staging.example.com tests/load/drivers.js
```

Run both at once (two terminals) for the full picture.

| Variable | Script | Default | Meaning |
| --- | --- | --- | --- |
| `BASE_URL` | both | required | Staging origin, no trailing `/api`. |
| `TOKENS_FILE` | both | `../../storage/app/loadtest/tokens.json` | Output of `loadtest:prepare`, relative to the script. |
| `VUS` | both | 500 / 300 | Concurrent customers / drivers. |
| `DURATION` | both | `10m` | Time at full load. `orders.js` adds a 1-minute ramp-up and a 30-second ramp-down. |
| `POLLS`, `POLL_SECONDS` | orders | `12`, `5` | How long and how often a customer watches the tracking screen. |
| `INTERVAL_SECONDS` | drivers | `5` | Location ping interval. |

**orders.js**: each virtual user is one customer, and repeats this loop:

1. Ask for 2 quotes (`POST /api/v1/orders/quote`).
2. Place the order (`POST /api/v1/orders` with an `Idempotency-Key`).
3. Poll it every 5 s (`GET /api/v1/orders/{code}`).
4. Wait before the next order.

**drivers.js**: each virtual user is one driver on shift, posting a location
every 5 s (`POST /api/v1/driver/locations`). At 300 drivers that is about
60 requests per second of writes.

### Reading the results

k6 prints a summary at the end. Per-step trends (`quote_duration`,
`place_order_duration`, `track_duration`, `location_duration`) show where the
time goes. A `✗` next to a threshold means that SLO was missed, and k6 exits
with code 99.

When an SLO is missed, look in this order:

1. **Laravel Pulse / Horizon.** Check for slow queries and growing queue wait
   times.
2. **PostgreSQL.** In `pg_stat_statements`, check the top statements by total
   time. Phase 9 added composite indexes for the hot paths: order lists,
   tracking, dispatch, SLA and marketing audiences. A sequential scan on
   `orders`, `drivers` or `notification_logs` means one is missing.
3. **Cache.** The storefront, menus and settings are cached per menu version.
   A low hit rate means the menu is being edited during the test, or the cache
   is not Redis.
4. **Workers.** Check PHP-FPM `max_children`, or the Octane worker count,
   against CPU.

Delete the orders the run created before opening staging to testers. Their
idempotency keys are not prefixed, but every one belongs to a `Load Customer`.
