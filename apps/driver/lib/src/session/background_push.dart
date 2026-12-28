import 'dart:ui' show DartPluginRegistrant;

import 'package:core/core.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_local_notifications/flutter_local_notifications.dart';

import '../data/json.dart';

/// The plugin, ready to show. Also in the FCM background isolate, which
/// starts from nothing each time.
Future<FlutterLocalNotificationsPlugin> _notifications() async {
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
  return plugin;
}

Future<void> _createChannel(
  FlutterLocalNotificationsPlugin plugin,
  AndroidNotificationChannel channel,
) async {
  final android = plugin
      .resolvePlatformSpecificImplementation<AndroidFlutterLocalNotificationsPlugin>();
  await android?.createNotificationChannel(channel);
}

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

  /// Time left on the offer in a push's [data]: the server's count, so a wrong
  /// phone clock doesn't hide the offer; from an older server, until its
  /// `expires_at`. Null when the push says neither.
  static Duration? timeLeft(Map<String, Object?> data, {DateTime? now}) {
    final seconds = optDouble(data['expires_in_s']);
    if (seconds != null) return Duration(milliseconds: (seconds * 1000).round());
    return optDateTime(data['expires_at'])?.difference((now ?? DateTime.now()).toUtc());
  }

  /// Shows the offer described by a push's [data]. Ignores other push types.
  static Future<void> show(Map<String, Object?> data) async {
    if (optString(data['type']) != 'driver.offer') return;
    final offerId = optInt(data['offer_id']);
    if (offerId == null) return;
    final left = timeLeft(data);
    if (left != null && left <= Duration.zero) return;

    final plugin = await _notifications();
    await _createChannel(
      plugin,
      AndroidNotificationChannel(
        channelId,
        channelName,
        description: 'New delivery offers while the app is in the background',
        importance: Importance.max,
        sound: const RawResourceAndroidNotificationSound(soundName),
        vibrationPattern: _vibration,
      ),
    );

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

/// System notification for a trip that was given to the driver, changed or
/// taken away by someone else (`driver.trip_updated`, `driver.trip_withdrawn`),
/// in the words of the push. The server sends none for the driver's own steps
/// or for an offer they accepted.
///
/// A new trip rings like an offer; anything else uses the phone's own sound.
/// A sound belongs to its Android channel, hence two of them. One
/// notification per trip: the latest news replaces the one before.
abstract final class TripPushNotification {
  static const newTripChannelId = 'driver_new_trips';
  static const changesChannelId = 'driver_trip_changes';

  /// Trip and offer ids overlap; their notifications must not.
  static const _firstId = 1 << 30;

  /// Shows the news in a push's [data]. Ignores other push types.
  static Future<void> show(Map<String, Object?> data) async {
    final withdrawn = optString(data['type']) == 'driver.trip_withdrawn';
    if (!withdrawn && optString(data['type']) != 'driver.trip_updated') return;
    final tripId = optInt(data['trip_id']);
    if (tripId == null) return;
    final isNew = !withdrawn && optText(data['reason']) == 'assigned';

    const sound = RawResourceAndroidNotificationSound(OfferPushNotification.soundName);
    final channel = isNew
        ? const AndroidNotificationChannel(
            newTripChannelId,
            'New trips',
            description: 'Trips the branch gives you while the app is in the background',
            importance: Importance.max,
            sound: sound,
          )
        : const AndroidNotificationChannel(
            changesChannelId,
            'Trip changes',
            description: 'Your trip changed, its food is ready, or it was taken away',
            importance: Importance.high,
          );
    final plugin = await _notifications();
    await _createChannel(plugin, channel);

    final title =
        optText(data['title']) ??
        (withdrawn ? 'Trip withdrawn' : (isNew ? 'New trip' : 'Your trip changed'));
    await plugin.show(
      id: _firstId + tripId,
      title: title,
      body: optText(data['body']) ?? '',
      payload: '$tripId',
      notificationDetails: NotificationDetails(
        android: AndroidNotificationDetails(
          channel.id,
          channel.name,
          importance: channel.importance,
          priority: isNew ? Priority.max : Priority.high,
          color: NotificationLook.color,
          sound: isNew ? sound : null,
          visibility: NotificationVisibility.public,
          ticker: title,
        ),
        iOS: DarwinNotificationDetails(
          presentAlert: true,
          presentBanner: true,
          presentList: true,
          presentSound: true,
          sound: isNew ? '${OfferPushNotification.soundName}.wav' : null,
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
    await TripPushNotification.show(data);
  } on Object catch (error) {
    debugPrint('handleBackgroundPush failed: $error');
  }
}
