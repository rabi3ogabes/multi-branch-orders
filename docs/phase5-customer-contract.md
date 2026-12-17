# Phase 5 contract: customer web app (PWA) ⇄ API

The single source of truth for the Phase 5 swarm. The backend builds exactly these endpoints and
pages. The Flutter customer app codes against exactly these shapes. Anything not listed is out of
scope (WhatsApp is Phase 6; marketing campaigns and tiers are Phase 7).

The Phase 1–4 conventions still hold:
- Routes live under `/api/v1`, and the payload sits in `data`.
- Money is in integer minor units. Times are UTC ISO 8601.
- `Accept-Language` localises the response.
- Customer endpoints need `auth:sanctum` and the `app:customer` ability (see the Phase 2 `/orders` group).
- Public endpoints have no auth and are throttled.

Endpoints that already exist and stay as they are:
- `GET /brands`, `GET /brands/{slug}`
- `GET /branches/{id}`, `GET /branches/{id}/menu`
- `GET /zones/lookup`
- `POST /orders/quote`, `POST /orders`
- `GET /orders`, `GET /orders/{code}`, `POST /orders/{code}/cancel`
- `/me/addresses`
- `/devices` (already accepts `platform: web`)
- `/auth/otp/*`, `/me`

## 0. Ownership

| Agent | Owns |
|---|---|
| **backend** | `backend/**` API side: migrations, `app/Domain/{Loyalty,Customers,Orders,Tracking}/**` additions, `app/Http/{Controllers,Requests,Resources}/Api/V1/**` (customer endpoints), `routes/api.php`, `routes/channels.php`, events, settings, lang, Pest tests under `tests/Feature/Customer/` and `tests/Unit/Loyalty/`, `docs/openapi.yaml` |
| **web** | `backend/routes/web.php`, `backend/app/Http/Controllers/Web/**`, `backend/app/Domain/Seo/**`, `backend/resources/views/web/**`, `backend/lang/{en,ar}/web.php`, Pest tests under `tests/Feature/Web/` |
| **customer-foundation** | `apps/customer/` except the feature folders below: pubspec, `web/` (index.html for dev, manifest.json, icons), `lib/main.dart`, `lib/src/{app.dart,data,session,location,cart,shell,settings,shared,push}/**` and their tests, plus `apps/customer/i18n_fragments/foundation.{en,ar}.json` |
| **customer-features** | `apps/customer/lib/src/{foodcourt,storefront,checkout,tracking,orders,wallet}/**`, their tests, and `apps/customer/i18n_fragments/features.{en,ar}.json` |

Nobody edits `packages/**`, `packages/core/assets/translations/*` (the lead merges the fragments),
`docs/deliverables`, or another agent's paths. The backend and web agents both run the full Pest
suite. If a failure is in the other agent's area, they say so in their report and do not fix it.

## 1. Data model (backend)

The migration is `2026_12_19_000100_create_customer_experience_tables.php`.
- **orders** gains `tracking_token` (string 32, unique, nullable). It is filled at checkout with 32 random URL-safe characters. Existing rows get a token in the migration.
- **ratings**:
  - `order_id` (unique FK), `customer_id`, `company_id`, `branch_id`, `driver_id` (nullable FK to drivers)
  - `food_stars` (1–5), `delivery_stars` (1–5, nullable; delivery orders only)
  - `tags` (json list, nullable; e.g. `["hot","fast","friendly","cold","late","missing_item"]`)
  - `comment` (string 500, nullable)
  - timestamps
- **loyalty_ledger**:
  - `customer_id`, `company_id`, `order_id` (nullable)
  - `type`: `earn|redeem|referral_bonus|welcome_bonus|reversal|adjustment`
  - `points` (signed int), `balance_after` (int), `note` (nullable)
  - `created_at` only
  - `customers.points` stays the cached balance and is updated in the same transaction.
- **orders** gains `points_redeemed` (int, default 0) and `points_discount` (int minor, default 0). It is included in `discount`.

Settings go in `SettingDefinitions`, group **Loyalty** (company and brand level):

