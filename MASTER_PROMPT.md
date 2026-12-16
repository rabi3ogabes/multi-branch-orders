# Multi-Brand Food Ordering Platform: Master Plan & Phased Build Prompts

> **Stack:** Flutter (Restaurant app, Driver app, Customer ordering) + Laravel (API, Admin, Automation engine)
> **Goal:** One company with many restaurant brands, each with many branches. Orders flow end to end **with zero manual dispatching**. Marketing runs itself on free channels.
> **How to use this file:** Paste **Section A (Master Context)** at the start of every Claude Code session, then paste the prompt of the phase you are building. Build phases in order. Each phase has acceptance criteria. Don't start the next phase until they pass.

---

## Part 1: The Smart Idea (read this first)

### 1.1 The structure

```
Company (HQ)
 └── Brand  (e.g. "Burger House", "Pizza Roma"): own name, logo, colors, menu
      └── Branch (e.g. "Burger House – Downtown"): own hours, zone, stock, staff
Drivers ── shared pool at company level (one driver can carry any brand)
Customers ── shared at company level (one account, orders from every brand)
```

**Why it matters:**
- **Shared driver pool.** Fewer idle drivers, faster pickups. This is the biggest cost win of a multi-brand company.
- **Shared customer base.** A customer of Brand A can be cross-marketed to Brand B at no cost.
- **Menu at the brand level, overrides at the branch level.** Edit the menu once and every branch updates. A branch only overrides price or availability.

### 1.2 The five engines that make it 100% automatic

| Engine | What it does automatically |
|---|---|
| **1. Smart Routing** | Picks the best branch for each order: delivery zone (polygon), open hours, item stock, **current kitchen load**. If the nearest branch is overloaded, it routes to the next one or quotes a longer ETA. |
| **2. Auto-Accept & Prep-Time AI** | Branch can auto-accept. Prep time = item prep times + current queue load, learned from history. If an order isn't accepted in 60s, it escalates (louder alarm → manager WhatsApp → reroute to a sister branch). |
| **3. Just-in-Time Dispatch** | Doesn't send a driver right away. It sends one so they **arrive exactly when the food is ready** (ready_at − driver_eta). It scores drivers (distance, current load, direction, fairness, rating), offers with a 30s countdown, and cascades to the next driver automatically. It **batches** 2–3 orders from the same branch going the same way. |
| **4. Self-Healing Ops** | Branch overloaded → auto-throttle (longer ETA, smaller radius, pause). Item out of stock → auto-hide in every channel. Driver late or offline → auto-reassign. COD cash → auto-reconciled per shift. SLA breach → alert the manager. |
| **5. Marketing Autopilot** | Triggers, segments and campaigns run themselves over **push (free)** and **WhatsApp (free windows)**. Example: a branch is idle at 3 pm, so the system pushes a time-boxed offer to nearby customers of that brand. |

### 1.3 Order lifecycle (state machine)

```
placed → [routing] → pending_acceptance → accepted → preparing → ready
       → driver_assigned → driver_at_branch → picked_up → on_the_way
       → arrived → delivered
Side exits: rejected | cancelled_by_customer | cancelled_by_branch | failed_delivery | refunded
```
Every transition is an **event**. Each event triggers notifications, websocket broadcasts, automations and analytics. Nothing is hardcoded in controllers.

### 1.4 UX principles (non-negotiable)

**Restaurant app (tablet first, kitchen-proof):**
- One screen: **live Kanban board** (New / Preparing / Ready / Out). Huge touch targets, dark mode for kitchens.
- **The new-order alarm repeats until someone acts.** It works when the screen is off and survives app kill (FCM high priority + foreground service).
- Accept with one tap. Prep time comes pre-filled by the AI, with ±5 min chips.
- **Kitchen ticket printing** (Bluetooth/Wi-Fi ESC/POS) runs automatically on accept.
- **"Busy mode" toggle** adds +10/+20 min ETA to every channel instantly.
- **One-tap out-of-stock** on any item, with auto-restock at the next day's opening.
- Offline-tolerant: queues actions locally and syncs when back online. A banner shows connection status.
- Works in Arabic + English (full RTL) and in big-text mode.

