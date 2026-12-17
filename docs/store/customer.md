# Customer app: store submission pack

Customer ordering app: browse the brands that deliver to you, order in three taps, pay cash or card,
track the driver live, earn and redeem loyalty points, refer friends.

| | |
|---|---|
| Source | `apps/customer` |
| Shipping today | **Flutter web PWA** behind the Laravel SEO shell (`docs/phase5-web-shell.md`) |
| Native folders | **None committed.** `apps/customer` has only `web/`. `melos run platforms` (scope includes `customer`) generates `android/` and `ios/` from the plain Flutter template, so a store build today has no location permission, no usage strings, no push and the default icon. |
| Android package / iOS bundle ID | `com.multibrand.customer` (from `flutter create --org com.multibrand` in `pubspec.yaml` melos `platforms` script) |
| Version in `pubspec.yaml` | `0.1.0+1` (set to `1.0.0+1` before the first upload) |
| Store category | Food & Drink |
| Account creation | **Yes, in the app**: a new phone number signs up on the spot (`lib/src/data/auth_api.dart`). In-app account deletion is therefore **mandatory** on both stores (section 6). |

## Product name

**Orderline** is a neutral working title for the consumer brand. The PWA manifest currently says
`"name": "Order — food, delivered"`, `"short_name": "Order"` (`apps/customer/web/manifest.json`).
Pick one final name for the stores, the PWA manifest and the shell's `<title>`, then replace
`Orderline` everywhere in this file and re-check the 30-character limits. Never use a tenant/demo
company name (such as "Saffron Table Group") as the product name; individual restaurant brands appear
inside the app, not in its title.

---

## 1. Store listing, English

| Field | Text | Chars |
|---|---|---|
| App name (max 30) | Orderline: Food Delivery | 24 |
| Subtitle (max 30) | Your favourite kitchens, fast | 29 |
| Short description (max 80) | Order from the restaurants you love in three taps, track it live, earn points. | 78 |
| Keywords (max 100) | restaurant,order,takeaway,burger,pizza,meal,dinner,lunch,loyalty,points,tracking,shawarma,dessert | 97 |

### Full description

Great food, without the wait. Orderline brings the restaurants you love into one beautifully simple
app: choose, order and follow your meal to your door.

**Order in three taps**
See only the kitchens that deliver to you right now, with honest delivery times and fees before you
start. Add your favourites, confirm, done. Reordering last Friday's dinner takes a single tap.

**Arrives hot, on time**
Every order goes to the right branch automatically, and the driver is timed to reach the counter just
as your food is ready. No cold fries, no long waits.

**Follow it live**
Watch your order move from the kitchen to your street on a live map, with a clear arrival time. Share
the tracking link with whoever is opening the door.

**Rewards that add up**
Earn points on every delivered order and use them at checkout. Invite friends with your code and you
both get rewarded on their first order.

**Pay your way**
Cash on delivery or card, with the total shown clearly before you place the order.

**Yours, in Arabic and English**
A refined experience in both languages, with a full right-to-left layout. Save your addresses, choose
how we keep you updated, and stay in control of every notification.

### What's new (1.0)

Welcome to Orderline. Order from your favourite restaurants in three taps, follow your delivery on a
live map, pay by cash or card, and earn points with every order, in Arabic and English.

---

## 2. Store listing, Arabic

| Field | Text | Chars |
|---|---|---|
| App name (max 30) | Orderline لتوصيل الطعام | 23 |
| Subtitle (max 30) | مطاعمك المفضلة بثلاث لمسات | 26 |
| Short description (max 80) | اطلب من مطاعمك المفضلة بثلاث لمسات، تابع طلبك مباشرة، واجمع النقاط مع كل طلب. | 77 |
| Keywords (max 100) | مطاعم,طلب,وجبات,برجر,بيتزا,شاورما,حلويات,غداء,عشاء,عروض,نقاط,ولاء,تتبع,سفري,مأكولات | 83 |

### الوصف الكامل

ألذّ الأطباق، بلا انتظار. يجمع لك Orderline مطاعمك المفضلة في تطبيق واحد أنيق وبسيط: اختر، واطلب،
وتابع وجبتك حتى باب بيتك.

**اطلب بثلاث لمسات**
لا ترى إلا المطابخ التي توصّل إليك الآن، مع وقت توصيل ورسوم واضحة قبل أن تبدأ. أضف ما تحب، أكّد،
وانتهى الأمر. وإعادة طلب عشاء الجمعة الماضية لا تحتاج إلا لمسة واحدة.

