# Runbook · Incident handling

What every alert means, how bad it is, and what to do in the first five minutes. The platform heals
most problems on its own (reroutes, auto-busy, reassignment, retries); this runbook covers the
moments a person has to step in.

**Where alerts appear**

- **Analytics › Control tower**: live tiles, map and the **Alerts** feed (refreshes every 10 s).
  Each alert has a severity (Info, Warning, Critical) and an **Acknowledge** button; acknowledge it
  the moment someone owns it, so others see "Seen by …".
- **Operations › Dispatcher** (HQ): every driver, branch and waiting delivery, with dispatch alerts.
- Managers also get the alert by push or WhatsApp, as described per alert below.
- `GET /api/v1/health`: `status` is `down` (HTTP 503) when the database or cache fails;
  `ops.status` is `degraded` (still 200) for a queue backlog, a stale scheduler or failed jobs.
  Uptime monitors should call `/api/v1/health?strict=1`, which answers 503 for degraded as well.
- **Outside uptime service**: the alarm for an outage the platform cannot report itself. Not set up
  yet: it is a launch item in the [pilot plan](../pilot-plan.md). Until then nobody is told quickly
  when the whole server is down.
- **Email from GitHub, "Live site check: failed"**: a second look from outside, **not an alarm to
  rely on**. It is planned every 10 minutes, but GitHub really starts scheduled runs hours apart (3
  to 8 hours on this account in December 2026). The run fails when three tries in a row go wrong;
  open it to read what is not working. The email goes to the GitHub account that
  last changed the schedule in `.github/workflows/uptime.yml`, so its owner must have
  **Settings › Notifications › Actions** set to email. To test it, open **Actions › Live site check ›
  Run workflow** and enter an address that does not exist.

---

## 1. Severity levels

| Level | Meaning | Examples | Respond within | Who |
| --- | --- | --- | --- | --- |
| **SEV-1** | Customers cannot order, or orders are lost, across a brand or the whole platform | `/health` down, site unreachable, no sign-in codes (WhatsApp down), scheduler stopped, a bad deploy | 5 min, all hands until stable | On-call engineer + HQ operations lead |
| **SEV-2** | One branch or one function broken; orders still flow elsewhere | Branch offline, no drivers in an area, push outage, queue backlog, many failed jobs | 15 min | HQ operations lead; engineer if technical |
| **SEV-3** | Quality problem, no orders lost | Rejection spike, rating drop, driver delays, a late kitchen | Same shift | Brand or branch manager |
| **SEV-4** | Cosmetic or single-customer issue | One wrong price, one complaint | Next working day | Brand manager |

**Who to call.** This runbook names roles, not people. HQ keeps one on-call sheet with the current
name and mobile for each role: on-call engineer (server, deploys, integrations), HQ operations lead
(dispatch, branches, drivers), each brand manager, each branch manager. Escalate up the table if
the first contact does not answer within the response time.

**Communication.** For SEV-1 and SEV-2, post one line in the HQ operations group when it starts
("what is broken, since when, who owns it"), every 30 minutes, and when it is resolved. Afterwards,
write a short note: timeline, cause, fix, and what prevents a repeat.

---

## 2. Control tower alerts

