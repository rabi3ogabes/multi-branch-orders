# Runbook · Onboard a new branch in 10 minutes

From nothing to a branch that takes, cooks and dispatches a real order, using only the admin
panel (`/admin`) and one tablet. Every screen and field below is named exactly as it appears in
the panel.

**Who can do it**

| Step | HQ admin | Brand manager | Branch manager |
| --- | :---: | :---: | :---: |
| Create a brand | yes | no | no |
| Create a branch | yes | own brands | no |
| Edit a branch, its hours, zone and overrides | yes | own brands | own branch |
| Menu (categories, products) | yes | own brands | no |
| Staff and driver accounts (**People › Users**, **Operations › Drivers**) | yes | no | no |
| **Settings › Automation** for the branch | yes | yes | own branch |

So the fastest path is an HQ admin doing steps 1 to 6, and the branch manager doing step 7 on
site.

**Before you start, have ready:** the branch's pin (latitude/longitude), its delivery radius or
polygon, weekly hours, the manager's and staff's mobile numbers, a tablet (Android, the
restaurant app installed) and, if used, the kitchen printer's IP address or Bluetooth pairing.

---

## Timeline at a glance

| Minute | Step | Where |
| --- | --- | --- |
| 0–1 | 1. Brand (skip if it exists) | Brands & branches › Brands |
| 1–5 | 2. Branch: details, operations, hours, location & zone | Brands & branches › Branches |
| 5–6 | 3. Menu: check it, add branch overrides | Menu › Products, branch **Product overrides** |
| 6–7 | 4. Staff accounts | People › Users |
| 7–8 | 5. Auto-accept and dispatch settings | Settings › Automation |
| 8–9 | 6. Tablet and printer | Restaurant app |
| 9–10 | 7. Test order | Customer web app + Control tower |

---

## 1. Brand (only for a new brand)

**Brands & branches › Brands › New brand** (HQ admin).

| Section | Field | Notes |
| --- | --- | --- |
| Identity | **Name (English)**, **Name (Arabic)** | Required, 80 characters. |
| | **Tagline (English)**, **Tagline (Arabic)** | Optional, 140 characters. |
| | **Slug** | Required, unique, letters/digits/dashes. It becomes the storefront link `/b/{slug}`. Choose it once: links on packaging and QR codes depend on it. |
| | **Company** | HQ admins only; defaults to your company. |
| Look | **Logo** | Image, 2 MB max. |
| | **Primary colour**, **Secondary colour** | The customer app themes itself from these. |
| | **Live in the app** | Leave **off** until step 7 passes if the brand is new to customers. |
| | **Sort** | Lower shows first in the food court. |

A new brand also needs its campaigns: the defaults are created for the company, and a brand
manager can tailor them later under **Marketing › Automatic campaigns** (see the admin guide).

## 2. Branch

**Brands & branches › Branches › New branch**. The form has four tabs.

### Details

| Field | Notes |
| --- | --- |
| **Brand** | Required. |
| **Slug** | Required, unique. |
| **Name (English)**, **Name (Arabic)** | Shown to customers, staff and drivers. |
| **Address (English)**, **Address (Arabic)** | Printed for drivers and on tickets. |
| **Phone** | The branch's own line. |
| **Google review link** | Customers who rate 5★ are invited here. Paste the branch's "Write a review" link from Google Business Profile. |
| **Live in the app** | Turn on only after the test order (step 7). |

### Operations

| Field | Default | Notes |
| --- | --- | --- |
| **Status** | Open | Open, Busy (longer ETAs), Paused, Closed. Choosing Paused shows **Paused until**: orders resume on their own then. |
| **Busy: extra minutes** | 15 min | Added to every ETA while the branch is busy. |
| **Accept orders automatically** | off | On: orders skip the tablet's accept step. The tablet chimes once instead of ringing, and the kitchen ticket prints by itself. |
| **Kitchen capacity** | 12 | Orders in preparation at once before ETAs stretch. Drives auto-busy and auto-pause. |
| **Timezone** | Asia/Riyadh | **Set it to the branch's real zone** (for example `Asia/Qatar`). Hours, peak pay, quiet hours and every report use it. |

### Opening hours

- **Weekly hours**: one field per day in 24 h ranges, comma separated, for example
  `09:00-15:00, 18:00-01:00`. A closing time after midnight is allowed. Empty means closed.
  **Copy Saturday to all days** fills the week from Saturday.
- **Holidays & special days**: add a row per date. **Closed all day** is on by default; turn it off
  to enter **Special hours**. Add a **Note** (for example "Eid al-Fitr").

### Location & zone

1. Enter **Latitude** and **Longitude** (copy them from Google Maps: right-click the pin).
2. Click **Draw a circle** above the zone editor, enter the **Radius** (0.5–30 km, default 5) and
   confirm. The **Delivery zone (GeoJSON Polygon)** is filled for you and the map below shows it.
3. For an irregular zone, paste a GeoJSON Polygon instead (drawn in any GeoJSON tool). The form
   refuses invalid JSON and invalid polygons.

Save. The branch now appears in **Analytics › Control tower** and in the automation scope list.

## 3. Menu

The menu lives at the **brand** level; a branch only overrides.

1. **Menu › Categories** and **Menu › Products**: confirm the brand's menu is complete. Each
   product has **Price**, **Prep time** (feeds the ETA predictor, default 10 min), **Photo** and
   **Choices** (option groups with **Min** and **Max**). Use **Duplicate** to copy a product.