**Driver app (one hand, one button):**
- **One big context button** that always shows the next action: *Accept → Arrived at branch → Picked up → Arrived → Delivered*. Use **swipe-to-confirm** to prevent mistakes.
- Offer card shows earnings, distance and pickup/drop on a mini map, with a 30s ring countdown.
- One tap opens Google Maps or Waze navigation.
- Proof of delivery: 4-digit customer OTP **or** photo, and COD amount confirmation.
- Earnings dashboard: today, week, per order, cash in hand.
- Battery-aware background location (high frequency on a trip, low when idle, off when offline).

**Customer (web/PWA + optional app):**
- Order in **3 taps** from a WhatsApp link or a QR code. Guest checkout with phone OTP, no password ever.
- Live tracking page (map + timeline), shared as a link over WhatsApp/SMS.
- One-tap reorder of the last order.

### 1.5 Free marketing: the honest truth

| Channel | Cost | How we use it |
|---|---|---|
| **Push notifications (FCM)** | **Free, unlimited** | The main marketing channel. Segment by brand, area, behavior. |
| **Web Push (PWA)** | **Free** | For web customers who never install the app. |
| **WhatsApp Cloud API: service replies** | **Free** within 24h after the *customer* messages you | Design flows so the **customer starts the chat** ("Order via WhatsApp" button, QR on packaging, receipt link). Order updates are then sent free inside the window. |
| **WhatsApp: utility templates inside an open window** | **Free** (Meta pricing since July 2025) | Order confirmed / out for delivery / delivered. |
| **WhatsApp: Click-to-WhatsApp ad entry** | **Free for 72h** | Every message is free for 72h after a customer comes from a CTWA ad. |
| **WhatsApp: marketing templates** | **Paid per message** | Use only for high-value segments (VIP win-back). Everything else goes on push. |
| Email (Amazon SES, Resend free tier) | Nearly free | Receipts, monthly digest. |

> ⚠️ **Don't use unofficial WhatsApp libraries** (whatsapp-web.js, Baileys) for bulk messages. They break WhatsApp's terms and your business number **will be banned**. Use the official **WhatsApp Cloud API** (direct from Meta, no BSP fee). Check Meta's current pricing page for your country before launch, because rates change.

**Free growth loops built in:**
1. **Packaging QR code** → "Reorder on WhatsApp & get 10% off". The customer starts the chat, so the window is free.
2. **Referral:** each customer gets a code. Friend gets X off, referrer gets points.
3. **Post-delivery rating** (push + in WhatsApp window). 5★ → "Share on Google Maps?" with a deep link to that branch's Google review page. 1–3★ → private complaint flow → manager alert + automatic apology coupon.
4. **Cross-brand:** a customer who has ordered from Brand A 3 times gets "Try our sister brand B, free delivery".
5. **Idle-capacity offers:** branch load < 30% for 20 min → push to customers within its zone.
6. **Loyalty points** across all brands, with a visible tier (Silver/Gold/Platinum).

---

## Part 2: Architecture

### 2.1 Repositories (monorepo)
```
/backend                 Laravel API + Filament admin + automation engine
/apps/restaurant         Flutter (tablet + phone)
/apps/driver             Flutter (phone)
/apps/customer           Flutter (web PWA first, mobile later). Optional in v1.
/packages/core           Dart: models (freezed), API client, auth, realtime, i18n
/packages/ui_kit         Dart: design system, tokens, components, brand theming
/docs                    ADRs, API spec (OpenAPI), runbooks
```
Use **Melos** to manage the Flutter workspace.

