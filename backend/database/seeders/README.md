# Seeders

`php artisan migrate:fresh --seed` gives a full working demo:

- **RolesSeeder** (every environment): the six roles: `hq_admin`, `brand_manager`,
  `branch_manager`, `branch_staff`, `driver`, `customer`.
- **DemoSeeder** (never in production; it refuses): *Saffron Table Group* with three
  brands (Burger House, Pizza Roma, Sushi Kumo), six Riyadh branches with irregular
  delivery zones, weekly hours (split shifts, past-midnight closing), two holiday
  exceptions per branch, full Arabic/English menus with option groups, and one demo
  user per role. Burger House Olaya also has one sold-out item and one branch price,
  so the override features are visible at once. Run it again to reset the demo data.

## Demo sign-in (local and staging only)

**Admin panel** at `/admin`: email and password. The password for all three accounts is
`Demo-Brands-2026!`.

| Role | Email | Sees |
| --- | --- | --- |
| HQ admin | hq@demo.test | Everything in Saffron Table Group |
| Brand manager | burger.manager@demo.test | Burger House and its two branches |
| Branch manager | olaya.manager@demo.test | Burger House Olaya |

**Apps**: phone number + one-time code. With `OTP_DRIVER=log` the code is written to
`storage/logs/laravel.log`. Set `OTP_FIXED_CODE=123456` in `.env` (local, testing
and `APP_ENV=demo` only, ignored in production) to skip reading the log.

| Role | Phone | App |
| --- | --- | --- |
| HQ admin | +966500000001 | Admin panel |
| Brand manager | +966500000002 | Restaurant |
| Branch manager | +966500000003 | Restaurant (Olaya) |
| Branch staff | +966500000004 | Restaurant (Olaya) |
| Driver | +966500000005 | Driver (Yousef, motorbike) |
| Driver | +966500000006 | Driver (Majed, car) |
| Customer | +966500000007 | Customer (any new number also signs up) |

Both drivers belong to Saffron Table Group, start offline a few streets from Burger House
Olaya and have a SAR 500 cash limit. Going online in the driver app opens their shift.
`php artisan dispatch:demo` runs a whole delivery with simulated drivers instead.

These accounts exist for demos. Never run the demo seeder against a production database.