| Alert (feed label) | Severity | What it means | Who is told | What to do |
| --- | --- | --- | --- | --- |
| **Unaccepted** | Critical | An order is still not accepted after the manager-escalation delay (default 120 s). It will be rerouted to a sister branch at 180 s, or cancelled with an apology voucher if rerouting is off. | Branch managers (push, WhatsApp) | Call the branch. Is the tablet on, signed in, with sound? If staff are overwhelmed, set the branch to Busy or Paused from the tablet. If it repeats, see **Branch offline** below. |
| **Kitchen late** | Warning | An accepted order is still in the kitchen past its predicted ready time plus the grace (Settings › Automation › Notifications). | Branch managers, once per order | Ask the kitchen for a real ETA. If several orders are late, switch on Busy mode. Persistent: lower **Kitchen capacity** for the branch or check the prep-time model. |
| **Delivery late** | Warning | A delivery left the kitchen and still isn't with the customer 20 minutes past its promised time (Settings › Automation › Notifications). It fires even when the driver's phone looks fine. | Branch managers, once per order | Call the driver, then the customer. If it was delivered or never will be, close it: open the order in the admin and change its status. If the food is still at the branch, use **Re-dispatch** or **Assign to driver** in Live dispatch. |
| **Low rating** | Critical for 1–2★, Warning for 3★ | A customer rated an order at or below the low-stars line. The apology coupon goes out on its own. | Branch managers | Read the comment, call the customer if needed, fix the cause with the kitchen. |
| **Auto-paused** | Warning | The overload guard paused the branch: load above **Pause new orders at** (default 150 % of capacity). It reopens on its own after **Overload pause lasts**. | Control tower | Usually nothing. If it happens daily at the same hour, raise **Kitchen capacity** only if the kitchen truly copes, or plan more staff. |
| **Rejection spike** | Critical | The branch is losing (rejecting or failing to accept) far more orders than its normal rate. | Branch managers | Call the branch: staff absent, item problems, tablet issues? Check the order history in **Reports › Cancellation reasons**. |
| **Rating drop** | Critical if the average fell by 1★ or more, otherwise Warning | Recent food ratings fell well below the branch's baseline. | Brand managers and HQ | Review the comments in **Reports**; visit the branch; check recent menu or staff changes. |
| **Driver delays** | Warning | One driver ran late (late deliveries plus slow pickups) again and again in a short window. | HQ | Check the driver on **Operations › Dispatcher** and **Reports › Driver performance**. Talk to the driver; set them inactive if needed. |
| **Background jobs failing** | Critical | At least 10 queued jobs failed within 15 minutes (notifications, webhooks, marketing). | HQ | See **Failed jobs** below. |
| **Scheduler stopped** | Critical | The scheduler heartbeat is older than 5 minutes. **Acceptance escalation, dispatch, SLA alerts and campaigns are all stopped.** | HQ | SEV-1. See **Scheduler stopped** below. |

Anomaly alerts fire at most once per branch or driver per cooldown (Settings › Automation ›
Analytics). The ops alerts (jobs, scheduler) fire at most once an hour.

## 3. Dispatch alerts (Operations › Dispatcher)

| Alert | Meaning | Action on the Dispatcher page |
| --- | --- | --- |
| **No driver found** | A delivery is still without a driver 5 minutes after it was due. | **Assign to driver** (the list shows drivers whose phone is reporting, with distance and the orders each carries; the trip is given straight away, no offer). The branch can do the same from its tablet. A driver missing from the list has a silent phone: ask them to open the app. If no one is available, call a driver to come online, or ask the branch to call the customer about delay or pickup. |
| **Driver went offline** | The driver's app stopped sending location after pickup. | Call the driver. The trip is not taken away after pickup. If the driver cannot continue, **Re-dispatch** once the food is back at the branch, or arrange a handover. |
| **Driver stopped moving** | After pickup, the driver is not getting closer; or a driver picked by hand (marked **Picked by hand**) is still more than 1 km from the branch and no closer after 4 minutes. | Call the driver; check the customer is informed. For a hand-picked driver who isn't coming, **Re-dispatch**. |
| **Offers keep getting missed** | Several drivers declined or let the offer expire. | Check the trip (far away, large cash amount over drivers' limits). **Assign to driver** or **Cancel offer** to move to the next driver. |

A driver who calls because **"arrived" won't go through** is further than the arrival distance
(300 m by default) from the restaurant or the customer's pin; the app says how far. Usual causes:
they swiped on the way, the customer's pin is in the wrong place (call the customer, then let the
driver swipe at the real door), or GPS is weak between tall buildings. For a branch where pins are
often off, raise **Settings › Automation › Delivery › Arrival distance** for that branch (up to
10 km) rather than picking **Any distance (no check)**.

## 4. Playbooks

### Branch offline (tablet silent, nobody accepting)

