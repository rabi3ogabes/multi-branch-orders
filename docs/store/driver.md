# Driver app: store submission pack

Driver app for the shared fleet: go online, receive delivery offers with a 30-second countdown,
swipe to confirm each step, proof of delivery by 4-digit code or photo, cash ledger and earnings.
Live location runs while the driver is online, including in the background.

| | |
|---|---|
| Source | `apps/driver` |
| Android package | `com.multibrand.driver` (`apps/driver/android/app/build.gradle.kts`) |
| iOS bundle ID | `com.multibrand.driver` (created by `melos run platforms`, not committed) |
| Version in `pubspec.yaml` | `0.1.0+1` (set to `1.0.0+1` before the first upload) |
| Store category | Business (secondary: Navigation on the App Store, Maps & Navigation on Play) |
| Audience | Drivers registered by HQ. The server signs in only users whose type is `driver`; the app has no sign-up. |
| Orientation | Portrait only (`SystemChrome.setPreferredOrientations` in `lib/main.dart`) |

## Product name

**Orderline** is a neutral working title. Do not use the demo company ("Saffron Table Group") as a
product name. To ship under the real name, replace `Orderline` everywhere in this file, including
the disclosure and permission strings, then re-check the 30-character limits on name and subtitle.

---

## 1. Store listing, English

| Field | Text | Chars |
|---|---|---|
| App name (max 30) | Orderline Driver | 16 |
| Subtitle (max 30) | Deliveries, offers, earnings | 28 |
| Short description (max 80) | Get nearby delivery offers, follow one-button trips and track what you earn. | 76 |
| Keywords (max 100) | courier,delivery,dispatch,jobs,earnings,trips,food,shift,cash,navigation,offers,fleet,rider,gig | 95 |

### Full description

Drive smarter, earn clearly. Orderline Driver sends you deliveries from the restaurants around you
and guides every trip with a single button, so you spend your shift on the road, not on your phone.

**Offers that come to you**
Go online and nearby deliveries arrive with the pickup, the drop-off areas, the distance and exactly
what you'll earn, before you accept. You have 30 seconds to decide, with sound and vibration so you
never miss one.

**Arrive as the food is ready**
Trips are planned around the kitchen, so you reach the counter when the order is packed, not ten
minutes early. Orders heading the same way are grouped into one trip.

**One button, every step**
Arrived, picked up, delivered: swipe to confirm each step. Open Google Maps or Waze in one tap,
call the customer or the branch, and keep going.

**Proof of delivery in seconds**
Enter the customer's 4-digit code, or take a photo at the door when they can't come out.

**Your money, always clear**
See today's earnings, every trip's pay and peak bonuses, your shift history and the cash you're
holding, all in one place.

**Made for the road**
Works through weak signal and saves your actions until the connection returns. Large controls for
one-handed use, full Arabic and English, and a screen that stays awake on a trip.

**Your location, only while you're online**
The app shares your location only while you're online, so dispatch can send you nearby offers and
customers can follow their order. Go offline and sharing stops.

Orderline Driver is for drivers registered with a company that uses the Orderline platform. Sign in
with the mobile number your fleet manager registered.

### What's new (1.0)

The first release of Orderline Driver: nearby delivery offers with clear pay, one-button trips with
Google Maps and Waze, proof of delivery by code or photo, and a live view of your earnings and cash,
in Arabic and English.

---

## 2. Store listing, Arabic

| Field | Text | Chars |
|---|---|---|
| App name (max 30) | Orderline للسائقين | 18 |
| Subtitle (max 30) | عروض توصيل وأرباح واضحة | 23 |
| Short description (max 80) | عروض توصيل قريبة منك، رحلة بزر واحد، وأرباحك محسوبة أمامك لحظة بلحظة. | 69 |
| Keywords (max 100) | توصيل,مندوب,كابتن,رحلات,أرباح,طلبات,مطاعم,وردية,نقدي,ملاحة,عروض,أسطول,دخل,عمل | 77 |

### الوصف الكامل

