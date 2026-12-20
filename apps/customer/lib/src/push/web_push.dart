import 'dart:async';

import 'package:core/core.dart';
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

/// Where push tokens come from. Swapped for a fake in tests.
abstract interface class PushTokenSource {
  /// Firebase is configured and started in this browser.
  bool get available;

  /// The browser already allows notifications for this site.
  Future<bool> get permissionGranted;

  /// Shows the browser's permission prompt. True when allowed.
  Future<bool> requestPermission();

  /// The FCM token for this browser, or null.
  Future<String?> token();
}

/// Firebase Cloud Messaging for the web.
class FirebaseWebTokenSource implements PushTokenSource {
  const FirebaseWebTokenSource([this._config]);

  final WebPushConfig? _config;

  /// Read when used, so values that arrive after start-up count.
  WebPushConfig get config => _config ?? WebPushConfig.current;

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
}

/// Web push for order updates.
///
/// Offered once, after the first order (checkout calls [shouldOffer], then
/// [optIn] or [markOffered]). The token goes to `POST /devices` with
/// `platform: web`. Every call is a safe no-op when Firebase isn't
/// configured ([supported] is false).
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

  /// Push can work in this build and browser.
  bool get supported => _source.available;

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

  /// Asks the browser for permission and registers the token. True when
  /// this browser will get order updates.
  Future<bool> optIn() async {
    await _waitUntilReady();
    if (!supported) return false;
    await markOffered();
    try {
      final granted = await _source.requestPermission();
      if (!granted) return false;
      final registered = await _register();
      if (registered) await _onOptedIn?.call();
      return registered;
    } on Object catch (error) {
      debugPrint('Push: opt-in failed: $error');
      return false;
    }
  }

  /// Re-registers the token when permission was granted earlier (after a
  /// new sign-in, or when FCM rotated it). Never prompts.
  Future<void> resume() async {
    await _waitUntilReady();
    if (!supported) return;
    try {
      if (await _source.permissionGranted) await _register();
    } on Object catch (error) {
      debugPrint('Push: could not resume: $error');
    }
  }

  Future<bool> _register() async {
    final token = await _source.token();
    if (token == null || token.isEmpty) return false;
    final result = await _auth.registerDevice(
      fcmToken: token,
      platform: 'web',
      appVersion: _appVersion,
    );
    return result.isSuccess;
  }
}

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

/// Firebase Cloud Messaging for the web. Silent when push isn't configured
/// or Firebase didn't start.
class FirebaseWebMessageSource implements PushMessageSource {
  const FirebaseWebMessageSource([this._config]);

  final WebPushConfig? _config;

  /// Read when used, so values that arrive after start-up count.
  WebPushConfig get config => _config ?? WebPushConfig.current;

  bool get _available {
    if (!kIsWeb || !config.isConfigured) return false;
    try {
      return Firebase.apps.isNotEmpty;
    } on Object {
      return false;
    }
  }

  @override
  Stream<PushMessage> get messages {
    if (!kIsWeb) return const Stream<PushMessage>.empty();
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
  (ref) => const FirebaseWebTokenSource(),
);

/// Web push. Re-registers on every sign-in when the browser already
/// allows notifications.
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
  return push;
});