1. Call the branch phone (on the branch's **Details** tab).
2. Tablet problems: charged, on Wi-Fi, app open, signed in to the right branch, notifications and
   sound allowed (a red bar in the app says when notifications are blocked). A signed-out tablet
   does not ring.
3. If the branch cannot take orders: set **Status** → **Paused** with **Paused until**, or
   **Closed**, on the branch's **Operations** tab (or from the tablet). New orders go to sister
   branches covering the address, or customers see the branch as closed.
4. Orders already placed: with **Reroute unaccepted orders** on, they move on their own after 180 s.
5. When fixed, set **Status** back to **Open**.

### No drivers (area or whole fleet)

1. **Operations › Dispatcher**: how many **Online** / **Available**, where.
2. Ask off-duty drivers to come online (HQ driver group).
3. Short term: widen **Look for drivers within** / **Widen the search up to** for the affected
   branches (Settings › Automation › Drivers), and switch busy branches to **Busy** so promised ETAs
   are honest.
4. Severe: pause delivery-heavy branches until drivers arrive. Pickup orders keep working.

### Sign-in codes not arriving / WhatsApp outage (SEV-1)

Production sends sign-in codes by WhatsApp only (`OTP_DRIVER=whatsapp`). If WhatsApp Cloud API is
down, **nobody can sign in with a new code**. People already signed in keep working.

1. Confirm: **Notifications › Notification log**, filter channel WhatsApp, status **Failed**; check
   the reason column. Check Meta's WhatsApp Business status page and WhatsApp Manager (number
   quality, template status, payment method).
2. Common causes: expired or revoked access token, `otp_code` template paused or rejected, number
   flagged, Meta outage.
3. Token or template: fix in Meta, update the server environment if the token changed, then
   **Notifications › WhatsApp templates** to check status (sync runs on its own;
   `php artisan whatsapp:sync-templates` forces it).
4. Order updates fall back to push or e-mail on their own while WhatsApp fails.
5. Tell staff and drivers not to sign out until it is fixed.

### Push outage

Push goes through Firebase Cloud Messaging (`PUSH_DRIVER=fcm`). Symptoms: tablets do not ring for
new orders (the live board still updates while the app is open), drivers miss offers.

1. **Notification log**, channel push, status **Failed**: read the reason.
2. Check `FCM_PROJECT_ID` and the service-account file at `FCM_CREDENTIALS` on the server, and the
   Firebase status page.
3. Meanwhile: ask every branch to keep the restaurant app open in front; switch branches with weak
   staffing to **Busy**; ask drivers to keep the driver app open.

### Queue backlog

`/health` shows `ops.queue.status = backlog` when the oldest waiting job is older than 300 s.
Notifications, webhooks and campaigns are delayed.

1. Is the worker running? On the SixPanel server the `queue` process runs
   `php artisan queue:work redis`. Restart it from the server's process list, or deploy hooks run
   `php artisan queue:restart`.
2. Is Redis up? `/health` `checks.cache` fails if it is not.
3. Large broadcast just started? A backlog that drains on its own within minutes needs no action.

### Failed jobs

**System › Failed jobs** lists work that gave up after its retries, with the job, queue, tries,
error and time.

A deploy restarts the websocket server (Reverb) for about 20 seconds. Live updates retry for about
50 seconds, so a deploy should leave no failed jobs; a driver position that can't go out within
10 seconds is dropped, because the next one replaces it. Failed broadcasts (`Pusher error`) after
a deploy mean Reverb did not come back: check the `reverb` process.

1. Read the error and fix the cause first (expired token, wrong config, an external outage).
2. **Retry** (or **Retry selected**) to run them again. Order notifications are safe to retry: a
   message already delivered is not sent twice.
3. **Forget** (or **Forget selected**) jobs that no longer matter, such as old marketing sends.

### Scheduler stopped (SEV-1)

Everything time-based runs on `php artisan schedule:run`, every minute: acceptance escalation and
reroute, dispatch, SLA alerts, daily summaries, campaigns, reports, prep-time training.

1. On the SixPanel server, check the `scheduler` cron entry (`* * * * *`) is present and enabled.
2. Run `php artisan schedule:run` once by hand and read the output.
3. Check the application log (`storage/logs`) and disk space. The log (and Sentry, once on) holds
   faults only: refusals the apps answer with a message, such as a driver too far to check in, a
   closed branch, an address outside every zone or a status change the order can't make, are not
   logged.