قُد بذكاء، واعرف أرباحك بوضوح. يرسل لك Orderline للسائقين طلبات التوصيل من المطاعم القريبة منك،
ويقودك في كل رحلة بزر واحد، لتقضي ورديتك على الطريق لا على شاشة هاتفك.

**عروض تصلك أينما كنت**
بمجرد أن تصبح متصلًا تصلك طلبات التوصيل القريبة، ومعها موقع الاستلام ومناطق التسليم والمسافة وما
ستربحه بالضبط قبل أن تقبل. أمامك 30 ثانية لتقرر، مع صوت واهتزاز حتى لا يفوتك أي عرض.

**تصل مع جاهزية الطلب**
تُخطَّط الرحلات وفق وقت المطبخ، فتصل إلى الكاونتر والطلب مغلّف وجاهز، لا قبله بعشر دقائق. والطلبات
المتجهة إلى الجهة نفسها تُجمع في رحلة واحدة.

**زر واحد لكل خطوة**
وصلت، استلمت، سلّمت: اسحب لتأكيد كل خطوة. افتح خرائط Google أو Waze بلمسة، واتصل بالعميل أو
بالفرع، وواصل طريقك.

**إثبات التسليم في ثوانٍ**
أدخل الرمز المكوّن من 4 أرقام الذي لدى العميل، أو التقط صورة عند الباب إن تعذّر عليه الخروج.

**أموالك واضحة دائمًا**
أرباح اليوم، وأجر كل رحلة ومكافآت أوقات الذروة، وسجل ورديّاتك، والنقد الذي بحوزتك، كلها في مكان
واحد.

**مصمَّم للطريق**
يعمل رغم ضعف الإشارة ويحفظ إجراءاتك حتى يعود الاتصال. أزرار كبيرة للاستخدام بيد واحدة، وعربي
وإنجليزي بالكامل، وشاشة تبقى مضاءة أثناء الرحلة.

**موقعك فقط وأنت متصل**
لا يشارك التطبيق موقعك إلا وأنت متصل، ليرسل لك فريق التوزيع العروض القريبة ويتابع العملاء طلباتهم.
وعندما تنتقل إلى وضع غير متصل تتوقف المشاركة فورًا.

Orderline للسائقين مخصّص للسائقين المسجّلين لدى شركة تعتمد منصة Orderline. سجّل دخولك برقم الجوال
الذي سجّله مدير الأسطول.

### ما الجديد (1.0)

الإصدار الأول من Orderline للسائقين: عروض توصيل قريبة بأجر واضح، ورحلات بزر واحد مع خرائط Google
وWaze، وإثبات التسليم بالرمز أو الصورة، ومتابعة مباشرة لأرباحك والنقد الذي بحوزتك، بالعربية
والإنجليزية.

---

## 3. What the app actually collects (source of truth for both forms)

Read from `apps/driver/**` and `packages/core/**`:

| Data | Where in code | Leaves the device? |
|---|---|---|
| Precise location: lat, lng, accuracy, speed, heading, time | `lib/src/location/location_service.dart` (geolocator, high accuracy), batched by `location_uploader.dart` to `POST /driver/locations` every 2 s to 5 min (server sets the rate) | Yes, **only while online**, foreground and background |
| Battery level | `battery_plus`, added to each location point | Yes |
| Phone number (OTP sign-in) | `lib/src/data/auth_api.dart` | Yes |
| Name, vehicle, rating, status | `GET /driver/me` (`data/models/driver_profile.dart`); entered by HQ | Shown only |
| Proof-of-delivery photo (rear camera, max 1600 px, JPEG 75 %) | `lib/src/trip/deliver_sheet.dart` (`image_picker`, camera only) → `POST /driver/orders/{code}/deliver` | Yes, only when the driver picks photo proof |
| Delivery code entered by driver | `deliver_sheet.dart` | Yes |
| Cash collected, earnings, shifts | `data/models/cash.dart`, `earnings.dart`, `shift.dart` | Cash amount entered on delivery is sent; the rest is read |
| Offer accept/decline, trip steps, failure reasons | `lib/src/data/driver_api.dart` | Yes |
| Push token (FCM) + platform + app version | `lib/src/session/push_registrar.dart`, `POST /devices` | Yes (once Firebase is configured, see README gaps) |
| Device label | fixed string `Driver app (android|iOS)` | Yes, not personal |
| Crash reports and performance traces (Sentry) | `packages/core/lib/src/bootstrap/bootstrap.dart`; only when `SENTRY_DSN` is set; no PII | Yes, to Sentry |
| Auth token | `flutter_secure_storage` | No |
| Session cache, settings, offline queue | `shared_preferences` | No |
| Customer phone numbers and addresses on trips | Displayed; `url_launcher` opens the dialer / Google Maps / Waze | Not collected from the driver |