**يصلك ساخنًا وفي وقته**
يذهب كل طلب تلقائيًا إلى الفرع المناسب، ويُوقَّت وصول السائق ليكون عند الكاونتر لحظة جاهزية طلبك.
لا بطاطس باردة ولا انتظار طويل.

**تابعه لحظة بلحظة**
شاهد طلبك ينتقل من المطبخ إلى شارعك على خريطة مباشرة مع وقت وصول واضح، وشارك رابط التتبع مع من
سيستلم الطلب.

**مكافآت تتراكم**
اجمع النقاط مع كل طلب يصلك واستخدمها عند الدفع. وادعُ أصدقاءك برمزك لتحصلا معًا على مكافأة عند أول
طلب لهم.

**ادفع كما تحب**
نقدًا عند الاستلام أو بالبطاقة، مع إجمالي واضح قبل تأكيد الطلب.

**بالعربية والإنجليزية**
تجربة راقية باللغتين وواجهة كاملة من اليمين إلى اليسار. احفظ عناوينك، واختر طريقة إبلاغك بحالة
طلبك، وتحكّم في كل إشعار.

### ما الجديد (1.0)

أهلًا بك في Orderline. اطلب من مطاعمك المفضلة بثلاث لمسات، وتابع طلبك على خريطة مباشرة، وادفع
نقدًا أو بالبطاقة، واجمع النقاط مع كل طلب، بالعربية والإنجليزية.

---

## 3. What the app actually collects (source of truth for both forms)

Read from `apps/customer/**` and `packages/core/**`:

| Data | Where in code | Leaves the device? |
|---|---|---|
| Phone number (OTP sign-in / sign-up) | `lib/src/data/auth_api.dart` | Yes |
| Name (optional at sign-up, editable) | `verifyOtp(name:)`, `PATCH /me` | Yes |
| Language preference | `PATCH /me` (`locale`) | Yes |
| Delivery addresses (label, text, lat/lng) | `lib/src/data/models/address.dart`, `me/addresses`, checkout | Yes |
| Precise location ("Use my location", foreground only, one fix) | `lib/src/location/location_controller.dart` (geolocator `getCurrentPosition`) and the map pin | Yes (as the delivery point / food-court query) |
| Orders: items, totals, payment method, notes | `lib/src/data/customer_api.dart` (`orders`, `orders/quote`) | Yes |
| Cart snapshot for abandoned-cart reminders | `lib/src/cart/cart_sync.dart` (`PUT /me/cart`) | Yes, signed-in only |
| Ratings (food stars, delivery stars, comment) | `lib/src/data/models/rating.dart` | Yes |
| Loyalty points, referral code, coupons | `data/models/loyalty.dart`, `coupon.dart` | Yes |
| Notification preferences (push, WhatsApp, email; order updates vs offers) | `lib/src/data/notification_preferences_api.dart` | Yes |
| Marketing message opens | `POST /marketing/opens` | Yes |
| Push token | Web: `lib/src/push/web_push.dart` (only when `FIREBASE_WEB_*` is defined). Native: **not wired** (no `firebaseOptions` off the web) | Web yes; native no |
| Crash reports and performance (Sentry) | `packages/core` bootstrap, only when `SENTRY_DSN` is set, no PII | Yes |
| Auth token | `flutter_secure_storage` | No |
| Cart, last location, referral code, settings | `shared_preferences` | No |

