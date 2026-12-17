# Store submission pack

Everything needed to list the three Flutter apps on the App Store and Google Play: listings in English
and Arabic, privacy answers derived from the code, permission strings, review notes, and a build
readiness check. Written against branch `phase-9`.

| App | File | Ships as | Store status |
|---|---|---|---|
| Restaurant (branch tablet) | [restaurant.md](restaurant.md) | Android + iOS | Android folder committed; iOS not |
| Driver | [driver.md](driver.md) | Android + iOS | Android folder committed; iOS not; background location pack included |
| Customer | [customer.md](customer.md) | Web PWA today; Android + iOS later | No native folders; in-app account deletion required before any store submission |

Each app file has: listing (EN + AR, with character counts), what the app actually collects (with file
references), Apple App Privacy answers, Google Play Data safety answers, account deletion status,
exact current permissions and the recommended missing strings, and App Review notes.

## Product name

The listings use **Orderline** as a neutral working title for the product family (Orderline Kitchen,
Orderline Driver, Orderline). The seed data's demo company ("Saffron Table Group") and its brands are
tenants and must not appear as product names. To ship under the real name:

1. Replace `Orderline` in the three app files (it is kept in Latin script in the Arabic listings, so
   one search-and-replace covers both languages).
2. Re-check the name and subtitle against the 30-character limit (counts are in each table).
3. Use the same name for `android:label`, `CFBundleDisplayName`, the PWA `manifest.json` `name` /
   `short_name`, and the store listing.
4. Run a trademark search in the target countries before reserving the name in App Store Connect and
   Play Console.

## Store limits used

| Field | App Store | Google Play |
|---|---|---|
| Name / title | 30 | 30 |
| Subtitle | 30 | n/a |
| Short description | n/a | 80 |
| Keywords | 100, comma-separated, no spaces; words already in the name are not repeated | n/a |
| Full description | 4000 | 4000 |
| What's new | 4000 | 500 |

---

## Build readiness

Read-only check of every app's mobile build configuration.

### (a) Production API URL

| Item | Finding |
|---|---|
| Dart-define keys | `packages/core/lib/src/config/app_env.dart` reads `FLAVOR`, `API_BASE_URL`, `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME`, `REVERB_APP_KEY`, `SENTRY_DSN`. Customer also reads `FIREBASE_WEB_API_KEY`, `_APP_ID`, `_SENDER_ID`, `_PROJECT_ID`, `_VAPID_KEY`, `_AUTH_DOMAIN`, `_STORAGE_BUCKET` (`apps/customer/lib/src/push/web_push.dart`). |
| Env files | Only `env/dev.example.json` (and the git-ignored `env/dev.json`). **No `env/prod.example.json`.** |
| Unsafe defaults | If `API_BASE_URL` is not passed, the app silently uses `http://10.0.2.2:8000/api/v1` (Android) or `http://localhost:8000/api/v1`; `REVERB_SCHEME` defaults to `http`, `REVERB_PORT` to `8080`, `REVERB_APP_KEY` to `multibrand-key`. A release build made without the defines installs fine and then cannot reach anything. Nothing fails fast for `FLAVOR=prod`. |
| Flavors | None. No `productFlavors` in `apps/{restaurant,driver}/android/app/build.gradle.kts`; no iOS schemes (no `ios/` folders). `FLAVOR` only changes the Sentry environment and trace rate. Separate dev/prod installs on one device are not possible (same application ID). |
| CI | `.github/workflows/ci.yml` runs analyze and test only. No `flutter build appbundle` / `ipa` job and no `--dart-define` anywhere. |

Recommended `env/prod.example.json` (commit it; keep the real `env/prod.json` git-ignored, which
`.gitignore` already does with `env/*.json` / `!env/*.example.json`):

```json
{
  "FLAVOR": "prod",
  "API_BASE_URL": "https://api.your-domain.com/api/v1",
  "REVERB_HOST": "ws.your-domain.com",
  "REVERB_PORT": "443",
  "REVERB_SCHEME": "https",
  "REVERB_APP_KEY": "copy REVERB_APP_KEY from the production backend .env",
  "SENTRY_DSN": "copy the DSN of the Sentry project for this app"
}
```

