import 'dart:async';

import 'package:firebase_messaging/firebase_messaging.dart';

import '../result/result.dart';
import 'push_sign_up.dart';

/// Thin wrapper over Firebase Cloud Messaging.
///
/// Each app registers the token with the backend through [onToken], which is
/// called again until it succeeds ([PushSignUp]) and whenever FCM rotates the
/// token. Requires `Firebase.initializeApp` first (done by `bootstrap` when
/// Firebase options are provided).
class PushService {
  PushService({required this.onToken, FirebaseMessaging? messaging})
    : _messaging = messaging ?? FirebaseMessaging.instance;

  final Future<Result<void>> Function(String token) onToken;
  final FirebaseMessaging _messaging;
  late final PushSignUp _signUp = PushSignUp(getToken: _messaging.getToken, register: onToken);
  StreamSubscription<String>? _refreshSub;
  bool _disposed = false;

  /// Asks for permission (iOS / Android 13+) and starts registering the
  /// token; it doesn't wait for the server.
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

    // Signed out while the permission question was open.
    if (_disposed) return granted;

    await _refreshSub?.cancel();
    _refreshSub = _messaging.onTokenRefresh.listen(
      (token) => unawaited(_signUp.tokenChanged(token)),
    );
    unawaited(_signUp.start());
    return granted;
  }

  /// Messages received while the app is in the foreground.
  Stream<RemoteMessage> get foregroundMessages => FirebaseMessaging.onMessage;

  /// Notification taps that opened the app from the background.
  Stream<RemoteMessage> get openedMessages => FirebaseMessaging.onMessageOpenedApp;

  /// The notification that launched the app from terminated state, if any.
  Future<RemoteMessage?> initialMessage() => _messaging.getInitialMessage();

  Future<void> dispose() async {
    _disposed = true;
    _signUp.stop();
    await _refreshSub?.cancel();
  }
}
