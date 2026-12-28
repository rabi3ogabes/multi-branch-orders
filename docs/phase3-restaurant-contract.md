# Phase 3 contract: restaurant app ⇄ API

The single source of truth for the Phase 3 swarm. The backend builds exactly these endpoints and
payloads; the Flutter app codes against exactly these shapes. Anything not here is out of scope.

Conventions from Phase 1/2 still hold: `/api/v1`, payload in `data`, money in integer minor units,
UTC ISO 8601 times, `Accept-Language` localises names/messages, restaurant token ability
`app:restaurant` (other apps get `403`), tenant scoping (another branch's resources answer `404`).

## 1. Endpoints (new unless marked)

| # | Method & path | Purpose |
|---|---|---|
| E1 | `GET /staff/branches` | Branches the signed-in staff member works at (for the branch picker) |
| E2 | `GET /branches/{id}/orders` *(exists)* | Live board: open orders, oldest first. Add `items` + `timeline` eager loads (already) and the new fields in §2 |
| E3 | `GET /branches/{id}/orders/history?from=YYYY-MM-DD&to=YYYY-MM-DD&status=delivered\|cancelled\|all&q=CODE&page=N` | Finished orders, newest first, 25 per page, `meta.current_page/last_page/total` |
| E4 | `POST /orders/{code}/status` *(exists)* | Add optional `prep_minutes` (int 1–120) when `status=accepted`: overrides the prediction (sets predicted_prep_min, ready_at, promised_at) |
| E5 | `POST /branches/{id}/controls` | Branch controls (body below) |
| E6 | `GET /branches/{id}/stock` | Menu with availability for the stock screen |
| E7 | `POST /branches/{id}/stock` | Toggle a product or option (body below) |
| E8 | `GET /branches/{id}/kpis?date=YYYY-MM-DD` | Manager KPIs for a day (branch timezone; default today) |
| E9 | `GET /branches/{id}/cash-summary?date=YYYY-MM-DD` | Shift cash summary |
| E10 | `GET /orders/{code}` *(exists)* | Staff of the branch may read it (policy `view` already allows operate) |

All branch endpoints: `auth:sanctum`, `app:restaurant` ability, `operate` on the branch (staff of
the branch with tenant access). E5 and E7 need a manager **or** staff role? → any staff of the
branch may toggle stock and busy/pause; **only** `branch_manager` and above may `close_today`.

### E1 `GET /staff/branches`
```json
{ "data": [ {
  "id": 3, "name": "Olaya", "brand": { "id": 1, "name": "Burger House", "primary_color": "#C8102E", "logo_url": null },
  "status": "open", "busy_extra_minutes": 0, "paused_until": null, "auto_accept": false,
  "timezone": "Asia/Riyadh", "role": "branch_manager", "open_orders": 4
} ] }
```
`role` is the user's highest role at that branch: `branch_staff` | `branch_manager` | `brand_manager` | `company_admin`.

### E5 `POST /branches/{id}/controls`
```json
{ "action": "busy", "minutes": 20 }      // busy: minutes ∈ {10,20,30}
{ "action": "pause", "minutes": 30 }     // pause new orders: minutes ∈ {15,30,60}
{ "action": "close_today" }              // closed until next day's opening (managers only)
{ "action": "open" }                     // back to normal (clears busy/pause/closed)
```
Response: the E1 branch object. A manual change clears `auto_throttled` (so OverloadGuard never
overrides it) and fires `BranchStatusChanged` (reason `manual`). `close_today` sets
status `closed` with `paused_until` = next opening (reopens automatically, like pause).

### E6 `GET /branches/{id}/stock`
```json
{ "data": { "categories": [ { "id": 1, "name": "Burgers", "products": [ {
  "id": 10, "name": "Classic", "image_url": null, "is_available": true, "out_of_stock_until": null,
  "option_groups": [ { "id": 5, "name": "Extras", "options": [
    { "id": 51, "name": "Cheese", "is_available": false, "out_of_stock_until": "2026-12-17T07:00:00Z" } ] } ]
} ] } ] } }
```
### E7 `POST /branches/{id}/stock`
```json
{ "type": "product", "id": 10, "available": false, "until": "tomorrow" }   // until: tomorrow | manual
{ "type": "option",  "id": 51, "available": true }
```
`tomorrow` = `out_of_stock_until` set to the branch's next opening (auto-restock). `manual` = no end.
Upserts `branch_products` / `branch_options`, busts the MenuBuilder cache, broadcasts
`menu.stock_changed` on `branch.{id}` with `{type,id,available,out_of_stock_until}`. Response: the
toggled item `{type,id,is_available,out_of_stock_until}`. Within 1 s the public menu
(`GET /branches/{id}/menu`) and quotes treat the item as unavailable.

### E8 `GET /branches/{id}/kpis`
```json
{ "data": { "date": "2026-12-16", "orders": 42, "completed": 38, "cancelled": 2, "revenue": 184500,
  "avg_ticket": 4855, "avg_prep_min": 13.4, "late_percent": 7.9, "rating": null,
  "by_hour": [ { "hour": 12, "orders": 6, "revenue": 26100 } ], "currency": "SAR" } }
```
`late` = ready_actual_at > ready_at (predicted) for orders that reached ready. `rating` stays null until Phase 7.

### E9 `GET /branches/{id}/cash-summary`
```json
{ "data": { "date": "2026-12-16", "currency": "SAR",
  "cash": { "orders": 20, "amount": 90500 }, "card": { "orders": 18, "amount": 94000 },
  "refunds": { "orders": 1, "amount": 4200 }, "pickup_cash_to_collect": 3500 } }
```

## 2. Order payload additions (OrderResource, all consumers)

```json
"customer": { "name": "Sara", "phone_last4": "4821", "orders_count": 7 },   // staff only, null for customers
"driver": null,                                                              // Phase 4 fills {id,name,phone,eta_to_branch_min}
"elapsed": { "since_placed_sec": 312, "late_by_sec": 0 }                    // late_by vs ready_at (predicted), ≥ 0
```

## 3. Push (new-order alarm when the app is backgrounded or the screen is off)

When an order enters `pending_acceptance` (and on escalation level 1/2) the backend sends an FCM
**high-priority data-only** message to every registered device of staff of that branch
(`devices` table, app `restaurant`):
```json
{ "type": "order.new", "order_code": "K7Q4MZ", "branch_id": "3", "level": "0", "title": "New order #K7Q4MZ", "body": "2 items · SAR 62.00" }
```
`type` ∈ `order.new` | `order.escalated` | `order.cancelled` (stop the alarm: cancelled, moved to
another branch, or accepted or rejected on another device) | `order.auto_accepted` (the branch accepts
by itself: one chime, never the alarm; older apps ignore it). Sending goes through a
`PushSender` interface: `log` driver (default, dev/test) and `fcm` (HTTP v1, service-account JSON
path in `FCM_CREDENTIALS`, project in `FCM_PROJECT_ID`), selected by `PUSH_DRIVER`. Sending is
queued and never blocks checkout.

## 4. Realtime (exists, for reference)

Channel `private-branch.{id}`: `order.status_changed` `{id, code, status, from, branch_id, ...}`,
`order.escalated` `{code, level}`, `order.rerouted`, `branch.status_changed`, **new**
`menu.stock_changed`. The app treats every event as a hint: it refetches E2 (debounced 300 ms) and
on reconnect. REST is the truth.

## 5. Flutter app layout (`apps/restaurant/lib/src/`)

```
data/        models (hand-written fromJson, no codegen), RestaurantApi (all endpoints), repositories
session/     sign-in (OTP), branch picker + remembered branch, session state, sign-out
board/       live board (Kanban New / Preparing / Ready / Out), order card, order detail sheet
alarm/       AlarmController (pure Dart state: which orders ring, snooze rules), sound loop, full-screen takeover
accept/      accept sheet (predicted prep prefilled, ±5/±10 chips), reject sheet (reasons)
stock/       menu availability screen
controls/    busy / pause / close-today sheet
manager/     KPIs, history, cash summary
printing/    ESC/POS ticket builder (pure Dart, testable) + printer settings + test print
offline/     action queue (persisted), connectivity, replay with idempotency keys
settings/    language, large text, printer, sign out
shell/       router (go_router), home scaffold (tablet rail / phone bottom bar), theme hooks
```
Reject reasons (app-side list, sent as `reason`): `out_of_stock`, `too_busy`, `closing_soon`,
`item_issue`, `other`.

Translation keys live under `restaurant.*` in `packages/core/assets/translations/{en,ar}.json`.
