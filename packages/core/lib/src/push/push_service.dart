import 'dart:async';

import 'package:firebase_messaging/firebase_messaging.dart';

/// Thin wrapper over Firebase Cloud Messaging.
///
/// Each app registers the token with the backend through [onToken], and
/// again whenever FCM rotates it. Requires `Firebase.initializeApp` first
/// (done by `bootstrap` when Firebase options are provided).
class PushService {
  PushService({required this.onToken, FirebaseMessaging? messaging})
    : _messaging = messaging ?? FirebaseMessaging.instance;

  final Future<void> Function(String token) onToken;
  final FirebaseMessaging _messaging;
  StreamSubscription<String>? _refreshSub;

  /// Asks for permission (iOS / Android 13+) and registers the token.
  /// Returns false if the user denied notifications, so the app can explain
  /// why they matter (a restaurant that misses order alarms loses orders).
  Future<bool> init({bool criticalAlert = false}) async {
    final settings = await _messaging.requestPermission(criticalAlert: criticalAlert);
    final granted =
        settings.authorizationStatus == AuthorizationStatus.authorized ||
        settings.authorizationStatus == AuthorizationStatus.provisional;

    await _messaging.setForegroundNotificationPresentationOptions(
      alert: true,
      badge: true,
      sound: true,
    );

    final token = await _messaging.getToken();
    if (token != null) await onToken(token);

    await _refreshSub?.cancel();
    _refreshSub = _messaging.onTokenRefresh.listen((t) => unawaited(onToken(t)));
    return granted;
  }

  /// Messages received while the app is in the foreground.
  Stream<RemoteMessage> get foregroundMessages => FirebaseMessaging.onMessage;

  /// Notification taps that opened the app from the background.
  Stream<RemoteMessage> get openedMessages => FirebaseMessaging.onMessageOpenedApp;

  /// The notification that launched the app from terminated state, if any.
  Future<RemoteMessage?> initialMessage() => _messaging.getInitialMessage();

  Future<void> dispose() async => _refreshSub?.cancel();
}