| Key | Type | Default | Meaning |
|---|---|---|---|
| `loyalty.enabled` | bool | true | |
| `loyalty.points_per_unit` | int | 1 | points per 1 major currency unit of subtotal, earned on delivery |
| `loyalty.point_value` | int | 5 | minor units per point, so 100 points = SAR 5.00 |
| `loyalty.max_redeem_percent` | int | 50 | of the subtotal |
| `loyalty.min_redeem_points` | int | 100 | |
| `referral.referrer_points` | int | 500 | |
| `referral.referee_points` | int | 250 | |

### Rules
- **Earning.** When an order becomes `delivered` (or `picked_up` at the counter for pickup orders, which the state machine reaches as `delivered`), the customer earns `floor(subtotal_major × points_per_unit)` in one `earn` row. This happens once per order (idempotent). A `refunded` order adds a `reversal` row for both earned and redeemed points (never below 0).
- **Redeeming.** Quote and checkout accept `points` (int ≥ 0).
  - The amount used is `min(points, balance, floor(subtotal × max_redeem% / point_value))`.
  - It is 0 below `min_redeem_points`, or if loyalty is disabled.
  - The discount equals points × point_value.
  - At checkout a `redeem` row (negative) is written in the order transaction.
  - A cancellation before acceptance gives the points back (`reversal`).
- **Referral.**
  - Checkout accepts `referral_code` only on the customer's first order. It must not be their own code, and `referred_by` must still be null.
  - An invalid code gives 422 `errors.referral_code`; a code that can no longer be used is silently ignored.
  - `referred_by` is set at checkout.
  - When that first order is delivered, the referee gets `welcome_bonus` (`referee_points`) and the referrer gets `referral_bonus` (`referrer_points`). Each is paid once.
- **Ratings.**
  - Allowed once per order, within 7 days of `delivered_at`, and only by the order's customer.
  - `delivery_stars` must be present on delivery orders that had a driver, and absent otherwise.
  - When a rating with `delivery_stars` arrives, `drivers.rating` is recomputed as the average of that driver's last 100 `delivery_stars`, rounded to 2 decimals.

## 2. Customer endpoints

| # | Method & path | Auth | Purpose |
|---|---|---|---|
| C1 | `GET /foodcourt?lat=&lng=` | public | Brands delivering to this point, each with its best branch (lowest routing score; reuse `RoutingService`/`ZoneService`) |
| C2 | `GET /brands/{slug}/storefront?lat=&lng=` | public | Brand theme, the branch that would serve (or nearest open branch for pickup), and the full menu, in one call |
| C3 | `POST /orders/quote` *(extend)* | public | Adds `points` (needs auth to apply; ignored for guests) and returns the `loyalty` block |
| C4 | `POST /orders` *(extend)* | customer | Adds `points` and `referral_code` |
| C5 | `GET /orders/{code}` and `GET /orders` *(extend)* | customer | Adds `tracking_url`, `can_rate`, `rating`, and `driver` (see below) |
| C6 | `POST /orders/{code}/reorder` | customer | Rebuilds the cart from a past order against the current menu |
| C7 | `POST /orders/{code}/rating` | customer | Rate food and delivery |
| C8 | `GET /me/loyalty` | customer | Balance, value, ledger, referral info |
| C9 | `GET /track/{code}?k={token}` | public, throttle 60/min | Public tracking, tokenized |
| C10 | `PATCH /me` | customer | `{name?, locale?, push_opt_in?, wa_opt_in?, birthday?}` updates the profile (and returns it, shaped like `/me`) |

### C1 `GET /foodcourt?lat=24.71&lng=46.67`
```json
{ "data": [ {
  "brand": { "id": 1, "slug": "burger-house", "name": "Burger House", "tagline": "…", "logo_url": "…", "cover_url": null, "colors": { "primary": "#C8102E" } },
  "branch": { "id": 3, "name": "Olaya", "status": "open", "distance_km": 2.4 },
  "eta_min": 28, "delivery_fee": 900, "min_order": 3000, "currency": "SAR", "open": true, "opens_at": null
} ], "meta": { "covered": true } }
```
- Open brands come first, sorted by ETA. Closed brands that cover the point come after them, with `open: false` and `opens_at` set.
- `cover_url` is null unless brands has a cover. Do not add a column for it.