Release commands:

```bash
cd apps/driver
flutter build appbundle --release --dart-define-from-file=../../env/prod.json
flutter build ipa       --release --dart-define-from-file=../../env/prod.json
```

### (b) App icons

| App | Finding |
|---|---|
| Restaurant, driver | **None.** No `flutter_launcher_icons` in any `pubspec.yaml`, no icon source image in `assets/`, and `android/app/src/main/res/mipmap-*` is not committed, so `melos run platforms` fills in the default Flutter logo. iOS `AppIcon.appiconset` likewise. |
| Customer | Branded PWA icons are committed (`apps/customer/web/icons/Icon-192/512.png`, maskable variants, `favicon.png`). No native icons. |
| Notification icons | `@mipmap/ic_launcher` is used as the Android small icon in `apps/restaurant/lib/src/alarm/platform/alarm_notifications.dart:54`, `apps/driver/lib/src/session/background_push.dart:31` and `apps/driver/lib/src/location/location_service.dart:69`. Full-colour launcher icons render as a white square in the status bar; add a monochrome `ic_stat_*` drawable per app. |

Fix: add a 1024 x 1024 source (no transparency for iOS) and an adaptive foreground per app under
`apps/<app>/assets/icon/`, add `flutter_launcher_icons` (dev dependency + `flutter_launcher_icons:`
block) to each `apps/<app>/pubspec.yaml`, generate, and commit the resulting `res/mipmap-*` and
`Assets.xcassets/AppIcon.appiconset`.

### (c) Splash screen

**Not configured in any app.** No `flutter_native_splash` dependency or config; Android uses the
template `LaunchTheme` (white `launch_background.xml`, not committed) and iOS the template
`LaunchScreen.storyboard`. A blank white flash precedes the app's own `StartupScreen`. Fix: add
`flutter_native_splash` to each `apps/<app>/pubspec.yaml` with the brand background (`#F8F6F3`
matches the PWA `background_color`), a centred mark, an `android_12:` block, and dark-mode variants;
commit the generated resources.

### (d) Application ID, versioning and signing

| Item | Restaurant | Driver | Customer |
|---|---|---|---|
| Android `applicationId` | `com.multibrand.restaurant` | `com.multibrand.driver` | `com.multibrand.customer` (generated, not committed) |
| iOS bundle ID | `com.multibrand.restaurant` (generated) | `com.multibrand.driver` (generated) | `com.multibrand.customer` (generated) |
| `pubspec.yaml` version | `0.1.0+1` | `0.1.0+1` | `0.1.0+1` |
| `AppIdentity` version (sent as `X-App-Version`) | hard-coded `'0.1.0'` in `apps/restaurant/lib/main.dart` | hard-coded `'0.1.0'` in `apps/driver/lib/main.dart` | hard-coded `'0.1.0'` in `apps/customer/lib/main.dart` |
| Android release signing | **debug key** (`signingConfig = signingConfigs.getByName("debug")`) | **debug key** | n/a |
| iOS signing / team | none (no `ios/`) | none | none |
| Launcher label | `Restaurant` | `Driver` | template default |

Notes:

