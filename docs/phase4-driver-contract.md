# Phase 4 contract: dispatch engine and driver app ⇄ API

The single source of truth for the Phase 4 swarm. The backend builds exactly these tables, endpoints
and payloads. The Flutter driver app codes against exactly these shapes. Anything not here is out of
scope.

Phase 1–3 conventions still hold:
- Everything lives under `/api/v1` and the payload sits in `data`.
- Money is in integer minor units.
- Times are UTC ISO 8601.
- `Accept-Language` localises names and messages.
- Tenant scoping applies: another company's resources answer `404`.
- Driver endpoints need `auth:sanctum` plus the token ability `app:driver`, via the `EnsureClientApp:driver` middleware. Other apps get `403`, and so does a user whose `type` is not `driver`.

## 0. Ownership (who writes what)

| Agent | Owns |
|---|---|
| **backend** | `backend/**`: migrations, `app/Domain/Dispatch/**`, `app/Domain/Drivers/**`, driver HTTP layer, events, settings, scheduler, simulator command, seeder additions, Pest tests, `docs/openapi.yaml` |
| **filament** (starts after backend) | `backend/app/Filament/**` dispatcher page and driver resources, plus their views and tests only |
| **driver-foundation** | `apps/driver/` except the feature folders below: pubspec, android manifest/gradle, `lib/main.dart`, `lib/src/{data,session,offline,realtime,location,shell,settings,shared}/**` and their tests, plus `apps/driver/i18n_fragments/foundation.{en,ar}.json` |
| **driver-features** | `apps/driver/lib/src/{online,offer,trip,earnings}/**`, their tests, and `apps/driver/i18n_fragments/features.{en,ar}.json` |

Nobody edits `packages/**` (core, ui_kit) or `packages/core/assets/translations/*`. Translations go
into the fragments, and the lead merges them. Nobody touches `docs/deliverables`.

## 1. Data model (backend)

The migration is `2026_12_18_000100_create_dispatch_tables.php`. Each table is listed with its columns. `id` and timestamps apply to all tables unless a table says otherwise.

- **drivers**: the profile, one per driver user.
  - Columns: `user_id` (unique FK users), `company_id` (FK), `vehicle` (`motorbike|car|bicycle`, default motorbike), `status` (`offline|available|on_trip`, default offline, indexed), `rating` decimal(3,2) default 5.00, `cash_in_hand` int default 0 (minor units), `cash_limit` int nullable (above it no new cash orders are offered), `last_lat`/`last_lng` decimal(10,7) nullable, `last_heading` smallint nullable, `last_speed_kmh` decimal(5,1) nullable, `last_battery` tinyint nullable, `last_seen_at` timestamp nullable indexed, `last_order_at` timestamp nullable, `current_shift_id` nullable FK driver_shifts, `active` bool default true.
  - Tenant-scoped by `company_id`.
- **driver_shifts**: `driver_id`, `company_id`, `started_at`, `ended_at` nullable, `orders_count` int, `distance_km` decimal(7,2), `earnings` int, `cash_collected` int, `cash_handed_in` int, `reconciled_at` nullable, `reconciled_by` nullable FK users, `notes` nullable.
- **driver_locations** holds the sampled history. It has no `updated_at`.
  - Columns: `driver_id`, `lat`, `lng`, `accuracy_m` nullable, `speed_kmh` nullable, `heading` nullable, `battery` nullable, `trip_id` nullable, `recorded_at`.
  - It keeps at most one point per driver every 30 s, and is indexed on (`driver_id`, `recorded_at`).
- **trips** are deliveries; a batch is simply a trip with several orders.
  - Columns: `company_id`, `branch_id`, `driver_id` nullable (FK drivers), `status` (`pending|offering|assigned|at_branch|picked_up|completed|cancelled`), `dispatch_at` timestamp, `search_radius_km` decimal(5,2), `misses` tinyint (declines and timeouts), `assigned_at`, `arrived_branch_at`, `picked_up_at`, `completed_at`, `cancelled_at` (all nullable), `alerted_at` nullable, `alert_reason` nullable (`no_driver|driver_offline|driver_stalled|offer_misses`), `distance_km` decimal(6,2) nullable (branch → stops, planned), `earnings` int default 0.