### C2 `GET /brands/{slug}/storefront?lat=&lng=`
```json
{ "data": {
  "brand": { …same as C1… },
  "branch": { "id": 3, "name": "Olaya", "status": "open", "phone": "…", "location": {"lat":…,"lng":…}, "distance_km": 2.4, "opens_at": null },
  "delivery": { "available": true, "eta_min": 28, "delivery_fee": 900, "min_order": 3000 },
  "pickup": { "available": true, "prep_min": 15 },
  "currency": "SAR",
  "menu": { …exactly the payload of GET /branches/{id}/menu `data`… }
} }
```
- Without `lat`/`lng`, or when the point isn't covered: `delivery.available` is false and the branch is the brand's first open branch (else its first active one) for pickup.
- An unknown slug returns 404.

### C3/C4 additions
- The request takes `points` (int, optional) and, for C4 only, `referral_code` (string ≤ 12, optional).
- The quote response gains:
  ```json
  "loyalty": { "enabled": true, "balance": 1240, "point_value": 5, "max_points": 600, "applied_points": 600, "discount": 3000 }
  ```
- For guests, `balance` is 0 and `applied_points` is 0.
- The money totals include the points discount.

### C5 order resource additions (customer view)
- `tracking_url`: `"{APP_URL}/t/{code}?k={token}"`
- `can_rate`: bool
- `rating`: `{food_stars, delivery_stars, tags, comment}` or null
- `driver`: `{ "name": "Yousef", "phone": "+9665…", "vehicle": "motorbike", "rating": 4.9, "location": {"lat":…,"lng":…, "updated_at": "…"} }`
  - Present from `driver_assigned` until final.
  - Null otherwise, and always null for staff views.
- `points_redeemed`, `points_earned` (int; 0 until delivered).

### C6 `POST /orders/{code}/reorder`
```json
{ "data": {
  "brand": { "id": 1, "slug": "burger-house" }, "branch_id": 3, "type": "delivery", "address_id": 9,
  "items": [ { "product_id": 10, "quantity": 2, "option_ids": [4, 7], "notes": null } ],
  "unavailable": [ { "name": "Truffle Fries", "reason": "sold_out|removed|option_removed" } ]
} }
```
Items whose product or required option no longer exists, or is sold out, move to `unavailable`. Removed optional options are dropped, and the item is kept with reason `option_removed`, listed under `unavailable` as well. The app then quotes as usual.

### C7 `POST /orders/{code}/rating`
- Body: `{ "food_stars": 5, "delivery_stars": 4, "tags": ["hot"], "comment": "…" }`
- Returns 201 with the rating.
- Rating twice returns 409 `errors.rating`. Rating too late, or before the order is delivered, returns 422.

### C8 `GET /me/loyalty`
```json
{ "data": {
  "balance": 1240, "value": 6200, "currency": "SAR", "point_value": 5, "points_per_unit": 1,
  "referral": { "code": "SARA7K", "url": "{APP_URL}/?ref=SARA7K", "referees": 3, "earned_points": 1500,
                "referrer_points": 500, "referee_points": 250 },
  "ledger": [ { "id": 1, "type": "earn", "points": 64, "balance_after": 1240, "order_code": "BH7K2Q", "created_at": "…" } ]
} }
```
The ledger shows the last 50 entries.

### C9 `GET /track/{code}?k={token}` (public)
- A wrong or missing token returns 404, the same response as an unknown code.
- Returns:
```json
{ "data": {
  "code": "BH7K2Q", "status": "on_the_way", "status_label": "…", "is_final": false, "type": "delivery",
  "brand": { "name": "Burger House", "logo_url": "…", "colors": {…} },
  "branch": { "name": "Olaya", "phone": "+9661…", "location": {"lat":…,"lng":…} },
  "destination": { "lat": 24.72, "lng": 46.68 },
  "eta": { "promised_at": "…", "minutes_left": 12 },
  "driver": { "name": "Yousef", "phone": "+9665…", "vehicle": "motorbike", "location": {"lat":…,"lng":…,"updated_at":"…"} },
  "delivery_code": "4821",
  "timeline": [ { "status": "placed", "label": "…", "at": "…" } ],
  "items_count": 3, "total": 6400, "currency": "SAR",
  "realtime": { "channel": "track.{token}" }
} }
```
- `driver` is null outside `driver_assigned…arrived`.
- `delivery_code` is shown only while the order isn't final.
- `minutes_left` is `max(0, ceil((promised_at − now)/60))`, or null.
- Customer name, address text and phone are never included.

