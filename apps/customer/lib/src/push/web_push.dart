import 'dart:async';

import 'package:core/core.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../data/auth_api.dart';
import '../data/data_providers.dart';
import '../data/key_value_store.dart';
import '../session/session_controller.dart';

/// Firebase web settings: the ones saved in the admin (Settings →
/// Integrations → Push, served by `GET /push-config`), or, when a build
/// defines them, the build's own:
///
/// `--dart-define=FIREBASE_WEB_API_KEY=… FIREBASE_WEB_APP_ID=…
/// FIREBASE_WEB_SENDER_ID=… FIREBASE_WEB_PROJECT_ID=… FIREBASE_WEB_VAPID_KEY=…`
///
/// Without either the app runs without push (`WebPush.supported` is false).
/// The service worker (`/firebase-messaging-sw.js`) is served by the
/// backend from the admin's values.
@immutable
class WebPushConfig {
  const WebPushConfig({
    required this.apiKey,
    required this.appId,
    required this.senderId,
    required this.projectId,
    this.vapidKey = '',
    this.authDomain = '',
    this.storageBucket = '',
  });

  static const fromEnvironment = WebPushConfig(
    apiKey: String.fromEnvironment('FIREBASE_WEB_API_KEY'),
    appId: String.fromEnvironment('FIREBASE_WEB_APP_ID'),
    senderId: String.fromEnvironment('FIREBASE_WEB_SENDER_ID'),
    projectId: String.fromEnvironment('FIREBASE_WEB_PROJECT_ID'),
    vapidKey: String.fromEnvironment('FIREBASE_WEB_VAPID_KEY'),
    authDomain: String.fromEnvironment('FIREBASE_WEB_AUTH_DOMAIN'),
    storageBucket: String.fromEnvironment('FIREBASE_WEB_STORAGE_BUCKET'),
  );

  /// The build's values when it defines them, else the admin's, once
  /// Firebase has started from them ([PushSetup]).
  static WebPushConfig get current {
    const build = fromEnvironment;
    if (build.isConfigured) return build;
    final remote = PushSetup.config;
    if (remote == null) return build;
    return WebPushConfig(
      apiKey: remote.apiKey,
      appId: remote.appId,
      senderId: remote.senderId,
      projectId: remote.projectId,
      vapidKey: remote.vapidKey,
    );
  }

  final String apiKey;
  final String appId;
  final String senderId;
  final String projectId;

  /// Web push certificate (VAPID public key) from the Firebase console.
  final String vapidKey;
  final String authDomain;
  final String storageBucket;

  bool get isConfigured =>
      apiKey.isNotEmpty && appId.isNotEmpty && senderId.isNotEmpty && projectId.isNotEmpty;

  FirebaseOptions get options => FirebaseOptions(
    apiKey: apiKey,
    appId: appId,
    messagingSenderId: senderId,
    projectId: projectId,
    authDomain: authDomain.isEmpty ? null : authDomain,
    storageBucket: storageBucket.isEmpty ? null : storageBucket,
  );
}

/// Options for `bootstrap(firebaseOptions: …)`: set only on the web and only
/// when every FIREBASE_WEB_* value is defined. Otherwise the app starts
/// Firebase from the admin's settings (`remotePush`).
FirebaseOptions? webFirebaseOptions([WebPushConfig config = WebPushConfig.fromEnvironment]) =>
    kIsWeb && config.isConfigured ? config.options : null;

/// Where push tokens come from: the browser or the phone. Swapped for a
/// fake in tests.
abstract interface class PushTokenSource {
  /// `web`, `android` or `ios`, as `POST /devices` expects.
  String get platform;

  /// Firebase is configured and started here.
  bool get available;

  /// Notifications are already allowed.
  Future<bool> get permissionGranted;

  /// Shows the permission prompt. True when allowed.
  Future<bool> requestPermission();

  /// The FCM token for this browser or phone, or null.
  Future<String?> token();

  /// New tokens when Firebase rotates this one.
  Stream<String> get tokenRefresh;

  /// Throws this token away, so a later sign-in gets a fresh one.
  Future<void> deleteToken();
}

/// Firebase Cloud Messaging for the web.
class FirebaseWebTokenSource implements PushTokenSource {
  const FirebaseWebTokenSource([this._config]);

  final WebPushConfig? _config;

  /// Read when used, so values that arrive after start-up count.
  WebPushConfig get config => _config ?? WebPushConfig.current;