- **orders** gains:
  - `trip_id` nullable FK and `trip_sequence` tinyint nullable (stop order);
  - `arrived_at` nullable;
  - `proof_method` nullable (`otp|photo`);
  - `proof_photo_path` nullable;
  - `cash_collected` int nullable;
  - `failed_reason` nullable string(40).
- **driver_offers**:
  - Columns: `trip_id`, `driver_id`, `status` (`pending|accepted|declined|expired|withdrawn`), `score` decimal(8,3), `eta_to_branch_s` int, `earnings` int (what the driver would earn), `expires_at`, `responded_at` nullable, `decline_reason` nullable.
  - Indexes: (`status`,`expires_at`) and (`driver_id`,`status`).
- **driver_earnings**:
  - Columns: `driver_id`, `company_id`, `shift_id` nullable, `trip_id` nullable, `order_id` nullable, `type` (`base|distance|per_order|peak_bonus|adjustment`), `amount` int, `earned_at`.
- **driver_cash_ledger**:
  - Columns: `driver_id`, `company_id`, `shift_id` nullable, `order_id` nullable, `type` (`cod_collected|handed_in|adjustment`), `amount` int (signed: collected +, handed in −), `balance_after` int, `created_by` nullable FK users.

The `DemoSeeder` creates a `drivers` row for each demo driver user, in the demo company, with a starting
location near the first branch.

## 2. Engine rules (backend)

### Locating drivers
The `App\Domain\Dispatch\DriverLocator` interface has `update(Driver, lat, lng)`, `remove(Driver)`, and
`nearby(companyId, lat, lng, radiusKm): list<{driver_id, distance_km}>`.
- `RedisDriverLocator` keeps them in Redis GEO under the key `drivers:geo:{companyId}`, using `GEOADD` and `GEOSEARCH ... BYRADIUS ... ASC WITHDIST`.
- `DatabaseDriverLocator` computes a haversine distance over `drivers.last_lat/lng`.
- `config('platform.dispatch.locator')` is `redis|database`. It defaults to redis, and phpunit uses database.
- Only `available` and `on_trip` drivers seen within 90 s count.

### ETA
There is no routing API. `eta_s = haversine_km × road_factor(1.3) / speed_kmh(25) × 3600`, and both numbers
come from `config('platform.dispatch.*')`. Bearing uses the standard initial-bearing formula.

### Pay
Pay comes from company settings, added to `SettingDefinitions` in a new group called **Driver pay**:
- `driver_pay.base` (int, minor units, default 500)
- `driver_pay.per_km` (int, 150)
- `driver_pay.per_extra_order` (int, 300)
- `driver_pay.peak_bonus` (int, 400)
- `driver_pay.peak_hours` (string, default `"12-14,19-23"`, in the branch timezone)

Trip earnings are `base + per_km·distance_km + per_extra_order·(orders−1) + (peak ? peak_bonus : 0)`. The amount is
written as `driver_earnings` rows when the trip completes and is shown on the offer beforehand.

Other settings used are already defined in `dispatch.*`: offer timeout, radius, max radius, arrival buffer,
max orders per trip and max detour. Add these:
- `dispatch.alert_after_minutes` (int, 5; once a trip is unassigned this long → HQ alert)
- `dispatch.radius_step_km` (int, 2)
- `dispatch.reassign_offline_seconds` (int, 90)
- `dispatch.reassign_stalled_minutes` (int, 4)

### Dispatcher (`App\Domain\Dispatch\Dispatcher::sweep(?CarbonImmutable $now)`)
The `dispatch:tick` command runs it every 10 s (`withoutOverlapping()->onOneServer()`), with an injectable clock. In order, it does the following:

1. **Plan.**
   - Take delivery orders that are `accepted|preparing|ready`, have no `trip_id`, and belong to an open branch.
   - Let `dispatch_at = ready_at − (median ETA of available drivers within radius, or 5 min if there are none) − arrival_buffer`.
   - When `now ≥ dispatch_at`, put the order into a trip:
     - If a `pending|offering` trip from the same branch can take it (see Batching), it joins that trip.
     - Otherwise a new trip is created with status `pending`.