### Realtime (public tracking)
- The public channel `track.{token}` (not private) carries:
  - `tracking.updated`: `{status, status_label, is_final, eta:{promised_at, minutes_left}, driver?}`, on every status change and reroute.
  - `tracking.driver`: `{lat, lng, updated_at}`, at most once per 5 s per order, fed by the Phase 4 location ingest when the driver has active orders.
- The existing private `order.{id}` keeps its events.
- Add `broadcastAs` names, and document them in openapi.

## 3. Web pages: SEO shell and PWA (web agent)

The Laravel web routes serve the customer app's HTML shell. Flutter's built `build/web/*` is copied into `backend/public/` at deploy time, except `index.html` (the README documents this). The shell:

| Route | Shell |
|---|---|
| `/` | Food court: title, description, OG |
| `/b/{slug}` | Brand storefront, with full SEO |
| `/t/{code}` | Tracking: `noindex`, generic title, no order data in HTML |
| `/orders`, `/orders/{code}`, `/wallet`, `/account`, `/checkout` | Generic shell, `noindex` |
| `/sitemap.xml` | `/` and each active brand's `/b/{slug}`, in `ar` and `en` with `xhtml:link` alternates, plus `lastmod` |
| `/robots.txt` | Allow all, disallow `/t/`, `/orders`, `/checkout`, `/wallet`, `/account`, `/admin`, `/api`; point to the sitemap |
| `/firebase-messaging-sw.js` | Generated from `config('platform.push.web.*')` (`FCM_WEB_API_KEY`, `FCM_WEB_PROJECT_ID`, `FCM_WEB_SENDER_ID`, `FCM_WEB_APP_ID`), or 404 when not configured. Never commit real values. |

The brand page `/b/{slug}` contains:
- `<html lang dir>` from `?lang=ar|en` (default: `Accept-Language`, else ar).
- title, meta description, canonical, and `hreflang` alternates (`ar`, `en`, `x-default`).
- OG and Twitter cards, using the logo or cover as the image.
- `theme-color` taken from the brand's primary colour.
- JSON-LD `Restaurant`: name, url, logo, servesCuisine (if known), telephone and address of the first branch, geo, openingHoursSpecification from the branch hours, priceRange. It also has `hasMenu` → `Menu` → `hasMenuSection` → `MenuItem` with `offers.price` and `priceCurrency`.
- A lightweight **server-rendered menu** inside `<main id="seo">`: categories, items, prices, the brand logo, and CSS inline under 6 KB.
  - This gives the first paint and the LCP before Flutter loads.
  - The Flutter host element `<div id="app">` sits on top.
  - The SEO block is hidden once Flutter signals ready: the app calls `window.__appReady?.()` after its first frame (customer-foundation implements the call), and the web agent's script removes `#seo`.
- `<link rel="manifest" href="/manifest.json">` and `apple-touch-icon`.
- `flutter_bootstrap.js` loaded `defer` after the content, with `preconnect` hints.

There is no external CSS or JS framework, and the 404 is branded.

The PWA manifest lives at `apps/customer/web/manifest.json` (customer-foundation). It has `name`, `short_name`, `start_url "/"`, `display "standalone"`, the colours, and 192/512 maskable icons. The icons are generated as simple brand-neutral PNGs.

Tests check:
- the head tags per brand and per language;
- the JSON-LD parses and includes the menu items;
- the sitemap is valid XML with its alternates;
- robots;
- the shell responds 200 when `public/flutter_bootstrap.js` is missing. In that case it still renders, and a comment notes the app isn't built.
- an unknown brand returns 404;
- the firebase service worker answers 404 when push is unconfigured, and returns JS when configured.

## 4. Customer app (Flutter, web-first)

Web is the primary target, using the path URL strategy (`usePathUrlStrategy()`). Mobile builds come later and must still compile, so `dart:html` and `package:web` are allowed only behind conditional imports in `shared/web_bridge*.dart` (foundation).