  @override
  String get platform => 'web';

  @override
  bool get available {
    if (!kIsWeb || !config.isConfigured) return false;
    try {
      return Firebase.apps.isNotEmpty;
    } on Object {
      return false;
    }
  }

  @override
  Future<bool> get permissionGranted async {
    final settings = await FirebaseMessaging.instance.getNotificationSettings();
    return settings.authorizationStatus == AuthorizationStatus.authorized;
  }

  @override
  Future<bool> requestPermission() async {
    final settings = await FirebaseMessaging.instance.requestPermission();
    return settings.authorizationStatus == AuthorizationStatus.authorized ||
        settings.authorizationStatus == AuthorizationStatus.provisional;
  }

  @override
  Future<String?> token() => FirebaseMessaging.instance.getToken(
    vapidKey: config.vapidKey.isEmpty ? null : config.vapidKey,
  );

  // Browsers don't announce a new token; it is checked on every sign-in.
  @override
  Stream<String> get tokenRefresh => const Stream<String>.empty();

  @override
  Future<void> deleteToken() => FirebaseMessaging.instance.deleteToken();
}

/// The phone is Android or iOS (not the web, not a desktop).
bool get isPhonePlatform =>
    !kIsWeb &&
    (defaultTargetPlatform == TargetPlatform.android || defaultTargetPlatform == TargetPlatform.iOS);

/// Firebase Cloud Messaging on the phone (Android and iOS builds). Firebase
/// starts from the admin's settings ([PushSetup]); until they are saved it
/// isn't started and [available] is false, so push simply stays off.
class FirebasePhoneTokenSource implements PushTokenSource {
  const FirebasePhoneTokenSource();

  @override
  String get platform => defaultTargetPlatform == TargetPlatform.iOS ? 'ios' : 'android';

  @override
  bool get available {
    if (!isPhonePlatform) return false;
    try {
      return Firebase.apps.isNotEmpty;
    } on Object {
      return false;
    }
  }

  @override
  Future<bool> get permissionGranted async {
    final settings = await FirebaseMessaging.instance.getNotificationSettings();
    return settings.authorizationStatus == AuthorizationStatus.authorized ||
        settings.authorizationStatus == AuthorizationStatus.provisional;
  }

  @override
  Future<bool> requestPermission() async {
    final settings = await FirebaseMessaging.instance.requestPermission();
    return settings.authorizationStatus == AuthorizationStatus.authorized ||
        settings.authorizationStatus == AuthorizationStatus.provisional;
  }

  @override
  Future<String?> token() => FirebaseMessaging.instance.getToken();

  @override
  Stream<String> get tokenRefresh => FirebaseMessaging.instance.onTokenRefresh;

  @override
  Future<void> deleteToken() => FirebaseMessaging.instance.deleteToken();
}

/// What came of turning order updates on.
enum PushOptIn {
  /// The server has this device: updates arrive.
  on,

  /// Allowed, but the server couldn't be told yet; the app keeps trying.
  soon,

  /// Not allowed, or not possible here.
  blocked,
}

/// Push for order updates, in the browser and on the phone.
///
/// Offered once, after the first order (checkout calls [shouldOffer], then
/// [optIn] or [markOffered]), never on launch. The token goes to
/// `POST /devices` with the source's platform, until the server has it and
/// again whenever Firebase rotates it, and is removed on sign-out
/// ([forget]). Every call is a safe no-op when Firebase isn't configured
/// ([supported] is false).
class WebPush {
  WebPush({
    required PushTokenSource source,
    required AuthApi auth,
    required KeyValueStore store,
    required String appVersion,
    Future<void> Function()? onOptedIn,
    Future<void> Function()? ready,
  }) : _source = source,
       _auth = auth,
       _store = store,
       _appVersion = appVersion,
       _onOptedIn = onOptedIn,
       _ready = ready;

  final PushTokenSource _source;
  final AuthApi _auth;
  final KeyValueStore _store;
  final String _appVersion;
  final Future<void> Function()? _onOptedIn;

  /// Completes once Firebase has started (or won't); awaited before
  /// [supported] is read.
  final Future<void> Function()? _ready;

  Future<void> _waitUntilReady() async {
    try {
      await _ready?.call();
    } on Object catch (error) {
      debugPrint('Push: start-up failed: $error');
    }
  }

  /// Tells the server about this device, trying again while it can't.
  PushSignUp? _signUp;
  StreamSubscription<String>? _refresh;

