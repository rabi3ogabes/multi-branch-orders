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

## 3. Run the Flutter apps

```bash
flutter pub get                 # resolves the whole workspace (pub workspaces)
melos run platforms             # creates android/ios/web folders (only what's missing)
melos run test                  # all package + app tests
melos run analyze

cd packages/ui_kit/example && flutter run          # design system gallery
cp env/dev.example.json env/dev.json               # paste REVERB_APP_KEY from backend/.env
cd apps/restaurant && flutter run --dart-define-from-file=../../env/dev.json
```

### Environment (`--dart-define`)

| Key | Example | Default |
|---|---|---|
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
