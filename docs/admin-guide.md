# Admin guide

The admin panel at `/admin` runs the whole company: brands, branches, menus, people, automation,
marketing and analytics. This guide walks through every area in the order of the sidebar.

Related: [branch onboarding](runbooks/branch-onboarding.md) ·
[driver onboarding](runbooks/driver-onboarding.md) ·
[incident handling](runbooks/incident-handling.md) · [pilot plan](pilot-plan.md) ·
[API reference](api.md)

---

## 1. Signing in and what you see

Sign in with your email and password. Only **HQ admins**, **brand managers** and **branch
managers** whose account is active can open the panel; branch staff and drivers use the apps.
Demo accounts for local and staging use are listed in
[`backend/database/seeders/README.md`](../backend/database/seeders/README.md).

Everything you see is filtered to what you manage:

| Role | Sees |
| --- | --- |
| HQ admin | The whole company |
| Brand manager | Their brands and those brands' branches |
| Branch manager | Their branches |

### Who can open which area

| Sidebar group › area | HQ admin | Brand manager | Branch manager |
| --- | :---: | :---: | :---: |
| Dashboard | ✓ | ✓ | ✓ |
| Analytics › Control tower | ✓ | ✓ | ✓ |
| Analytics › Reports | ✓ | ✓ | ✓ |
| Analytics › Prep-time model | ✓ | | |
| Brands & branches › Brands | ✓ create, edit | edit own | view own |
| Brands & branches › Branches | ✓ | create, edit own brands | edit own |
| Menu › Categories, Products | ✓ | own brands | view |
| People › Users | ✓ | | |
| Operations › Dispatcher, Drivers | ✓ | | |
| Marketing › Campaign results, Automatic campaigns, Broadcasts, Coupons | ✓ | own brands | |
| Notifications › Notification log, Cost report | ✓ | ✓ | ✓ |
| Notifications › WhatsApp templates | ✓ | | |
| Settings › Automation | company, brands, branches | own brands and branches | own branches |
| System › Failed jobs | ✓ | | |

The **Dashboard** is the landing page with your account. For live operations, go straight to the
**Control tower**.

**Branch phones**, at the bottom of the dashboard (HQ admins and brand managers), shows the phones
and tablets signed in to the restaurant app for each branch, with their app version and when they
were last seen. Branches that need something come first:

| Shows | Means | Do |
| --- | --- | --- |
| **Ready to ring** | Signed up for order alerts, on a good version, seen in the last day. | Nothing. |
| **Update the app** | Older versions can miss an order's first alarm. | Press **Set up a phone** and install from the code. |
| **Alerts are off** | Signed in without order alerts: rings only while the app is open. | Sign out, sign in again, allow notifications. |
| **Not seen lately** | Nothing from the phone for a day. | Open the app on it and check its internet. |
| **No phone** | Nobody is signed in: new orders ring nowhere. | Press **Set up a phone** and sign in to the branch. |

The panel cannot see a phone's own notification settings or volume (the app itself shows a red bar
while its notifications are blocked): after setting one up, place a test order. The version it asks
for is `RESTAURANT_APP_MIN_VERSION` (`config/platform.php`).

**Telling phones to update:** the restaurant and driver apps are installed by hand. When a phone runs
an older version than `RESTAURANT_APP_MIN_VERSION` or `DRIVER_APP_MIN_VERSION`, the app shows a bar
at the top, **New version … · Update**, which downloads that release. Phones look every 6 hours and
when the app starts; **Later** puts the bar away for 12 hours, and it never covers a ringing order.
Raise the version only once its GitHub release is out. Apps from before the bar existed (1.0.95 and
older) can't show it: install those once by hand with **Set up a phone**.

---

## 2. Control tower (Analytics)

`/admin/control-tower`. Every branch, driver and alert you manage, live, refreshed every 10 seconds.

- **Tiles**: Orders now (and placed today), Late (past the promised time), Unaccepted (waiting for
  "accept"), Drivers online (and on a trip), Avg accept time, On time %, Revenue today (excludes
  rejected and cancelled).
- **Map**: branches coloured by status (Open, Busy, Paused, Closed) with active and late orders,
  and drivers (available or on a trip, last seen).
- **By brand and branch**: a table per brand or per branch with now, late, unaccepted, drivers busy,
  avg accept, on time, orders and revenue today, in each branch's local day.