2. **Offer.**
   - For each `pending` trip, and each `offering` trip whose pending offer expired (mark it `expired` and add 1 to misses):
     - Score the candidates.
     - Offer to the best one, giving the offer a TTL of `offer_timeout_seconds` and moving the trip to `offering`.
     - Broadcast the offer and send a push.
   - Candidates are drivers of the same company that are `available` and seen within 90 s.
     - A driver who is on a trip with the same branch counts only if batching allows it.
     - A driver who declined or expired an offer for this trip is excluded.
     - A cash trip skips any driver over their `cash_limit`.
   - The score is `a·eta_min + b·active_orders + c/(minutes_since_last_order+1) + d·(1 − rating/5) − e·same_direction`. The lowest score wins. Weights come from `config('platform.dispatch.weights')`, with defaults a=1, b=4, c=3, d=5, e=3. `same_direction` is 1 when the driver's heading is within 45° of the bearing from the branch to the first stop.
   - After every 3 misses, `search_radius_km` grows by `radius_step_km`, up to `max_radius_km`.
3. **Alert.**
   - A trip still without a driver `alert_after_minutes` after its first `dispatch_at` gets `alerted_at` and an `alert_reason`.
   - This broadcasts `dispatch.alert` on `private-dispatch.{companyId}`. The alert is sent once; it is cleared on assignment.
4. **Reassign.**
   - This applies to an `assigned|at_branch` trip whose driver either:
     - has not been seen for `reassign_offline_seconds`, or
     - is `assigned`, more than 1 km from the branch, and has not moved closer to the branch over `reassign_stalled_minutes`, judged from the driver_locations history.
   - The trip goes back to `pending` with no driver. The driver is set to `available` (or `offline` if not seen). The orders' `driver_id` is cleared, and any order already in `driver_assigned` goes back to `ready`.
   - The driver gets a push and the `trip.withdrawn` event, and HQ gets an alert with reason `driver_offline|driver_stalled`.
   - A trip that is `picked_up` is never reassigned. It only alerts HQ (`driver_offline`).

### Batching (`App\Domain\Dispatch\Batcher`)
An order may join a trip when all of these hold:
- same branch;
- trip status `pending|offering` (or `assigned` with the driver not yet at the branch);
- trip size below `max_orders_per_trip`, capped at 3;
- ready_at values within 5 min of each other;
- drop-off bearings from the branch within 25°;
- the extra detour stays within `max_batch_detour_minutes`. The detour is the ETA of the nearest-neighbour route through all stops minus the ETA straight to the first stop.

Stops are ordered by nearest neighbour from the branch, and `trip_sequence` is set to match.

### Order status coupling
The order state machine stays the only way to change `orders.status`.
- **Driver accepts an offer:** trip → `assigned`, driver → `on_trip`, `orders.driver_id` is set. Each order that is already `ready` moves → `driver_assigned`. An order still cooking moves the moment it becomes `ready`, through a listener on `OrderStatusChanged`.
- **Arrived at branch:** trip → `at_branch`. Orders in `driver_assigned` → `driver_at_branch`; the rest follow when they become ready.
- **Picked up:** this needs every listed order in `driver_at_branch`. Each goes → `picked_up` → `on_the_way`, and the trip → `picked_up`.
- **Arrived (per order):** → `arrived`.
- **Delivered (per order):** → `delivered`, with proof. When the last order is final, the trip → `completed`. Earnings are written and the driver → `available`, with `last_order_at` set to now.
- **Failed (per order):** → `failed_delivery`, with a reason.
- **Order cancelled before pickup:** it leaves its trip. An empty trip is cancelled, and its pending offer is withdrawn.

### Proof of delivery
The method is either `otp` or `photo`, and every order counts as one or the other:
- **otp:** it must equal `orders.delivery_otp`. A wrong code answers 422 `errors.otp`, and 5 wrong tries lock it for 10 min with 429.
- **photo:** a multipart `photo` (jpg/png/webp, at most 8 MB) is stored on the `public` disk under `proofs/{company}/{order_code}.jpg`.

**Cash orders** need `cash_collected` (int ≥ 0, normally the order total; it may differ, and a different amount is logged). This writes a `driver_cash_ledger` row of type `cod_collected`, updates `drivers.cash_in_hand`, adds to `shift.cash_collected`, and marks payment `paid`. Card orders must not send cash.

### Shifts
- **Going online** opens a shift if none is open.
- **Going offline** closes it: it sets `ended_at` and fills in the totals. Going offline while `on_trip` answers 409 `errors.status`.
- **Shift close reconciliation** (HQ, in Filament): enter the amount handed in. This writes a `handed_in` ledger row (negative), reduces `cash_in_hand`, and sets `reconciled_at/by`.