Layout under `apps/customer/lib/src/`:
```
data/       json.dart, models/{brand,storefront,menu,cart_line,quote,order,tracking,loyalty,rating,address,me}.dart, models.dart,
            customer_api.dart (CustomerApi), auth_api.dart, data_providers.dart, key_value_store.dart
session/    session_controller.dart, session_state.dart, otp_sheet.dart (inline phone + code sheet; returns bool)
location/   location_controller.dart (current point: detect via geolocator or chosen on map; persisted), location_picker_sheet.dart (flutter_map pin picker)
cart/       cart_controller.dart (one brand per cart; switching brand asks to clear), cart_state.dart (persisted)
push/       web_push.dart (opt-in after first order; FCM web token → /devices platform web; no-op if Firebase unconfigured)
shell/      app_routes.dart, router.dart, app_shell.dart (top bar: location chip, cart button, account), not_found_screen.dart
settings/   account_screen.dart (profile, addresses, language, sign out)
shared/     web_bridge.dart (+ _web / _stub), formatters.dart, ltr.dart, brand_theme.dart (ThemeData from brand colours)
foodcourt/  foodcourt_screen.dart (location first → brands list/grid with ETA, fee, closed state)
storefront/ storefront_screen.dart (brand theme, sticky category tabs synced with scroll, search), item_sheet.dart (options, quantity, notes, required groups),
            cart_drawer.dart (side on wide, bottom sheet on narrow), storefront_controller.dart
checkout/   checkout_screen.dart (ONE screen: OTP inline if guest, delivery/pickup, address (saved or pin + details), payment cash/card,
            coupon, points toggle, referral (first order), live quote, place order), checkout_controller.dart
tracking/   tracking_screen.dart (status timeline, flutter_map with branch, destination and live driver, ETA countdown, call driver,
            delivery code, share link), tracking_controller.dart (Reverb public channel + 20 s poll fallback)
orders/     orders_screen.dart (history, one-tap reorder), order_detail_screen.dart, rating_sheet.dart
wallet/     wallet_screen.dart (balance, value, ledger, referral code with share/copy)
```