Not collected: contacts, photo library, microphone, advertising ID, browsing, payment cards,
third-party analytics or ads SDKs. Map tiles come from OpenStreetMap (`flutter_map`); the tile server
sees the device IP and the map area being viewed, but no account data.

## 4. Apple App Privacy (nutrition label)

**Do you or your third-party partners collect data from this app?** Yes.

| Data type | Collected | Linked to user | Used for tracking | Purposes |
|---|---|---|---|---|
| Location > Precise Location | Yes | Yes | No | App Functionality |
| Location > Coarse Location | Yes (same stream) | Yes | No | App Functionality |
| Contact Info > Phone Number | Yes | Yes | No | App Functionality |
| Contact Info > Name | Yes (held in the account) | Yes | No | App Functionality |
| User Content > Photos or Videos | Yes (proof-of-delivery photo) | Yes | No | App Functionality |
| Financial Info > Other Financial Info | Yes (cash collected, earnings) | Yes | No | App Functionality |
| Identifiers > User ID | Yes | Yes | No | App Functionality |
| Identifiers > Device ID | Yes (push token) | Yes | No | App Functionality |
| Usage Data > Product Interaction | Yes (offer and trip actions) | Yes | No | App Functionality, Analytics |
| Diagnostics > Crash Data | Yes, when Sentry is on | No | No | App Functionality |
| Diagnostics > Performance Data | Yes, when Sentry is on | No | No | App Functionality |
| Diagnostics > Other Diagnostic Data | Yes (battery level with location) | Yes | No | App Functionality |

Tracking (ATT): **No**. Do not add `NSUserTrackingUsageDescription`.

## 5. Google Play Data safety

| Question | Answer |
|---|---|
| Collects or shares required user data types? | Yes |
| All user data encrypted in transit? | Yes (release builds block cleartext; API must be `https`, Reverb `wss`) |
| Account creation | "My app does not allow users to create an account" (drivers log in with accounts created by the fleet operator) |
| Users can request deletion? | Yes, by request to the operator (section 6) |
| Data shared with third parties | None. The driver's live position is shown to the customer of the active order and to the restaurant; both are users of the same service, not third parties. Sentry and the OTP SMS/WhatsApp provider are service providers. |

| Category > type | Collected | Shared | Ephemeral | Required or optional | Purposes |
|---|---|---|---|---|---|
| Location > Precise location | Yes | No | No | Required (cannot go online without it) | App functionality |
| Location > Approximate location | Yes | No | No | Required | App functionality |
| Personal info > Phone number | Yes | No | No | Required | App functionality, Account management |
| Personal info > Name | Yes | No | No | Required | App functionality, Account management |
| Personal info > User IDs | Yes | No | No | Required | App functionality, Account management |
| Financial info > Other financial info (cash collected, earnings) | Yes | No | No | Required | App functionality |
| Photos and videos > Photos | Yes | No | No | Optional (code proof is the alternative) | App functionality |
| App activity > App interactions | Yes | No | No | Required | App functionality, Analytics |
| App activity > Other user-generated content (failure reasons) | Yes | No | No | Optional | App functionality |
| App info and performance > Crash logs | Yes | No | No | Required when Sentry is on | App functionality |
| App info and performance > Diagnostics (battery level, performance) | Yes | No | No | Required | App functionality |
| Device or other IDs (FCM token) | Yes | No | No | Required | App functionality |

## 6. Account deletion and retention

