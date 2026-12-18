# Seeders

`php artisan migrate:fresh --seed` gives a full working demo:

- **RolesSeeder** (every environment): the six roles: `hq_admin`, `brand_manager`,
  `branch_manager`, `branch_staff`, `driver`, `customer`.
- **DemoSeeder** (never in production; it refuses): *Saffron Table Group* with three
  brands (Burger House, Pizza Roma, Sushi Kumo), six branches in Doha and Lusail (prices in QAR) with irregular
  delivery zones, weekly hours (split shifts, past-midnight closing), two holiday
  exceptions per branch, full Arabic/English menus with option groups, and one demo
  user per role. Burger House West Bay also has one sold-out item and one branch price,
  so the override features are visible at once. Run it again to reset the demo data.

## Demo sign-in (local and demo sites only)

With `APP_ENV=demo` (or `local`) and `OTP_FIXED_CODE` set, every login page shows a
**Demo accounts** box: one press signs in as that account. The admin panel fills in the
email and password; the apps fill in the phone and the code. `GET /api/v1/demo/accounts`
feeds the apps and answers 404 anywhere else, and demo numbers skip the one-code-a-minute
limit. **Offers**: WELCOME20 (20% off a first order), ROMAFREE (free Pizza Roma delivery)
and KUMO2FOR1 (Sushi Kumo buy one, get one) are featured on the store's home.

Set `PLATFORM_COUNTRY_CODE=974` and `PLATFORM_CURRENCY=QAR` for the Qatar demo.

**Admin panel** at `/admin`: email and password. The password for all three accounts is
`Demo-Brands-2026!`.

| Role | Email | Sees |
| --- | --- | --- |
| HQ admin | hq@demo.test | Everything in Saffron Table Group |
| Brand manager | burger.manager@demo.test | Burger House and its two branches |
| Branch manager | westbay.manager@demo.test | Burger House West Bay |

**Apps**: phone number + one-time code. With `OTP_DRIVER=log` the code is written to
`storage/logs/laravel.log`. Set `OTP_FIXED_CODE=123456` in `.env` (local, testing
and `APP_ENV=demo` only, ignored in production) to skip reading the log.

| Role | Phone | App |
| --- | --- | --- |
| HQ admin | +97455000001 | Admin panel |
| Brand manager | +97455000002 | Restaurant |
| Branch manager | +97455000003 | Restaurant (West Bay) |
| Branch staff | +97455000004 | Restaurant (West Bay) |
| Driver | +97455000005 | Driver (Yousef, motorbike) |
| Driver | +97455000006 | Driver (Majed, car) |
| Customer | +97455000007 | Customer (any new number also signs up) |

Both drivers belong to Saffron Table Group, start offline a few streets from Burger House
West Bay and have a QAR 500 cash limit. Going online in the driver app opens their shift.
`php artisan dispatch:demo` runs a whole delivery with simulated drivers instead.

These accounts exist for demos. Never run the demo seeder against a production database.
