import 'dart:ui' show DartPluginRegistrant;

import 'package:core/core.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_local_notifications/flutter_local_notifications.dart';

import '../data/json.dart';

/// System notification for a `driver.offer` push that arrives while the app
/// is in the background, killed, or the screen is off.
///
/// Android: channel `driver_offers` (max importance, `res/raw/offer.wav`),
/// full-screen intent over the lock screen, removed when the offer expires.
/// Opening it brings the app to the front, where the offer is fetched (D4)
/// and shown full screen. Works in the FCM background isolate.
abstract final class OfferPushNotification {
  static const channelId = 'driver_offers';
  static const channelName = 'Delivery offers';
  static const soundName = 'offer';

  static final Int64List _vibration = Int64List.fromList(const [0, 600, 250, 600, 250, 600]);

  /// Shows the offer described by a push's [data]. Ignores other push types.
  static Future<void> show(Map<String, Object?> data) async {
    if (optString(data['type']) != 'driver.offer') return;
    final offerId = optInt(data['offer_id']);
    if (offerId == null) return;

    final plugin = FlutterLocalNotificationsPlugin();
    await plugin.initialize(
      settings: const InitializationSettings(
        android: AndroidInitializationSettings(NotificationLook.icon),
        iOS: DarwinInitializationSettings(
          requestAlertPermission: false,
          requestBadgePermission: false,
          requestSoundPermission: false,
        ),
      ),
    );
    final android = plugin
        .resolvePlatformSpecificImplementation<AndroidFlutterLocalNotificationsPlugin>();
    await android?.createNotificationChannel(
      AndroidNotificationChannel(
        channelId,
        channelName,
        description: 'New delivery offers while the app is in the background',
        importance: Importance.max,
        sound: const RawResourceAndroidNotificationSound(soundName),
        vibrationPattern: _vibration,
      ),
    );

    final expiresAt = optDateTime(data['expires_at']);
    final left = expiresAt?.difference(DateTime.now().toUtc());
    if (left != null && left.isNegative) return;

    final title = optText(data['title']) ?? 'New delivery offer';
    final body = optText(data['body']) ?? '';
    await plugin.show(
      id: offerId,
      title: title,
      body: body,
      payload: '$offerId',
      notificationDetails: NotificationDetails(
        android: AndroidNotificationDetails(
          channelId,
          channelName,
          importance: Importance.max,
          priority: Priority.max,
          category: AndroidNotificationCategory.call,
          fullScreenIntent: true,
          color: NotificationLook.color,
          autoCancel: true,
          sound: const RawResourceAndroidNotificationSound(soundName),
          vibrationPattern: _vibration,
          visibility: NotificationVisibility.public,
          timeoutAfter: left?.inMilliseconds,
          ticker: title,
        ),
        iOS: const DarwinNotificationDetails(
          presentAlert: true,
          presentBanner: true,
          presentList: true,
          presentSound: true,
          sound: '$soundName.wav',
          interruptionLevel: InterruptionLevel.timeSensitive,
        ),
      ),
    );
  }
}

/// Entry point for `FirebaseMessaging.onBackgroundMessage`. Never throws.
///
/// Wire it from a top-level handler in `main.dart`:
/// ```dart
/// @pragma('vm:entry-point')
/// Future<void> onBackgroundPush(RemoteMessage message) =>
///     handleBackgroundPush(message.data);
/// ```
@pragma('vm:entry-point')
Future<void> handleBackgroundPush(Map<String, Object?> data) async {
  try {
    // Plugins in a background isolate need their Dart side registered.
    DartPluginRegistrant.ensureInitialized();
    await OfferPushNotification.show(data);
  } on Object catch (error) {
    debugPrint('handleBackgroundPush failed: $error');
  }
}