- No deletion endpoint exists in `backend/routes/api.php`. Driver accounts are created by HQ, so the
  stores' in-app deletion rule for self-created accounts does not strictly apply. State in review
  notes: *"Driver accounts are created and closed by the fleet operator. Drivers can request deletion
  of their account and data from their fleet manager or support."* A "Request account deletion"
  item in `apps/driver/lib/src/settings/settings_screen.dart` calling the shared endpoint proposed
  in [customer.md](customer.md#6-account-deletion) is recommended.
- No retention job prunes stored driver positions (no `prune`/`Prunable` in `backend/app`). Decide a
  period (for example 90 days for raw points) and state it in the privacy policy.
- Proof photos are stored on the **public** disk:
  `backend/app/Domain/Dispatch/TripFlow.php:286` (`storeAs('proofs/…', …, ['disk' => 'public'])`).
  Anyone with the URL can open a photo of a customer's door. Move them to a private disk with signed
  URLs before launch; the privacy answers above assume they are not public.

---

## 7. Background location: justification pack

### 7.1 How the app behaves today (what reviewers will see)

1. Driver taps the online toggle → `Permission.locationWhenInUse.request()`
   (`lib/src/online/online_controller.dart`).
2. On Android 10+, if "Allow all the time" is missing, the app first shows its own dialog
   (`driver.online.background_*` in `packages/core/assets/translations/*.json`) and only then calls
   `Permission.locationAlways.request()`.
3. While online, geolocator runs a **location foreground service** with an ongoing notification
   ("You're online" / "Sharing your location so we can send you deliveries."). Going offline stops
   it. On iOS it uses `ActivityType.automotiveNavigation` with the blue background indicator shown.
4. Settings has a "Location: allow all the time" row (`settings_screen.dart`) that asks again.

### 7.2 In-app prominent disclosure (Google Play requirement)

Google requires the disclosure to be shown **before** the system prompt, in the normal app flow, to
say *what* is collected, that it is collected **in the background / when the app is closed or not in
use**, and *why*. The current text says "share your location with dispatch, even when the screen is
off" but does not mention "when the app is closed or not in use", which reviewers look for, and it
is only shown before the "all the time" step. Replace the four keys in
`packages/core/assets/translations/en.json` and `ar.json` (`driver.online.*`) with:

**English**

| Key | Text |
|---|---|
| `background_title` | Share your location while you're online |
| `background_message` | Orderline Driver collects your location to send you nearby delivery offers, plan your trips and show customers where their order is. This continues in the background, when the app is closed or not in use, for as long as you're online. Sharing stops as soon as you go offline. On the next screen, choose "Allow all the time". |
| `background_allow` | Continue |
| `background_later` | Not now |

**Arabic**

| Key | Text |
|---|---|
| `background_title` | شارك موقعك أثناء اتصالك |
| `background_message` | يجمع Orderline للسائقين بيانات موقعك ليرسل لك عروض التوصيل القريبة، ويخطط رحلاتك، ويُظهر للعملاء مكان طلباتهم. ويستمر ذلك في الخلفية، حتى عند إغلاق التطبيق أو عدم استخدامه، طالما أنك متصل، ويتوقف فور انتقالك إلى وضع غير متصل. في الشاشة التالية اختر "السماح طوال الوقت". |
| `background_allow` | متابعة |
| `background_later` | ليس الآن |

Recommended (code, not done here): show the same disclosure before the first
`locationWhenInUse` request too, since the foreground service keeps collecting while the app is not
in use even with "while using" permission.

### 7.3 Play Console: Location permissions declaration (App content > Sensitive permissions)

| Field | Answer |
|---|---|
| Core feature that needs background location | "Live delivery dispatch and tracking. While a driver is online, the app sends their location so the server can offer them nearby deliveries, time their arrival at the restaurant, and show the customer the driver's live position. Drivers almost always have Google Maps or Waze in front while driving, so updates must continue when our app is in the background or the screen is off." |
| Why foreground-only is not enough | "Drivers navigate with another app in front. Without background access, dispatch loses them as soon as navigation opens, offers go to drivers far away, and customers' tracking freezes mid-trip." |
| When collection starts and stops | "Only between the driver tapping Go online and Go offline. An ongoing notification is shown the whole time." |
| Is the feature mandatory? | "Yes, for drivers. The app's only purpose is completing deliveries." |
| Video (YouTube unlisted / Drive link, 30–60 s) | See 7.4 |

Also declare **Foreground service type: location** (App content > Foreground service permissions):
"Ongoing location tracking for an active delivery driver while they are online, with a persistent
notification. Started by the user going online, stopped when they go offline."

### 7.4 Demo video script (for Play; also useful for App Review)

Record on a real Android 13+ phone, screen recording with a visible clock, 30–60 seconds, no edits
that hide steps:

1. Fresh install, sign in with the review account.
2. Tap **Go online**. Show the in-app disclosure dialog (7.2) on screen for 3 seconds, tap Continue.
3. System prompt: choose **While using the app**, then the disclosure again, then **Allow all the time**
   in system settings.
4. Show the ongoing notification "You're online" in the notification shade.
5. Press Home, open Google Maps, wait 10 seconds. Cut to the HQ admin map or the customer tracking
   page on a second device showing the driver's position moving.
6. Return to the app, tap **Go offline**; show that the ongoing notification disappears.

### 7.5 App Store review notes (iOS)

> Orderline Driver is a delivery-driver app. While the driver is online, it uses location in the
> background so dispatch can offer nearby deliveries and customers can follow their order, because
> drivers navigate with Apple Maps, Google Maps or Waze in front. Tracking starts only when the driver
> taps "Go online" and stops when they go offline; the blue location indicator is shown the whole
> time. The camera is used only to take a proof-of-delivery photo. Accounts are created by the fleet
> operator; a review account is provided in the sign-in fields. To see an offer, place a test order on
> the customer website linked in these notes while the review driver is online.

Add the review driver's phone number and code in App Store Connect > App Review Information, and
see the production OTP note in [restaurant.md](restaurant.md#8-app-review-notes-both-stores).

---

## 8. Permissions

### Android: current `uses-permission` entries (exact)

From `apps/driver/android/app/src/main/AndroidManifest.xml`:

```xml
<uses-permission android:name="android.permission.INTERNET" />
<uses-permission android:name="android.permission.ACCESS_NETWORK_STATE" />
<uses-permission android:name="android.permission.ACCESS_FINE_LOCATION" />
<uses-permission android:name="android.permission.ACCESS_COARSE_LOCATION" />
<uses-permission android:name="android.permission.ACCESS_BACKGROUND_LOCATION" />
<uses-permission android:name="android.permission.FOREGROUND_SERVICE" />
<uses-permission android:name="android.permission.FOREGROUND_SERVICE_LOCATION" />
<uses-permission android:name="android.permission.WAKE_LOCK" />
<uses-permission android:name="android.permission.REQUEST_IGNORE_BATTERY_OPTIMIZATIONS" />
<uses-permission android:name="android.permission.POST_NOTIFICATIONS" />
<uses-permission android:name="android.permission.USE_FULL_SCREEN_INTENT" />
<uses-permission android:name="android.permission.VIBRATE" />
<uses-permission android:name="android.permission.RECEIVE_BOOT_COMPLETED" />
<uses-permission android:name="android.permission.CAMERA" />
<uses-feature
    android:name="android.hardware.camera"
    android:required="false" />
<uses-feature
    android:name="android.hardware.location.gps"
    android:required="false" />
```

`<queries>` covers `tel:` (DIAL and VIEW), `https`, `google.navigation`, `geo` and
`android.media.action.IMAGE_CAPTURE`. The location foreground service itself is declared by the
geolocator plugin's manifest (merged at build time) with `foregroundServiceType="location"`.

Other Android items:

- `android:label="Driver"`: rename to the product name (for example `Orderline Driver`).
- The foreground notification uses the launcher icon (`notificationIcon: ic_launcher` in
  `location_service.dart`). Android shows a white square for full-colour icons in the status bar; add a
  monochrome `ic_stat_location` drawable and point to it (Dart change, listed in README gaps).
- `REQUEST_IGNORE_BATTERY_OPTIMIZATIONS` is a Play-restricted permission. Declare it in the
  Permissions declaration form: "Delivery drivers must keep receiving time-limited (30 s) offers and
  sending their position while the phone is idle in a mount; Doze would delay both. The app asks only
  from Settings, explains why, and works without it." Expect review questions; removing it and
  relying on the foreground service is the lower-risk option.
- `USE_FULL_SCREEN_INTENT`: Android 14+ grants it by default only to calling and alarm apps. Declare
  "time-sensitive delivery offer that expires in 30 seconds, comparable to an incoming call". If
  refused, offers still arrive as heads-up notifications.

### iOS: Info.plist

`apps/driver/ios/` is **not committed**; the generated `Info.plist` has **none** of the strings below,
and geolocator/image_picker will crash or be rejected without them. Add to
`apps/driver/ios/Runner/Info.plist`:

```xml
<key>CFBundleDisplayName</key>
<string>Orderline Driver</string>

<key>NSLocationWhenInUseUsageDescription</key>
<string>While you're online, your location is shared with dispatch so we can send you nearby delivery offers and show customers where their order is.</string>

<key>NSLocationAlwaysAndWhenInUseUsageDescription</key>
<string>While you're online, your location keeps updating when the app is in the background or the screen is off, so offers keep reaching you while you navigate. Sharing stops when you go offline.</string>

<key>NSCameraUsageDescription</key>
<string>Take a photo at the door as proof of delivery when the customer can't give you their code.</string>

<!-- image_picker links the photo library API; App Store Connect rejects the binary without it
     (ITMS-90683) even though the app only uses the camera. -->
<key>NSPhotoLibraryUsageDescription</key>
<string>Lets you choose a delivery photo you've already taken as proof of delivery.</string>

<key>UIBackgroundModes</key>
<array>
    <string>location</string>
    <string>remote-notification</string>
</array>

<key>UIRequiredDeviceCapabilities</key>
<array>
    <string>location-services</string>
    <string>gps</string>
</array>

<key>UISupportedInterfaceOrientations</key>
<array>
    <string>UIInterfaceOrientationPortrait</string>
</array>
```

Arabic (`apps/driver/ios/Runner/ar.lproj/InfoPlist.strings`):

```
"CFBundleDisplayName" = "Orderline للسائقين";
"NSLocationWhenInUseUsageDescription" = "أثناء اتصالك نشارك موقعك مع فريق التوزيع لنرسل لك عروض التوصيل القريبة ونُظهر للعملاء مكان طلباتهم.";
"NSLocationAlwaysAndWhenInUseUsageDescription" = "أثناء اتصالك يستمر تحديث موقعك والتطبيق في الخلفية أو الشاشة مطفأة، لتصلك العروض وأنت تستخدم الملاحة. وتتوقف المشاركة عند انتقالك إلى وضع غير متصل.";
"NSCameraUsageDescription" = "التقط صورة عند الباب لإثبات التسليم إن تعذّر على العميل إعطاؤك الرمز.";
"NSPhotoLibraryUsageDescription" = "يتيح لك اختيار صورة تسليم التقطتها مسبقًا لإثبات التسليم.";
```

iOS build items the code relies on:

- `permission_handler` on iOS compiles every permission **off** unless enabled in the Podfile.
  `apps/driver/ios/Podfile` (generated) must add, inside `post_install` →
  `target.build_configurations.each`:
  ```ruby
  config.build_settings['GCC_PREPROCESSOR_DEFINITIONS'] ||= ['$(inherited)', 'PERMISSION_LOCATION=1']
  ```
  Without it `Permission.locationWhenInUse.request()` returns `permanentlyDenied` on iOS and drivers can
  never go online.
- Push Notifications capability, `aps-environment` in `Runner.entitlements`, APNs key in Firebase.
- `AppleSettings(showBackgroundLocationIndicator: true)` is already set; keep it (App Review checks
  that background location is visible to the user).