### Dart data API (customer-foundation implements, customer-features consumes; the names are binding)
```dart
enum OrderType { delivery, pickup }
enum PaymentMethod { cash, card }

class BrandSummary { int id; String slug; String name; String? tagline; String? logoUrl; String? coverUrl; String? primaryColor; }
class FoodCourtEntry { BrandSummary brand; int branchId; String branchName; double? distanceKm; int? etaMin; int deliveryFee;
  int minOrder; String currency; bool open; DateTime? opensAt; }
class Storefront { BrandSummary brand; StoreBranch branch; DeliveryInfo delivery; PickupInfo pickup; String currency; Menu menu; }
class StoreBranch { int id; String name; String status; String? phone; double lat; double lng; double? distanceKm; DateTime? opensAt; }
class DeliveryInfo { bool available; int? etaMin; int deliveryFee; int minOrder; }
class PickupInfo { bool available; int? prepMin; }
class Menu { List<MenuCategory> categories; }                       // mirrors GET /branches/{id}/menu (read MenuBuilder output)
class MenuCategory { int id; String name; List<MenuProduct> products; }
class MenuProduct { int id; String name; String? description; String? imageUrl; int price; bool available; int? prepMinutes;
  List<OptionGroup> optionGroups; }
class OptionGroup { int id; String name; int minSelect; int maxSelect; bool get required; List<MenuOption> options; }
class MenuOption { int id; String name; int priceDelta; bool available; }
class CartLine { String key; MenuProduct product; int quantity; List<MenuOption> options; String? notes; int get unitPrice; int get lineTotal;
  Map<String, Object?> toQuoteJson(); }
class Quote { int subtotal; int deliveryFee; int discount; int total; String currency; int? etaMin; String? couponError;
  LoyaltyQuote loyalty; int branchId; }
class LoyaltyQuote { bool enabled; int balance; int pointValue; int maxPoints; int appliedPoints; int discount; }
class CustomerOrder { String code; String status; String statusLabel; bool isFinal; bool canCancel; bool canRate; OrderType type;
  int total; int subtotal; int deliveryFee; int discount; String currency; String paymentMethod; String? trackingUrl;
  String? deliveryCode; DateTime placedAt; DateTime? promisedAt; int? etaMin; String brandName; int? brandId; String branchName;
  List<OrderItemLine> items; List<TimelineEntry> timeline; DriverInfo? driver; OrderRating? rating; int pointsEarned; int pointsRedeemed; }
class OrderItemLine { int productId; String name; int quantity; int lineTotal; List<String> options; }
class TimelineEntry { String status; String label; DateTime at; }
class DriverInfo { String name; String? phone; String? vehicle; double? rating; double? lat; double? lng; DateTime? updatedAt; }
class OrderRating { int foodStars; int? deliveryStars; List<String> tags; String? comment; }
class Tracking { String code; String status; String statusLabel; bool isFinal; OrderType type; String brandName; String? brandLogoUrl;
  String? primaryColor; String branchName; String? branchPhone; double branchLat; double branchLng; double? destLat; double? destLng;
  DateTime? promisedAt; int? minutesLeft; DriverInfo? driver; String? deliveryCode; List<TimelineEntry> timeline; int itemsCount;
  int total; String currency; String channel; Tracking copyWithUpdate(Map<String, Object?> event); Tracking copyWithDriver(double lat, double lng, DateTime at); }
class ReorderDraft { int brandId; String brandSlug; int branchId; OrderType type; int? addressId; List<ReorderItem> items;
  List<UnavailableItem> unavailable; }
class ReorderItem { int productId; int quantity; List<int> optionIds; String? notes; }
class UnavailableItem { String name; String reason; }
class Loyalty { int balance; int value; String currency; int pointValue; int pointsPerUnit; String referralCode; String referralUrl;
  int referees; int earnedPoints; int referrerPoints; int refereePoints; List<LoyaltyEntry> ledger; }
class LoyaltyEntry { int id; String type; int points; int balanceAfter; String? orderCode; DateTime createdAt; }
class Address { int id; String label; double lat; double lng; String? street; String? building; String? floor; String? apartment; String? directions; }
class Me { int id; String name; String phone; String locale; bool pushOptIn; int ordersCount; }

class CustomerApi {   // throws AppFailure (core); parsed models
  Future<List<FoodCourtEntry>> foodCourt({required double lat, required double lng});
  Future<Storefront> storefront(String slug, {double? lat, double? lng});
  Future<Quote> quote({required int brandId, required OrderType type, int? branchId, int? addressId, double? lat, double? lng,
    required List<CartLine> lines, String? couponCode, int points = 0});
  Future<CustomerOrder> placeOrder({required int brandId, required OrderType type, int? branchId, int? addressId, double? lat,
    double? lng, Map<String, String?>? addressDetails, required List<CartLine> lines, required PaymentMethod payment,
    String? couponCode, int points = 0, String? referralCode, String? notes, required String idempotencyKey});
  Future<List<CustomerOrder>> orders({int page = 1});
  Future<CustomerOrder> order(String code);
  Future<CustomerOrder> cancel(String code);
  Future<ReorderDraft> reorder(String code);
  Future<OrderRating> rate(String code, {required int foodStars, int? deliveryStars, List<String> tags = const [], String? comment});
  Future<Tracking> track(String code, String token);
  Future<Loyalty> loyalty();
  Future<List<Address>> addresses();
  Future<Address> saveAddress(Map<String, Object?> body);
  Future<void> deleteAddress(int id);
  Future<Me> me();
  Future<Me> updateMe({String? name, String? locale, bool? pushOptIn});
}
```

Binding provider names:
- `customerApiProvider`
- `sessionControllerProvider` (`signedIn` bool; `requestCode(phone)`, `verify(phone, code)`, `signOut()`); `showOtpSheet(BuildContext) → Future<bool>`
- `meProvider` (AsyncNotifier with `refresh()`)
- `locationControllerProvider` (state `PickedLocation? {lat, lng, label, addressId?}`; `detect()`, `set(...)`); `showLocationPicker(BuildContext) → Future<PickedLocation?>`
- `cartControllerProvider` (state `CartState {brandId?, brandSlug?, branchId?, lines, type, couponCode?, points}`; `add(product, qty, options, notes) → Future<bool>` (asks to clear when the brand differs), `setQuantity`, `remove`, `clear`, `loadReorder(ReorderDraft, Storefront)`)
- `realtimeProvider` (core ReverbClient for public channels)
- `webPushProvider` (`supported`, `optIn()`)
- `appReadyProvider`: calls `window.__appReady` once