## 3. Driver endpoints (all new; `app:driver`)

| # | Method & path | Purpose |
|---|---|---|
| D1 | `GET /driver/me` | Profile, status, open shift, cash, current offer id and trip id |
| D2 | `POST /driver/status` `{status: online\|offline}` | Go online (`available`) or offline |
| D3 | `POST /driver/locations` `{points:[…]}` | Batched location ingest (1–50 points) |
| D4 | `GET /driver/offers/current` | Current pending offer or `data: null` |
| D5 | `POST /driver/offers/{id}/accept` | Accept, giving the trip |
| D6 | `POST /driver/offers/{id}/decline` `{reason?}` | Decline: the cascade moves on |
| D7 | `GET /driver/trips/current` | Active trip or `data: null` |
| D8 | `POST /driver/trips/{id}/arrived-branch` | At the branch |
| D9 | `POST /driver/trips/{id}/pickup` `{order_codes:[…]}` | Confirm pickup. The codes must match the trip's orders exactly (422 `errors.order_codes`) |
| D10 | `POST /driver/orders/{code}/arrived` | At the customer |
| D11 | `POST /driver/orders/{code}/deliver` | Delivered with proof (JSON, or multipart for a photo) |
| D12 | `POST /driver/orders/{code}/fail` `{reason: customer_unreachable\|wrong_address\|refused\|other, note?}` | Failed delivery |
| D13 | `GET /driver/earnings?period=today\|week` | Totals and per-trip list (driver's timezone = company default `Asia/Riyadh`) |
| D14 | `GET /driver/shifts?page=N` | Shift history, 20 per page |
| D15 | `GET /driver/cash` | Cash in hand and the last 50 ledger rows |

**Idempotency (for the offline queue):**
- Repeating a step the trip or order has already passed answers `200` with the current resource, not an error. This covers D2 with the same status, D8, D9, D10, D11 on an already delivered order, and D5 on an offer the driver already accepted.
- D5 on an expired, withdrawn or someone-else's offer answers `409` with `errors.offer`.
- Driver actions on a trip or order that isn't theirs answer `404`.

### D1 `GET /driver/me`
```json
{ "data": {
  "id": 7, "user_id": 12, "name": "Yousef Al-Dosari", "phone": "+966500000005",
  "status": "available", "vehicle": "motorbike", "rating": 4.9,
  "cash_in_hand": 8500, "cash_limit": 50000, "currency": "SAR",
  "shift": { "id": 31, "started_at": "…", "orders_count": 3, "earnings": 2700, "cash_collected": 8500 },
  "current_offer_id": null, "current_trip_id": 55,
  "location_interval": { "on_trip_s": 4, "idle_s": 45 }
} }
```
`shift` is null when offline. `location_interval` tells the app how often to send points.

### D3 `POST /driver/locations`
Body:
```json
{ "points": [ { "lat": 24.71, "lng": 46.67, "accuracy": 8.5, "speed": 32.0, "heading": 90, "battery": 64, "recorded_at": "2026-12-18T10:00:00Z" } ] }
```
`lat`/`lng` are required and must be valid; the other fields are optional. `recorded_at` must be within the last 24 h, and no more than 1 min in the future. The latest point (by `recorded_at`) updates the `drivers.last_*` fields, `last_seen_at = now` and the locator. Points are sampled to `driver_locations`, at most one per 30 s. Throttle: 30/min. An `offline` driver answers 409 `errors.status`.

Response:
```json
{ "data": { "accepted": 3, "next_interval_s": 4 } }
```

### Offer resource (D4, push, realtime)
```json
{ "data": {
  "id": 901, "trip_id": 55, "expires_at": "…", "expires_in_s": 27.4, "timeout_s": 30, "earnings": 1150, "currency": "SAR",
  "eta_to_branch_min": 6, "pickup_to_drop_km": 4.2, "total_km": 5.9, "orders_count": 2, "cash_to_collect": 6400,
  "branch": { "id": 3, "name": "Olaya", "brand": "Burger House", "brand_color": "#C8102E", "lat": 24.7, "lng": 46.6, "address": "…" },
  "stops": [ { "sequence": 1, "lat": 24.72, "lng": 46.68, "area": "66" } ]
} }
```
`expires_in_s` is the seconds left when it was sent; the app counts down from receiving it. Stops show only the zone (as `area`), never the customer's name or phone, until the offer is accepted. `cash_to_collect` is the sum of COD totals.

### Trip resource (D5, D7–D12 return it)
```json
{ "data": {
  "id": 55, "status": "assigned", "assigned_at": "…", "arrived_branch_at": null, "picked_up_at": null,
  "earnings": 1150, "currency": "SAR", "distance_km": 5.9,
  "branch": { "id": 3, "name": "Olaya", "brand": "Burger House", "brand_color": "#C8102E", "lat": 24.7, "lng": 46.6, "address": "…", "phone": "+9661…" },
  "next_action": "arrive_branch",
  "stops": [ {
    "sequence": 1, "order_code": "BH7K2Q", "status": "preparing", "ready": false,
    "customer": { "name": "Sara", "phone": "+9665…" },
    "address": { "line": "…", "area": "Al Malqa", "zone": "66", "building": "12", "floor": "2", "apartment": "5", "notes": "Gate 3", "lat": 24.72, "lng": 46.68 },
    "payment_method": "cash", "total": 6400, "cash_to_collect": 6400,
    "items_count": 3, "notes": "No onions", "arrived_at": null, "delivered_at": null
  } ]
} }
```
- `next_action` is one of `arrive_branch | wait_ready | pickup | arrive_customer | deliver | done`. The server computes it, so the app needs no logic to decide the single context button.
- `wait_ready` means the driver is at the branch but some order is not `ready` yet.
- For `arrive_customer` and `deliver`, the target is the first stop that isn't final, by `sequence`.
- `customer.phone` is shown only while the trip is active. A masked call proxy is out of scope.

### D11 `POST /driver/orders/{code}/deliver`
- With OTP, send JSON: `{ "method": "otp", "otp": "4821", "cash_collected": 6400 }`.
- With a photo, send multipart: `method=photo`, `photo=@file`, and `cash_collected` if it is a cash order.
- It returns the trip resource. Once the trip is complete, that resource has `status=completed` and `next_action=done`.

### D13 `GET /driver/earnings?period=today|week`
```json
{ "data": {
  "period": "today", "from": "…", "to": "…", "currency": "SAR",
  "total": 5400, "trips_count": 4, "orders_count": 5, "distance_km": 21.3, "online_minutes": 312,
  "by_type": { "base": 2000, "distance": 2100, "per_order": 300, "peak_bonus": 1000, "adjustment": 0 },
  "trips": [ { "trip_id": 55, "completed_at": "…", "branch": "Olaya", "orders_count": 2, "distance_km": 5.9, "earnings": 1150 } ]
} }
```

### D14 shift item
```json
{ "id": 31, "started_at": "…", "ended_at": "…", "orders_count": 9, "distance_km": 41.0, "earnings": 11200, "cash_collected": 23000, "cash_handed_in": 23000, "reconciled": true }
```
Pagination uses `meta.current_page/last_page/total`.

### D15 `GET /driver/cash`
```json
{ "data": { "cash_in_hand": 8500, "cash_limit": 50000, "currency": "SAR",
  "ledger": [ { "id": 1, "type": "cod_collected", "amount": 6400, "balance_after": 8500, "order_code": "BH7K2Q", "created_at": "…" } ] } }
```

## 4. Realtime and push

The private channel `driver.{userId}` exists already; the authorising id is the **user** id. Event names are given with `broadcastAs`, and the app listens with a leading dot:

| Event | Payload |
|---|---|
| `offer.new` | the Offer resource (as `data` → offer fields at top level: `{ "offer": {…} }`) |
| `offer.withdrawn` | `{ "offer_id": 901, "reason": "expired\|taken\|cancelled" }` |
| `trip.updated` | `{ "trip": {…trip resource…} }` |
| `trip.withdrawn` | `{ "trip_id": 55, "reason": "driver_offline\|driver_stalled\|cancelled\|manual" }` |

The new channel `dispatch.{companyId}` is authorised for company staff who can view dispatch (`company_admin` and `hq_admin`). Its event is `dispatch.alert` with payload `{ trip_id, branch_id, reason, since }`.

Push goes through the existing `PushSender`, to the driver's devices where app=`driver`. It is a high-priority data message: `{ "type": "driver.offer", "offer_id": "901", "trip_id": "55", "expires_at": "…", "expires_in_s": "30", "earnings": "1150", "title": …, "body": … }`. Other push types are `driver.trip_withdrawn` and `driver.trip_updated`. Every value is a string, because FCM data needs strings.

## 5. HQ dispatcher (filament agent)

`App\Filament\Pages\Dispatcher` is a navigation group "Operations", visible to `company_admin`/`hq_admin` only.

The live map uses Leaflet with OSM tiles from a CDN, inside a Blade view; there is no npm build. It shows:
- branches (brand colour);
- drivers, as a coloured dot by status with a tooltip giving name, status, battery and last seen;
- open delivery orders without a driver (red if alerted).

It refreshes with `wire:poll.10s`.

The side panel lists alerts and unassigned trips, with these actions:
- **Assign to driver** (select from available drivers sorted by distance): creates an accepted assignment directly, skipping the offer.
- **Re-dispatch** (withdraw and pend).
- **Cancel the pending offer.**

`DriverResource` covers the list and edit pages (vehicle, cash_limit, active), shows the cash in hand, and has a shifts relation manager with a **Reconcile** action (amount handed in).

## 6. Simulator and demo (backend)

`php artisan dispatch:simulate {--drivers=5} {--company=} {--seconds=300} {--speed=8}`:
- Creates or reuses simulated drivers, with phones `+96650999xxxx`, `name` "Sim Driver N" and a `drivers` row.
- Puts them online near the branches.
- On each tick (1 s × speed factor), it moves them in a straight line toward their target, accepts offers after a random 2–8 s, and walks every trip through arrived-branch → pickup → arrived → deliver (using the order's OTP, and the total for cash). It goes through the same domain services the API uses.
- It prints a line per event.

`php artisan dispatch:demo` seeds one delivery order on the demo branch, auto-accepts it as the branch, marks it ready after a short wait, and runs tick + simulate until it is delivered. It prints the timeline and exits 0. This is the "zero manual clicks" demo.

## 7. Driver app (Flutter)

Layout under `apps/driver/lib/src/`:

```
data/        json.dart, models/{driver_profile,offer,trip,earnings,shift,cash}.dart, models.dart (barrel),
             driver_api.dart (DriverApi), auth_api.dart, data_providers.dart, key_value_store.dart
session/     sign_in_screen.dart (OTP, app=driver), session_controller.dart, session_state.dart, push_registrar.dart
offline/     action_queue.dart, action_runner.dart, connectivity_service.dart, offline_providers.dart, pending_action.dart
realtime/    driver_event.dart (sealed: OfferNew, OfferWithdrawn, TripUpdated, TripWithdrawn), driver_feed.dart (driverEventsProvider stream)
location/    location_service.dart (abstract LocationSource + GeolocatorLocationSource), location_uploader.dart (buffers points, flushes per interval), location_providers.dart
shell/       app_routes.dart, router.dart, home_shell.dart (bottom nav: Home, Earnings, Settings), connection_banner use
settings/    settings_screen.dart (language, theme, sign out, battery-optimisation help)
shared/      ltr.dart, formatters.dart
online/      online_controller.dart, online_toggle.dart, home_screen.dart (big toggle + status + today summary + current trip card)
offer/       offer_controller.dart, offer_screen.dart (full-screen card, CountdownRing, sound + vibration), offer_alert.dart
trip/        trip_controller.dart, trip_screen.dart, context_action.dart (next_action → label/SwipeToConfirm), pickup_sheet.dart (confirm codes),
             deliver_sheet.dart (OTP / photo / COD amount), fail_sheet.dart, stops_list.dart, navigation_launcher.dart (Google Maps / Waze / tel:)
earnings/    earnings_screen.dart (today/week toggle), shift_history_screen.dart, cash_screen.dart
```

### Dart data API (driver-foundation implements, driver-features consumes; the names are binding)

```dart
enum DriverStatus { offline, available, onTrip }            // 'on_trip' ⇄ onTrip
enum TripStatus { pending, offering, assigned, atBranch, pickedUp, completed, cancelled }
enum NextAction { arriveBranch, waitReady, pickup, arriveCustomer, deliver, done }
enum ProofMethod { otp, photo }
enum FailReason { customerUnreachable, wrongAddress, refused, other }
enum EarningsPeriod { today, week }

class DriverProfile { int id; String name; String phone; DriverStatus status; String vehicle; double rating;
  int cashInHand; int? cashLimit; String currency; ShiftSummary? shift; int? currentOfferId; int? currentTripId;
  int onTripIntervalS; int idleIntervalS; factory DriverProfile.fromJson(Map<String, Object?>); }
class ShiftSummary { int id; DateTime startedAt; int ordersCount; int earnings; int cashCollected; }
class Offer { int id; int tripId; DateTime expiresAt; int timeoutS; int earnings; String currency; int etaToBranchMin;
  double pickupToDropKm; double totalKm; int ordersCount; int cashToCollect; TripBranch branch; List<OfferStop> stops; }
class OfferStop { int sequence; double lat; double lng; String? area; }
class TripBranch { int id; String name; String brand; String? brandColor; double lat; double lng; String? address; String? phone; }
class Trip { int id; TripStatus status; DateTime? assignedAt; DateTime? arrivedBranchAt; DateTime? pickedUpAt; int earnings;
  String currency; double? distanceKm; TripBranch branch; NextAction nextAction; List<TripStop> stops;
  TripStop? get currentStop; /* first stop not delivered/failed */ }
class TripStop { int sequence; String orderCode; String status; bool ready; String? customerName; String? customerPhone;
  StopAddress address; String paymentMethod; int total; int cashToCollect; int itemsCount; String? notes;
  DateTime? arrivedAt; DateTime? deliveredAt; bool get isCash; bool get isFinal; }
class StopAddress { String? line; String? area; String? building; String? floor; String? notes; double lat; double lng; }
class Earnings { EarningsPeriod period; DateTime from; DateTime to; String currency; int total; int tripsCount; int ordersCount;
  double distanceKm; int onlineMinutes; Map<String, int> byType; List<EarningsTrip> trips; }
class EarningsTrip { int tripId; DateTime completedAt; String branch; int ordersCount; double distanceKm; int earnings; }
class ShiftRecord { int id; DateTime startedAt; DateTime? endedAt; int ordersCount; double distanceKm; int earnings;
  int cashCollected; int cashHandedIn; bool reconciled; }
class ShiftPage { List<ShiftRecord> items; int currentPage; int lastPage; int total; }
class CashSummary { int cashInHand; int? cashLimit; String currency; List<CashEntry> ledger; }
class CashEntry { int id; String type; int amount; int balanceAfter; String? orderCode; DateTime createdAt; }
class LocationPoint { double lat; double lng; double? accuracy; double? speed; int? heading; int? battery; DateTime recordedAt;
  Map<String, Object?> toJson(); }

class DriverApi {   // all throw AppFailure (core) on error; return parsed models
  Future<DriverProfile> me();
  Future<DriverProfile> setStatus({required bool online});
  Future<int> sendLocations(List<LocationPoint> points);              // returns next_interval_s
  Future<Offer?> currentOffer();
  Future<Trip> acceptOffer(int offerId);
  Future<void> declineOffer(int offerId, {String? reason});
  Future<Trip?> currentTrip();
  Future<Trip> arrivedAtBranch(int tripId);
  Future<Trip> pickup(int tripId, List<String> orderCodes);
  Future<Trip> arrivedAtCustomer(String orderCode);
  Future<Trip> deliver(String orderCode, {required ProofMethod method, String? otp, String? photoPath, int? cashCollected});
  Future<Trip> fail(String orderCode, {required FailReason reason, String? note});
  Future<Earnings> earnings(EarningsPeriod period);
  Future<ShiftPage> shifts({int page = 1});
  Future<CashSummary> cash();
}
```

These providers live in `data/data_providers.dart`, `offline/`, `realtime/` and `session/`, and their names are binding:
- `driverApiProvider`
- `driverProfileProvider` (an AsyncNotifier with `refresh()`)
- `driverEventsProvider` (a `Stream<DriverEvent>`)
- `connectivityProvider` (a `bool` online)
- `actionRunnerProvider`, where `ActionRunner.run<T>(PendingAction action, Future<T> Function() call)` returns `ActionDone<T> | ActionQueued<T> | ActionFailed<T>`. It has the same semantics as the restaurant app's runner, and `PendingAction` kinds are `trip.arrived_branch`, `trip.pickup`, `order.arrived`, `order.deliver_otp`, `order.fail` and `driver.status`. A photo delivery is never queued: it needs a connection.
- `sessionControllerProvider`
- `locationUploaderProvider`, which exposes `start({required Duration interval})`, `setInterval(Duration)` and `stop()`

Routes (`AppRoutes`): `/splash`, `/sign-in`, `/home`, `/offer/:id`, `/trip`, `/earnings`, `/earnings/shifts`, `/earnings/cash`, `/settings`.

The foundation agent registers the routes. Each feature screen it doesn't own is imported from the file paths above, with the exact class names given below:
- `HomeScreen`
- `OfferScreen(offerId: int)`
- `TripScreen`
- `EarningsScreen`
- `ShiftHistoryScreen`
- `CashScreen`

**Until the feature agent writes these files, the foundation agent must not create placeholders at those paths.** It leaves the imports in place, and CI analyses only the final combined tree.

### Behaviour the features must have
- **Home:** a giant online/offline toggle (≥ 120 px tall) with haptics. Going online asks for location permission (when in use, then background on Android 10+ with a rationale sheet), starts the uploader at `idleIntervalS` and the foreground-service notification "You're online". Going offline stops it. Below the toggle sit today's earnings and the trip count, and a current-trip card that opens `/trip`.
- **Offer:** when a new offer arrives (realtime, push, or polling `currentOffer()` every 15 s while online and idle), it opens `/offer/:id` full screen over everything, with a looping sound and vibration pattern. It shows the earnings large, the ETA to the branch, pickup→drop km, the order count, cash to collect, the branch with its brand colour, a mini map, a `CountdownRing` running to `expiresAt`, and Accept (primary, big) and Decline (secondary). On accept it goes to `/trip`. On expiry or withdrawal it closes with a toast. One offer is shown at a time.
- **Trip:** one big `SwipeToConfirm` whose label comes from `nextAction`:
  - Arrived at branch: calls `arrivedAtBranch`.
  - Waiting for food: the button is disabled and shows a ready badge per stop.
  - Picked up: opens the pickup sheet with checkboxes for each order code, and all must be ticked.
  - Arrived: `arrivedAtCustomer`.
  - Delivered: the deliver sheet takes the OTP (4-digit field), or a photo via image_picker camera, plus the COD amount prefilled with `cashToCollect` and editable. The screen shows "Collect SAR 64.00" prominently for cash orders.
  - A batch shows its ordered stops.
  - Navigate buttons open Google Maps (`google.navigation:q=lat,lng` with a fallback to `https://www.google.com/maps/dir/?api=1&destination=`) or Waze (`https://waze.com/ul?ll=lat,lng&navigate=yes`).
  - Call buttons open `tel:` links.
  - "Problem" opens the fail sheet.
  - While on a trip, the location interval is `onTripIntervalS`.
- **Offline-safe:** step actions go through `ActionRunner`. A queued action shows a "Will sync" chip and optimistically advances the local trip state.
- **Earnings:** a today/week segmented control, the total big, a by-type breakdown, a list of trips, cash in hand (tap for the ledger) and shift history.
- **AR/EN, RTL, dark default, large text:** everything works at text scale 1.3.

Tests (`flutter_test`) cover:
- models parsing the JSON above;
- the action queue;
- the mapping from `next_action` to the context button;
- countdown expiry closing the offer;
- the location uploader batching and flushing;
- the online toggle state.

### Packages (driver-foundation adds them to `apps/driver/pubspec.yaml`; features use only these)
- `dio`, `connectivity_plus`, `shared_preferences`, `flutter_riverpod`, `go_router`, `intl`, `easy_localization`, and `firebase_core`, `firebase_messaging` and `flutter_local_notifications`, at the same versions as the restaurant app
- `geolocator` ^14 (with Android foreground notification config)
- `battery_plus`
- `permission_handler` ^13
- `audioplayers`
- `vibration` (or `HapticFeedback` only, if that's simpler)
- `url_launcher`
- `image_picker`
- `flutter_map` with `latlong2`, for the mini map; it uses OSM tiles and needs no key
- `wakelock_plus` (`>=1.3.0 <1.6.0`)

Translation keys live under `driver.*`, in fragments, with EN and AR key sets kept identical.