- The package name and bundle ID are permanent after the first upload. `com.multibrand` came from
  `flutter create --org com.multibrand`; decide the final reverse-domain (the company's own domain)
  first and change it in `build.gradle.kts` (`namespace`, `applicationId`), the Kotlin package path
  of `MainActivity`, and the `--org` in the root `pubspec.yaml` melos `platforms` script.
- Play rejects bundles signed with the debug key. Load a `key.properties` (already git-ignored, as are
  `*.jks`/`*.keystore`) into a `signingConfigs { create("release") { … } }` block and use Play App
  Signing.
- Bump every `pubspec.yaml` to `1.0.0+1` for the "1.0" listings, and derive `AppIdentity.version` from
  the build (for example a `--dart-define=APP_VERSION`) instead of the hard-coded `'0.1.0'`, or the
  backend's version gating will see `0.1.0` forever.
- Android release builds correctly block cleartext (only `src/debug/AndroidManifest.xml` sets
  `usesCleartextTraffic`), so production must use `https`/`wss`.

### (e) Firebase

| Item | Finding |
|---|---|
| `firebase_options.dart`, `google-services.json`, `GoogleService-Info.plist` | None in the repo, by design (git-ignored; README says to run `flutterfire configure`). |
| Gradle plugin | `com.google.gms.google-services` is not applied; `android/settings.gradle.kts` is not committed. `flutterfire configure` adds it. |
| **Native push is never started** | `bootstrap()` (`packages/core/lib/src/bootstrap/bootstrap.dart`) only calls `Firebase.initializeApp` when `firebaseOptions` is passed. `apps/restaurant/lib/main.dart` and `apps/driver/lib/main.dart` call `bootstrap(...)` **without** `firebaseOptions`, so `Firebase.apps` stays empty, `FirebaseMessaging.onBackgroundMessage` is never registered, and `PushService.init()` throws and is swallowed ("Push unavailable"). Even after adding the config files, the restaurant alarm and driver offers will not arrive by push until both `main.dart` files pass `DefaultFirebaseOptions.currentPlatform`. |
| Customer | Web push only (`webFirebaseOptions()` returns `null` off the web). |
| iOS | Needs Push Notifications capability, `aps-environment` entitlement, APNs key in Firebase, `UIBackgroundModes: remote-notification`. Restaurant also requests critical alerts (needs Apple's entitlement). |

---

## Mobile gaps (fix list)

Grouped by where the fix goes. Nothing below was changed on this branch.

### Blockers for any store submission

1. **Customer account deletion missing** (Apple 5.1.1(v), Google Play account deletion policy):
   add `DELETE me` in `backend/routes/api.php` (+ controller next to
   `backend/app/Http/Controllers/Api/V1/Customer/ProfileController.php`), the UI in
   `apps/customer/lib/src/settings/account_screen.dart`, a web deletion page in
   `backend/routes/web.php`. Details in [customer.md](customer.md#6-account-deletion).
2. **No privacy policy URL**: add `/privacy` in `backend/routes/web.php`.
3. **Release signed with the debug key**: `apps/restaurant/android/app/build.gradle.kts`,
   `apps/driver/android/app/build.gradle.kts` (`buildTypes.release.signingConfig`).
4. **No iOS projects committed**: `apps/restaurant/ios/`, `apps/driver/ios/`, `apps/customer/ios/`
   are generated without any usage strings. Commit them with the `Info.plist` keys in each app file.
5. **Native push never initialised**: pass `firebaseOptions: DefaultFirebaseOptions.currentPlatform`
   in `apps/restaurant/lib/main.dart` and `apps/driver/lib/main.dart`; add
   `apps/<app>/lib/firebase_options.dart` + `google-services.json` / `GoogleService-Info.plist` via
   `flutterfire configure`.
6. **No production config**: add `env/prod.example.json`; consider failing fast in
   `packages/core/lib/src/config/app_env.dart` when `FLAVOR=prod` and `API_BASE_URL` is empty.
7. **App Review cannot sign in**: `OTP_FIXED_CODE` works only in `local`/`testing`
   (`backend/.env.example`, `backend/config/platform.php` `otp`). Add an allow-listed review number
   with a fixed code for production.

### Missing or weak permission strings

| App | Missing / weak | Fix in |
|---|---|---|
| Driver | `NSLocationWhenInUseUsageDescription`, `NSLocationAlwaysAndWhenInUseUsageDescription`, `NSCameraUsageDescription`, `NSPhotoLibraryUsageDescription`, `UIBackgroundModes` (`location`, `remote-notification`) | `apps/driver/ios/Runner/Info.plist` (+ `ar.lproj/InfoPlist.strings`) |
| Driver | `permission_handler` iOS macro `PERMISSION_LOCATION=1` (without it drivers can never go online on iOS) | `apps/driver/ios/Podfile` |
| Driver | Prominent disclosure does not say "when the app is closed or not in use" and is shown only before the "all the time" step | `packages/core/assets/translations/en.json`, `ar.json` (`driver.online.background_*`); flow in `apps/driver/lib/src/online/online_controller.dart` |
| Driver | Status-bar icon uses the colour launcher icon | `apps/driver/lib/src/location/location_service.dart:69`, `apps/driver/lib/src/session/background_push.dart:31`, new drawable in `apps/driver/android/app/src/main/res/drawable/` |
| Driver | `REQUEST_IGNORE_BATTERY_OPTIMIZATIONS`, `USE_FULL_SCREEN_INTENT` need Play declarations (or removal) | `apps/driver/android/app/src/main/AndroidManifest.xml` / Play Console |
| Restaurant | `NSBluetoothAlwaysUsageDescription`, `NSBluetoothPeripheralUsageDescription`, `NSLocalNetworkUsageDescription`, `UIBackgroundModes` (`remote-notification`) | `apps/restaurant/ios/Runner/Info.plist` |
| Restaurant | Critical-alerts entitlement requested in code but not provisioned | `apps/restaurant/ios/Runner/Runner.entitlements` + Apple request form |
| Restaurant | Bluetooth scan on Android 11 and older needs `ACCESS_FINE_LOCATION` (`maxSdkVersion="30"`) if such tablets are used | `apps/restaurant/android/app/src/main/AndroidManifest.xml` |
| Restaurant | `FOREGROUND_SERVICE_SPECIAL_USE`, `USE_FULL_SCREEN_INTENT` need Play declarations | Play Console (text in restaurant.md) |
| Restaurant | Status-bar icon uses the colour launcher icon | `apps/restaurant/lib/src/alarm/platform/alarm_notifications.dart:54` |
| Customer | No Android manifest at all: `INTERNET`, `ACCESS_FINE_LOCATION`, `ACCESS_COARSE_LOCATION`, `POST_NOTIFICATIONS`, `<queries>` for `tel`/`https` | `apps/customer/android/app/src/main/AndroidManifest.xml` |
| Customer | `NSLocationWhenInUseUsageDescription` | `apps/customer/ios/Runner/Info.plist` |
| Customer | No native push (web only) | `apps/customer/lib/main.dart` |
| All | Launcher label is generic (`Restaurant`, `Driver`, template default) | `android:label` in each `AndroidManifest.xml`; `CFBundleDisplayName` in each `Info.plist` |

### Icons, splash, flavors, versioning

| Gap | Fix in |
|---|---|
| No launcher icons (restaurant, driver, customer native) | `apps/<app>/pubspec.yaml` (`flutter_launcher_icons`), `apps/<app>/assets/icon/` |
| No splash screen in any app | `apps/<app>/pubspec.yaml` (`flutter_native_splash`) |
| No flavors (dev/prod side by side) | `apps/<app>/android/app/build.gradle.kts` (`productFlavors` with `applicationIdSuffix`), iOS schemes in `apps/<app>/ios/` |
| No release build in CI | `.github/workflows/ci.yml` (add a build job with `--dart-define-from-file`) |
| Version `0.1.0+1` and hard-coded `AppIdentity` `'0.1.0'` | `apps/<app>/pubspec.yaml`, `apps/<app>/lib/main.dart` |
| Placeholder application ID `com.multibrand.*` | `apps/<app>/android/app/build.gradle.kts`, root `pubspec.yaml` (`melos.scripts.platforms`) |

### Privacy issues found on the backend (affect the privacy answers)

| Gap | Fix in |
|---|---|
| Proof-of-delivery photos stored on the **public** disk | `backend/app/Domain/Dispatch/TripFlow.php:286` |
| No retention period for driver location history | a scheduled prune in `backend/routes/console.php`; state the period in the privacy policy |
