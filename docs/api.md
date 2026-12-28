# API Reference · v1

The HTTP API behind the three apps of the multi-brand ordering platform: the **customer** app and web app, the **restaurant** tablet app and the **driver** app. Every statement here was checked against the Laravel 13 code in `backend/`; where the two disagree, the code wins.

> A machine-readable spec lives in [`docs/openapi.yaml`](openapi.yaml) (OpenAPI 3.1). It covers most of this surface but is older in places; see [Known gaps in openapi.yaml](#known-gaps-in-openapiyaml). Demo accounts and sign-in numbers are documented in `backend/database/seeders/README.md`, not here.

**Contents**

1. [Conventions](#1-conventions)
2. [Authentication](#2-authentication)
3. [Errors](#3-errors)
4. [Rate limits](#4-rate-limits)
5. [Auth (shared)](#5-auth-shared) · 7 endpoints
6. [Public](#6-public) · 10 endpoints
7. [Customer](#7-customer) · 15 endpoints
8. [Restaurant (staff)](#8-restaurant-staff) · 9 endpoints
9. [Driver](#9-driver) · 15 endpoints
10. [Marketing](#10-marketing) · 1 endpoint
11. [Webhooks](#11-webhooks) · 2 endpoints
12. [Live updates](#12-live-updates)
13. [Enumerations](#13-enumerations)
14. [Known gaps in openapi.yaml](#known-gaps-in-openapiyaml)

---

## 1. Conventions

| Topic | Rule |
|---|---|
| Base URL | `{APP_URL}/api/v1`. A breaking change ships as `/api/v2` beside v1. The only routes outside it are `POST /api/broadcasting/auth` ([§12](#12-live-updates)) and `/webhooks/whatsapp` ([§11](#11-webhooks)). |
| Format | JSON in, JSON out. Send `Accept: application/json`. Anything under `/api/*` renders errors as JSON regardless. The one multipart request is the photo proof on `POST /driver/orders/{code}/deliver`. |
| Envelope | Payloads sit under `data`. Lists may add `meta` (and `links` when paginated). `204` responses have no body. |
| Language | Send `Accept-Language: ar` or `en` (`ar-SA` counts as `ar`). Names, labels, validation and error messages come back in that language, the framework’s own refusals (`401`, `403`, `404`, `429`, `500`, `503`) included; the `Content-Language` response header confirms which one. Unsupported or missing means the fallback locale (`en` by default). |
| Money | Integer **minor units** (halalas for SAR): `2900` is SAR 29.00. The currency is `SAR` unless `PLATFORM_CURRENCY` says otherwise; most money blocks carry a `currency` field. |
| Times | UTC ISO-8601 with a `Z` suffix (`2026-12-17T09:30:00Z`). Two fields use an offset instead (`+00:00`): `time` on `/health` and `available_at` on a route-unavailable error. Calendar dates (`date`, `from`, `to`) are `YYYY-MM-DD` in the **branch's** timezone; driver earnings days and weeks use the **company's** timezone. |
| IDs | Numeric `id`s. Orders are addressed by their 6-character `code` (`K7Q4MZ`). Brands are addressed by `slug` in public URLs. |
| Pagination | Three lists are paginated: `GET /orders` (20 a page), `GET /branches/{id}/orders/history` (25) and `GET /driver/shifts` (20). Pass `?page=N`. The answer is Laravel's standard shape: `data`, `links {first, last, prev, next}` and `meta {current_page, from, last_page, links, path, per_page, to, total}`. Other lists are capped instead (200 open orders, 50 ledger rows). |
| Idempotency | `POST /orders` **requires** `Idempotency-Key` (8 to 80 characters; a fresh UUID per checkout attempt). See [Place an order](#post-orders). |
| Security headers | Every response carries `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, a frame-ancestors `Content-Security-Policy` and `Cross-Origin-Opener-Policy` (`app/Http/Middleware/SecurityHeaders.php`). |
| Caching | `GET /branches/{id}/menu` sends an `ETag`; send it back as `If-None-Match` to get `304`. `GET /track/{code}` is `Cache-Control: no-store`. |

## 2. Authentication

Sign-in is by **phone OTP** and yields a **Laravel Sanctum personal access token**, one per device, with no expiry (it lives until logout or revocation).

```
POST /auth/otp/request   {phone, app}                → code sent (202)
POST /auth/otp/verify    {phone, code, app, device_name} → {token, user}
Authorization: Bearer <token>
```

**One token, one app.** Each token carries a single ability: `app:customer`, `app:restaurant` or `app:driver`, taken from the `app` field at sign-in. Endpoints in [§7 to §9](#7-customer) check it:

| Group | Check | Wrong token |
|---|---|---|
| Customer-only routes | ability `app:customer` | `403` "This is only available in the customer app." |
| Restaurant routes | ability `app:restaurant` | `403` "This is only available in the restaurant app." |
| Driver routes | ability `app:driver` **and** a user of type `driver` | `403` (wrong app, or "This account isn't a driver account.") |

Who may sign in to which app:

| `app` | Accounts | Sign-up |
|---|---|---|
| `customer` | role `customer` | Created on first verify (`is_new: true`). |
| `restaurant` | roles `brand_manager`, `branch_manager`, `branch_staff` | Invite only (admin panel). `hq_admin` works in the admin panel, not the tablet app. |
| `driver` | role `driver` | Invite only. |

No other custom request header is required. The token is the only credential; there is no app-key header.

## 3. Errors

There is no numeric error-code field. Errors are identified by **HTTP status plus a stable key**: the field name under `errors`, or the `reason` string. Messages are localized and meant for display.

### Envelopes

**Validation (`422`)**, including most business-rule refusals:

```json
{
  "message": "The selected coupon code has expired. (and 1 more error)",
  "errors": { "coupon_code": ["…"], "items.0.quantity": ["…"] }
}
```

**No branch can take the cart (`422`)**, from `POST /orders/quote` and `POST /orders`:

```json
{ "message": "Closed until 18:00.", "reason": "closed", "available_at": "2026-12-17T15:00:00+00:00", "items": [] }
```

**Illegal order status change (`409`)**:

```json
{ "message": "…", "from": "ready", "to": "accepted" }
```

**Driver flow refusal** (`409`, `422` or `429`): the validation shape with one key, e.g. `{"message": "…", "errors": {"otp": ["…"]}}`.

**Everything else**: `{ "message": "…" }`.

### Status codes and keys

| Status | When | Key to read |
|---|---|---|
| `401` | Missing, unknown or revoked token. `{"message": "Please sign in to continue."}` | |
| `403` | Wrong app for the token; a policy denies the action (`"This action is unauthorized."`); `close_today` by branch staff; driver deactivated or without a profile; bad webhook signature. | `message` |
| `404` | Unknown id or code; inactive brand or branch; an order or branch outside the caller's tenant (restaurant staff only see their own branches, so another branch answers `404`, not `403`); another driver's trip or order; tracking link with a wrong token. | |
| `409` | Order cancel after the branch accepted; `Idempotency-Key` reused with a different body; already rated; status transition not allowed; driver flow conflicts. | `message`, `from`/`to`, or `errors.offer`/`errors.status`/`errors.rating` |
| `410` | WhatsApp ordering link expired or already used. | `message` |
| `422` | Validation and business rules (see table below); route unavailable. | `errors.*`, `reason` |
| `429` | Rate limit (`message` says how long to wait, in the app’s language; with `Retry-After`, `X-RateLimit-Limit`, `X-RateLimit-Remaining`); delivery-code lockout (`errors.otp`). | |
| `503` | `/health` with a failing dependency. | `checks` |
| `500` | Unhandled error. In production the body is `{"message": "…"}`, a short apology in the app’s language. | |

### Business-rule keys (422 unless noted)

| Key | Raised by | Meaning |
|---|---|---|
| `errors.code` | OTP verify | Wrong or expired code, 5 wrong tries on this code, or the phone is locked. |
| `errors.phone` | OTP verify | The number may not use this app, or the account is inactive. |
| `errors.token` | WhatsApp link | The linked account is inactive. |
| `errors.items` / `errors.items.N.*` | Quote, checkout | Empty cart, unknown product, invalid option choice. |
| `errors.coupon_code` | Quote, checkout | Coupon unknown, expired, used up or not applicable. |
| `errors.points` | Quote, checkout | Not enough loyalty points. |
| `errors.referral_code` | Checkout | Unknown code or the customer's own. |
| `errors.payment_method` | Checkout | Card unavailable or the card hold failed. |
| `errors.address_id` / `errors.branch_id` | Quote, checkout, cart | Not the customer's address; branch not in that brand. |
| `errors.brand_slug` | `PUT /me/cart` | Unknown or inactive brand. |
| `errors.rating` | Rating | Not delivered yet, or past the 7-day window; `409` when already rated. |
| `errors.delivery_stars` | Rating | Required for a delivery a driver brought; not allowed otherwise. |
| `errors.id` | Stock toggle | Item is not on this branch's menu. |
| `errors.from` | Order history | Range of 92 days or more. |
| `errors.minutes` | Branch controls | Minutes not allowed for that action. |
| `errors.offer` | Driver (`409`) | Offer expired, withdrawn or not yours. |
| `errors.status` | Driver (`409`) | Not possible in the current driver or trip status (offline, mid-trip, not arrived yet, orders not ready). |
| `errors.order_codes` | Driver pickup | Codes don't match the trip's orders. |
| `errors.otp` | Driver deliver | Wrong delivery code (`422`, says how many tries are left) or locked for 10 minutes (`429`). |
| `errors.cash_collected` | Driver deliver | Missing on a cash order, or sent on a card order. |
| `errors.photo` | Driver deliver | Photo proof without a photo. |
| `errors.location` | Driver arrived / deliver (`422`) | Too far from the restaurant or the customer to mark arrived (with `distance_m`, `radius_m`), or no position at all (location off). |

`reason` values on a route-unavailable `422`: `outside_zone`, `branch_inactive`, `paused`, `closed`, `overloaded`, `items` (the names are in `items`: sold out here, or, as `message` then says, kept to other order types), `min_order`. `available_at` is set for `paused` and `closed` when a reopening time is known.

## 4. Rate limits

Every `/api/v1` route (and `/api/broadcasting/auth`) is in Laravel's `api` middleware group, which applies the `api` limiter. Route limits stack on top of it: a request must pass both.

| Limiter | Limit | Keyed by | Applies to |
|---|---|---|---|
| `api` | 180 / min | user id, else IP | every `/api/*` route |
| `otp` | 1 / min **and** 5 / hour per phone; 20 / hour per IP | normalized phone, IP | `POST /auth/otp/request` |
| `otp-verify` | 10 / min per IP **and** 10 per 10 min per phone | IP, normalized phone | `POST /auth/otp/verify` |
| `quote` | 60 / min | user id, else IP | `POST /orders/quote` |
| `whatsapp-webhook` | 1200 / min (`whatsapp.webhook_rate_per_minute`) | IP | `/webhooks/whatsapp` |
| `throttle:10,1` | 10 / min | user, else IP | `POST /auth/whatsapp-link`, `POST /orders`, `POST /orders/{code}/rating` |
| `throttle:30,1` | 30 / min | user, else IP | `POST /marketing/opens`, `POST /driver/locations` |
| `throttle:60,1` | 60 / min | user, else IP | `GET /track/{code}`, `PUT /me/cart` |
| `throttle:120,1` | 120 / min | user, else IP | `GET /foodcourt`, `GET /brands/{slug}/storefront` |

Limiter definitions: `app/Providers/AppServiceProvider.php` (`api`, `otp`, `quote`) and `app/Providers/WhatsAppServiceProvider.php` (`whatsapp-webhook`).

---

## 5. Auth (shared)

### `POST /auth/otp/request`

Send a sign-in code. The answer is identical whether or not the number may sign in to that app, so the endpoint cannot be used to discover accounts; staff and driver numbers that were not invited simply receive nothing.

| Auth | Throttle |
|---|---|
| none | `otp` |

| Field | Type | Req. | Rules |
|---|---|---|---|
| `phone` | string | yes | Normalized first (local `05…`, `00966…`, Arabic-Indic digits accepted), then must be E.164 `^\+[1-9]\d{7,14}$`. Numbers without a country code use `PLATFORM_COUNTRY_CODE` (default `966`). |
| `app` | string | yes | `customer` · `restaurant` · `driver` |
| `channel` | string | no | `sms` (default) · `whatsapp` |

`202`

```json
{ "data": { "phone": "+966501234567", "channel": "sms", "expires_in": 300, "resend_in": 60 } }
```

Behaviour worth knowing:

- Asking again within `resend_in` seconds sends nothing and returns the live code's remaining `expires_in` and `resend_in`.
- While the phone is locked for wrong codes (see verify), nothing is sent; the answer looks the same.
- For a staff or driver number that may not sign in, a decoy code is recorded but never sent, so verify answers exactly as for a real account.
- The code is delivered by the configured `OTP_DRIVER` (`log` or `whatsapp`, `config/platform.php`), or by the WhatsApp provider in Integrations once its sign-in codes are on.
- If the code cannot be sent, the customer app gets `422` with `errors.phone`; asking again after the throttle sends a new one. The staff apps still get `202`, so the answer never shows who is registered.

Errors: `422`, `429`.

### `POST /auth/otp/verify`

Exchange the code for a device token. A code works once, for 5 minutes, and dies after 5 wrong tries. Wrong tries also add up per phone across codes: 10 wrong codes within 30 minutes lock the phone (settings `security.otp_lock_failures` and `security.otp_lock_minutes`) until the oldest of those tries leaves the window.

| Auth | Throttle |
|---|---|
| none | `otp-verify` |

| Field | Type | Req. | Rules |
|---|---|---|---|
| `phone` | string | yes | as above |
| `code` | string | yes | exactly 6 digits |
| `app` | string | yes | `customer` · `restaurant` · `driver` |
| `device_name` | string | yes | max 100; becomes the token name |
| `name` | string\|null | no | max 100; used only when a new customer is created |
| `fcm_token` | string\|null | no | max 512; registers the device for push in the same call |
| `platform` | string | with `fcm_token` | `android` · `ios` · `web` |
| `app_version` | string\|null | no | max 20 |

`200`

```json
{
  "data": {
    "token": "12|q8Xh…",
    "token_type": "Bearer",
    "is_new": false,
    "user": { "id": 42, "name": "Sara", "phone": "+966501234567", "type": "customer", "…": "see User" }
  }
}
```

Errors: `422` `errors.code` (invalid, expired, too many attempts, or phone locked with the minutes left in the message), `422` `errors.phone` (not allowed in this app, or inactive), `429`.

**User** (also `GET /me`, `PATCH /me`):

```json
{
  "id": 42, "name": "Sara", "phone": "+966501234567", "email": null,
  "type": "customer", "locale": "ar", "roles": ["customer"],
  "branches": [],
  "push_opt_in": true, "wa_opt_in": true, "birthday": "1994-03-08",
  "orders_count": 7, "points": 340, "referral_code": "SARA7Q"
}
```

`branches` lists `{id, brand_id, name, role}` for staff. The last six fields appear for customers only.

### `POST /auth/whatsapp-link`

The customer web app opened a WhatsApp ordering link (`/wa/{token}?b={brand}`): trade the single-use token for a customer session. Same answer as OTP verify, plus where to go next. Mounted by `WhatsAppServiceProvider` in `routes/webhooks.php`, under `/api/v1` with the `api` group.

| Auth | Throttle |
|---|---|
| none | 10 / min |

| Field | Type | Req. | Rules |
|---|---|---|---|
| `token` | string | yes | `^[A-Za-z0-9]{32,128}$` |
| `device_name` | string | yes | max 100 |
| `fcm_token` | string\|null | no | max 512 |
| `platform` | string | with `fcm_token` | `android` · `ios` · `web` |
| `app_version` | string\|null | no | max 20 |

`200`: the verify payload with one extra key, `"redirect": "/b/burger-house"` (or `"/"` when the link has no active brand). The token always has ability `app:customer`.

Errors: `410` link expired or used, `422` `errors.token` (inactive account), `429`.

### `GET /me`

The signed-in user with roles and branches.

| Auth | Throttle |
|---|---|
| Sanctum, any app | `api` |

`200` `{ "data": User }`. Errors: `401`.

### `POST /auth/logout`

Revoke this device's token and forget its push registration.

| Auth | Throttle |
|---|---|
| Sanctum, any app | `api` |

`204`. Errors: `401`.

### `POST /devices`

Register or refresh this device for push. Call after sign-in and whenever Firebase rotates the token. A token already registered elsewhere moves to this account.

| Auth | Throttle |
|---|---|
| Sanctum, any app | `api` |

| Field | Type | Req. | Rules |
|---|---|---|---|
| `fcm_token` | string | yes | max 512 |
| `platform` | string | yes | `android` · `ios` · `web` |
| `app` | string | no | `customer` · `restaurant` · `driver`; defaults to the token's app |
| `app_version` | string\|null | no | max 20 |

`201` when new, `200` when refreshed:

```json
{ "data": { "id": 9, "platform": "android", "app": "restaurant" } }
```

### `DELETE /devices`

Stop push to one device of this user.

| Auth | Throttle |
|---|---|
| Sanctum, any app | `api` |

| Field | Type | Req. | Rules |
|---|---|---|---|
| `fcm_token` | string | yes | max 512 |

`204`.

---

## 6. Public

No account needed. Signed-in callers may still send their token where noted.

### `GET /health`

Liveness and dependency check for app launch screens and load balancers.

| Auth | Throttle |
|---|---|
| none | `api` |

`200` when healthy, `503` when any check fails:

```json
{ "status": "ok", "version": "0.1.0", "checks": { "database": "ok", "cache": "ok" }, "time": "2026-12-17T09:30:00+00:00" }
```

`status` is `ok` or `degraded`; each check is `ok` or `fail`. This payload is not wrapped in `data`. (Laravel's own `/up` probe also exists, outside the API.)

### `GET /brands`

Active brands, in display order.

| Auth | Throttle |
|---|---|
| none | `api` |

`200`

```json
{ "data": [ { "id": 1, "slug": "burger-house", "name": "Burger House", "tagline": "…", "logo_url": "https://…/storage/…", "colors": { "primary": "#B5121B" } } ] }
```

### `GET /brands/{slug}`

One active brand with its active branches (each a **Branch**, below).

| Auth | Throttle |
|---|---|
| none | `api` |

`200` `{ "data": Brand + "branches": [Branch] }`. Errors: `404` unknown or inactive.

### `GET /branches/{id}`

Branch details, live open state and its delivery zone.

| Auth | Throttle |
|---|---|
| none | `api` |

`200`, **Branch**:

```json
{
  "data": {
    "id": 3, "slug": "olaya", "brand_id": 1, "brand": { "id": 1, "slug": "burger-house", "…": "Brand" },
    "name": "Olaya", "address": "…", "phone": "+9661…",
    "location": { "lat": 24.6952, "lng": 46.6852 }, "timezone": "Asia/Riyadh",
    "status": "busy", "is_open_now": true, "accepts_orders": true,
    "closes_at": "2026-12-17T21:00:00Z", "next_opening_at": null,
    "busy_extra_minutes": 20, "opening_hours": { "…": "…" },
    "google_review_url": null,
    "delivery_zone": { "…": "GeoJSON polygon" }
  }
}
```

`delivery_zone` appears on this endpoint only; `distance_km` appears on `/zones/lookup` only. Errors: `404` unknown or inactive.

### `GET /branches/{id}/menu`

The brand menu with this branch's overrides (items it doesn't sell are left out; sold-out items carry `is_available: false`). Cached server-side; send `If-None-Match` with the last `ETag` to get `304`.

| Auth | Throttle |
|---|---|
| none | `api` |

`200`, with headers `ETag` and `Cache-Control: private, max-age=0, must-revalidate`:

```json
{
  "data": {
    "branch_id": 3, "brand_id": 1, "locale": "en", "currency": "SAR", "version": 14,
    "generated_at": "2026-12-17T09:30:00Z",
    "categories": [ {
      "id": 10, "name": "Burgers",
      "products": [ {
        "id": 100, "name": "Classic", "description": "…", "image_url": null,
        "price": 2900, "base_price": 2900, "prep_minutes": 8, "calories": 640,
        "is_featured": true, "is_available": true, "available_again_at": null,
        "option_groups": [ { "id": 7, "name": "Size", "min": 1, "max": 1, "required": true,
          "options": [ { "id": 70, "name": "Large", "price_delta": 400, "is_default": false, "is_available": true } ] } ]
      } ]
    } ]
  }
}
```

`price` is the branch price (override or base). Errors: `304`, `404` unknown or inactive.

### `GET /zones/lookup`

Which branches deliver to a point. The first result is the branch an order would be routed to.

| Auth | Throttle |
|---|---|
| none | `api` |

| Query | Type | Req. | Rules |
|---|---|---|---|
| `lat` | number | yes | -90 to 90 |
| `lng` | number | yes | -180 to 180 |
| `brand_id` | integer | no | only this brand's branches |

`200` `{ "data": [Branch + "distance_km"], "meta": { "covered": true } }`. Errors: `422`.

### `GET /foodcourt`

Customer screen C1: every active brand delivering to a point, each through its best branch. Open brands first by ETA, then closed ones by `opens_at`.

| Auth | Throttle |
|---|---|
| none | 120 / min |

| Query | Type | Req. | Rules |
|---|---|---|---|
| `lat` | number | yes | -90 to 90 |
| `lng` | number | yes | -180 to 180 |

`200`

```json
{
  "data": [ {
    "brand": { "id": 1, "slug": "burger-house", "name": "Burger House", "tagline": null, "logo_url": null, "cover_url": null, "colors": {} },
    "branch": { "id": 3, "name": "Olaya", "status": "open", "distance_km": 1.84 },
    "eta_min": 32, "delivery_fee": 900, "min_order": 3000, "currency": "SAR",
    "open": true, "opens_at": null
  } ],
  "meta": { "covered": true }
}
```

Errors: `422`.

### `GET /brands/{slug}/storefront`

Customer screen C2: a brand's theme, its serving branch and full menu in one call. With a covered point, the best open branch there serves and `delivery.available` is true; otherwise the nearest open branch (the first one without a point) serves for pickup, else the nearest active one with its `opens_at`.

| Auth | Throttle |
|---|---|
| none | 120 / min |

| Query | Type | Req. | Rules |
|---|---|---|---|
| `lat` | number | with `lng` | -90 to 90 |
| `lng` | number | with `lat` | -180 to 180 |

`200`

```json
{
  "data": {
    "brand": { "id": 1, "slug": "burger-house", "…": "as in /foodcourt" },
    "branch": { "id": 3, "name": "Olaya", "status": "open", "phone": "…", "location": { "lat": 24.69, "lng": 46.68 }, "distance_km": 1.84, "opens_at": null },
    "delivery": { "available": true, "eta_min": 32, "delivery_fee": 900, "min_order": 3000 },
    "pickup": { "available": true, "prep_min": 14 },
    "currency": "SAR",
    "menu": { "…": "same as GET /branches/{id}/menu data" }
  }
}
```

Errors: `404` unknown or inactive brand, or no active branch; `422`.

### `GET /track/{code}`

Customer screen C9: the public tracking link `{APP_URL}/t/{code}?k={token}`. A wrong or missing `k` answers exactly like an unknown code, so codes can't be probed. Never exposes the customer's name, phone or address text. Headers: `Cache-Control: no-store`, `X-Robots-Tag: noindex`.

| Auth | Throttle |
|---|---|
| none (the `k` token is the secret) | 60 / min |

| Query | Type | Req. | Rules |
|---|---|---|---|
| `k` | string | yes | the order's tracking token |

`200`

```json
{
  "data": {
    "code": "K7Q4MZ", "status": "on_the_way", "status_label": "On the way", "is_final": false, "type": "delivery",
    "brand": { "name": "Burger House", "logo_url": null, "colors": {} },
    "branch": { "name": "Olaya", "phone": "…", "location": { "lat": 24.69, "lng": 46.68 } },
    "destination": { "lat": 24.71, "lng": 46.67 },
    "eta": { "promised_at": "2026-12-17T10:05:00Z", "minutes_left": 12 },
    "driver": { "name": "Omar", "phone": "+9665…", "vehicle": "motorbike", "location": { "lat": 24.70, "lng": 46.68, "updated_at": "2026-12-17T09:52:11Z" } },
    "delivery_code": "4821",
    "timeline": [ { "status": "accepted", "label": "Accepted", "at": "2026-12-17T09:31:02Z" } ],
    "items_count": 3, "total": 6700, "currency": "SAR",
    "realtime": { "channel": "track.<token>" }
  }
}
```

`driver` is set from `driver_assigned` through `arrived`, otherwise `null`. `delivery_code` is `null` once the order is final. `minutes_left` is `max(0, ceil((promised_at − now) / 60))`, `null` without a promise or once final. Errors: `404`.

### `POST /orders/quote`

Route, price and time a cart. Call on every cart change and before checkout. Works signed out; with a bearer token, the customer's usual branch gets a small preference, personal vouchers apply and `points` are redeemed.

| Auth | Throttle |
|---|---|
| none, or Sanctum (optional) | `quote` |

**Cart fields** (shared with `POST /orders`):

| Field | Type | Req. | Rules |
|---|---|---|---|
| `brand_id` | integer | yes | an active brand |
| `type` | string | yes | `delivery` · `pickup` |
| `address_id` | integer | no | a saved address of the customer; replaces `lat`/`lng` |
| `lat` | number | delivery without `address_id` | -90 to 90 |
| `lng` | number | delivery without `address_id` | -180 to 180 |
| `branch_id` | integer | pickup | prohibited for delivery |
| `items` | array | yes | 1 to 50 lines |
| `items.*.product_id` | integer | yes | |
| `items.*.quantity` | integer | yes | 1 to 50 |
| `items.*.option_ids` | integer[] | no | max 30 |
| `items.*.notes` | string\|null | no | max 200 |
| `coupon_code` | string\|null | no | max 32 |
| `points` | integer\|null | no | 0 to 10,000,000; signed-in customers only |

`200`

```json
{
  "data": {
    "branch": { "id": 3, "name": "Olaya", "status": "open" },
    "type": "delivery", "distance_km": 2.4,
    "items": [ { "product_id": 100, "name": "Classic", "quantity": 2, "unit_price": 3300, "line_total": 6600 } ],
    "money": { "currency": "SAR", "subtotal": 6600, "delivery_fee": 900, "discount": 800, "total": 6700 },
    "coupon": { "code": "WELCOME10", "type": "percent" },
    "free_delivery": null,
    "payment_methods": ["cash", "card"],
    "loyalty": { "enabled": true, "balance": 340, "point_value": 5, "max_points": 120, "applied_points": 0, "discount": 0 },
    "prep_minutes": 14, "eta_minutes": 32, "eta_at": "2026-12-17T10:02:00Z"
  }
}
```

`free_delivery` is `"coupon"`, `"perk"` (loyalty tier) or `null`. `money.total` already includes the coupon and points discount. Guests get `loyalty.balance` and `applied_points` of 0. `payment_methods` is what checkout may offer: `card` is listed only once a card gateway is set up, and an order paid any other way is refused.

Errors: `422` validation (`errors.items…`, `errors.coupon_code`, `errors.points`, `errors.address_id`, `errors.branch_id`) or route unavailable (`reason`); `429`.

---

## 7. Customer

All routes need a Sanctum token. The **App** column says whether the route also enforces the `app:customer` ability.

| Endpoint | App check |
|---|---|
| `PATCH /me`, `GET /me/loyalty`, `GET`/`PUT /me/notification-preferences`, `POST /orders/{code}/reorder`, `POST /orders/{code}/rating`, `PUT`/`DELETE /me/cart` | route middleware: `403` with the customer-app message |
| `POST /orders`, `POST /me/addresses` | request authorization: `403` "This action is unauthorized." |
| `GET /orders`, `GET /orders/{code}`, `POST /orders/{code}/cancel`, `GET /me/addresses`, `DELETE /me/addresses/{id}` | any app's token (data is still the caller's own; `GET /orders/{code}` also serves the branch's staff and the order's driver) |

### `PATCH /me`

Customer screen C10: edit the profile. Only the fields sent change; the response comes back in the new `locale`.

| Auth | Throttle |
|---|---|
| Sanctum, `app:customer` | `api` |

| Field | Type | Req. | Rules |
|---|---|---|---|
| `name` | string | no | 2 to 80 |
| `locale` | string | no | `ar` · `en` |
| `push_opt_in` | boolean | no | |
| `wa_opt_in` | boolean | no | |
| `birthday` | string\|null | no | `YYYY-MM-DD`, after 1900-01-01, before today |

`200` `{ "data": User }`. Errors: `403`, `422`.

### `GET /me/loyalty`

Customer screen C8: the wallet.

| Auth | Throttle |
|---|---|
| Sanctum, `app:customer` | `api` |

`200`

```json
{
  "data": {
    "balance": 340, "value": 1700, "currency": "SAR", "point_value": 5, "points_per_unit": 1,
    "referral": { "code": "SARA7Q", "url": "https://…/?ref=SARA7Q", "referees": 2, "earned_points": 200, "referrer_points": 100, "referee_points": 50 },
    "tier": { "key": "silver", "name": "Silver", "multiplier": 1.25, "min_points": 500, "points": 820, "perks": ["…"],
      "next": { "key": "gold", "name": "Gold", "min_points": 2000, "points_needed": 1180, "progress": 0.215 } },
    "expiring": { "points": 60, "at": "2027-01-10T00:00:00Z" },
    "ledger": [ { "id": 77, "type": "earn", "label": "Earned", "points": 67, "balance_after": 340, "order_code": "K7Q4MZ", "created_at": "2026-12-16T19:12:00Z" } ]
  }
}
```

`value` is `balance × point_value` in minor units. `tier.next` is `null` at the top tier; `expiring` is `null` unless a batch expires within 30 days. `ledger` holds the last 50 entries, newest first. Errors: `403`.

### `GET /me/notification-preferences`

The customer's notification switches. `order_updates.push` is the same switch as `push_opt_in` on `/me`; `marketing.whatsapp` is the same as `wa_opt_in`.

| Auth | Throttle |
|---|---|
| Sanctum, `app:customer` | `api` |

`200`

```json
{
  "data": {
    "order_updates": { "push": true, "whatsapp": true, "email": false },
    "marketing": { "push": true, "whatsapp": false },
    "whatsapp": { "opted_out": false, "display_number": "+9665…" }
  }
}
```

`whatsapp.opted_out` is true after the customer replied STOP on WhatsApp. `display_number` is the business number, or `null`. Errors: `403`.

### `PUT /me/notification-preferences`

Change any subset of the switches; answers like GET.

| Auth | Throttle |
|---|---|
| Sanctum, `app:customer` | `api` |

| Field | Type | Req. | Rules |
|---|---|---|---|
| `order_updates` | object | no | keys `push`, `whatsapp`, `email` only |
| `order_updates.push` / `.whatsapp` / `.email` | boolean | no | |
| `marketing` | object | no | keys `push`, `whatsapp` only |
| `marketing.push` / `.whatsapp` | boolean | no | |

`200` as GET. Errors: `403`, `422`.

### `GET /me/addresses`

Saved addresses, default first, then newest.

| Auth | Throttle |
|---|---|
| Sanctum | `api` |

`200`

```json
{ "data": [ { "id": 5, "label": "Home", "location": { "lat": 24.71, "lng": 46.67 }, "street": "…", "building": "12", "floor": "2", "apartment": "4", "directions": "…", "is_default": true } ] }
```

### `POST /me/addresses`

Save an address. The first one is always the default; `is_default: true` moves the default here.

| Auth | Throttle |
|---|---|
| Sanctum, `app:customer` (request authorization) | `api` |

| Field | Type | Req. | Rules |
|---|---|---|---|
| `label` | string | yes | max 40 |
| `lat` | number | yes | -90 to 90 |
| `lng` | number | yes | -180 to 180 |
| `street` | string\|null | no | max 255 |
| `building` | string\|null | no | max 60 |
| `floor` | string\|null | no | max 20 |
| `apartment` | string\|null | no | max 20 |
| `directions` | string\|null | no | max 500 |
| `is_default` | boolean | no | |

`201` `{ "data": Address }`. Errors: `403`, `422`.

### `DELETE /me/addresses/{id}`

Remove a saved address (past orders keep their own copy).

| Auth | Throttle |
|---|---|
| Sanctum | `api` |

`204`. Errors: `404` not the caller's address.

### `GET /orders`

The customer's orders, newest first, 20 a page.

| Auth | Throttle |
|---|---|
| Sanctum | `api` |

| Query | Type | Req. | Rules |
|---|---|---|---|
| `active` | boolean | no | `1`: only orders not finished yet |
| `page` | integer | no | |

`200` paginated list of **Order** (customer view).

**Order** (customer view; the restaurant view differs as noted):

```json
{
  "id": 901, "code": "K7Q4MZ", "brand_id": 1,
  "brand": { "id": 1, "slug": "burger-house", "name": "Burger House", "logo_url": null },
  "branch_id": 3, "branch": { "id": 3, "name": "Olaya", "phone": "…", "location": { "lat": 24.69, "lng": 46.68 } },
  "type": "delivery", "channel": "app", "status": "preparing", "status_label": "Preparing",
  "is_final": false, "can_cancel": false,
  "money": { "currency": "SAR", "subtotal": 6600, "delivery_fee": 900, "discount": 800, "total": 6700 },
  "payment": { "method": "cash", "status": "pending" },
  "delivery": { "location": { "lat": 24.71, "lng": 46.67 }, "address": { "label": "Home", "…": "…" }, "distance_km": 2.4, "code": "4821" },
  "timing": { "placed_at": "…Z", "accepted_at": "…Z", "ready_at": "…Z", "promised_at": "…Z", "delivered_at": null, "predicted_prep_min": 14, "eta_min": 32 },
  "customer": null,
  "driver": null,
  "elapsed": { "since_placed_sec": 540, "late_by_sec": 0 },
  "notes": null, "cancel_reason": null,
  "items": [ { "product_id": 100, "name": "Classic", "quantity": 2, "unit_price": 3300, "line_total": 6600, "notes": null,
    "options": [ { "group": "Size", "name": "Large", "price_delta": 400 } ] } ],
  "timeline": [ { "status": "accepted", "label": "Accepted", "at": "…Z" } ],
  "tracking_url": "https://…/t/K7Q4MZ?k=…",
  "can_rate": false, "rating": null, "points_redeemed": 0, "points_earned": 0
}
```

- `delivery` is `null` for pickup. `delivery.code` (the 4-digit code the customer reads to the driver) is in the customer view only.
- `driver` (customer view only) is `{name, phone, vehicle, rating, location}` from `driver_assigned` through `arrived`, else `null`.
- `tracking_url`, `can_rate`, `rating`, `points_redeemed`, `points_earned` and `brand` are customer view only.
- Restaurant view: `customer` is `{name (first name), phone_last4, orders_count}`, `driver` is always `null`, `can_cancel` is always `false`.
- `timeline` is absent on `GET /orders` (events are not loaded for the list).

### <a id="post-orders"></a>`POST /orders`

Place an order. Re-quotes, then stores the order with item and option snapshots, uses the coupon, spends the points, records the referral and holds the card. Auto-accept branches start at `accepted`; others at `pending_acceptance`.

| Auth | Throttle |
|---|---|
| Sanctum, `app:customer` (request authorization) | 10 / min |

| Header | Req. | Rules |
|---|---|---|
| `Idempotency-Key` | yes | 8 to 80 characters; a new UUID per checkout attempt |

Body: every **cart field** from [`POST /orders/quote`](#post-ordersquote), plus:

| Field | Type | Req. | Rules |
|---|---|---|---|
| `payment_method` | string | yes | `cash` · `card` |
| `notes` | string\|null | no | max 500 |
| `address` | object | no | ignored when `address_id` is sent; door details for a pin |
| `address.label` | string | no | max 40 |
| `address.street` | string\|null | no | max 255 |
| `address.building` | string\|null | no | max 60 |
| `address.floor` / `address.apartment` | string\|null | no | max 20 each |
| `address.directions` | string\|null | no | max 500 |
| `referral_code` | string\|null | no | max 12; honoured on the first order only |

`201` `{ "data": Order }` with header `Idempotent-Replayed: false`. A retry with the same key and the same body answers `200` with the original order and `Idempotent-Replayed: true`.

Errors: `403`; `409` same key with a different body; `422` validation, coupon, points, referral, payment or route unavailable (`reason`); `429`.

### `GET /orders/{code}`

One order with items and timeline. The caller must be its customer, staff of its branch, or its driver; the customer gets the customer view.

| Auth | Throttle |
|---|---|
| Sanctum | `api` |

`200` `{ "data": Order }`. Errors: `403` not yours; `404` unknown code or outside the caller's tenant.

### `POST /orders/{code}/cancel`

Cancel before the branch accepts. A card hold is released, a coupon and redeemed points given back.

| Auth | Throttle |
|---|---|
| Sanctum (the order's customer) | `api` |

| Field | Type | Req. | Rules |
|---|---|---|---|
| `reason` | string | no | defaults to `changed_mind` |

`200` `{ "data": Order }`. Errors: `403` not yours; `404`; `409` already accepted (`message` only).

### `POST /orders/{code}/reorder`

Customer screen C6: rebuild a past order as a cart against today's menu at the same branch. Quote the result as usual.

| Auth | Throttle |
|---|---|
| Sanctum, `app:customer` (the order's customer) | `api` |

`200`

```json
{
  "data": {
    "brand": { "id": 1, "slug": "burger-house" }, "branch_id": 3, "type": "delivery", "address_id": 5,
    "items": [ { "product_id": 100, "quantity": 2, "option_ids": [70], "notes": null } ],
    "unavailable": [ { "name": "Truffle Fries", "reason": "sold_out" } ]
  }
}
```

`unavailable[].reason`: `removed` (product or a required choice gone), `sold_out`, `option_removed` (an optional choice dropped; the item is still in `items`). `address_id` is `null` if the address was deleted. Errors: `403`, `404`.

### `POST /orders/{code}/rating`

Customer screen C7: rate the food and the delivery, once, within 7 days of delivery.

| Auth | Throttle |
|---|---|
| Sanctum, `app:customer` (the order's customer) | 10 / min |

| Field | Type | Req. | Rules |
|---|---|---|---|
| `food_stars` | integer | yes | 1 to 5 |
| `delivery_stars` | integer\|null | conditional | 1 to 5; required for a delivery a driver brought, not allowed otherwise |
| `tags` | string[]\|null | no | max 10; each max 30, `^[a-z][a-z_]*$` |
| `comment` | string\|null | no | max 500 |

`201`

```json
{ "data": { "food_stars": 2, "delivery_stars": 4, "tags": ["cold"], "comment": "…",
  "review_url": null,
  "apology_coupon": { "code": "SORRY-7Q4MZ", "type": "percent", "value": 20, "expires_at": "2026-12-31T09:30:00Z" } } }
```

`review_url` is the branch's Google review link after a 5-star rating (when set). `apology_coupon` is issued after a low rating. Each is `null` otherwise. Errors: `403`; `404`; `409` already rated (`errors.rating`); `422` `errors.rating` (not delivered, too late) or `errors.delivery_stars`; `429`.

### `PUT /me/cart`

Save the server copy of the cart for one brand (for the abandoned-cart reminder). Send it debounced on cart changes. Empty `items` deletes that brand's cart.

| Auth | Throttle |
|---|---|
| Sanctum, `app:customer` | 60 / min |

| Field | Type | Req. | Rules |
|---|---|---|---|
| `brand_slug` | string | yes | max 80; an active brand |
| `branch_id` | integer\|null | no | must belong to the brand |
| `items` | array | yes (may be empty) | max 50 |
| `items.*.product_id` | integer | yes | min 1 |
| `items.*.quantity` | integer | yes | 1 to 99 |
| `items.*.option_ids` | integer[] | no | max 30 |
| `subtotal` | integer | yes | 0 to 100,000,000 (minor units) |
| `currency` | string | yes | 3 letters |

`204`. Errors: `403`, `422` (`errors.brand_slug`, `errors.branch_id`).

Mounted by `MarketingTriggersServiceProvider` from `routes/marketing.php`, under `/api/v1` with the `api` group.

### `DELETE /me/cart`

Forget saved carts.

| Auth | Throttle |
|---|---|
| Sanctum, `app:customer` | `api` |

| Query | Type | Req. | Rules |
|---|---|---|---|
| `brand_slug` | string | no | max 80; only this brand's cart, else every brand |

`204`. Errors: `403`.

---

## 8. Restaurant (staff)

Every route needs a Sanctum token with ability `app:restaurant`. A branch or order outside the user's branches answers `404` (tenant scope); a visible one the user may not operate answers `403`.

### `GET /staff/branches`

The branch picker: branches the user works at, with live status and their role there.

| Auth | Throttle |
|---|---|
| Sanctum, `app:restaurant` | `api` |

`200`, **StaffBranch**:

```json
{
  "data": [ {
    "id": 3, "name": "Olaya",
    "brand": { "id": 1, "name": "Burger House", "primary_color": "#B5121B", "logo_url": null },
    "status": "paused", "busy_extra_minutes": 0, "paused_until": "2026-12-17T10:00:00Z",
    "auto_accept": false, "timezone": "Asia/Riyadh", "role": "branch_manager", "open_orders": 6
  } ]
}
```

`paused_until` is set only while `paused` or `closed`. `role` is `brand_manager`, `branch_manager` or `branch_staff`.

### `GET /branches/{id}/orders`

The live board: open (not final) orders, oldest first, up to 200.

| Auth | Throttle |
|---|---|
| Sanctum, `app:restaurant` | `api` |

`200` `{ "data": [Order (restaurant view)] }`. Errors: `403`, `404`.

In the restaurant view, `driver` is `{id, name, phone, vehicle}` from `driver_assigned` through `arrived`, else `null`.

### `GET /branches/{id}/orders/history`

Finished orders, newest first, 25 a page. Dates are local to the branch and inclusive.

| Auth | Throttle |
|---|---|
| Sanctum, `app:restaurant` | `api` |

| Query | Type | Req. | Rules |
|---|---|---|---|
| `from` | date | no | `YYYY-MM-DD`; default `to` minus 6 days |
| `to` | date | no | `YYYY-MM-DD`, not before `from`; default today |
| `status` | string | no | `delivered` · `cancelled` (rejected, cancelled by customer or branch, failed delivery) · `all` (default: every final status) |
| `q` | string | no | max 12; order code prefix, any case |
| `page` | integer | no | min 1 |

The range must be under 92 days. `200` paginated list of **Order** (restaurant view). Errors: `403`, `404`, `422` (`errors.from` for the range).

### `POST /orders/{code}/status`

Move an order along. The state machine decides which moves are legal from the current status.

| Auth | Throttle |
|---|---|
| Sanctum, `app:restaurant` (staff of the order's branch) | `api` |

| Field | Type | Req. | Rules |
|---|---|---|---|
| `status` | string | yes | `accepted` · `rejected` · `preparing` · `ready` · `delivered` · `cancelled_by_branch` |
| `reason` | string\|null | for `rejected`, `cancelled_by_branch` | max 40 |
| `prep_minutes` | integer\|null | no | 1 to 120; only with `accepted`; overrides the predicted prep time |

Lifecycle: `placed → pending_acceptance → accepted → preparing → ready → driver_assigned → driver_at_branch → picked_up → on_the_way → arrived → delivered`; pickup orders go `ready → delivered`. Side exits: `rejected`, `cancelled_by_customer`, `cancelled_by_branch`, `failed_delivery`, then `refunded`.

`200` `{ "data": Order (restaurant view) }`. Errors: `403`, `404`, `409` `{message, from, to}`, `422`.

Sending the same change again (the reply got lost) returns `200` with the order as it is, without a second event or push, when the same staff member made it. If a colleague made it first, it is a `409`.

### `GET /branches/{id}/drivers`

Online drivers of the company the branch can hand an order to, best pick first: assignable before busy, live before silent, nearest first.

| Auth | Throttle |
|---|---|
| Sanctum, `app:restaurant` (staff of the branch) | `api` |

```json
{ "data": [ {
  "id": 1, "name": "Yousef", "phone": "+9745…", "vehicle": "motorbike", "status": "available",
  "distance_km": 1.4, "active_orders": 0, "live": true, "last_seen_at": "…Z",
  "here": false, "assignable": true, "busy": null
} ] }
```

`active_orders` counts the orders the driver carries now (assigned, at the branch, picked up, on the way, arrived). `here`: their current trip is from this branch. `assignable`: free, or still collecting here (not picked up yet), **and** the phone reported within the branch's `dispatch.reassign_offline_seconds` (90 s by default; a silent phone would lose the trip at the next sweep). Otherwise `busy` says why: `on_road` (out with this branch's orders), `elsewhere` (another branch's trip), `not_reporting` (free, phone silent). Errors: `403`, `404` (another branch).

### `POST /orders/{code}/driver`

Hand a delivery order to a driver by hand, skipping the offer. For an `accepted`, `preparing` or `ready` delivery with no driver yet. An order the dispatcher hasn't planned gets its own trip; one on a trip still looking for a driver takes that trip with it (any open offer is withdrawn). A driver still collecting from this branch takes the order onto their trip (`trip.updated` with `notify: order_added`); otherwise they get it at once (`notify: assigned`, push).

| Auth | Throttle |
|---|---|
| Sanctum, `app:restaurant` (staff of the order's branch) | `throttle:30,1` |

| Field | Type | Req. | Rules |
|---|---|---|---|
| `driver_id` | integer | yes | min 1; a driver of the same company |

`200` `{ "data": Order (restaurant view) }` with `driver` set. Errors: `403`; `404` (another branch's order, or not this company's driver); `409` `errors.status`: the order can't take a driver now, the driver is offline, busy on another branch's trip, or their phone isn't reporting; `422`.

### `POST /branches/{id}/controls`

Busy, pause, close for today, or open, from the tablet. `close_today` needs `branch_manager` or above.

| Auth | Throttle |
|---|---|
| Sanctum, `app:restaurant` | `api` |

| Field | Type | Req. | Rules |
|---|---|---|---|
| `action` | string | yes | `busy` · `pause` · `close_today` · `open` |
| `minutes` | integer | busy, pause | busy: `10`, `20`, `30` extra minutes; pause: `15`, `30`, `60`; prohibited for `close_today` and `open` |

`200` `{ "data": StaffBranch }`. Errors: `403` (including `close_today` by branch staff), `404`, `422` `errors.minutes`.

### `GET /branches/{id}/stock`

The stock screen: the branch menu with availability. Only the menu the branch serves is listed: the brand’s shared one, or its own. Products HQ switched off for the branch are left out.

| Auth | Throttle |
|---|---|
| Sanctum, `app:restaurant` | `api` |

`200`

```json
{ "data": { "categories": [ { "id": 10, "name": "Burgers", "products": [ {
  "id": 100, "name": "Classic", "image_url": null, "is_available": false, "out_of_stock_until": "2026-12-18T07:00:00Z",
  "option_groups": [ { "id": 7, "name": "Size", "options": [ { "id": 70, "name": "Large", "is_available": true, "out_of_stock_until": null } ] } ]
} ] } ] } }
```

`out_of_stock_until` is `null` for a manual sold-out (no end). Errors: `403`, `404`.

### `POST /branches/{id}/stock`

Mark a product or option sold out, or back in stock. Broadcasts `menu.stock_changed`; the public menu and quotes see it at once.

| Auth | Throttle |
|---|---|
| Sanctum, `app:restaurant` | `api` |

| Field | Type | Req. | Rules |
|---|---|---|---|
| `type` | string | yes | `product` · `option` |
| `id` | integer | yes | min 1 |
| `available` | boolean | yes | |
| `until` | string\|null | no | `tomorrow` (back at the next day's opening) · `manual` (default); used only when switching off |

`200` `{ "data": { "type": "product", "id": 100, "is_available": false, "out_of_stock_until": null } }`. Errors: `403`, `404`, `422` (`errors.id`: not on this branch's menu).

### `GET /branches/{id}/kpis`

The manager's day. Orders count on the local day they were placed; `revenue` and `avg_ticket` cover delivered orders; `late_percent` is the share that reached ready after the predicted ready time.

| Auth | Throttle |
|---|---|
| Sanctum, `app:restaurant` | `api` |

| Query | Type | Req. | Rules |
|---|---|---|---|
| `date` | date | no | `YYYY-MM-DD`; default today in the branch timezone |

`200`

```json
{ "data": { "date": "2026-12-17", "orders": 84, "completed": 76, "cancelled": 3, "revenue": 512400, "avg_ticket": 6742,
  "avg_prep_min": 13.4, "late_percent": 7.9, "rating": null,
  "by_hour": [ { "hour": 12, "orders": 11, "revenue": 70100 } ], "currency": "SAR" } }
```

Decimals keep their fraction (`13.0`, not `13`). `rating` is always `null` in the current code. Errors: `403`, `404`, `422`.

### `GET /branches/{id}/cash-summary`

Cash summary for one local day.

| Auth | Throttle |
|---|---|
| Sanctum, `app:restaurant` | `api` |

| Query | Type | Req. | Rules |
|---|---|---|---|
| `date` | date | no | `YYYY-MM-DD`; default today |

`200`

```json
{ "data": { "date": "2026-12-17", "currency": "SAR",
  "cash": { "orders": 41, "amount": 268300 }, "card": { "orders": 35, "amount": 244100 },
  "refunds": { "orders": 1, "amount": 4500 }, "pickup_cash_to_collect": 5800 } }
```

`cash` and `card` cover delivered orders; `pickup_cash_to_collect` is open cash pickup orders still to be paid at the counter. Errors: `403`, `404`, `422`.

---

## 9. Driver

Every route lives under `/driver`, needs a Sanctum token with ability `app:driver`, and a user of type `driver`. A driver user without a driver profile gets `403`. Another driver's offer, trip or order answers `404`. Flow refusals use the [driver error shape](#3-errors).

### `GET /driver/me`

D1: profile, status, open shift, cash and what the driver is on.

| Auth | Throttle |
|---|---|
| Sanctum, `app:driver` | `api` |

`200`, **DriverProfile**:

```json
{ "data": {
  "id": 4, "user_id": 55, "name": "Omar", "phone": "+9665…", "status": "available", "vehicle": "motorbike",
  "rating": 4.87, "active": true, "cash_in_hand": 12500, "cash_limit": 50000, "currency": "SAR",
  "shift": { "id": 301, "started_at": "2026-12-17T06:02:00Z", "orders_count": 5, "earnings": 6200, "cash_collected": 12500 },
  "current_offer_id": null, "current_trip_id": 812,
  "location_interval": { "on_trip_s": 4, "idle_s": 45 }
} }
```

`shift` is `null` while offline.

### `POST /driver/status`

D2: go online (opens a shift) or offline (closes it). Repeating the current status is harmless.

| Auth | Throttle |
|---|---|
| Sanctum, `app:driver` | `api` |

| Field | Type | Req. | Rules |
|---|---|---|---|
| `status` | string | yes | `online` · `offline` |

`200` `{ "data": DriverProfile }`. Errors: `403` going online with a deactivated account; `409` `errors.status` going offline mid-trip; `422`.

### `POST /driver/locations`

D3: batched location points. Send every `next_interval_s` seconds, including points buffered while offline from the network.

| Auth | Throttle |
|---|---|
| Sanctum, `app:driver` | 30 / min |

| Field | Type | Req. | Rules |
|---|---|---|---|
| `points` | array | yes | 1 to 50 |
| `points.*.lat` | number | yes | -90 to 90 |
| `points.*.lng` | number | yes | -180 to 180 |
| `points.*.accuracy` | number\|null | no | 0 to 100,000 (metres) |
| `points.*.speed` | number\|null | no | 0 to 400 |
| `points.*.heading` | integer\|null | no | 0 to 360 |
| `points.*.battery` | integer\|null | no | 0 to 100 |
| `points.*.recorded_at` | datetime | yes | within the last 24 hours, at most 1 minute ahead |

`200` `{ "data": { "accepted": 3, "next_interval_s": 4 } }` (`4` on a trip, `45` otherwise, from `platform.dispatch.location_interval`). Stored history keeps at most one point per 30 s. Errors: `409` `errors.status` while offline; `422`; `429`.

### `GET /driver/offers/current`

D4: the pending, unexpired offer, or `{"data": null}`. Stops show the zone only (as `area`) until accepted. `expires_in_s`: seconds left when the answer was sent; count down from receiving it, so a wrong phone clock doesn't matter. It is also in the `offer.new` event and, as a string, in the `driver.offer` push.

| Auth | Throttle |
|---|---|
| Sanctum, `app:driver` | `api` |

`200`, **Offer**:

```json
{ "data": {
  "id": 1201, "trip_id": 812, "expires_at": "2026-12-17T09:31:00Z", "expires_in_s": 27.4, "timeout_s": 30,
  "earnings": 1400, "currency": "SAR", "eta_to_branch_min": 4, "pickup_to_drop_km": 3.2, "total_km": 4.9,
  "orders_count": 2, "cash_to_collect": 6700,
  "branch": { "id": 3, "name": "Olaya", "brand": "Burger House", "brand_color": "#B5121B", "lat": 24.69, "lng": 46.68, "address": "…" },
  "stops": [ { "sequence": 1, "lat": 24.71, "lng": 46.67, "area": "66" } ]
} }
```

### `POST /driver/offers/{id}/accept`

D5: accept. Assigns the trip and moves its orders to `driver_assigned`. Accepting an already-accepted offer answers `200` with the trip.

| Auth | Throttle |
|---|---|
| Sanctum, `app:driver` | `api` |

`200` `{ "data": Trip }`. Errors: `404` no such offer; `409` `errors.offer` (expired, withdrawn, someone else's) or `errors.status`.

**Trip** (D5, D7 to D12):

```json
{ "data": {
  "id": 812, "status": "at_branch",
  "assigned_at": "…Z", "arrived_branch_at": "…Z", "picked_up_at": null, "completed_at": null,
  "earnings": 1400, "currency": "SAR", "distance_km": 3.2,
  "branch": { "id": 3, "name": "Olaya", "brand": "Burger House", "brand_color": "#B5121B", "lat": 24.69, "lng": 46.68, "address": "…", "phone": "+9661…" },
  "arrival_radius_m": 300,
  "next_action": "pickup",
  "stops": [ {
    "sequence": 1, "order_code": "K7Q4MZ", "status": "driver_at_branch", "ready": true,
    "customer": { "name": "Sara", "phone": "+9665…" },
    "address": { "line": "…", "area": "…", "zone": "66", "building": "12", "floor": "2", "apartment": "5", "notes": "…", "car_plate": null, "lat": 24.71, "lng": 46.67 },
    "payment_method": "cash", "requires_code": true, "total": 6700, "cash_to_collect": 6700, "items_count": 3, "notes": null,
    "arrived_at": null, "delivered_at": null
  } ]
} }
```

`next_action` tells the app which single button to show: `arrive_branch`, `wait_ready`, `pickup`, `arrive_customer`, `deliver`, `done`. The customer's phone is `null` once the trip is no longer active. `arrival_radius_m`: "arrived" only counts within this many metres of the restaurant or the customer (`delivery.arrival_radius_m`: 10 m to 10 km, 300 by default); `null` where the admin picked "any distance" (0). `requires_code`: the stop needs the customer's 4-digit code (`delivery.require_code`); `false` means the driver hands over with `method: handed`.

### `POST /driver/offers/{id}/decline`

D6: decline; the next driver is offered the trip at once.

| Auth | Throttle |
|---|---|
| Sanctum, `app:driver` | `api` |

| Field | Type | Req. | Rules |
|---|---|---|---|
| `reason` | string\|null | no | max 120 |

`200` `{ "data": { "id": 1201, "status": "declined" } }`. Errors: `404`, `409` `errors.offer`.

### `GET /driver/trips/current`

D7: the active trip, or `{"data": null}`.

| Auth | Throttle |
|---|---|
| Sanctum, `app:driver` | `api` |

`200` `{ "data": Trip | null }`.

### `POST /driver/trips/{id}/arrived-branch`

D8: arrived at the branch; orders move to `driver_at_branch`. Only within the trip's `arrival_radius_m` of the restaurant: send where the phone is. Without a position the driver's last upload counts if under 2 minutes old (`platform.dispatch.arrival_fix_seconds`).

| Auth | Throttle |
|---|---|
| Sanctum, `app:driver` | `api` |

| Field | Type | Req. | Rules |
|---|---|---|---|
| `lat` | number\|null | no | -90 to 90; with `lng` |
| `lng` | number\|null | no | -180 to 180; with `lat` |
| `accuracy` | number\|null | no | metres, 0 to 100,000; widens the circle by up to 100 m |

`200` `{ "data": Trip }`. Errors: `404`, `409` `errors.status`, `422` `errors.location` (e.g. "You're 3.3 km from the restaurant. Get within 300 m to check in.", with `distance_m` and `radius_m`; without any position it asks to turn location on).

### `POST /driver/trips/{id}/pickup`

D9: picked up every order of the trip. The codes must match the trip's order codes; orders move to `picked_up`, then `on_the_way`.

| Auth | Throttle |
|---|---|
| Sanctum, `app:driver` | `api` |

| Field | Type | Req. | Rules |
|---|---|---|---|
| `order_codes` | string[] | yes | 1 to 10; each max 12 |

`200` `{ "data": Trip }`. Errors: `404`; `409` `errors.status` (not arrived yet, or an order not ready); `422` `errors.order_codes`.

### `POST /driver/orders/{code}/arrived`

D10: arrived at the customer. Only within the trip's `arrival_radius_m` of the customer's pin, as for D8.

| Auth | Throttle |
|---|---|
| Sanctum, `app:driver` | `api` |

| Field | Type | Req. | Rules |
|---|---|---|---|
| `lat` | number\|null | no | -90 to 90; with `lng` |
| `lng` | number\|null | no | -180 to 180; with `lat` |
| `accuracy` | number\|null | no | metres, 0 to 100,000; widens the circle by up to 100 m |

`200` `{ "data": Trip }`. Errors: `404` not an order on this driver's trips, `409` `errors.status`, `422` `errors.location`.

### `POST /driver/orders/{code}/deliver`

D11: delivered, with proof. JSON for the code, `multipart/form-data` for a photo.

| Auth | Throttle |
|---|---|
| Sanctum, `app:driver` | `api` |

| Field | Type | Req. | Rules |
|---|---|---|---|
| `method` | string | yes | `otp` · `photo` · `handed` (only where the stop's `requires_code` is `false`) |
| `otp` | string | for `otp` | max 8; the customer's 4-digit delivery code |
| `photo` | file | for `photo` | jpg, jpeg, png, webp; max 8 MB |
| `cash_collected` | integer\|null | cash orders | 0 to 100,000,000 (minor units); must not be sent for card orders |
| `lat`, `lng`, `accuracy` | number\|null | no | as for D8; checked when delivering straight from `on_the_way` (no D10 first) |

`200` `{ "data": Trip }`. Errors: `404`; `409` `errors.status`; `422` `errors.otp` (tries left, or `handed` where the code is required), `errors.cash_collected`, `errors.photo`, `errors.location`; `429` `errors.otp` after 5 wrong codes (locked 10 minutes; `platform.dispatch.otp_*`).

### `POST /driver/orders/{code}/fail`

D12: the delivery failed.

| Auth | Throttle |
|---|---|
| Sanctum, `app:driver` | `api` |

| Field | Type | Req. | Rules |
|---|---|---|---|
| `reason` | string | yes | `customer_unreachable` · `wrong_address` · `refused` · `other` |
| `note` | string\|null | no | max 500 |

`200` `{ "data": Trip }`. Errors: `404`, `409` `errors.status`, `422`.

### `GET /driver/earnings`

D13: earnings for today or this week (company timezone; the week starts on Sunday).

| Auth | Throttle |
|---|---|
| Sanctum, `app:driver` | `api` |

| Query | Type | Req. | Rules |
|---|---|---|---|
| `period` | string | no | `today` (default) · `week` |

`200`

```json
{ "data": {
  "period": "today", "from": "2026-12-16T21:00:00Z", "to": "2026-12-17T21:00:00Z", "currency": "SAR",
  "total": 6200, "trips_count": 4, "orders_count": 5, "distance_km": 18.6, "online_minutes": 212,
  "by_type": { "base": 2000, "distance": 2600, "per_order": 1000, "peak_bonus": 600, "adjustment": 0 },
  "trips": [ { "trip_id": 812, "completed_at": "…Z", "branch": "Olaya", "orders_count": 2, "distance_km": 3.2, "earnings": 1400 } ]
} }
```

Errors: `422`.

### `GET /driver/shifts`

D14: shift history, newest first, 20 a page.

| Auth | Throttle |
|---|---|
| Sanctum, `app:driver` | `api` |

`200` paginated list:

```json
{ "id": 301, "started_at": "…Z", "ended_at": null, "orders_count": 5, "distance_km": 18.6,
  "earnings": 6200, "cash_collected": 12500, "cash_handed_in": 0, "reconciled": false }
```

### `GET /driver/cash`

D15: cash in hand and the last 50 ledger entries.

| Auth | Throttle |
|---|---|
| Sanctum, `app:driver` | `api` |

`200`

```json
{ "data": { "cash_in_hand": 12500, "cash_limit": 50000, "currency": "SAR",
  "ledger": [ { "id": 88, "type": "cod_collected", "amount": 6700, "balance_after": 12500, "order_code": "K7Q4MZ", "created_at": "…Z" } ] } }
```

`type`: `cod_collected`, `handed_in`, `adjustment`.

---

## 10. Marketing

### `POST /marketing/opens`

Record that a campaign message was opened: the app posts the token from a tapped push (`data.mc`), the web app posts the `?mc=` value from a landing link. Always `204`, whether or not the token exists, so tokens can't be probed.

| Auth | Throttle |
|---|---|
| none | 30 / min |

| Field | Type | Req. | Rules |
|---|---|---|---|
| `token` | string | yes | max 64 |

`204`. Errors: `422` no token, `429`.

The customer cart snapshot (`PUT`/`DELETE /me/cart`) belongs to the marketing module too; it is documented under [Customer](#put-mecart).

---

## 11. Webhooks

Meta's WhatsApp Cloud API webhook, mounted by `WhatsAppServiceProvider` at **`/webhooks/whatsapp`** (not under `/api`). It is stateless: no session, no CSRF, no Sanctum, no `api` group (so no `Accept-Language` handling and no `api` limiter). Because the path is outside `/api/*`, errors render as JSON only when the request sends `Accept: application/json`. Setup is described in [`docs/whatsapp.md`](whatsapp.md).

### `GET /webhooks/whatsapp`

Subscription handshake.

| Auth | Throttle |
|---|---|
| `hub.verify_token` must equal `WHATSAPP_VERIFY_TOKEN` | `whatsapp-webhook` |

| Query | Req. | Rules |
|---|---|---|
| `hub.mode` | yes | `subscribe` |
| `hub.verify_token` | yes | the configured verify token (constant-time compare) |
| `hub.challenge` | yes | echoed back |

`200` `text/plain` with the challenge. Errors: `403` on any mismatch or when no verify token is configured.

### `POST /webhooks/whatsapp`

Inbound messages and delivery statuses. The raw body must be signed: `X-Hub-Signature-256: sha256=<hex HMAC-SHA256 of the body with WHATSAPP_APP_SECRET>`. The payload is queued (`ProcessWhatsAppWebhook`) and acknowledged at once, so Meta does not retry.

| Auth | Throttle |
|---|---|
| `X-Hub-Signature-256` | `whatsapp-webhook` |

`200` `{ "received": true }`. A byte-identical body seen again within 24 hours is acknowledged as `{ "received": true, "duplicate": true }` and not queued (replay guard). Errors: `403` missing or wrong signature, or no app secret configured; `400` body is not a JSON object.

---

## 12. Live updates

Reverb (Pusher protocol). Private channels are authorised at **`POST /api/broadcasting/auth`** with the same `Authorization: Bearer` token (`api` group plus `auth:sanctum`). Rules live in `backend/routes/channels.php`.

| Channel | Who may join | Events |
|---|---|---|
| `private-branch.{branchId}` | users who may operate the branch | `order.status_changed`, `order.escalated`, `order.rerouted`, `branch.status_changed`, `menu.stock_changed` |
| `private-order.{orderId}` | the order's customer, branch staff, its driver | `order.status_changed`, `order.rerouted` |
| `private-driver.{userId}` | that driver (user id, type `driver`) | `offer.new`, `offer.withdrawn`, `trip.updated`, `trip.withdrawn`, `order.status_changed` |
| `private-dispatch.{companyId}` | `hq_admin` staff of the company | `dispatch.alert` |
| `track.{token}` (public) | anyone holding the tracking link | `tracking.updated`, `tracking.driver` |

`tracking.updated` carries `{status, status_label, is_final, eta, driver}` as in `GET /track/{code}`, in the customer’s own language. Event payload classes live in `backend/app/Domain/*/Events/`; `docs/openapi.yaml` (info section) describes each payload.

---

## 13. Enumerations

| Name | Values |
|---|---|
| Client app | `customer`, `restaurant`, `driver` |
| OTP channel | `sms`, `whatsapp` |
| Order type | `delivery`, `pickup` |
| Order channel | `app`, `web`, `whatsapp`, `pos` |
| Order status | `placed`, `pending_acceptance`, `accepted`, `preparing`, `ready`, `driver_assigned`, `driver_at_branch`, `picked_up`, `on_the_way`, `arrived`, `delivered`, `rejected`, `cancelled_by_customer`, `cancelled_by_branch`, `failed_delivery`, `refunded` |
| Payment method | `cash`, `card` |
| Payment status | `pending`, `authorized`, `paid`, `voided`, `refunded`, `failed` |
| Branch status | `open`, `busy`, `paused`, `closed` |
| User type | `staff`, `driver`, `customer` |
| Roles | `hq_admin`, `brand_manager`, `branch_manager`, `branch_staff`, `driver`, `customer` |
| Driver status | `offline`, `available`, `on_trip` |
| Vehicle | `motorbike`, `car`, `bicycle` |
| Trip status | `pending`, `offering`, `assigned`, `at_branch`, `picked_up`, `completed`, `cancelled` |
| Offer status | `pending`, `accepted`, `declined`, `expired`, `withdrawn` |
| Next action | `arrive_branch`, `wait_ready`, `pickup`, `arrive_customer`, `deliver`, `done` |
| Proof method | `otp`, `photo` |
| Fail reason | `customer_unreachable`, `wrong_address`, `refused`, `other` |
| Earning type | `base`, `distance`, `per_order`, `peak_bonus`, `adjustment` |
| Cash entry type | `cod_collected`, `handed_in`, `adjustment` |
| Loyalty ledger type | `earn`, `redeem`, `referral_bonus`, `welcome_bonus`, `reversal`, `adjustment`, `birthday_bonus`, `expire` |
| Loyalty tier | `bronze`, `silver`, `gold`, `platinum` |
| Route-unavailable reason | `outside_zone`, `branch_inactive`, `paused`, `closed`, `overloaded`, `items`, `min_order` |

Order status labels (`status_label`) are localized; key off `status`.

---

## Known gaps in openapi.yaml

Checked against the code on branch `phase-9`:

- **Missing endpoints:** `POST /api/v1/auth/whatsapp-link`, `GET /webhooks/whatsapp` and `POST /webhooks/whatsapp` are not in the spec.
- **OTP:** the spec says verify is limited to 10/min; it now uses the `otp-verify` limiter (10/min per IP and 10 per 10 min per phone) plus a per-phone lock after 10 wrong codes in 30 minutes. Resend cooldown and decoy codes are not described.
- **WhatsApp webhook replays:** the `duplicate: true` acknowledgement is undocumented there (the endpoint itself is missing).
- **`POST /driver/locations`:** the spec says points older than 10 minutes are refused; the request accepts `recorded_at` up to 24 hours old (and at most 1 minute ahead).
- **`POST /driver/trips/{id}/pickup`:** the spec caps `order_codes` at 3 items; the code allows 10.
- **`GET /branches/{id}/kpis`:** the spec says `rating` stays null "until Phase 7"; Phase 7 has shipped and the field is still always `null`.
- **App checks:** the spec implies every customer route answers `403` to another app's token; `GET /orders`, `GET /orders/{code}`, cancel, and listing or deleting addresses accept any app's token (see [§7](#7-customer)).