  /// The token Firebase gave last, and the one the server has.
  String? _latest;
  String? _token;

  /// The customer said yes here, and the account doesn't know it yet.
  bool _optedIn = false;

  /// Push can work in this build and browser or phone.
  bool get supported => _source.available;

  /// A phone build (the permission lives in the phone's settings, not the
  /// browser's).
  bool get onPhone => _source.platform != 'web';

  /// The prompt was shown before (accepted or not).
  Future<bool> get offered async {
    try {
      return await _store.read(StoreKeys.pushOffered) == '1';
    } on Object {
      return false;
    }
  }

  /// Whether to offer push now: supported and never offered on this device.
  Future<bool> shouldOffer() async {
    await _waitUntilReady();
    return supported && !await offered;
  }

  /// Remembers that the offer was shown, so it isn't shown again.
  Future<void> markOffered() async {
    try {
      await _store.write(StoreKeys.pushOffered, '1');
    } on Object catch (error) {
      debugPrint('Push: could not save the offer: $error');
    }
  }

  /// Asks for permission and signs this device up. Completes after the first
  /// try; without a signal the rest happens by itself ([PushOptIn.soon]).
  Future<PushOptIn> optIn() async {
    await _waitUntilReady();
    if (!supported) return PushOptIn.blocked;
    await markOffered();
    try {
      if (!await _source.requestPermission()) return PushOptIn.blocked;
    } on Object catch (error) {
      debugPrint('Push: opt-in failed: $error');
      return PushOptIn.blocked;
    }
    _optedIn = true;
    await _register();
    if (_token != null) return PushOptIn.on;
    // A browser without a token has its push service turned off.
    return onPhone || _latest != null ? PushOptIn.soon : PushOptIn.blocked;
  }

  /// Signs this device up again when permission was granted earlier (the app
  /// started, or a new sign-in). Never prompts.
  Future<void> resume() async {
    await _waitUntilReady();
    if (!supported) return;
    try {
      if (await _source.permissionGranted) await _register();
    } on Object catch (error) {
      debugPrint('Push: could not resume: $error');
    }
  }

  /// Stops this device's pushes before sign-out: removes the token on the
  /// server (while the session can still do so) and throws it away. Never
  /// throws, and gives up after a few seconds so sign-out isn't held up.
  Future<void> forget() async {
    final token = _token;
    _optedIn = false;
    await _stop();
    if (token == null) return;
    try {
      await _auth.unregisterDevice(token).timeout(const Duration(seconds: 5));
    } on Object catch (error) {
      debugPrint('Push: could not remove the token: $error');
    }
    try {
      await _source.deleteToken().timeout(const Duration(seconds: 5));
    } on Object catch (error) {
      debugPrint('Push: could not delete the token: $error');
    }
  }

  Future<void> _register() async {
    // Not awaited: two calls at once must not leave two sign-ups behind.
    unawaited(_stop());
    late final PushSignUp signUp;
    signUp = PushSignUp(
      getToken: () async => _latest = await _source.token(),
      register: (token) => _send(signUp, token),
    );
    _signUp = signUp;
    _refresh = _source.tokenRefresh.listen(
      (token) => unawaited(signUp.tokenChanged(token)),
      onError: (Object error) => debugPrint('Push: token refresh failed: $error'),
    );
    await signUp.start();
  }

  Future<Result<void>> _send(PushSignUp signUp, String token) async {
    final result = await _auth.registerDevice(
      fcmToken: token,
      platform: _source.platform,
      appVersion: _appVersion,
    );
    // An answer that comes in after sign-out is nobody's any more.
    if (!result.isSuccess || !identical(signUp, _signUp)) return result;
    _token = token;
    if (_optedIn) {
      _optedIn = false;
      await _onOptedIn?.call();
    }
    return result;
  }

  Future<void> _stop() async {
    _signUp?.stop();
    _signUp = null;
    _token = null;
    _latest = null;
    final cancelled = _refresh?.cancel();
    _refresh = null;
    await cancelled;
  }

  /// Stops trying and listening (the provider is going away).
  void dispose() => unawaited(_stop());
}

/// What to say after [WebPush.optIn]: on, on its way, or where to allow
/// notifications (the browser's settings or the phone's).
String optInMessage(WebPush push, PushOptIn result) => switch (result) {
  PushOptIn.on => 'customer.push.enabled'.tr(),
  PushOptIn.soon => 'customer.push.soon'.tr(),
  PushOptIn.blocked =>
    (push.onPhone ? 'customer.push.blocked_phone' : 'customer.push.blocked').tr(),
};