### 2.2 Backend stack
- **Laravel (latest stable)**, PHP 8.3+
- **PostgreSQL + PostGIS** for delivery-zone polygons, nearest-driver queries and distance. MySQL is weak at geo.
- **Redis** for cache, queues, driver live locations (GEOADD/GEOSEARCH) and rate limits
- **Laravel Horizon** for queues, **Laravel Reverb** for websockets (realtime board, tracking)
- **Laravel Sanctum** for token auth, **spatie/laravel-permission** for roles
- **Filament (latest)** for the HQ / brand / branch admin web panel
- **kreait/laravel-firebase** for FCM
- **WhatsApp Cloud API** via a custom service class + webhook controller
- **Scheduler** for all time-based automations
- **Pest** for tests, **Larastan** level 8, **Pint**
- **Sentry** for errors, **Laravel Pulse** for monitoring

### 2.3 Flutter stack
- Flutter stable (latest), Dart 3
- **Riverpod** (with code generation) for state, **go_router**, **dio** + retry interceptor, **freezed/json_serializable**
- **Drift** for the offline queue and cache
- **firebase_messaging + flutter_local_notifications**, with a custom alarm channel (insistent sound)
- **google_maps_flutter** (or flutter_map + OSM to save cost), **geolocator** + Android foreground service for driver tracking
- **web_socket_channel / pusher-compatible client** for Reverb
- **esc_pos_utils + bluetooth/network printer** for kitchen tickets
- **easy_localization** for AR/EN with RTL
- **Sentry** for crash reporting

### 2.4 Core data model (main tables)
```
companies
brands(id, company_id, name, slug, logo, colors_json, settings_json)
branches(id, brand_id, name, address, location POINT, zone POLYGON,
         opening_hours_json, status[open/busy/paused/closed], busy_extra_min,
         auto_accept bool, max_parallel_orders, google_review_url)
users(id, name, phone, email, type[hq/brand_manager/branch_staff/driver/customer])
branch_user(branch_id, user_id, role)
categories(id, brand_id, name_ar, name_en, sort)
products(id, brand_id, category_id, name_ar, name_en, desc, image, base_price, prep_minutes)
product_options / option_groups (sizes, add-ons; min/max rules)
branch_product(branch_id, product_id, price_override, is_available, out_of_stock_until)
customers(id, phone, name, birthday, wa_opt_in, push_opt_in, referral_code, referred_by, points, tier)
addresses(id, customer_id, label, location POINT, details)
orders(id, code, brand_id, branch_id, customer_id, driver_id, channel[app/web/whatsapp/pos],
       type[delivery/pickup], status, subtotal, delivery_fee, discount, total,
       payment_method[cash/card/wallet], payment_status,
       predicted_prep_min, ready_at, promised_at, delivered_at, otp, notes)
order_items, order_item_options
order_events(id, order_id, from_status, to_status, actor_type, actor_id, meta, created_at)  ← audit + analytics
drivers(id, user_id, vehicle, status[offline/available/busy], rating, cash_in_hand)
driver_shifts, driver_locations (history, sampled), driver_offers(order_id, driver_id, status, expires_at)
deliveries / batches (group of orders in one trip)
coupons, coupon_redemptions, loyalty_transactions, referrals
campaigns(id, type[trigger/broadcast], segment_json, channel[push/wa/email], template, schedule)
notifications_log(channel, recipient, template, status, cost)
devices(user_id, fcm_token, platform, app[restaurant/driver/customer])
ratings(order_id, food_stars, delivery_stars, comment)
settings (key/value per company/brand/branch, cascading)
```

### 2.5 Key algorithms

**Branch routing score** (for each candidate branch whose zone contains the address and which is open and has every item):
```
score = w1·distance_km + w2·current_load_ratio + w3·predicted_prep_min − w4·is_preferred_branch
→ choose the lowest. If every branch has load > 90% → quote the longer ETA, or auto "busy" the brand in that area.
```

**Prep-time prediction (v1 heuristic, v2 learned):**
```
prep = max(item.prep_minutes) + 0.5·Σ(other items) + queue_factor·(orders_in_preparing)
v2: regression on order_events history per branch × hour × weekday.
```

