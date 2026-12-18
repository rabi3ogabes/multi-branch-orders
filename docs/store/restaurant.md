# Restaurant app: store submission pack

Branch tablet app for kitchen and counter staff: live order board, new-order alarm, accept or
reject with a prep time, ticket printing (Bluetooth and LAN), stock control and a manager view.

| | |
|---|---|
| Source | `apps/restaurant` |
| Android package | `com.multibrand.restaurant` (`apps/restaurant/android/app/build.gradle.kts`) |
| iOS bundle ID | `com.multibrand.restaurant` (created by `melos run platforms`, not committed) |
| Version in `pubspec.yaml` | `0.1.0+1` (set to `1.0.0+1` before the first upload, see [README](README.md#build-readiness)) |
| Store category | Business (secondary: Food & Drink) |
| Audience | Restaurant staff. Accounts are created by HQ in the admin panel; the app has no sign-up. |
| Distribution advice | Google Play: public or a closed/private track. Apple: consider an **unlisted** app or Apple Business Manager custom app, since only invited staff can sign in. |

## Product name

**Orderline** is a neutral working title for the product family. The demo company in the seed data
("Saffron Table Group") is a tenant, not the product, and must never appear in a store listing.
To ship under the real name, replace the word `Orderline` everywhere in this file (it is kept in
Latin script in the Arabic listing too, as Gulf apps usually do) and re-check every length limit in
the tables: the name and subtitle must stay within 30 characters.

---

## 1. Store listing, English

| Field | Text | Chars |
|---|---|---|
| App name (App Store / Play title, max 30) | Orderline Kitchen | 17 |
| Subtitle (App Store, max 30) | Live orders for every branch | 28 |
| Short description (Play, max 80) | Ring, accept and print new orders in seconds. Built for busy restaurant teams. | 78 |
| Keywords (App Store, max 100) | restaurant,orders,KDS,tablet,branch,POS,printer,receipt,stock,menu,delivery,staff,alarm,manager | 95 |

### Full description

Every order, the moment it lands. Orderline Kitchen turns a single tablet into the command centre
of your branch, so your team cooks instead of chasing screens.

**An alarm you can't miss**
New orders ring loudly, light up the screen and keep ringing until someone accepts, even when the
tablet is locked or another app is open. No more orders that slip through at the busiest hour.

**Accept in one tap, with an honest prep time**
Accept with the prep time the app suggests from your branch's own history, or adjust it in a
second. Need to decline? Pick a reason and the customer is told straight away.

**A board that runs itself**
New, preparing, ready and out for delivery, laid out in clear columns that update live. Timers turn
amber and red before an order runs late, so the kitchen sees trouble before the customer does.

**Tickets that print themselves**
Kitchen and counter tickets go straight to your Bluetooth or network thermal printer, in Arabic and
English, the moment an order is accepted.

**Stock in seconds**
Out of an item? Switch it off for an hour, until tomorrow or until you say so. The menu updates
across every channel instantly.

**Built for real kitchens**
Works through shaky Wi-Fi: actions are saved and sent the moment the connection returns. Full
Arabic and English with right-to-left layouts, large touch targets and a screen that stays awake
through the shift.

**A clear view for managers**
Today's orders, sales, prep times and rejections at a glance, with an hour-by-hour chart and the
full order history.

Orderline Kitchen is for restaurant teams whose company uses the Orderline platform. Sign in with
the mobile number your manager registered.

### What's new (1.0)

The first release of Orderline Kitchen: a live order board with an alarm that can't be missed,
one-tap accept with smart prep times, automatic ticket printing, instant stock control and a
manager dashboard, in Arabic and English.

---

## 2. Store listing, Arabic

| Field | Text | Chars |
|---|---|---|
| App name (max 30) | Orderline للمطاعم | 17 |
| Subtitle (max 30) | طلبات فرعك لحظة بلحظة | 21 |
| Short description (max 80) | تنبيه فوري لكل طلب جديد، قبول بلمسة، وطباعة مباشرة. صُمم لفرق المطاعم المزدحمة. | 79 |
| Keywords (max 100) | مطعم,طلبات,مطبخ,فرع,كاشير,طابعة,فاتورة,مخزون,قائمة,توصيل,موظفين,تنبيه,مدير,تابلت | 80 |

### الوصف الكامل

كل طلب يصلك في لحظته. يحوّل Orderline للمطاعم جهازًا لوحيًا واحدًا إلى غرفة قيادة لفرعك، ليتفرغ
فريقك للطهي بدل ملاحقة الشاشات.

**تنبيه لا يفوته أحد**
يرنّ كل طلب جديد بصوت واضح وتضيء الشاشة، ويستمر التنبيه حتى يقبله أحد الفريق، حتى لو كان الجهاز
مقفلًا أو كان تطبيق آخر مفتوحًا. لا طلبات ضائعة في أوقات الذروة بعد اليوم.

**قبول بلمسة ووقت تحضير واقعي**
اقبل الطلب بوقت التحضير الذي يقترحه التطبيق بناءً على سجل فرعك، أو عدّله في ثانية. وإن اضطررت
للرفض، اختر السبب ليُبلَّغ العميل فورًا.

**لوحة تدير نفسها**
جديد، قيد التحضير، جاهز، وفي الطريق إلى العميل: أعمدة واضحة تتحدّث مباشرة. ويتحوّل المؤقت إلى
البرتقالي ثم الأحمر قبل أن يتأخر الطلب، فيرى المطبخ المشكلة قبل أن يشعر بها العميل.

**طباعة تلقائية**
تُطبع تذاكر المطبخ والكاشير فور قبول الطلب على طابعتك الحرارية عبر البلوتوث أو الشبكة، بالعربية
والإنجليزية.

**المخزون في ثوانٍ**
نفد صنف؟ أوقفه لساعة، أو حتى الغد، أو إلى أن تعيده بنفسك، فتتحدّث القائمة في كل القنوات فورًا.

**مصمَّم لمطابخ حقيقية**
يعمل رغم ضعف الشبكة: تُحفظ الإجراءات وتُرسل لحظة عودة الاتصال. عربي وإنجليزي بالكامل مع واجهة من
اليمين إلى اليسار، وأزرار كبيرة سهلة اللمس، وشاشة تبقى مضاءة طوال الوردية.

**رؤية واضحة للمدير**
طلبات اليوم والمبيعات وأوقات التحضير والطلبات المرفوضة في لمحة واحدة، مع رسم بياني لكل ساعة وسجل
كامل للطلبات.

Orderline للمطاعم مخصّص لفرق المطاعم في الشركات التي تعتمد منصة Orderline. سجّل دخولك برقم الجوال
الذي سجّله مديرك.

### ما الجديد (1.0)

الإصدار الأول من Orderline للمطاعم: لوحة طلبات مباشرة بتنبيه لا يُفوَّت، وقبول بلمسة واحدة مع
أوقات تحضير ذكية، وطباعة تلقائية للتذاكر، وتحكم فوري بالمخزون، ولوحة متابعة للمدير، بالعربية
والإنجليزية.

---

## 3. What the app actually collects (source of truth for both forms)

Read from `apps/restaurant/**` and `packages/core/**`:

| Data | Where in code | Leaves the device? |
|---|---|---|
| Phone number (OTP sign-in) | `lib/src/data/auth_api.dart` (`auth/otp/request`, `auth/otp/verify`) | Yes, to the API |
| Name, role, branches | `GET /me` (`lib/src/data/models/session_user.dart`); entered by HQ, not in the app | Shown only (stored on the server) |
| Push token (FCM) + platform + app version | `lib/src/session/push_registrar.dart`, `POST /devices` | Yes, to the API (only once Firebase is configured, see README gaps) |
| Device label | `device_name` on sign-in: a fixed string such as `Restaurant app (android)`, not the phone's name | Yes, not personal |
| Order actions: accept, reject + reason, ready, prep time, stock on/off | `lib/src/data/restaurant_api.dart` | Yes, to the API |
| Crash reports and performance traces (Sentry) | `packages/core/lib/src/bootstrap/bootstrap.dart`; only when `SENTRY_DSN` is set; `sendDefaultPii = false`; traces 20 % in prod | Yes, to Sentry |
| Auth token | `flutter_secure_storage` (Keychain / EncryptedSharedPreferences) | No |
| Settings, offline queue, printer list | `shared_preferences` | No |
| Bluetooth printer scan / connect | `print_bluetooth_thermal` | No (local printing only) |
| Customer names, phone numbers and addresses on orders | Displayed to staff from the API | Not collected from the app user |

Not collected: location, contacts, photos, camera, microphone, calendar, health, advertising ID,
web browsing, payment cards, third-party analytics or ads SDKs.

## 4. Apple App Privacy (nutrition label)

**Do you or your third-party partners collect data from this app?** Yes.

| Data type | Collected | Linked to user | Used for tracking | Purposes |
|---|---|---|---|---|
| Contact Info > Phone Number | Yes | Yes | No | App Functionality |
| Contact Info > Name | Yes (held in the account the app signs into) | Yes | No | App Functionality |
| Identifiers > User ID | Yes (staff account ID) | Yes | No | App Functionality |
| Identifiers > Device ID | Yes (push token) | Yes | No | App Functionality |
| Usage Data > Product Interaction | Yes (order and stock actions) | Yes | No | App Functionality, Analytics (branch performance reports) |
| Diagnostics > Crash Data | Yes, when Sentry is enabled | No | No | App Functionality |
| Diagnostics > Performance Data | Yes, when Sentry is enabled | No | No | App Functionality |

Everything else: **Not collected**. Tracking (ATT): **No**; the app has no `NSUserTrackingUsageDescription`
and must not request it.

## 5. Google Play Data safety

| Question | Answer |
|---|---|
| Does your app collect or share any of the required user data types? | Yes |
| Is all of the user data collected by your app encrypted in transit? | Yes (release builds have no cleartext; the API and Reverb must be `https` / `wss`) |
| Which account creation methods does your app support? | None in the app: "My app does not allow users to create an account"; users log in with accounts created by their employer |
| Do you provide a way for users to request that their data is deleted? | Yes, by request to the operator (see section 6). Optional for apps without in-app account creation |
| Data shared with third parties | None (Sentry and the SMS/WhatsApp OTP provider are service providers acting on your behalf, which Play does not count as sharing) |

| Category > type | Collected | Shared | Processed ephemerally | Required or optional | Purposes |
|---|---|---|---|---|---|
| Personal info > Phone number | Yes | No | No | Required | App functionality, Account management |
| Personal info > Name | Yes | No | No | Required | App functionality, Account management |
| Personal info > User IDs | Yes | No | No | Required | App functionality, Account management |
| App activity > App interactions | Yes | No | No | Required | App functionality, Analytics |
| App activity > Other user-generated content (reject reasons) | Yes | No | No | Required | App functionality |
| App info and performance > Crash logs | Yes | No | No | Required when Sentry is on | App functionality |
| App info and performance > Diagnostics | Yes | No | No | Required when Sentry is on | App functionality |
| Device or other IDs (FCM token) | Yes | No | No | Required | App functionality |

If `SENTRY_DSN` is left empty for the production build, remove the two "App info and performance" rows
and the two Apple "Diagnostics" rows.

## 6. Account deletion

- The backend has **no account-deletion endpoint** (`backend/routes/api.php` has `GET /me`,
  `PATCH /me` for customers, `DELETE /devices` and `DELETE /me/addresses/{id}` only).
- Restaurant accounts are created by HQ, so App Store guideline 5.1.1(v) (in-app deletion for apps
  that let people create accounts) does not strictly apply, but Apple reviewers do ask. Answer in
  the review notes: *"Staff accounts are created and removed by the restaurant company in its admin
  panel. Staff can ask their manager or contact support to remove their account and data."*
- Still recommended: a "Delete my account" request in `apps/restaurant/lib/src/settings/settings_screen.dart`
  that calls the shared deletion endpoint proposed in [customer.md](customer.md#6-account-deletion).
- A public privacy policy URL is required by both stores; none exists yet (no `/privacy` route in
  `backend/routes/web.php`).

---

## 7. Permissions

### Android: current `uses-permission` entries (exact)

From `apps/restaurant/android/app/src/main/AndroidManifest.xml`:

```xml
<uses-permission android:name="android.permission.INTERNET" />
<uses-permission android:name="android.permission.ACCESS_NETWORK_STATE" />
<uses-permission android:name="android.permission.POST_NOTIFICATIONS" />
<uses-permission android:name="android.permission.USE_FULL_SCREEN_INTENT" />
<uses-permission android:name="android.permission.WAKE_LOCK" />
<uses-permission android:name="android.permission.VIBRATE" />
<uses-permission android:name="android.permission.FOREGROUND_SERVICE" />
<uses-permission android:name="android.permission.FOREGROUND_SERVICE_SPECIAL_USE" />
<uses-permission android:name="android.permission.RECEIVE_BOOT_COMPLETED" />
<uses-permission
    android:name="android.permission.BLUETOOTH_SCAN"
    android:usesPermissionFlags="neverForLocation" />
<uses-permission android:name="android.permission.BLUETOOTH_CONNECT" />
<uses-permission
    android:name="android.permission.BLUETOOTH"
    android:maxSdkVersion="30" />
<uses-permission
    android:name="android.permission.BLUETOOTH_ADMIN"
    android:maxSdkVersion="30" />
<uses-feature
    android:name="android.hardware.bluetooth"
    android:required="false" />
```

Foreground service (same file):

```xml
<service
    android:name="com.dexterous.flutterlocalnotifications.ForegroundService"
    android:exported="false"
    android:stopWithTask="false"
    android:foregroundServiceType="specialUse">
    <property
        android:name="android.app.PROPERTY_SPECIAL_USE_FGS_SUBTYPE"
        android:value="Restaurant order alarm: keeps the live order board connected so new orders ring until staff accept them." />
</service>
```

The debug-only manifest (`src/debug/AndroidManifest.xml`) adds `usesCleartextTraffic="true"`;
release builds do not.

Other Android items:

- `android:label="Restaurant"` in the main manifest is the name under the launcher icon. Change it to
  the product name (for example `Orderline Kitchen`) before release.
- Android 12 and older (`maxSdkVersion` 30 on `BLUETOOTH`/`BLUETOOTH_ADMIN`) also need location to
  scan for Bluetooth devices. The manifest has no `ACCESS_FINE_LOCATION`, so Bluetooth printer
  discovery on Android 11 and older tablets may find nothing. If those tablets are in use, add
  `<uses-permission android:name="android.permission.ACCESS_FINE_LOCATION" android:maxSdkVersion="30" />`
  and declare location as "Collected: No" (it is used on-device only for the scan).

### Play Console declarations this manifest triggers

| Declaration | Answer to give |
|---|---|
| Foreground service types > Special use | "Restaurant order alarm. While the branch is open, the app keeps a live connection to the order server and rings a continuous alarm for each new order until a staff member accepts it, even when the tablet is locked or another app is in front. Stopping the service would make restaurants miss customer orders." Attach a 30-second video: tablet locked, an order is placed from the customer site, the tablet wakes and rings, staff accept. |
| Full-screen intent (Android 14+) | Play only grants `USE_FULL_SCREEN_INTENT` by default to calling and alarm apps. Declare the use as "alarm": "A new customer order must be accepted within minutes; the full-screen alert works like an alarm clock for the kitchen." If Play does not accept it, the app still works: the request is made at runtime in `alarm_notifications.dart` and a heads-up notification is shown instead. |

### iOS: Info.plist

`apps/restaurant/ios/` is **not committed**. `melos run platforms` generates a plain Flutter
`Info.plist` with **no usage descriptions**, so today the iOS build is missing every string below.
Add them to `apps/restaurant/ios/Runner/Info.plist` (and commit the `ios/` folder, as was done for
`android/`).

```xml
<key>CFBundleDisplayName</key>
<string>Orderline Kitchen</string>

<!-- print_bluetooth_thermal: Bluetooth ticket printers. Required, or the app is rejected
     (ITMS-90683) and crashes when it scans. -->
<key>NSBluetoothAlwaysUsageDescription</key>
<string>Connects to your Bluetooth receipt printer so kitchen and counter tickets print as soon as you accept an order.</string>
<key>NSBluetoothPeripheralUsageDescription</key>
<string>Connects to your Bluetooth receipt printer so kitchen and counter tickets print as soon as you accept an order.</string>

<!-- LAN printers on port 9100 (iOS 14+ local network prompt). -->
<key>NSLocalNetworkUsageDescription</key>
<string>Finds and prints to the receipt printers on your restaurant's network.</string>

<!-- Push data messages that ring the alarm while the app is in the background. -->
<key>UIBackgroundModes</key>
<array>
    <string>remote-notification</string>
</array>
```

Arabic (`apps/restaurant/ios/Runner/ar.lproj/InfoPlist.strings`):

```
"CFBundleDisplayName" = "Orderline للمطاعم";
"NSBluetoothAlwaysUsageDescription" = "يتصل بطابعة الإيصالات عبر البلوتوث لتُطبع تذاكر المطبخ والكاشير فور قبول الطلب.";
"NSBluetoothPeripheralUsageDescription" = "يتصل بطابعة الإيصالات عبر البلوتوث لتُطبع تذاكر المطبخ والكاشير فور قبول الطلب.";
"NSLocalNetworkUsageDescription" = "يعثر على طابعات الإيصالات في شبكة مطعمك ويطبع عليها.";
```

iOS capabilities the code relies on:

- **Critical alerts.** `lib/src/session/push_registrar.dart` calls `PushService.init(criticalAlert: true)`
  and `alarm_notifications.dart` requests `critical:`. This only works with the
  `com.apple.developer.usernotifications.critical-alerts` entitlement, which Apple grants on request
  (developer.apple.com/contact/request/notifications-critical-alerts-entitlement). Without it the
  request is silently ignored and the alarm obeys the mute switch. Apply early and say in review
  notes that the alarm is the app's core function.
- **Push Notifications** capability and `aps-environment` in `ios/Runner/Runner.entitlements`, plus
  an APNs key uploaded to Firebase.
- Do **not** add the `audio` background mode to keep the alarm looping: App Review rejects it for
  non-audio apps. Critical alerts are the approved route.

## 8. App Review notes (both stores)

> Orderline Kitchen is used by restaurant staff on a branch tablet. Accounts are created by the
> restaurant company in its admin panel, so there is no sign-up. A review account is provided in the
> sign-in fields of this submission. Place a test order on the customer website (link in the notes)
> to see the alarm ring, then accept it. Bluetooth is used only to print tickets on a receipt
> printer; no printer is needed to review the app.

Fill the store's "Sign-in information" fields (App Store Connect > App Review Information; Play
Console > App access) with the review phone number and code, and paste the production customer
site URL into the notes.

The backend only honours `OTP_FIXED_CODE` in `local`/`testing` (`backend/.env.example`), so
production has no fixed code a reviewer can use. Add an allow-listed review number with a fixed
code for production in `backend/config/platform.php` (`otp` block) before submitting.
