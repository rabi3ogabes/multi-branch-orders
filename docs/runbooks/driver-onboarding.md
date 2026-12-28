# Runbook · Onboard a driver

From a phone number to a driver on their first paid trip. Drivers belong to the **company**, not
to a brand: one driver can carry orders from every brand and branch.

Account steps need an **HQ admin** (only HQ can create users and driver profiles). The in-app steps
are done with the driver, ideally at a branch, in about 15 minutes.

---

## 1. Create the account (HQ admin, 2 minutes)

1. **People › Users › New user**
   - **Name**, **Phone** (required, unique: the driver signs in with a code sent to this number by
     WhatsApp), **Locale** (Arabic or English), **Can sign in** on.
   - **Role** → **Driver**. No email or password: drivers never use the admin panel.
2. **Operations › Drivers › New driver**
   - **Driver account**: the user you just created. Only driver accounts without a profile are
     listed, so if the person is missing, step 1 was skipped.
   - **Vehicle**: Motorbike, Car or Bicycle.
   - **Active**: on. Inactive drivers cannot go online.
   - **Cash limit**: above this much cash in hand the driver is not offered cash orders. Leave
     empty for no limit. Set a limit for every new driver.

A number with no driver account never receives a sign-in code, so do this before the driver
installs the app.

## 2. Install the app

Install the driver app from the link HQ distributes (the store listing once published, or the
internal testing track before launch). Store submission status and requirements are tracked in
[`docs/store/`](../store/README.md).

Phone requirements: Android with Google Play services, GPS, mobile data, and a phone mount. The
app works in Arabic and English (full right-to-left) with a large-text option.

## 3. Sign in and allow permissions

1. Enter the phone number, then the 6-digit code from WhatsApp.
2. Allow **notifications**. Offers arrive as high-priority pushes. While they are blocked, a red bar
   stays on top of the app with **Open settings**.