**Driver dispatch (just-in-time):**
```
dispatch_at = ready_at − (driver_eta_to_branch + buffer 2min)
candidates = GEOSEARCH redis within R km of branch, status=available OR (busy AND can_batch)
score = a·eta_to_branch + b·active_orders + c·(minutes_since_last_order)⁻¹ (fairness)
        + d·(1 − rating/5) − e·same_direction_bonus
offer to best → 30s timeout → next → after 3 refusals widen R → after N min alert dispatcher on the HQ panel
```

**Batching:** same branch, ready within 5 min of each other, drop-offs within a 25° bearing and +8 min max detour → one trip.

---

## Part 3: Master Context (Section A): paste at the start of EVERY session

```text
You are a senior full-stack engineer and product designer building a production-grade,
multi-brand food delivery platform. Quality bar: luxury, modern, smart, professional, easy.
No placeholders, no TODOs left behind, no truncated code.

BUSINESS
- One company owns many restaurant BRANDS (different names, logos, menus).
- Each brand has many BRANCHES (own hours, delivery zone polygon, stock, staff).
- Drivers are a SHARED POOL at company level and deliver for any brand.
- Customers are SHARED at company level (one account, loyalty across brands).
- Goal: 100% automated order flow (routing, acceptance, prep-time, dispatch, reassign,
  notifications) and self-running marketing on free channels (FCM push, WhatsApp Cloud API
  inside free service windows, web push).

APPS
1. Laravel backend: REST API (versioned /api/v1), Filament admin (HQ / brand / branch scopes),
   Reverb websockets, Horizon queues, Scheduler automations.
2. Flutter "Restaurant" app: tablet-first Kanban order board for branch staff + manager views.
3. Flutter "Driver" app: one-button trip flow, live location, earnings, COD.
4. Flutter "Customer" PWA (web first): order in 3 taps, live tracking, reorder, loyalty.

TECH RULES
- Backend: latest Laravel, PHP 8.3+, PostgreSQL+PostGIS, Redis, Sanctum, spatie/permission,
  Filament, Reverb, Horizon, Pest, Larastan L8, Pint. Domain-driven folders
  (app/Domain/{Orders,Dispatch,Menu,Branches,Marketing,Notifications,Loyalty}).
  Order status changes ONLY through an OrderStateMachine that records order_events and
  dispatches domain events; listeners handle notifications, broadcasts, automations.
  Every query is tenant-scoped (company → brand → branch) by policies + global scopes.
- Flutter: Melos monorepo, shared packages core + ui_kit, Riverpod (codegen), go_router,
  dio, freezed, Drift for offline queue, easy_localization (Arabic + English, full RTL),
  FCM + local notifications, Sentry. Clean architecture: data / domain / presentation.
- Money as integer minor units. All times stored UTC, shown in branch timezone.
- Every feature ships with tests (Pest feature tests; Flutter widget + unit tests).
- OpenAPI spec kept up to date in /docs/openapi.yaml.

UX RULES
- Fewest taps possible. Big touch targets (min 48dp, 64dp in kitchen). Clear empty/loading/
  error states. Optimistic UI with rollback. Haptics on key actions. Skeleton loaders.
- Restaurant: new-order alarm repeats until acted on; works with screen off.
- Driver: one context-aware primary button with swipe-to-confirm.
- Premium visual design: refined typography, generous spacing, subtle motion
  (200–300ms, ease-out), per-brand theming from brand colors. Dark mode.

WORKING STYLE
- Before coding a phase: restate the scope, list files to create/change, then build.
- After coding: run tests + static analysis, fix everything, then summarize what was built
  and how to verify it manually.
```

---

## Part 4: Phases (one prompt per phase)