/// A push the app saw while it runs: its `data`, and the notification's
/// title and body (already localised by the server).
@immutable
class PushMessage {
  const PushMessage({required this.data, this.title, this.body, this.opened = false});

  factory PushMessage.fromRemote(RemoteMessage message, {required bool opened}) {
    final data = Map<String, Object?>.of(message.data);
    return PushMessage(
      data: data,
      title: message.notification?.title ?? data['title']?.toString(),
      body: message.notification?.body ?? data['body']?.toString(),
      opened: opened,
    );
  }

  final Map<String, Object?> data;
  final String? title;
  final String? body;

  /// True when the customer tapped the notification to get here; false for
  /// a push that arrived while the app was in front.
  final bool opened;
}

/// Pushes that reach the running app. Swapped for a fake in tests.
abstract interface class PushMessageSource {
  /// Foreground pushes, notification taps, and the tap that launched the
  /// app (delivered first, when there was one).
  Stream<PushMessage> get messages;
}

/// Firebase Cloud Messaging in the browser and on the phone. Silent when
/// push isn't configured or Firebase didn't start.
class FirebaseWebMessageSource implements PushMessageSource {
  const FirebaseWebMessageSource([this._config]);

  final WebPushConfig? _config;

  /// Read when used, so values that arrive after start-up count.
  WebPushConfig get config => _config ?? WebPushConfig.current;

  bool get _available {
    if (kIsWeb ? !config.isConfigured : !isPhonePlatform) return false;
    try {
      return Firebase.apps.isNotEmpty;
    } on Object {
      return false;
    }
  }

  @override
  Stream<PushMessage> get messages {
    if (!kIsWeb && !isPhonePlatform) return const Stream<PushMessage>.empty();
    final subscriptions = <StreamSubscription<RemoteMessage>>[];
    late final StreamController<PushMessage> controller;

    void forward(RemoteMessage message, {required bool opened}) {
      if (!controller.isClosed) controller.add(PushMessage.fromRemote(message, opened: opened));
    }

    Future<void> deliverLaunchMessage() async {
      try {
        final initial = await FirebaseMessaging.instance.getInitialMessage();
        if (initial != null) forward(initial, opened: true);
      } on Object catch (error) {
        debugPrint('Push: no launch message: $error');
      }
    }

    controller = StreamController<PushMessage>(
      onListen: () {
        Future<void> listen() async {
          // Firebase may still be starting from the admin's settings.
          await PushSetup.ready;
          if (controller.isClosed || !_available) return;
          subscriptions
            ..add(FirebaseMessaging.onMessage.listen((m) => forward(m, opened: false)))
            ..add(FirebaseMessaging.onMessageOpenedApp.listen((m) => forward(m, opened: true)));
          await deliverLaunchMessage();
        }

        unawaited(listen());
      },
      onCancel: () async {
        for (final subscription in subscriptions) {
          await subscription.cancel();
        }
        subscriptions.clear();
        await controller.close();
      },
    );
    return controller.stream;
  }
}

/// Pushes for the running app (see `pushInboxProvider`).
final pushMessageSourceProvider = Provider<PushMessageSource>(
  (ref) => const FirebaseWebMessageSource(),
);

final pushTokenSourceProvider = Provider<PushTokenSource>(
  (ref) => kIsWeb ? const FirebaseWebTokenSource() : const FirebasePhoneTokenSource(),
);

/// Order-update push. Re-registers on every sign-in when notifications are
/// already allowed.
final webPushProvider = Provider<WebPush>((ref) {
  final push = WebPush(
    source: ref.watch(pushTokenSourceProvider),
    auth: ref.watch(authApiProvider),
    store: ref.watch(keyValueStoreProvider),
    appVersion: ref.watch(appIdentityProvider).version,
    ready: () => PushSetup.ready,
    onOptedIn: () async {
      try {
        await ref.read(meProvider.notifier).save(pushOptIn: true);
      } on Object catch (error) {
        debugPrint('Push: could not save the opt-in: $error');
      }
    },
  );
  ref.listen<bool>(sessionControllerProvider.select((s) => s.signedIn), (previous, next) {
    if (next && previous != true) unawaited(push.resume());
  }, fireImmediately: true);
  ref.onDispose(push.dispose);
  return push;
});