Payment cards: **not collected by the app.** The app sends `payment_method: card`; the backend
currently uses a sandbox card driver. When a real gateway is integrated, its SDK or hosted page
collects card data; update both forms if that SDK runs inside the app (Apple: Financial Info >
Payment Info, "collected by partner"; Play: Financial info > Payment info, usually "Shared: No,
processed by a payment processor").

Not collected: contacts, photos, camera, microphone, advertising ID, browsing history, health,
third-party ad or analytics SDKs. Map tiles come from OpenStreetMap (no account data sent).

## 4. Apple App Privacy (nutrition label)

**Do you or your third-party partners collect data from this app?** Yes.

| Data type | Collected | Linked to user | Tracking | Purposes |
|---|---|---|---|---|
| Contact Info > Phone Number | Yes | Yes | No | App Functionality, Developer's Advertising or Marketing (WhatsApp offers, opt-in) |
| Contact Info > Name | Yes | Yes | No | App Functionality |
| Contact Info > Physical Address | Yes | Yes | No | App Functionality |
| Location > Precise Location | Yes | Yes | No | App Functionality |
| Purchases > Purchase History | Yes | Yes | No | App Functionality, Analytics, Product Personalization, Developer's Advertising or Marketing |
| User Content > Other User Content (ratings and comments) | Yes | Yes | No | App Functionality, Analytics |
| Identifiers > User ID | Yes | Yes | No | App Functionality |
| Identifiers > Device ID (push token) | Yes, once native push is added | Yes | No | App Functionality, Developer's Advertising or Marketing |
| Usage Data > Product Interaction (cart, message opens) | Yes | Yes | No | Analytics, Developer's Advertising or Marketing |
| Diagnostics > Crash Data | Yes, when Sentry is on | No | No | App Functionality |
| Diagnostics > Performance Data | Yes, when Sentry is on | No | No | App Functionality |

Tracking (ATT): **No.** Marketing uses only first-party order history inside this company's own
apps and channels; nothing is shared with data brokers or ad networks. Do not add
`NSUserTrackingUsageDescription`.

## 5. Google Play Data safety

| Question | Answer |
|---|---|
| Collects or shares required user data types? | Yes |
| All user data encrypted in transit? | Yes (API `https`, Reverb `wss`; release builds block cleartext) |
| Account creation | "Users can create an account": phone number with one-time code |
| Account deletion URL (required) | A public web page where users can request deletion without the app. **Does not exist yet**: see section 6 for the route to add. |
| Users can request partial data deletion? | Yes: saved addresses can be deleted in the app (`DELETE /me/addresses/{id}`) |
| Data shared with third parties | None. Name, phone and address go to the restaurant and driver handling the order, who are part of the same service; Sentry and the OTP/WhatsApp provider are service providers. |

| Category > type | Collected | Shared | Ephemeral | Required or optional | Purposes |
|---|---|---|---|---|---|
| Location > Precise location | Yes | No | No | Optional (can type an address or move the pin) | App functionality |
| Personal info > Name | Yes | No | No | Optional | App functionality, Account management |
| Personal info > Phone number | Yes | No | No | Required | App functionality, Account management, Advertising or marketing (opt-in WhatsApp offers) |
| Personal info > Address | Yes | No | No | Required for delivery | App functionality |
| Personal info > User IDs | Yes | No | No | Required | App functionality, Account management |
| Financial info > Purchase history | Yes | No | No | Required | App functionality, Analytics, Personalization, Advertising or marketing |
| App activity > App interactions (cart, message opens) | Yes | No | No | Required | Analytics, Advertising or marketing |
| App activity > Other user-generated content (ratings, comments, order notes) | Yes | No | No | Optional | App functionality, Analytics |
| App info and performance > Crash logs | Yes | No | No | Required when Sentry is on | App functionality |
| App info and performance > Diagnostics | Yes | No | No | Required when Sentry is on | App functionality |
| Device or other IDs (FCM token) | Yes, once native push is added | No | No | Optional (notifications) | App functionality, Advertising or marketing |

## 6. Account deletion

**Status: missing, and a hard blocker for both stores.**

- Apple guideline 5.1.1(v): an app that lets people create an account must let them start account
  deletion **inside the app**.
- Google Play: apps with account creation must offer deletion **in the app and through a web link**
  entered in the Data safety form.
- `backend/routes/api.php` has no deletion route (only `GET /me`, `PATCH /me`,
  `DELETE /me/addresses/{address}`, `DELETE /devices`). Nothing in `apps/customer` offers deletion.

What to add:

1. **API**: `Route::delete('me', …)->name('me.destroy')` inside the `auth:sanctum` group of
   `backend/routes/api.php` (not only the customer-app group, so driver and restaurant can reuse it as a
   "request deletion"). For customers it should revoke all tokens, delete push devices and addresses,
   anonymise the user and customer rows (name, phone, email, birthday) and keep orders only in
   anonymised form for accounting, then answer `204`. Controller next to
   `backend/app/Http/Controllers/Api/V1/Customer/ProfileController.php`.
2. **In-app**: a "Delete account" row with a confirmation sheet in
   `apps/customer/lib/src/settings/account_screen.dart` (below "Sign out"), then sign out locally.
   Arabic and English strings in `packages/core/assets/translations/{en,ar}.json`:
   - EN: "Delete account" / "This permanently deletes your account, saved addresses and points. Past
     orders are kept without your name or number for our records. This can't be undone." / "Delete
     my account"
   - AR: "حذف الحساب" / "سيُحذف حسابك وعناوينك المحفوظة ونقاطك نهائيًا، وتُحفظ طلباتك السابقة دون اسمك
     أو رقمك لأغراض السجلات. لا يمكن التراجع عن هذا الإجراء." / "احذف حسابي"
3. **Web link** for Play: a page in the Laravel shell, for example `Route::get('/account/delete', …)` in
   `backend/routes/web.php`, where a user signs in by OTP and confirms, or which explains the in-app
   path and offers a support email. Put its URL in Play Console > Data safety.
4. A **privacy policy** page (`/privacy`, also in `backend/routes/web.php`) is required by both stores
   and does not exist yet.

---

## 7. Permissions

### Android: current state

`apps/customer/android/` **does not exist** in the repo. The generated manifest would contain only
what `flutter create` adds (no `INTERNET` in main, which Flutter adds in debug only), so a release
APK could not call the API and geolocator would fail. Commit
`apps/customer/android/app/src/main/AndroidManifest.xml` with:

```xml
<uses-permission android:name="android.permission.INTERNET" />
<uses-permission android:name="android.permission.ACCESS_NETWORK_STATE" />
<!-- "Use my location" for the delivery pin (foreground only, one fix). -->
<uses-permission android:name="android.permission.ACCESS_FINE_LOCATION" />
<uses-permission android:name="android.permission.ACCESS_COARSE_LOCATION" />
<!-- Order updates and offers (once native push is wired). -->
<uses-permission android:name="android.permission.POST_NOTIFICATIONS" />
<uses-feature android:name="android.hardware.location.gps" android:required="false" />

<queries>
    <!-- url_launcher: call the driver or the branch, open links. -->
    <intent>
        <action android:name="android.intent.action.DIAL" />
        <data android:scheme="tel" />
    </intent>
    <intent>
        <action android:name="android.intent.action.VIEW" />
        <data android:scheme="https" />
    </intent>
</queries>
```

Do **not** add `ACCESS_BACKGROUND_LOCATION`; the customer app never needs it. Set
`android:label` to the product name.

### iOS: Info.plist

`apps/customer/ios/` does not exist either. Add to `apps/customer/ios/Runner/Info.plist`:

```xml
<key>CFBundleDisplayName</key>
<string>Orderline</string>

<key>NSLocationWhenInUseUsageDescription</key>
<string>Finds the restaurants that deliver to you and places your delivery pin exactly at your door.</string>
```

No `NSLocationAlways…`, camera or photo strings are needed: the app does not use them, and adding
unused purpose strings invites review questions. Add `UIBackgroundModes` → `remote-notification` only
when native push is wired.

Arabic (`apps/customer/ios/Runner/ar.lproj/InfoPlist.strings`):

```
"CFBundleDisplayName" = "Orderline";
"NSLocationWhenInUseUsageDescription" = "يعرض لك المطاعم التي توصّل إلى موقعك، ويضع دبوس التوصيل عند باب بيتك تمامًا.";
```

### Native code gaps in this app (Dart, not edited here)

- `apps/customer/lib/main.dart` passes `firebaseOptions: webFirebaseOptions()`, which is `null` off
  the web, so a native build has **no push** at all. A store build needs
  `DefaultFirebaseOptions.currentPlatform` on Android/iOS and a native `PushRegistrar` like the
  driver's.
- `apps/customer/lib/src/shared/web_bridge.dart` falls back to a stub off the web (Web Share,
  display-mode); check the share-tracking-link button works natively (use the platform share sheet).

## 8. App Review notes

> Sign in with the review phone number and code provided in the sign-in fields. Choose any brand,
> add an item, pay with Cash, and follow the order on the tracking screen. Location is used only when
> you tap "Use my location", to find restaurants that deliver to you and to place the delivery pin.
> Account deletion: Account > Delete account.

Apple 4.2 (minimum functionality) and 4.2.3: the app is native Flutter, not a web wrapper, so this is
fine, but the PWA and the store app must offer the same features. Payment for physical goods (food)
may use cards or cash outside In-App Purchase (guideline 3.1.5(a)).