### Phase 0: Foundations & Design System (≈1 week)
```text
PHASE 0: Foundations.
1. Create the monorepo structure: /backend, /apps/restaurant, /apps/driver, /apps/customer,
   /packages/core, /packages/ui_kit, /docs. Set up Melos, shared analysis_options, Git ignore,
   README with setup steps, docker-compose (postgres+postgis, redis, mailpit) for local dev.
2. Laravel: install and configure Sanctum, spatie/permission, Horizon, Reverb, Filament,
   Pest, Larastan, Pint, Sentry. Create the Domain folder layout and a base Settings
   service with cascading settings (company → brand → branch).
3. ui_kit: design tokens (color, type scale, spacing, radius, elevation, motion),
   dynamic brand theme from a brand's primary/secondary colors, light/dark, RTL-safe.
   Components: AppButton (primary/secondary/destructive/loading), SwipeToConfirm,
   StatusChip, OrderCard, CountdownRing, EmptyState, ErrorState, Skeleton, AppSheet,
   ConnectionBanner, MoneyText, EtaText. Include a widget gallery app for review.
4. core: dio client with auth + refresh + retry + error mapping, Result type, env config
   (dev/staging/prod flavors), secure token storage, Reverb client wrapper, FCM bootstrap,
   localization (ar/en) setup.
5. CI: GitHub Actions running Pest, Larastan, Pint, flutter analyze, flutter test.
Acceptance: `docker compose up` + `php artisan migrate --seed` works; widget gallery runs
on tablet and phone in AR and EN; CI is green.
```

### Phase 1: Tenancy, Auth, Brands, Branches, Menu (≈1.5 weeks)
```text
PHASE 1: Core domain.
1. Migrations + models + factories + seeders for: companies, brands, branches (PostGIS
   location POINT + zone POLYGON), users, branch_user, roles (hq_admin, brand_manager,
   branch_manager, branch_staff, driver, customer), categories, products, option groups,
   options, branch_product overrides, settings.
2. Auth: phone OTP login (SMS/WhatsApp OTP driver interface, log driver in dev) for all
   app users; Sanctum tokens per device; device registration with FCM token.
3. Tenant scoping: policies + global scopes so a branch user only ever sees their branch,
   a brand manager their brand, HQ everything. Write tests proving no cross-tenant leaks.
4. Menu API: brand menu with branch overrides merged (price, availability), cached in
   Redis and busted on change. Out-of-stock with auto-restock time.
5. Branch API: opening hours (incl. exceptions/holidays), status (open/busy/paused/closed),
   busy_extra_min, auto_accept, max_parallel_orders. "Is open now" + "next opening" helpers.
6. Filament admin: Brands, Branches (map polygon drawing for delivery zone), Menu builder
   (drag-sort categories/products, option groups), Users & roles, Settings. Scoped by role.
Acceptance: seed creates 1 company, 3 brands, 6 branches with zones, full menus;
tenancy tests pass; admin can draw a zone and edit a menu; API returns the merged menu.
```

### Phase 2: Order Engine & Smart Routing (≈2 weeks)
```text
PHASE 2: Orders.
1. Customers, addresses, orders, order_items, order_item_options, order_events.
2. Checkout API: validate cart against branch menu + options rules; compute subtotal,
   delivery fee (distance tiers per brand), discounts, total; idempotency key.
3. Smart routing service: given address + brand + cart → candidate branches whose zone
   contains the point, open, all items available → score (distance, load ratio,
   predicted prep, preference) → pick best; return ETA quote. Expose /quote endpoint
   used before checkout. If none → clear reason ("outside zone", "closed until 18:00").
4. OrderStateMachine with all statuses and guarded transitions (see lifecycle).
   Every transition writes order_events and fires domain events.
5. Prep-time predictor v1 (heuristic: item prep + queue factor). Store predicted vs actual.
6. Auto-accept: if branch.auto_accept → accept instantly with predicted prep. Otherwise
   acceptance timer: 60s → escalate (re-alarm + push manager) → 120s → WhatsApp manager →
   180s → reroute to next-best sister branch or cancel with apology coupon (configurable).
7. Overload protection: if preparing orders ≥ max_parallel_orders → auto busy mode
   (extra ETA) and, above a hard limit, pause new orders for that branch for N minutes.
8. Broadcasting: private Reverb channels branch.{id}, order.{id}, driver.{id}.
9. Payments: cash + card interface (adapter pattern, implement one local gateway later).
Acceptance: Pest tests cover routing edge cases, every state transition, acceptance
escalation timeline (use time travel), overload throttle. Quote → checkout → events visible.
```

