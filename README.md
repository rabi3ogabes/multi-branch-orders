# Multi-Brand Food Ordering Platform

One company, many restaurant brands, many branches, one shared driver fleet.
Orders flow end to end with no manual dispatching.

| Part | Path | Stack |
|---|---|---|
| API, admin panel, automation engine | [`backend/`](backend) | Laravel 13, PostgreSQL + PostGIS, Redis, Reverb, Horizon, Filament |
| Restaurant app (tablet first) | [`apps/restaurant/`](apps/restaurant) | Flutter |
| Driver app | [`apps/driver/`](apps/driver) | Flutter |
| Customer ordering (PWA first) | [`apps/customer/`](apps/customer) | Flutter web |
| Design system + gallery | [`packages/ui_kit/`](packages/ui_kit) | Flutter |
| Shared foundations | [`packages/core/`](packages/core) | Dart: env, API client, realtime, push, i18n |

The full product plan and the build prompts for each phase are in [MASTER_PROMPT.md](MASTER_PROMPT.md).

---

## 1. Requirements

- **PHP 8.3+** with `pdo_pgsql`, `intl`, `zip`, `bcmath`, plus Composer 2
- **Docker Desktop**, for PostgreSQL/PostGIS, Redis and Mailpit
- **Flutter (stable, Dart 3.9+)** and Melos: `dart pub global activate melos`
- Node 20+ (only for Filament asset builds)

## 2. Start the backend

```bash
docker compose up -d                  # postgres+postgis :5432, redis :6379, mailpit :8025
cd backend
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed
php artisan serve                     # http://localhost:8000
php artisan reverb:start              # websockets on :8080 (second terminal)
php artisan schedule:work             # automations, e.g. unaccepted-order escalation (third terminal)
```

In production, one cron line runs the scheduler: `* * * * * php artisan schedule:run`.
Small checks that run every minute or more often (`App\Domain\Shared\Scheduling\InProcess`) share that
one PHP process, so looking for drivers every 10 s costs almost no CPU. Deploys run
`schedule:interrupt`, so a scheduler still on the old code stops at once and cron starts the new one.

Check it: `curl http://localhost:8000/api/v1/health` should return `{"status":"ok",...}`.

`--seed` loads a demo company: three brands (Burger House, Pizza Roma, Sushi Kumo), six
Riyadh branches with delivery zones, full Arabic/English menus and one user per role. The
demo sign-ins are in [`backend/database/seeders/README.md`](backend/database/seeders/README.md).
For local sign-in without reading logs, set `OTP_FIXED_CODE=123456` in `backend/.env`
(ignored in production).

- **Admin panel**: http://localhost:8000/admin (brands, branches with zone map and hours,
  menu builder, users and roles, automation settings). Each role only sees its own brands
  and branches.
- **API reference**: [`docs/openapi.yaml`](docs/openapi.yaml). Open it in any OpenAPI viewer.

### Try an order end to end

With the demo data seeded, sign in as the demo customer (see the seeder README) and:

1. `POST /api/v1/orders/quote` with a brand, a pin inside a zone and a cart. The answer names
   the branch, the price and the ETA, or a clear reason (`outside_zone`, `closed`, `items`...).
2. `POST /api/v1/orders` with the same body plus `payment_method` and an `Idempotency-Key`
   header. The order is `pending_acceptance` (or `accepted` at an auto-accept branch).
3. Sign in as that branch's staff: `GET /api/v1/branches/{id}/orders`, then
   `POST /api/v1/orders/{code}/status` with `accepted`, `preparing`, `ready`.
4. `GET /api/v1/orders/{code}` as the customer shows the timeline. With `schedule:work`
   running, an order nobody accepts re-alarms at 60 s, alerts the manager at 120 s and moves
   to a sister branch at 180 s (all configurable per brand in **Automation settings**).

### Restaurant app endpoints (Phase 3)

The tablet app uses `GET /staff/branches` (branch picker), `GET /branches/{id}/orders` (live
board) and `/orders/history`, `POST /orders/{code}/status` (with optional `prep_minutes` on
accept), `POST /branches/{id}/controls` (busy / pause / close for today / open; close is
managers only), `GET|POST /branches/{id}/stock` (sold out until tomorrow or until switched
back), `GET /branches/{id}/kpis` and `/cash-summary`. Shapes: `docs/phase3-restaurant-contract.md`
and `docs/openapi.yaml`. All need a restaurant-app token (`403` otherwise) and answer `404` for
another branch.