2. On the branch's edit page, the **Product overrides** table:
   - **Add override** → **Product**, **Price at this branch** (empty keeps the brand price),
     **Sold at this branch**, **Sold out until**.
   - Row actions **Sold out today** and **Back in stock** for quick changes. Staff can also do this
     from the tablet.

## 4. Staff accounts

**People › Users › New user** (HQ admin), one per person.

| Field | Notes |
| --- | --- |
| **Name** | |
| **Phone** | Required, unique. Staff sign in to the restaurant app with a code sent to this number by WhatsApp. **A number that has no account never receives a code**, so create the account first. |
| **Email**, **Password** | Only for people who use the admin panel (branch managers and up). Password at least 10 characters. |
| **Locale** | Arabic or English: the language of their alerts and summaries. |
| **Can sign in** | On. |
| **Role** | **Branch manager** or **Branch staff**. |
| **Works at branches** | Appears for those two roles. Pick the new branch. |

Branch managers get unaccepted-order and late-order alerts, anomaly alerts and the daily summary,
and can close the branch for the day from the tablet. Branch staff can run the board only.

## 5. Auto-accept and dispatch settings

**Settings › Automation**, then **Apply to** → `Branch · {Brand} › {Branch}`.

Each field shows where its value comes from: **Platform default**, **From company**, **From brand** or
**Set here**. Only change what this branch needs; **Save** applies to new orders at once, and the
reset action returns everything to inherited values.

Checklist for a new branch:

| Group | Setting | Recommended for the first week |
| --- | --- | --- |
| Orders | **Accept orders automatically** | Off for the first days so staff learn the board, then on (the KPI target is ≥ 90 % of orders with no tap). |
| Orders | **Ring the tablet for** / **Call the manager after** / **Reroute to another branch after** | Defaults 60 s / 120 s / 180 s. |
| Orders | **Reroute unaccepted orders** | On if a sister branch covers the same area; off cancels with an apology voucher instead. |
| Orders | **Go busy automatically at** / **Pause new orders at** | Defaults 100 % / 150 % of kitchen capacity. |
| Drivers | **Driver has to answer within**, **Look for drivers within**, **Widen the search up to** | Defaults 30 s, 5 km, 12 km. Widen for a branch on the edge of the fleet's area. |
| Drivers | **Driver arrives before food is ready by** | Default 2 min. |
| Notifications | **Alert managers about late orders**, **Daily summary to managers** | On. |

## 6. Tablet and printer

On the branch tablet, install the restaurant app (admin **Dashboard › Branch phones › Set up a
phone** shows a code to scan), then:

1. Sign in with the manager's or staff member's phone number and the 6-digit code.
2. **Choose your branch** → the new branch. The device remembers it.
3. Allow notifications. The new-order alarm rings until someone accepts or rejects, on any of the
   branch's devices. A red bar, **Notifications are blocked**, stays on top until they are allowed.
4. **Settings › Kitchen printer**: choose **Wi-Fi / LAN** (IP address, port 9100) or **Bluetooth**
   (pair the printer in Android settings first; the PIN is usually 0000 or 1234), pick **58 mm** or
   **80 mm** paper, choose what prints on accept (**Print kitchen ticket**, **Print customer
   receipt**, copies), then **Test print**. For Bluetooth, allow **Nearby devices** when Android
   asks. With **Accept orders automatically** on, every tablet with a printer set prints each
   order: set the printer on one tablet only.
5. **Settings › Appearance**: dark theme and **Large text** suit most kitchens.

Keep the tablet on charge and on the branch Wi-Fi. A sign-out stops the alarm on that device. The
dashboard's **Branch phones** should now show the branch as **Ready to ring**.

**Handing an order to a driver.** Dispatch offers delivery orders to drivers on its own. When staff
want a particular driver, **Assign a driver** (on a ready order's card, or in any accepted or
preparing delivery's order sheet) lists online drivers, best pick first: how many orders each one
carries now (green **Free** or an amber count), distance, and whether their phone is live. One tap
gives the driver the trip. A driver still collecting here takes the order onto their trip; drivers
out on the road, on another branch's trip, or with **Phone offline** can't be picked. The card then
shows who is collecting.

## 7. Test order

1. Open the brand storefront `https://{your-host}/b/{brand-slug}` on a phone, set a delivery pin
   inside the new zone and place a small cash order with a test customer number.
2. The tablet rings (or, with auto-accept, it chimes once and the order is already accepted).
   Accept, mark **Preparing**, then **Ready**. If a printer is set, the ticket prints on accept.
3. In **Analytics › Control tower**, the order appears under the branch; in **Operations ›
   Dispatcher**, watch a driver get the offer, or hand it to a driver with **Assign a driver**.
   With no driver online, cancel the order from the tablet instead and check the customer gets the
   cancellation message.
4. Check **Notifications › Notification log** for the customer's order updates.

Pass criteria: alarm rang, order moved through every status, ticket printed, driver offered (or the
cancel path worked), customer notified. Then turn **Live in the app** on for the branch (and the
brand, if new). Done.

## If something fails

| Symptom | Fix |
| --- | --- |
| Quote says `outside_zone` | The pin is outside the polygon. Redraw the zone or check latitude/longitude are not swapped. |
| Quote says `closed` | Weekly hours or a holiday row, read in the branch **Timezone**. |
| Staff never get a code | No account for that number, account inactive, or WhatsApp is down (see the incident runbook). |
| "No branch yet" in the app | The user has no **Works at branches** entry. |
| No driver offer | No driver online within **Widen the search up to**; see **Operations › Dispatcher**. |