### Phase 3: Restaurant App (≈2 weeks)
```text
PHASE 3: Flutter Restaurant app (tablet-first, phone-responsive).
1. Login by phone OTP → pick branch (if staff of several) → remember.
2. Live Order Board: Kanban columns New / Preparing / Ready / Out for delivery, realtime via
   Reverb with REST resync on reconnect. Each card: code, channel icon, items summary,
   elapsed timer turning amber/red vs promise, customer notes highlighted.
3. NEW ORDER ALARM: insistent looping sound + full-screen takeover card until Accept/Reject;
   works with screen off and app in background (FCM high-priority data message +
   Android foreground service + full-screen intent; iOS critical-alert fallback with
   time-sensitive notification). Wake lock while board is open.
4. Accept with prefilled AI prep time and ±5/±10 chips; Reject with reason list.
5. One-tap "Ready" → triggers dispatch. Show assigned driver + ETA to branch on the card.
6. Auto-print kitchen ticket + customer receipt on accept (ESC/POS over Bluetooth/LAN),
   printer setup screen with test print.
7. Menu availability screen: search, toggle item / option out of stock (until tomorrow /
   until I turn it back), instant sync to all channels.
8. Branch controls: Busy mode (+10/+20/+30), Pause new orders (15/30/60 min), Close today.
9. Manager views (phone): today's KPIs (orders, revenue, avg prep, late %, rating),
   order history with filter, shift cash summary.
10. Offline: Drift-backed action queue, connection banner, conflict handling.
11. Arabic/English, RTL, dark mode default, large text option.
Acceptance: widget tests for board + alarm logic; manual test: 3 simultaneous orders,
kill app, lock screen → alarm still fires; printer prints; toggling stock hides item in API.
```

### Phase 4: Driver App & Auto-Dispatch (≈2.5 weeks)
```text
PHASE 4: Dispatch engine (backend) + Flutter Driver app.
Backend:
1. drivers, driver_shifts, driver_locations, driver_offers, deliveries/batches.
2. Live location ingest endpoint (batched points), stored in Redis GEO for search +
   sampled to Postgres for history. Driver status: offline / available / on_trip.
3. Just-in-time dispatcher job: schedule at ready_at − eta − buffer; score candidates
   (ETA to branch, active load, fairness, rating, direction); create offer (30s TTL);
   on decline/timeout cascade; widen radius after 3 misses; alert HQ dispatcher after N min.
4. Batching: combine orders from same branch ready within 5 min, compatible direction,
   max detour 8 min, max 3 per trip.
5. Auto-reassign: driver offline > 90s or not moving toward branch → reassign + notify.
6. Proof of delivery: 4-digit OTP shown to customer, or photo upload; COD amount capture;
   driver cash_in_hand ledger; shift close reconciliation.
7. Earnings rules per company (base + per km + per order + bonus peak hours).
8. HQ dispatcher live map in Filament (drivers, orders, branches) with manual override.
Driver app:
1. Go Online / Offline big toggle; battery-aware location (foreground service, adaptive
   frequency: 3–5s on trip, 30–60s idle).
2. Offer screen: full-screen card, sound + vibration, earnings, pickup→drop distance,
   mini map, CountdownRing 30s, Accept / Decline.
3. Trip screen: ONE context button with SwipeToConfirm: Arrived at branch → Picked up
   (scan/confirm order codes) → Arrived → Delivered (OTP / photo / COD amount).
   Batch trips show ordered stops. Tap to call customer (masked if possible) / open
   Google Maps or Waze.
4. Earnings: today / week, per-trip breakdown, cash in hand, shift history.
5. Offline-safe status updates with queue + retry.
Acceptance: Pest tests for scoring, cascade, batching, reassign; simulated drivers script
(artisan command) moving along routes; end-to-end demo: order → ready → driver auto-offered
→ delivered with OTP, zero manual clicks in admin.
```

