# Pilot plan · 1 brand, 2 branches, 2 weeks

The pilot proves the platform on real customers, kitchens and drivers before every brand moves
over. Two branches of one brand, two weeks, measured against the targets in MASTER_PROMPT Part 5,
then a clear go or no-go.

**Why two branches of one brand:** sister branches exercise the parts that matter most (rerouting
an unaccepted order, overload throttling, a shared driver pool, batching) while keeping the blast
radius small. Pick two branches with overlapping delivery zones, steady volume (enough orders a
day for the numbers to mean something) and a manager who wants it to work.

---

## 1. Roles

| Role | Pilot duty |
| --- | --- |
| Pilot owner (HQ) | Runs the daily check-in, owns go/no-go |
| HQ operations lead | Watches the Control tower and Dispatcher during service hours |
| On-call engineer | Deploys, server, integrations; reachable during every service |
| Brand manager | Menu, campaigns, customer feedback |
| Two branch managers | Staff training, tablets, daily feedback |
| Pilot drivers | Enough to cover peak in both zones, plus one spare per shift |

Names and numbers go on the HQ on-call sheet (see
[incident handling](runbooks/incident-handling.md#1-severity-levels)).

## 2. Preconditions checklist

Do not start until every box is ticked.

### Platform

- [ ] Phase 9 acceptance passed: all tests green in CI, load-test targets met (p95 API under
      300 ms, dispatch decision under 2 s), the full-day simulation (`simulate:day`) fires every
      automation correctly.
      *Done 2026-12-20 on the live server (still on demo data):*
      - *CI green on every merge.*
      - *`simulate:day --orders=120` (dry run, rolled back): all 14 automations fired, exit 0.
        It took 23 minutes on this shared server.*
      - *A dispatcher pass (`dispatch:tick`) took 0.45–0.58 s, 0.42 s of it PHP start-up, with
        few open orders.*
      - *Read latency, measured from the server itself one request at a time, with the server
        otherwise quiet: p95 is 98 ms for the brand page, 167 ms for `/brands` and 211 ms for a
        branch menu. `/health` had two slow outliers out of 25 (p95 711 ms).*
      - *Still open: the k6 load test with 500 customers and 300 drivers. It needs a staging copy
        on its own server and a separate machine to send the load
        ([load testing](load-testing.md)). Never run it against this server: it would place real
        orders and slow the other websites hosted there.*
- [x] Production deployed on the SixPanel server; `/api/v1/health?strict=1` answers 200 with
      `status: ok` and `ops.status: ok`. *(2026-12-20, multi.athardesign.qa)*
- [x] `php artisan ops:doctor` on the server reports nothing. *(2026-12-20, in `APP_ENV=demo`:
      run it again after switching to production drivers, below.)*
- [x] Scheduler, queue worker and Reverb processes running (the three `cron` entries in
      `sixpanel.json`). *(2026-12-20: health reports the scheduler and queue OK; `reverb:start` on
      127.0.0.1:8090 and `queue:work` both restart with every deploy.)*
- [ ] Production environment switched off test drivers. The `sixpanel.json` defaults are safe to
      boot but not to launch:
  - `PUSH_DRIVER=fcm` with `FCM_PROJECT_ID` and `FCM_CREDENTIALS` (the default `log` sends no
    pushes, so tablets would not ring)
  - `PAYMENT_CARD_DRIVER` empty (cash only) or a real gateway; the sandbox approves every card
  - a real mailer instead of `MAIL_MAILER=log`, so weekly and monthly reports arrive
  - WhatsApp Cloud API configured (`docs/whatsapp.md`) and the `otp_code` authentication template
    approved in Arabic and English: production sends sign-in codes by WhatsApp only
- [ ] Error tracking on (`SENTRY_LARAVEL_DSN`).
- [ ] An outside uptime service on `https://multi.athardesign.qa/api/v1/health?strict=1`, checking
      every 5 minutes or faster and alerting the on-call engineer's phone. Done only when its visits
      show in the site's access log and a test alarm has arrived. *(2026-12-28: to be set up at
      launch. The GitHub check is not enough: GitHub starts it hours apart, see the
      [incident runbook](runbooks/incident-handling.md).)*
- [x] Daily database backup running, and **one restore drill done** on a copy. *(2026-12-20:
      daily at 00:30 Qatar time, kept 7 daily / 4 weekly / 6 monthly; the drill restored all 73
      tables and every row of `site_multi_app` into a throwaway copy.)* Still open: a copy **off**
      this server, and the backup password saved somewhere safe (SixPanel **Backups**).
- [x] The rollback path rehearsed once: a revert PR, CI, merge, deploy (see the
      [incident runbook](runbooks/incident-handling.md#5-roll-back-a-deploy)). *(2026-12-20: #60
      reverted #59 and was live 32 s after the merge, about 6 minutes with CI; #61 put it back.)*

### Business setup (admin panel)

- [ ] Brand and both branches onboarded per the [branch onboarding runbook](runbooks/branch-onboarding.md),
      **Timezone** set to the branches' real zone, zones overlapping where a reroute should work.
- [ ] Menu complete in Arabic and English, photos, prep times reviewed with each kitchen.
- [ ] Staff accounts for every shift; each tablet signed in, ringing, printer test-printed.
- [ ] Pilot drivers onboarded per the [driver onboarding runbook](runbooks/driver-onboarding.md),
      cash limits set, background location and battery settings checked on each phone.
- [ ] **Settings › Automation** for the pilot brand: auto-accept **off** for days 1–3, reroute on,
      default dispatch values, driver pay agreed with drivers in writing.
- [ ] Campaigns reviewed in **Marketing › Automatic campaigns** (wording, rewards). Paid WhatsApp
      switches stay off.
- [ ] **Reports › Success KPIs** export for the four weeks before the pilot from the current
      process, if the data exists, as a baseline.

### Customer channel

- [ ] Storefront `/b/{slug}` live and tested on iPhone Safari and Android Chrome (the customer app
      is a PWA).
      20 Dec: walked live at phone size (Chrome, Android profile): storefront, item sheet with options,
      cart, the one-brand cart guard and checkout all work. Found and fixed: a branch outside its
      opening hours showed "Open now". Still to do: a real iPhone in Safari, and Add to Home Screen.
- [ ] WhatsApp ordering entry tested ("Hi" → brand list → ordering link).
- [ ] Packaging QR codes and in-store signs printed with the brand link. **Brands › Print kit** makes
      both: an A5 counter sign and an A4 sheet of 12 stickers (6 cm), with a WhatsApp code too once
      the WhatsApp number is set. Print at actual size and scan one before printing a batch.
- [ ] Driver and restaurant apps distributed through internal testing tracks. Public store
      submission is **not** required for the pilot; its blockers are tracked in
      [`docs/store/README.md`](store/README.md).

## 3. Day-by-day plan

Service hours are the branches' opening hours. The daily check-in is 15 minutes after the lunch
peak with the pilot owner, operations lead and both branch managers.

| Day | Focus | What happens | Exit check |
| --- | --- | --- | --- |
| −3 | Dress rehearsal | Full run on production with staff and drivers using test customer numbers: accept, reject, reroute between the two branches, busy mode, sold out, cash and code delivery, failed delivery. | Every flow passes; incidents logged |
| −1 | Freeze | No deploys until day 3 unless SEV-1. Brief staff and drivers. | Staff and drivers confirmed for day 1 |
| 1 | Soft launch | Branches **Live in the app**, storefront link shared with staff, friends and loyal regulars only. HQ watches every order on the Control tower. | Every order delivered or explained |
| 2 | Soft launch | Same audience, both lunch and dinner. Fix the top 3 frictions from day 1. | No SEV-1/SEV-2 open |
| 3 | Open | Announce to the brand's customers (WhatsApp entry, QR codes, social). | Accept time under 60 s on most orders |
| 4 | Auto-accept | Turn **Accept orders automatically** on at the steadier branch. | No rise in rejections or late kitchens |
| 5 | Auto-accept | Turn it on at the second branch. | Same |
| 6–7 | Weekend peak | First real peak. HQ on the Dispatcher at peak hours. Check batching and the shared pool. | Driver waiting and food waiting in range |
| 8 | Mid-pilot review | KPI review (section 4). Tune: kitchen capacity, prep times, dispatch radius, arrival buffer. | Agreed changes made in Automation |
| 9 | Marketing | Confirm welcome, rating request and abandoned-cart campaigns fire; check **Campaign results**. | Messages sent, cost per order ≈ 0 |
| 10 | Stress | Planned busy hour: watch auto-busy, auto-pause and reroute happen without anyone touching them. | Self-healing worked |
| 11–13 | Steady state | Hands off: HQ intervenes only on alerts. Count interventions. | Interventions trending down |
| 14 | Close | Final KPI export, staff, driver and customer feedback, go/no-go meeting. | Decision recorded |

Every day: acknowledge and close all Control tower alerts, check **System › Failed jobs**, reconcile
driver cash per shift, and log incidents with the severity scale from the incident runbook.

## 4. KPIs: what to measure and where

All read for the pilot brand and its two branches, using the **Brand** and **Branch** filters in
**Analytics › Reports**. Report daily for days 1–7, then weekly totals.

| KPI | Target | Where to read it |
| --- | --- | --- |
| Orders accepted without a human tap (auto-accept + auto-dispatch) | ≥ 90 % | **Reports › Success KPIs** (*Orders accepted without a tap*) |
| Placed → accepted | < 60 s | **Reports › Success KPIs** (*Placed → accepted*); live in **Control tower › Avg accept** |
| Driver waiting at branch | < 3 min average | **Reports › Success KPIs**; detail in **Reports › Delivery time breakdown** |
| Food waiting for driver | < 4 min average | **Reports › Success KPIs**; detail in **Reports › Delivery time breakdown** |
| On-time delivery vs promised ETA | ≥ 90 % | **Reports › Success KPIs**; **On time** card; **Control tower** tile |
| Marketing cost per order | ≈ 0 | **Reports › Success KPIs**; **Reports › Campaign ROI**; **Notifications › Cost report** |
| Repeat customers within 30 days | ≥ 40 % | **Reports › Success KPIs** (window = **Repeat customer window** in Automation › Reports); **Customer cohorts & retention** |
| Cross-brand customers | Growing month over month | **Reports › Success KPIs**, **Customer cohorts & retention**. With only one brand live it stays near zero by design; it becomes meaningful from the rollout's second brand. |

Supporting measures, also from **Reports**:

- Prep accuracy: **Prep time: predicted vs actual** (target: most orders within the tolerance).
- Cancellations and rejections: **Cancellation reasons**.
- Driver quality: **Driver performance** (on-time, offer acceptance, ratings).
- Customer satisfaction: the **Rating** card.
- HQ interventions: Dispatcher manual actions and Control tower alerts per day (count them in the
  daily check-in).
- Stability: incidents by severity, crash-free sessions for the apps (target ≥ 99.5 %) from the
  crash reporting tool.

Note that 30-day repeat rate cannot be fully measured inside 14 days: report the share of
first-time pilot customers who have already ordered again, and read the full figure 30 days after
day 1.

## 5. Go / no-go

Decide at the day-14 meeting from the last 7 days (days 8–14), after tuning.

**Go** when all of these hold:

- No SEV-1 in the last 7 days, and every incident has a fix or a workaround.
- Placed → accepted under 60 s, and orders accepted without a tap at or above 90 %.
- On-time delivery at or above 90 %.
- Driver waiting under 3 min and food waiting under 4 min on average.
- Marketing cost per order about zero (no unplanned paid messages).
- Both branch managers and the drivers say they would keep it.
- Daily reports and summaries arrived on their own every day.

**Extend the pilot one week** when a target is missed by a small margin with a clear, tested fix,
or when a SEV-2 was fixed late in the pilot.

**No-go** when any of these happen: a SEV-1 in the last 7 days without a lasting fix, orders lost or
charged wrongly, on-time below 80 %, or staff fall back to manual processes to cope. Fix, then run
a new 2-week pilot.

## 6. Rollout after a go

1. **Week 1:** the remaining branches of the pilot brand, two at a time, each through the
   onboarding runbook and a test order. Auto-accept on from day 3 of each branch.
2. **Week 2:** the second brand, starting with the branch that shares zones with the pilot
   branches, so the shared driver pool and cross-brand campaigns start working.
3. **Weeks 3–4:** remaining brands, one per few days, watching the Success KPIs per brand after
   each.
4. Once the network is live: switch on cross-brand campaigns, review driver numbers against
   **Reports › Driver performance** and **Delivery time breakdown**, and submit the apps to the
   stores once the blockers in [`docs/store/README.md`](store/README.md) are closed.
5. Keep the weekly KPI review going: brand managers get the weekly report every Monday and HQ the
   monthly report on the 1st.
