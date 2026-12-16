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
```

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

- Every order status change goes through one state machine that records `order_events` (Phase 2).
- Money is stored as **integer minor units**. Times are stored in **UTC** and shown in the branch's timezone.
- Every query is tenant-scoped (company → brand → branch).
- Arabic is first-class: full RTL, with shared translations in `packages/core/assets/translations`.
- CI (GitHub Actions) runs Pint, Larastan, Pest on PostgreSQL+PostGIS, then Flutter analyze and test.