4. Until fixed, branches must accept every order by hand and HQ must dispatch from
   **Operations › Dispatcher**.

### Site down / `/health` returns 503

First find out how much is down: open another website hosted on the same server.

**Other sites are down too: the whole server is overloaded or off.** The server hosts more than this
platform, and a heavy job of another project can take all of it down.

1. Open the SixPanel panel. If it answers, look at **Home** (load, memory) and the running job. A
   build that is using everything can be stopped there.
2. If the panel does not answer either, restart the server from the hosting provider's own control
   panel. That also ends the job that caused it. Do not start that job again yet.
3. Do not deploy while the server is overloaded, and check **Activity** before repeating a deploy that
   gave no answer.
4. When it is back, open `/api/v1/health?strict=1`. The scheduler shows as `stale` for up to a minute,
   then everything should read `ok`. Check **System › Failed jobs** and any order that was waiting:
   the acceptance check deals with those as soon as the scheduler runs, so an order older than
   3 minutes moves to another branch or is cancelled with a voucher. Call those customers.
5. In SixPanel, **Server › Memory** and the system monitor show what filled the server.

*Happened on 2026-12-27: a Docker build of another project filled the memory and the swap, PostgreSQL
stopped, and every site was down for 30 minutes until the server was restarted. No data was found missing. The
server got 4 GB more swap afterwards, which makes a crash less likely but not a slow server.*

**Only this site is down:**

1. Read `checks`: `database` or `cache` failing.
2. Database: is PostgreSQL running, is the disk full, are connections exhausted? Cache: is Redis
   running?
3. If it started right after a deploy, **roll back** (next section) first, investigate second.
4. Run `php artisan ops:doctor` on the server: it reports dangerous configuration (debug on, test
   drivers, inline queue, missing keys or mail).

## 5. Roll back a deploy

The platform is hosted on a SixPanel server as a PHP website. SixPanel updates it **in place**
from `main` and keeps no earlier releases to switch back to, so there is no "previous release"
button. Two things still protect you:

- **A deploy that fails partway undoes itself.** SixPanel keeps a copy of the files it is about to
  replace and puts them back. Check `/api/v1/health?strict=1`: if it answers `ok`, the old code
  is still live and nothing more is needed.
- **Bad code that deployed fine is undone in git**, the same way it arrived:
  1. On GitHub, open the pull request that caused it and press **Revert**. GitHub opens a new
     pull request that undoes it. (From a terminal: `git revert -m 1 <merge commit>` on a new
     branch, then open a pull request.) Several bad merges: revert the newest first.
  2. Wait for CI (about 5 minutes), then merge it.
  3. In SixPanel, press **Deploy** on the `multi` website (or ask the on-call engineer to). The
     deploy pulls `main`, runs migrations, and restarts the queue worker and Reverb by itself.
  4. Check `/api/v1/health`, sign in to `/admin`, open the Control tower, and place a test order.

  Rehearsed on 2026-12-20: live 32 seconds after the merge, about 6 minutes in all with CI.
  Bring the change back later the same way: revert the revert, once it is fixed.

- **Data damaged** (not code): SixPanel **Backups** restores the database from the nightly
  backup. That loses every order since the backup, so it is the last resort; see the caution
  below.

**Database caution.** Each deploy runs `php artisan migrate --force`. Rolling back the code does
**not** undo migrations. The previous release keeps working on the newer schema only when the new
migrations are additive (new tables, new nullable columns, new indexes), so keep every migration
that way and review it before deploy. If a migration itself is the problem, stop and involve the on-call
engineer: never run `migrate:rollback` or a restore on production without a fresh backup and a
second person.

The deploy restarts the queue workers itself (`queue:restart` is one of its commands). Note the
reverted pull request in the incident log.

## 6. After the incident

- Acknowledge and resolve every related alert in the Control tower.
- Check **System › Failed jobs** is empty or explained.
- Compare the day's **Reports › Success KPIs** against the previous week to size the impact.
- Write the incident note and agree one prevention action with an owner and a date.