### Phase 5: Customer Ordering & Live Tracking (≈2 weeks)
```text
PHASE 5: Flutter Customer PWA (web first, mobile builds later).
1. Brand-themed storefront per brand (subdomain or /b/{slug}); also a "Food Court" page
   listing all brands that deliver to the customer's location.
2. Location first: detect / pick on map → quote shows available brands + ETA.
3. Menu with sticky categories, search, item sheet with options, cart drawer.
4. Checkout in one screen: phone OTP (guest), address, payment, coupon, points.
5. Live tracking page /t/{code} (public, tokenized): status timeline, driver on map,
   ETA countdown, call driver, OTP displayed. Shareable link.
6. Order history + one-tap reorder; ratings after delivery.
7. Loyalty wallet + referral code with share button.
8. Web push opt-in (after first order, not on first visit). PWA installable.
9. SEO: meta + OG per brand, JSON-LD Restaurant + Menu schema, sitemap, hreflang ar/en.
Acceptance: order placed in ≤ 3 screens from link; Lighthouse ≥ 90 performance on mobile;
tracking updates live; reorder works.
```

### Phase 6: Notifications Hub & WhatsApp (≈1.5 weeks)
```text
PHASE 6: Unified notifications.
1. NotificationRouter: given (event, recipient, preferences) → choose cheapest effective
   channel: in-app/websocket → FCM push → WhatsApp (only if free window open OR template
   is utility inside window OR explicitly allowed paid) → email. Log every send with cost.
2. FCM: templated, localized, deep-linked; topics per brand/area; token hygiene.
3. WhatsApp Cloud API integration (official Meta API only):
   - Webhook controller (verify signature), message + status handling.
   - Track customer service window per phone (last inbound message time; CTWA 72h entry).
   - Inbound WhatsApp ordering entry: customer sends "Hi" / scans QR → interactive reply
     with brand list buttons + secure ordering link (pre-authenticated, expires 30 min),
     so the conversation is customer-initiated and updates within 24h are free.
   - Order status updates via WhatsApp inside the window; fallback to push outside it.
   - Template manager in Filament (sync approved templates from Meta).
   - Manager alerts (unaccepted orders, SLA breach) and daily summary to managers.
4. Customer preferences + opt-in/opt-out (reply STOP) handled automatically.
Acceptance: tests for channel selection logic and window tracking; sandbox number sends
order updates end-to-end; cost report shows ~0 for service-window traffic.
```

### Phase 7: Marketing Autopilot & Loyalty (≈2 weeks)
```text
PHASE 7: Marketing automation (runs with no human input).
1. Segmentation engine: RFM scores computed nightly; segments: new, active, at-risk,
   lost, VIP, brand-X-only, cross-brand, by area/branch, by favorite category.
2. Trigger campaigns (each configurable on/off, message, reward, cooldown, per brand):
   - Welcome after first order (+ referral code)
   - Abandoned cart (30 min, push; WhatsApp only if window open)
   - Rating request 20 min after delivery → 5★ → Google review deep link per branch;
     ≤3★ → private feedback + manager alert + automatic apology coupon
   - Win-back: no order in 14 / 30 / 60 days with escalating offer
   - Birthday reward
   - Cross-brand discovery after 3 orders from one brand
   - Points expiring reminder
   - Idle-capacity flash offer: branch load < 30% for 20 min in open hours → push
     time-boxed offer to customers inside that branch's zone (max once/day/customer)
   - Weather/time-based (rainy day, lunch, late-night) using schedule rules
3. Broadcasts with scheduling and A/B variants; frequency caps (max N pushes/week/customer)
   and quiet hours — never spam.
4. Loyalty: points per currency unit spent across all brands, tiers with perks,
   referral rewards (both sides), coupons (percent/fixed/free delivery/BOGO, limits,
   brand/branch scope, first-order only, per-customer limit).
5. Attribution: every campaign message has tracking; report orders + revenue per campaign.
Acceptance: Pest tests for each trigger with time travel; frequency caps enforced;
campaign dashboard shows sends → opens → orders → revenue.
```