New orders, escalations and cancellations reach the tablets as high-priority FCM data pushes
(queued, so run a queue worker). Choose the sender with `PUSH_DRIVER`:

| `PUSH_DRIVER` | What it does |
|---|---|
| `log` (default) | Writes each push to the log. Dev and tests. |
| `fcm` | Firebase HTTP v1. Set `FCM_PROJECT_ID` and `FCM_CREDENTIALS` (path to the service-account JSON, kept outside the repo). |

Card payments use a sandbox gateway that approves every card (`PAYMENT_CARD_DRIVER=sandbox`,
refused in production). Set it empty to offer cash only until a local gateway is wired in.

> **PostGIS:** the first migration runs `CREATE EXTENSION postgis`, which needs a
> superuser (true for the Docker image). On a managed server, have the DBA enable the
> extension once before `php artisan migrate`.

> **Windows note:** Horizon needs the `pcntl` extension, which PHP on Windows doesn't have.
> Locally, use `php artisan queue:work`. Horizon runs on the Linux server.

Backend quality gates:

```bash
vendor/bin/pest        # tests (in-memory SQLite locally; CI also runs them on PostgreSQL+PostGIS)
vendor/bin/phpstan     # static analysis (level 8)
vendor/bin/pint        # code style
```

To run the tests on PostgreSQL locally, with `docker compose up -d` running:

```bash
docker compose exec postgres createdb -U multibrand multibrand_test
DB_CONNECTION=pgsql DB_DATABASE=multibrand_test vendor/bin/pest
```

### Driver dispatch (Phase 4)

Once the kitchen is close to done, the backend finds a driver on its own. Every 10 s
`dispatch:tick` (run by `schedule:work`, or cron in production):

1. **Plans just in time.** A delivery order joins a trip at
   `ready_at − median driver ETA − arrival_buffer`, so the driver reaches the counter as the
   food does. Orders from one branch, ready within 5 minutes of each other, heading the same
   way (within 25°) and within the detour limit, share a trip (at most 3).
2. **Offers one driver at a time.** Online drivers within the search radius are scored on
   ETA, current load, time since their last order (fairness), rating and heading. The best one
   gets a 30 s offer on the driver app (push and `private-driver.{userId}`). A decline or a
   timeout goes straight to the next driver; every 3 misses widen the radius. Drivers over
   their cash limit don't get cash trips.
3. **Watches the trip.** A driver silent for 90 s, or not getting closer to the branch for
   4 minutes, loses the trip and it is offered again. After pickup it is never taken away:
   HQ gets a `dispatch.alert` on `private-dispatch.{companyId}` instead. A trip nobody takes
   within 5 minutes also alerts HQ.

Delivery needs the customer's 4-digit code (5 wrong tries lock it for 10 minutes) or a door
photo. Cash orders record the amount collected in the driver's cash ledger; HQ reconciles it
per shift. Trip pay is `base + per_km × km + per_extra_order × (orders − 1)`, plus a peak
bonus in the branch's local peak hours. All of it is set per brand or branch in
**Automation settings** (Drivers and Driver pay groups).

Driver live positions use Redis GEO sets (`DISPATCH_LOCATOR=redis`, the default). Without
Redis, `DISPATCH_LOCATOR=database` searches the `drivers` table instead (tests use it).

See it work, no clicks needed (finishes in seconds on a simulated clock):

```bash
php artisan dispatch:demo     # one order from checkout to delivered by a simulated driver
```

On SQLite without Redis: `CACHE_STORE=array QUEUE_CONNECTION=sync BROADCAST_CONNECTION=null
DISPATCH_LOCATOR=database php artisan dispatch:demo`.

To load-test with live orders, run simulated drivers next to `schedule:work`:

```bash
php artisan dispatch:simulate --drivers=10 --seconds=600 --speed=8
```

The driver app endpoints are `GET /driver/me`, `POST /driver/status`, `POST /driver/locations`,
`GET /driver/offers/current`, `POST /driver/offers/{id}/accept|decline`,
`GET /driver/trips/current`, `POST /driver/trips/{id}/arrived-branch|pickup`,
`POST /driver/orders/{code}/arrived|deliver|fail`, `GET /driver/earnings|shifts|cash`. Shapes:
`docs/phase4-driver-contract.md` and `docs/openapi.yaml`. All need a driver-app token and a
driver account (`403` otherwise); another driver's trip or order answers `404`. The demo
drivers (`+97455000005`, `+97455000006`) start offline near Burger House West Bay.

### Customer web app (Phase 5)