- **Alerts**: unaccepted orders, kitchen late, delivery late, low ratings, auto-pauses, rejection spikes, rating
  drops, driver delays and, for HQ, failing background jobs and a stopped scheduler. Press
  **Acknowledge** when you take one; others see who did. **Show all** includes acknowledged ones.

What each alert means and what to do: [incident handling](runbooks/incident-handling.md#2-control-tower-alerts).

## 3. Reports (Analytics)

`/admin/reports`. Every figure reconciles with the raw orders; days and hours are each branch's own
local time; revenue counts delivered orders only.

**Filters**: period presets (Today, Yesterday, 7 days, 30 days, This month, Last month) or From/To,
then Brand, Branch, Channel and Order type. The cards on top (Revenue, Orders, Avg order, On time,
Cancelled, Rating) compare with the previous period of the same length.

| Report | Answers |
| --- | --- |
| Summary | The period at a glance |
| Sales by brand / branch / hour / weekday / channel | Where and when revenue comes from |
| Delivery vs pickup | Order type split |
| Product mix, Categories | What sells |
| Prep time: predicted vs actual | How accurate kitchen ETAs are |
| Delivery time breakdown | Accept → ready → pickup → delivered, averages and 90th percentiles, with driver waiting and food waiting times |
| Driver performance | Deliveries, on-time rate, delivery time, ratings, offer acceptance, cash collected per driver |
| Cancellation reasons | Who cancelled, why, revenue lost |
| Success KPIs | The platform targets, each marked On target, Off target or No data |
| Customer cohorts & retention | New customers per month, who came back, cross-brand customers |
| Campaign ROI | Sends, opens, orders and revenue per campaign against cost (paid messages plus discounts) |

**Export CSV** and **Export XLSX** download the report on screen with its period and scope.

### Automated reports

Sent on their own (Settings › Automation › Reports and Notifications):

| Report | To | When |
| --- | --- | --- |
| Daily summary | Branch managers | Daily at **Send the daily summary at**, branch time. Links to that day's report. |
| Weekly report | Brand managers | Monday at **Send the weekly report at**, brand time, with top products and an Excel file. |
| Monthly report | HQ | The 1st at **Send the monthly report at**, company time, with an Excel file. |

Each is sent once. Turn the Excel attachment on or off with **Attach the Excel file**.

## 4. Prep-time model (Analytics, HQ)

`/admin/prep-time-models`. Each branch learns its own kitchen every night. The table shows the
model **In use** (v1, the standard estimate from item prep times plus kitchen load, or the learned
v2), the training **samples**, the **improvement** over v1, the last status and when it trained.

- A branch switches to v2 only with enough history (**Minimum orders before it takes over**) and
  when v2 beats v1 by **Must beat the standard estimate by** (Settings › Automation › Prep time).
  Otherwise it stays on v1.
- **Retrain now** on a row trains that branch at once (after a menu overhaul, for example).
- Switch **Learned prep-time model** off in Automation to put every branch back on v1.

## 5. Brands & branches

### Brands

Identity (English/Arabic names and taglines, **Slug** for the storefront link `/b/{slug}`), Look
(logo, **Primary colour**, **Secondary colour**), **Live in the app**, **Sort**. Only HQ creates
brands.

### Branches

Four tabs:

- **Details**: brand, names, addresses, phone, **Google review link** (5★ customers are invited
  there), **Live in the app**.
- **Operations**: **Status** (Open, Busy, Paused with **Paused until**, Closed), **Busy: extra
  minutes**, **Accept orders automatically**, **Kitchen capacity** (orders in preparation at once
  before ETAs stretch), **Timezone**.
- **Opening hours**: one field per day in 24 h ranges (`09:00-15:00, 18:00-01:00`), **Copy Saturday
  to all days**, and **Holidays & special days**.
- **Location & zone**: latitude, longitude, the **Delivery zone (GeoJSON Polygon)** with **Draw a
  circle**, and a live map.

On the edit page, **Product overrides** set a branch price, hide a product at this branch, or mark
it sold out (**Sold out today**, **Back in stock**, or **Sold out until** a time).

Full walkthrough: [branch onboarding](runbooks/branch-onboarding.md).

## 6. Menu

The menu is managed once per brand; every branch follows it.

- **Categories**: brand, English/Arabic name, **Shown on the menu**.
- **Products**: category, names and descriptions in both languages, **Price**, **Prep time**
  (feeds ETAs), calories, **Featured**, **On the menu**, a 4:3 **Photo**, and **Choices**: option
  groups with **Min**/**Max** and options with an extra price, **Default** and **Active** flags.
  **Duplicate** copies a product.

Menus are cached for the apps and refresh when you save.

## 7. People › Users (HQ)

One list for staff, drivers and customers (filter **Type**, default Staff; filter **Brand**).

- **Person**: name, **Phone** (app sign-in by code), **Email** and **Password** (admin panel only,
  10+ characters; leave empty to keep the current one), **Locale**, **Can sign in**.
- **Role & access**: **Role**; **Manages brands** for brand managers; **Works at branches** for
  branch managers and staff.

Switch **Can sign in** off to remove someone's access at once. A phone number without an account
never receives a sign-in code for the staff and driver apps.

## 8. Operations (HQ)

### Dispatcher

`Live dispatch`: every driver, branch and waiting delivery on a map, refreshed every 10 seconds,
with counts (Online, Available, On a trip, Waiting for a driver, Alerts) and three lists:
**Alerts**, **Waiting for a driver**, **With a driver**.

Dispatch is automatic. Step in only when an alert asks for it:

| Action | Effect |
| --- | --- |
| **Assign to driver** | Gives the trip to a driver you pick, without an offer. The list shows each driver's distance and how many orders they carry now. Only drivers whose phone is sending its location are listed: dispatch takes a trip back from a silent phone within seconds (**Drivers › reassignment when silent**). A driver still collecting from the same branch can take the order onto their trip. |
| **Re-dispatch** | Takes the trip from its driver and returns it to automatic dispatch. A driver picked by hand (**Picked by hand**) who is slow to move keeps the trip and raises **Driver stopped moving** instead of losing it: use this when they aren't coming. |
| **Cancel offer** | Withdraws the current offer; the next driver gets it. |

Branches can do the same from their tablet: **Assign a driver** on a delivery order (accepted,
preparing or ready) lists online drivers with their order count, distance and whether their phone is
live. Drivers out on the road, on another branch's trip, or with a silent phone ("Phone offline") are
shown greyed out and can't be picked.

### Drivers

Driver profiles: **Driver account**, **Vehicle**, **Active**, **Cash limit**, cash in hand, status,
rating, last seen. **App** shows the version on the phone the driver used last: green is good,
**update** means it is older than `DRIVER_APP_MIN_VERSION`, and **No alerts** means offers arrive only
while the app is open. The **Shifts** table on each driver shows orders, distance, earnings, cash
collected and handed in, and **Reconcile** to record cash handed in.
Walkthrough: [driver onboarding](runbooks/driver-onboarding.md).

## 9. Marketing (HQ and brand managers)

Marketing runs on its own. Every message passes one sender that enforces de-duplication, cooldowns,
quiet hours, the weekly push cap and opt-outs.

### Campaign results

Sends → opens → orders → revenue per campaign and broadcast variant over a period, with open and
conversion rates, and how many customers sit in each segment (New, Active, At risk, Lost, VIP). An
order counts for a message when its coupon was used or the message was opened shortly before.

### Automatic campaigns

The company defaults run for every brand. A brand manager presses **Customize for my brand** to make
a brand copy, then edits it:

| Field | Meaning |
| --- | --- |
| **Starts when** | The trigger: welcome, abandoned cart, rating request, win-back, birthday, cross-brand, points expiring, idle capacity, moments |
| **Running** | On/off |
| **Cooldown** | Minimum hours before the same customer gets this campaign again |
| **Channel** | How it is sent |
| Message | Arabic and English wording |
| **Reward** | No coupon, Percent off, Amount off, Free delivery or Buy one get one free, with **Cap the discount at**, **Minimum order** and **Valid for**; `{code}` in the message shows the coupon |
| Trigger settings | For example **Wait after the order**, **Low rating at or below**, **After orders from one brand**, **Remind before expiry**, **Kitchen load below** … **For at least** … **Offer lasts**, win-back **Steps** (no order for N days → discount), **Moments** (lunch, late night, rainy day with days and hours) |

### Broadcasts

One-off sends to a segment, scheduled, with A/B variants.

- **Name**, **Brand**, **Send at**, **Channel**, **Opens** (where the message leads).
- Audience: **Segments**, **One brand only**, **Cross-brand**, **Favourite category**, **Areas**
  (branches), **At least … orders**, **No order for more than** … days.
- **Variants** with a **Weight** each for A/B testing.
- **Send now** or wait for the scheduled time; **Cancel** before it goes. The list shows audience,
  sent and opens.

### Coupons

Codes customers type, and personal vouchers the system creates (apology and campaign coupons are
marked personal).

- **Code**, **Type** (percent, fixed, free delivery, buy one get one), **Value**, **Active**.
- Scope: **Brand**, **Branch**, categories, products.
- **Limits**: **Max uses**, **Max uses per customer**, **First order only**, **Starts at**,
  **Expires at**.

### Loyalty

Loyalty has no page of its own: points, tiers and referral rewards are set in **Settings ›
Automation › Loyalty** and **Loyalty tiers** (see section 11). Tiers (bronze, silver, gold,
platinum) come from points earned in the last 12 months; points expire oldest first.

## 10. Notifications

- **Notification log**: every attempt to reach someone, with event, channel, category, status
  (Queued, Sent, Delivered, Read, Failed, Skipped), recipient, order, branch, template, cost and the
  reason a channel was skipped. Filter by date. Start here when "the customer got nothing".
- **Cost report** (*Notification costs*): what messaging cost over a period, by channel. Free
  channels (live updates, push, WhatsApp inside the service window) show as zero.
- **WhatsApp templates** (HQ): templates synced from WhatsApp Manager, with language, category,
  status and parameters; enable or disable each. Setup: [`docs/whatsapp.md`](whatsapp.md).

## 11. Settings › Automation

One page for every automatic behaviour. Pick **Apply to**: *Whole company* (HQ), a *Brand*, or a
*Branch*. Values cascade company → brand → branch, and each field shows where its value comes from
(**Platform default**, **From company**, **From brand**, **Set here**). **Save** applies to new
orders at once; resetting a scope returns it to the inherited values.

| Group | What it controls |
| --- | --- |
| **Orders** | Auto-accept; ring time, manager call and reroute delays (60 / 120 / 180 s by default); reroute or cancel unaccepted orders; apology voucher; busy-mode minutes; queue factor; auto-busy and auto-pause thresholds and pause length |
| **Delivery** | Average driving speed and handover time for delivery ETAs; **Delivery code (PIN)**: the driver asks for the customer's 4-digit code at the door (on by default; off, the driver just confirms the handover); **Arrival distance**: a driver can mark "arrived" at the restaurant or the customer only within this distance of it: pick 10 m to 10 km (300 m by default), or **Any distance (no check)** to trust the tap |
| **Drivers** | Offer timeout, search radius and how far it widens, arrival buffer, orders per trip (max 3), batching detour, alert-HQ delay, reassignment when a driver is silent or not heading to the branch |
| **Driver pay** | Base, per km, per extra order, peak bonus, peak hours |
| **Loyalty** | Points on/off, points per 1.00, value of a point, redemption cap and minimum, referral rewards, expiry |
| **Loyalty tiers** | Silver, Gold, Platinum thresholds, points multipliers, free deliveries a month |
| **Marketing** | Pushes per customer per week, quiet hours, low-rating apology voucher, quiet-kitchen flash offer size and limits |
| **Notifications** | Paid WhatsApp switches (order updates, manager alerts, daily summary, marketing; all off by default), late-order alerts and grace, late-delivery alerts and wait (20 min past the promised time), daily summary and its time, forgetting stale app installs |
| **Analytics** | Anomaly alerts, cooldown, rejection spike, rating drop and driver delay thresholds |
| **Reports** | Prep accuracy tolerance, on-time grace, repeat window, cohort months, weekly and monthly reports, Excel attachment |
| **Prep time** | Learned model on/off, training window, minimum orders, required improvement |

Money values are entered in minor units (500 = 5.00).

## 12. System › Failed jobs (HQ)

Background work that gave up after its retries (notifications, webhooks, marketing), with the job,
queue, tries, error and time. Fix the cause, then **Retry** or **Forget** (one at a time or
selected). See [incident handling](runbooks/incident-handling.md#failed-jobs).