### Phase 8: Analytics, Reports & HQ Control Tower (≈1.5 weeks)
```text
PHASE 8: Insights.
1. HQ Control Tower (Filament): live map, live KPIs per brand/branch (orders now,
   late orders, unaccepted, drivers online/busy), alerts feed.
2. Reports: sales by brand/branch/hour/channel, product mix, prep time predicted vs actual,
   delivery time breakdown (accept → ready → pickup → deliver), driver performance,
   cancellation reasons, customer cohorts & retention, campaign ROI. Export CSV/XLSX.
3. Automated reports: daily summary to each branch manager (WhatsApp in window / push /
   email), weekly to brand managers, monthly to HQ.
4. Prep-time model v2: per-branch regression on history (hour, weekday, items, queue),
   retrained nightly; fall back to v1 when data is thin.
5. Anomaly alerts: branch rejection rate spike, rating drop, a driver's repeated delays.
Acceptance: reports reconcile with raw orders in tests; daily report arrives automatically.
```

### Phase 9: Hardening, QA & Launch (≈2 weeks)
```text
PHASE 9: Production readiness.
1. Security: rate limits, OTP abuse protection, signed URLs, webhook signature checks,
   policy test coverage, OWASP review, secrets in env only, encrypted PII columns.
2. Performance: N+1 checks, indexes (incl. GiST on geo), Redis caching, Octane optional,
   load test 500 concurrent orders + 300 drivers streaming locations (k6).
3. Reliability: queue retries + dead-letter handling, idempotent jobs, Horizon alerts,
   daily backups + restore drill, health endpoints, Sentry release tracking.
4. Mobile: flavors, app icons + splash per app, store listings (AR/EN), privacy labels,
   background location justification text for Play/App Store review, crash-free ≥ 99.5%.
5. End-to-end test script: full day simulation (artisan simulate:day) with orders,
   drivers, rejections, overload, offline driver; all automations fire correctly.
6. Docs: runbooks (branch onboarding in 10 min, driver onboarding, incident handling),
   admin user guide, API docs.
7. Pilot plan: 1 brand / 2 branches for 2 weeks → measure → roll out.
Acceptance: all tests green, load test SLOs met (p95 API < 300ms, dispatch decision < 2s),
pilot checklist complete.
```

---

## Part 5: KPIs to measure success

| KPI | Target |
|---|---|
| Orders accepted without human tap (auto-accept + auto-dispatch) | ≥ 90% |
| Time from "placed" to "accepted" | < 60s |
| Driver waiting at branch | < 3 min avg |
| Food waiting for driver | < 4 min avg |
| On-time delivery (vs promised ETA) | ≥ 90% |
| Marketing cost per order | ≈ 0 (push + free WhatsApp windows) |
| Repeat customers within 30 days | ≥ 40% |
| Cross-brand customers | Growing month over month |

---

## Part 6: Decisions to make before Phase 1

1. **Customer channel for v1:** PWA + WhatsApp link (recommended, fastest) or native customer app?
2. **Payment gateway** for your country, and whether cash on delivery is the main method.
3. **Drivers:** your own employees, freelancers, or both (this changes earnings rules)?
4. **Maps provider:** Google Maps (best accuracy, paid above the free tier) or OSM/Mapbox (cheaper).
5. **Aggregator integrations later** (Talabat, Jahez, HungerStation, Uber Eats…), so the order engine accepts an external `channel` from day one.
6. **Country & currency, VAT/e-invoicing rules** (e.g. ZATCA in KSA), since receipts must comply.