The customer app is a Flutter web PWA served behind a Laravel SEO shell:
- `/` lists the brands that deliver to your location.
- `/b/{slug}` is a brand storefront, rendered on the server with menu, OG and JSON-LD.
- `/t/{code}?k=…` is live tracking, a link you can share.
- `/orders`, `/wallet` and `/account` are the signed-in pages.
- `/sitemap.xml` and `/robots.txt` are generated.

Deploy: run `flutter build web --release` in `apps/customer`, then copy `build/web/*` except
`index.html` into `backend/public/`. Details and web push setup: `docs/phase5-web-shell.md`.

New API: `GET /foodcourt`, `GET /brands/{slug}/storefront`, `GET /track/{code}?k=`,
`POST /orders/{code}/reorder|rating`, `GET /me/loyalty`, `PATCH /me`; quote and checkout take
`points` and `referral_code`. Points are earned on delivery and redeemed at checkout up to a cap.
A referral pays both customers once the first order is delivered. All of it is configurable in
**Automation settings** (Loyalty group). Shapes: `docs/phase5-customer-contract.md`.

### Notifications and WhatsApp (Phase 6)

Every message goes through one router that picks the cheapest channel that reaches the person:
the live in-app update (free), then push, then WhatsApp, then email. Each attempt, and each channel
skipped, is written to the notification log with its cost; the **Notification costs** page in the
admin panel sums it up. WhatsApp is used only inside the free customer service window (24 h after
the customer's last message, 72 h after a click-to-WhatsApp ad) unless a paid send is switched on
in **Automation settings** (Notifications group), which is off by default.

- Customers get order updates (accepted, on the way, delivered, ready, cancelled) and choose their
  channels at `GET|PUT /api/v1/me/notification-preferences`.
- Managers get alerts for unaccepted orders and orders past their ready time, plus a daily summary
  at the branch's local time.
- On WhatsApp, a customer who says "Hi" or scans a brand QR gets the brand list and a one-time
  ordering link (30 minutes) that signs them in at `/wa/{token}`. STOP and START work in Arabic
  and English.

The scheduler runs `notifications:watch-sla`, `notifications:daily-summaries`,
`notifications:prune-devices` and `whatsapp:sync-templates`. Locally `WHATSAPP_DRIVER=log` and
`PUSH_DRIVER=log` write messages to the log. Meta setup, webhook and templates:
`docs/whatsapp.md`.

### Marketing autopilot and loyalty (Phase 7)

Campaigns run on their own. Each has a company default that a brand can customise in the admin
panel (**Campaigns**): switch on/off, wording in Arabic and English, reward and cool-off.

| Campaign | When it fires |
|---|---|
| Welcome | After the first delivered order, with the referral code |
| Abandoned cart | A saved cart left for 30 minutes |
| Rating request | 20 minutes after delivery; 5★ invites a Google review, 3★ or lower alerts the manager and sends an apology coupon |
| Win-back | No order for 14, 30 and 60 days, with a bigger offer each time |
| Birthday | On the day, with bonus points |
| Cross-brand | After 3 orders from one brand, an offer to try another |
| Points expiring | 7 days before points expire |
| Idle capacity | A branch under 30% load for 20 minutes, a short offer to customers in its zone |
| Moments | Lunch, late night and rainy days (weather from Open-Meteo, no key) |

Every message goes through one sender that enforces dedupe, cool-off, quiet hours (messages wait
until they end), the weekly cap and opt-outs. **Broadcasts** add scheduled sends to a segment with
A/B variants. Segments (new, active, at risk, lost, VIP, by brand, area and favourite category) are
rebuilt nightly. Opens are tracked, and an order is credited to the campaign that led to it;
**Campaign results** shows sends → opens → orders → revenue.

Loyalty tiers (bronze, silver, gold, platinum) come from points earned in the last 12 months and
give a points multiplier and monthly free deliveries. Points expire after 12 months (FIFO). Coupons
can be percent, fixed, free delivery or buy-one-get-one, scoped to a brand, branch, products or a
customer's first order (**Coupons** in the admin panel). All thresholds are in
**Automation settings**.

Scheduler: `marketing:triggers`, `marketing:segments`, `marketing:broadcasts`, `loyalty:nightly`.
Run `php artisan campaigns:install-defaults` once on an existing database (the seeder does it for
new ones).

### Analytics, reports and the control tower (Phase 8)

All three pages sit under **Analytics** in the admin panel. HQ admins see the whole
company, brand managers their brands, branch managers their branches.

| Page | What it shows |
| --- | --- |
| `/admin/control-tower` | Live KPIs (orders now, late, unaccepted, drivers online/busy, accept time, on-time %, revenue today), a live map of branches and drivers, a table per brand or branch and an alerts feed you can acknowledge. Refreshes every 10 s. |
| `/admin/reports` | Sales by brand, branch, hour, weekday, channel and type; product mix; prep-time accuracy; the delivery timeline; driver performance; cancellations; customer cohorts and retention; campaign ROI; the Part 5 KPIs. Export CSV or Excel. |
| `/admin/prep-time-models` | Each branch's prep-time model (v1 formula or learned v2), its accuracy and a "Retrain now" button. HQ only. |

Revenue counts delivered orders only. Hours and days are counted in each branch's own
timezone. Every report is checked against the raw orders in the tests.

Scheduled jobs (they need `php artisan schedule:work` or the cron entry):

| Command | When | What |
| --- | --- | --- |
| `analytics:detect-anomalies` | every 10 min | Rejection spikes (to the branch managers), rating drops (brand managers and HQ), drivers who keep running late (HQ). Each fires at most once per branch or driver per cooldown. |
| `reports:send` | every 5 min, sends when due | The weekly report to brand managers (Monday 08:00 brand time) and the monthly report to HQ (the 1st, 09:00), with an Excel attachment. Each is sent once. |
| `prep:train` | daily 03:45 UTC | Retrains every branch's prep-time model. A branch switches to v2 only with 200+ orders of history and when v2 is at least 5% more accurate than v1. |

The daily branch summary now links to that day's report. Thresholds for all of this are
on the **Automation** settings page, in the Analytics, Reports and Prep time groups.

### Launch readiness (Phase 9)

- **Security:** sign-in codes are limited per phone number and per device, and a number
  locks after repeated wrong codes. Replayed WhatsApp webhooks are ignored. Security
  headers are sent on every page. Free-text notes and addresses are encrypted in the
  database.
- **Operations:** `GET /api/v1/health` checks the database, cache, queue and scheduler,
  and answers 503 when one is down. `ops:watch` runs every minute and alerts HQ about
  failed jobs, a stopped scheduler or a backed-up queue. `ops:doctor` checks a server
  by hand. Failed jobs can be retried from **Failed jobs** in the admin panel.
- **Privacy:** customers delete their account in the app (`DELETE /api/v1/me`). Their
  orders stay for accounting, without their name or contact details. `/privacy` and
  `/account/delete` are public pages in Arabic and English for the app stores.
  `privacy:prune` runs nightly and removes driver location points after 30 days and
  delivery photos after 90 days (`PRIVACY_LOCATION_DAYS`, `PRIVACY_PROOF_PHOTO_DAYS`).
  Delivery photos are on the private disk.
- **Performance:** indexes for every hot query, kitchen load and opening hours loaded in
  one query, and menu prep times cached. Check a full day before a release:

  ```bash
  php artisan simulate:day --orders=120   # dry run: rolled back, prints PASS/FAIL checks
  ```

  See [load testing](docs/load-testing.md) for k6 runs with 500 customers and 300 drivers.

### Production deploy

The repository deploys to a SixPanel website through [`sixpanel.json`](sixpanel.json).
It sets up PHP 8.5, PostgreSQL with PostGIS, Redis, the scheduler, the queue worker and
Reverb. After the first deploy, set these on the website's **Environment** page:

| Variable | What |
| --- | --- |
| `INSTALL_COMPANY_NAME` | The company created on first install |
| `INITIAL_ADMIN_EMAIL` | The first HQ admin; the password is generated as `INITIAL_ADMIN_PASSWORD` |
| `LEGAL_OPERATOR_NAME`, `LEGAL_CONTACT_EMAIL` | Shown on `/privacy` and `/account/delete` |
| `WHATSAPP_*` | WhatsApp Cloud API; sign-in codes use the `otp_code` template (`WHATSAPP_OTP_TEMPLATE`) |
| `MAP_TILE_URL`, `MAP_TILE_URL_DARK` | Map tiles (OpenStreetMap by default) |

Each deploy runs the migrations and `php artisan platform:install --if-configured`. That
command creates the company and its first HQ admin once both are set, and does nothing
after that. You can also run it yourself:

```bash
php artisan platform:install --company="Dhawq Group" --email=admin@example.com --timezone=Asia/Qatar --currency=QAR
```

## Documentation

| Document | For |
| --- | --- |
| [Admin guide](docs/admin-guide.md) | HQ, brand and branch admins: every area of the admin panel |
| [Branch onboarding](docs/runbooks/branch-onboarding.md) | A new branch live in 10 minutes |
| [Driver onboarding](docs/runbooks/driver-onboarding.md) | Account, app, permissions, first shift, pay |
| [Incident handling](docs/runbooks/incident-handling.md) | Alerts, outages, severity levels, rollback |
| [Pilot plan](docs/pilot-plan.md) | 1 brand, 2 branches, 2 weeks: checklist, KPIs, go/no-go |
| [API reference](docs/api.md) | Every endpoint by app (also [`docs/openapi.yaml`](docs/openapi.yaml)) |
| [Store submission pack](docs/store/README.md) | Listings (EN/AR), privacy answers, permissions, build readiness |
| [WhatsApp setup](docs/whatsapp.md) | Meta Cloud API, webhook, templates |

## 3. Run the Flutter apps

```bash
flutter pub get                 # resolves the whole workspace (pub workspaces)
melos run platforms             # creates android/ios/web folders (only what's missing)
for app in restaurant driver customer; do sh tool/android-desugar.sh apps/$app; sh tool/android-brand.sh apps/$app; done   # plugin settings, Sufra icon and name
melos run test                  # all package + app tests
melos run analyze

cd packages/ui_kit/example && flutter run          # design system gallery
cp env/dev.example.json env/dev.json               # paste REVERB_APP_KEY from backend/.env
cd apps/restaurant && flutter run --dart-define-from-file=../../env/dev.json
```

### Environment (`--dart-define`)

| Key | Example | Default |
|---|---|---|
| `APP_VERSION` | `1.0.92` (the release workflows set it) | `dev` |
| `FLAVOR` | `dev` / `staging` / `prod` | `dev` |
| `API_BASE_URL` | `https://api.example.com/api/v1` | `http://localhost:8000/api/v1` (`10.0.2.2` on the Android emulator) |
| `REVERB_HOST` / `REVERB_PORT` / `REVERB_SCHEME` | `ws.example.com` / `443` / `https` | dev host / `8080` / `http` |
| `REVERB_APP_KEY` | value of `REVERB_APP_KEY` in `backend/.env` | `multibrand-key` |
| `SENTRY_DSN` | your DSN | empty (Sentry off) |

Firebase (push) is wired in `core` (`PushService`, `bootstrap(firebaseOptions: ...)`).
Add each app's `firebase_options.dart` with `flutterfire configure` when the Firebase project exists. Those files are git-ignored.

## 4. Repository layout

```
backend/app/Domain/{Orders,Dispatch,Menu,Branches,Marketing,Notifications,Loyalty,Shared}
backend/app/Domain/Tenancy      TenantContext + TenantScope: who sees which brands and branches
backend/app/Domain/Identity     roles, phone OTP (OtpService, OtpSender drivers), push devices
backend/app/Domain/Branches     companies, brands, branches, OpeningHours, ZoneService (PostGIS / PHP)
backend/app/Domain/Menu         categories, products, options, branch overrides, MenuBuilder (cached)
backend/app/Domain/Orders       Checkout (quote + place), RoutingService, CartPricer, DeliveryFee,
                                OrderStateMachine, AcceptanceMonitor, OverloadGuard, PrepTimePredictor,
                                Payments (cash, sandbox card), broadcast events
backend/app/Domain/Customers    customer profiles and saved addresses
backend/app/Domain/Marketing    coupons (campaign codes, personal apology vouchers)
backend/app/Filament            admin panel resources and the Automation settings page
backend/config/platform.php     platform defaults for every cascading setting
docs/openapi.yaml               API v1 reference
packages/core                   AppEnv, ApiClient (+ retry / auth / headers), Result & AppFailure,
                                ReverbClient (Pusher protocol), PushService, bootstrap(), translations (ar/en)
packages/ui_kit                 tokens, brand theming, AppButton, SwipeToConfirm, OrderCard, CountdownRing,
                                StatusChip, Skeleton, Empty/Error states, AppSheet, ConnectionBanner,
                                MoneyText, EtaText, BrandLaunchView
```

## 5. Conventions

- Every order status change goes through `OrderStateMachine`, which checks the lifecycle, records
  `order_events` and fires `OrderStatusChanged`. Listeners (load re-check now; push, WhatsApp,
  dispatch and analytics in later phases) react to events, never to controllers.
- Money is stored as **integer minor units**. Times are stored in **UTC** and shown in the branch's timezone.
- Every query is tenant-scoped (company → brand → branch).
- Arabic is first-class: full RTL, with shared translations in `packages/core/assets/translations`.
- CI (GitHub Actions) runs Pint, Larastan, Pest on PostgreSQL+PostGIS, then Flutter analyze and test.