3. On the home screen, tap to go online. The app asks for location in steps:
   - **While using the app**: required. Without it the driver cannot go online ("Location is
     needed to receive offers").
   - **Allow all the time**: the app explains why first (it shares location with dispatch while
     online, even with the screen off or in Maps), then opens the system choice. Pick **Allow all
     the time**.
   - If location services are off, or the permission was blocked, the app says so and offers
     **Open settings**.
4. **Settings › Stay online in the background**: the screen shows each item as **Allowed** or
   **Needed**:
   - **Location: allow all the time**
   - **Battery: unrestricted**, so the phone does not pause the app to save power
   - **Phone maker settings**: some phones (Xiaomi, Oppo, Huawei and others) also need "Autostart"
     or "No restrictions" for the app. Set it with the driver.

What location is used for, so the driver can be told plainly:

| Driver state | Location sharing |
| --- | --- |
| Offline | Off. Nothing is sent. |
| Online, no trip | About every 45 seconds |
| On a trip | About every 4 seconds |

Positions match drivers to offers, show live tracking to the customer during their delivery,
and let dispatch reassign a trip if a driver stops moving.

## 4. First shift (walk it through together)

**Going online opens a shift**; going offline closes it. A driver cannot go offline in the middle
of a trip.

1. **Offer.** The offer card shows what the trip pays (**You earn**), distance to pickup, pickup to
   drop, number of orders, drop-off zones and any **cash to collect**, with a 30-second ring.
   **Accept** or **Decline**. A decline or a timeout moves the offer to the next driver at once.
   The branch can also hand a trip straight to a driver from its tablet (no offer): it rings as
   **New trip**.
2. **Arrived at branch.** Swipe to confirm, at the restaurant: the app sends where the phone is,
   and "arrived" only counts within **300 m** of it (Settings › Delivery › Arrival distance).
   From further away the app says how far, e.g. "You're 2.0 km from the restaurant. Get within
   300 m to check in." Near the place the distance line turns green: **You're here**. If the
   kitchen is still working, the button then reads **Waiting for the food**. A single order is
   picked up with one swipe; a batch shows a checklist.
3. **Picked up.** Swipe once every order in the trip is ready. **Navigate** opens Google Maps,
   **Waze** opens Waze, **Call** rings the customer. A trip can hold up to 3 orders from the same
   branch, listed in drop-off order.
4. **Arrived at customer** (the same 300 m rule, measured to the customer's pin), then
   **Delivered**, with proof. Handing over without "arrived" first is checked the same way.
   - **Code**: the customer's 4-digit code (5 wrong tries lock it for 10 minutes). Where HQ turned
     the code off (Settings › Delivery › Delivery code), the driver just confirms the handover. Or
   - **Photo** of the door (needs a connection).
   - For a cash order, enter **Cash collected**. An amount different from the order total is
     accepted and logged.
5. **Problem**: report a failed delivery with a reason (customer not reachable, wrong address,
   refused, something else) and a note.

Things the driver should know:

- **Offline-tolerant.** Steps taken without signal are saved and sync automatically ("Will sync").
  An "arrived" saved offline keeps the position from the moment of the swipe.
- **Location stays on.** "Arrived" needs the phone's position; with location off the app asks to
  turn it on. A phone that stops sending its location is shown to branches as **Phone offline**
  and can't be given trips by hand until it reports again. While online, the app keeps sharing
  its location from the background (an ongoing "sharing location" notification), with the screen
  off or Maps in front, including when a trip arrives while it is in the background. If location
  is switched off or its permission removed, the app stops reporting (it never resends an old
  position as live), so dispatch treats the phone as silent. Home then shows **Open settings**;
  back in the app with location on, sharing starts again by itself.
- **Reassignment.** Before pickup, a trip goes to another driver if the app sends no location for
  90 seconds, or if the driver is more than 1 km from the branch and gets no closer for 4 minutes.
  A trip the branch or HQ gave the driver by hand stays with them when they're slow to move (HQ
  is alerted instead); it still goes if the app stops sending its location.
  The app says why. **After pickup a trip is never taken away**; HQ is alerted instead.
- **Set offline by dispatch.** A phone silent for 90 seconds is also set **offline**. The app
  notices (on its next location upload, when it comes back to the front, or when the trip is
  withdrawn), switches the toggle to offline, and shows "Dispatch set you offline" with a
  **Go online** button. The driver taps it to receive offers and hand-assigned trips again.
- **Fairness.** Offers are scored on ETA to the branch, current load, time since the last order,
  rating and heading, so a driver who has waited longer gets the next offer sooner.

## 5. Earnings, as implemented

Every completed trip pays:

```
base + per_km × planned km + per_extra_order × (orders − 1) + peak bonus (if in peak hours)
```

| Part | Platform default | Notes |
| --- | --- | --- |
| Base pay per trip | 5.00 | |
| Pay per km | 1.50 | Planned distance from the branch through every stop. |
| Pay per extra order in a batch | 3.00 | Each order after the first. |
| Peak-hour bonus per trip | 4.00 | When the trip was assigned during peak hours. |
| Peak hours | 12–14, 19–23 | Branch local time, end exclusive. |

- The amounts are set in **Settings › Automation › Driver pay** and can differ per company, brand
  or branch. The values in force are the ones shown there, not this table. Amounts are entered in
  minor units (500 = 5.00) in the platform currency.
- The offer card shows the expected pay. The earning is **recorded when every order in the trip is
  finished** (delivered or failed), split into base, distance, extra orders and peak bonus.
- The driver sees **Today**, **This week**, the breakdown, trips and **Shift history** under
  **Earnings**, and **Cash in hand** on its own screen.

## 6. Cash and shift reconciliation (HQ)

Cash from cash-on-delivery orders adds to the driver's **cash in hand**. When the driver hands cash
in:

1. **Operations › Drivers**, open the driver, **Shifts** table.
2. On the shift, **Reconcile**: enter **Amount handed in** and optional **Notes**. The panel shows
   what was collected during the shift and what is already handed in; cash in hand drops by the
   amount entered.

Drivers over their **Cash limit** keep getting card and prepaid orders only until they hand cash
in.

## 7. Checklist

- [ ] User with role **Driver** and the right phone number
- [ ] Driver profile: vehicle, **Active**, **Cash limit**
- [ ] App installed, signed in, notifications allowed
- [ ] Location **Allow all the time**, battery **unrestricted**, maker autostart set
- [ ] Went online; appears on **Operations › Dispatcher** as Available
- [ ] Walked through one trip (a real order or `php artisan dispatch:demo` on staging)
- [ ] Knows the delivery code / photo rule and the cash entry
- [ ] Knows "arrived" only works at the place (300 m), so they swipe on arrival, not on the way
- [ ] Knows how pay is calculated and where to see it