Routes (`AppRoutes`):

| Route | Screen |
|---|---|
| `/` | `FoodCourtScreen` |
| `/b/:slug` | `StorefrontScreen(slug:)` |
| `/checkout` | `CheckoutScreen` |
| `/t/:code` (query `k`) | `TrackingScreen(code:, token:)` |
| `/orders` | `OrdersScreen` |
| `/orders/:code` | `OrderDetailScreen(code:)` |
| `/wallet` | `WalletScreen` |
| `/account` | `AccountScreen` |

- `?ref=CODE` on any route is stored for checkout, and `?lang=` sets the locale.
- Foundation registers the routes and imports the feature screens with exactly these names and paths. It writes no placeholders for feature files.

### Behaviour
- **3 screens from a link:**
  1. Storefront: tap an item to open the sheet, then add.
  2. Checkout: the cart drawer has the checkout button. OTP is inline in this screen.
  3. Tracking: place the order and it opens.
  - `/b/:slug` with no location shows the menu immediately, using the storefront without lat/lng. Delivery asks for the location at checkout.
- **Food court:** location first. On the first visit it asks to detect or pick on the map; after that it remembers. Brands are shown as cards with logo, colour, ETA, fee and minimum order. Closed brands are dimmed and show their opening time.
- **Storefront:**
  - The brand theme comes from its colours.
  - Category tabs stick to the top and highlight on scroll.
  - Search filters items as you type, ignoring Arabic diacritics (normalised).
  - Sold-out items are greyed.
  - The item sheet enforces min/max per group and has a quantity stepper and notes.
  - The cart drawer shows the subtotal and the minimum-order gap.
- **Checkout:**
  - A single scroll with these sections:
    - phone/OTP for guests (sign in inline, then continue);
    - order type;
    - address: a saved address, or the current pin plus details;
    - payment;
    - coupon field;
    - points toggle (shows "use 600 points = SAR 30.00");
    - referral code (first order only, prefilled from `?ref`);
    - notes;
    - live quote summary, with a 400 ms debounce.
  - The idempotency key is generated once per checkout attempt.
  - On success it opens `/t/{code}?k={token}`, taken from `tracking_url`, and offers web push once after the first order.
- **Tracking:**
  - A status timeline and a map showing the branch, the destination and the moving driver marker (animated).
  - An ETA countdown, a call-driver button (`tel:`), and the delivery code shown big.
  - Share copies the link, or uses the Web Share API through `web_bridge`.
  - It listens on `track.{token}` and polls every 20 s as a fallback, then stops when final.
  - It shows a rate prompt when delivered and signed in.
- **Orders:** history with a reorder button. Reorder calls C6, loads the cart, shows the `unavailable` names, and opens the storefront with the cart drawer open. The detail screen offers the rating sheet when `canRate`.
- **Wallet:** balance and its value, the ledger, and the referral code with copy and share. It explains the referral rewards.
- **General:** AR/EN with RTL; light by default for customers (brand-themed) with dark supported; responsive from 360 to 1440 px (max content width 1100); touch targets ≥ 44; works at text scale 1.3.

Tests (flutter_test) cover:
- models parsing the contract JSON;
- the cart: brand switch, quantity, option pricing, persistence;
- checkout validation: required groups, minimum order;
- the tracking reducer (`copyWithUpdate` / `copyWithDriver`);
- the reorder mapping;
- search normalisation;
- router redirects (`?ref` stored, `?lang`);
- widget smoke tests at 360 and 1280 widths. Use `tester.view.devicePixelRatio = 1`; untranslated keys render long in tests, so give the test surface enough room.

### Packages (customer-foundation adds these to the pubspec; features use only these)
- Same as the restaurant app's versions: `dio`, `flutter_riverpod` ^3, `go_router` ^18, `easy_localization`, `intl`, `shared_preferences`, `connectivity_plus`.
- Same versions as the driver app: `geolocator` ^14, `flutter_map` ^8.2 with `latlong2`, and `url_launcher` ^6.3.
- `firebase_core` and `firebase_messaging`, at the restaurant app's versions.
- `web` (^1.1), used only through conditional imports.
- `share_plus` is optional; if it's used, pick a version that works with the workspace.

Translation keys live under `customer.*` in the fragments, with identical EN and AR key sets.
