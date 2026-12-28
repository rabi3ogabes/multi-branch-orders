import 'dart:ui' show DartPluginRegistrant;

import 'package:core/core.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_local_notifications/flutter_local_notifications.dart';

import 'alarm_push_event.dart';

/// System notifications for the new-order alarm.
///
/// Android: channel `new_orders` (max importance, alarm audio usage, custom
/// `res/raw/new_order.wav`), full-screen intent with `category: call` so the
/// takeover shows over the lock screen, `ongoing`, and the insistent flag
/// (`FLAG_INSISTENT` = 4) so the sound repeats until the notification is
/// cancelled. iOS: time-sensitive interruption level (critical alerts only
/// when Apple granted the entitlement, see [iosCritical]).
///
/// Works in any isolate, including the FCM background handler.
class AlarmNotifications {
  AlarmNotifications({FlutterLocalNotificationsPlugin? plugin, this.iosCritical = false})
    : _plugin = plugin ?? FlutterLocalNotificationsPlugin();

  final FlutterLocalNotificationsPlugin _plugin;

  /// Use `InterruptionLevel.critical` on iOS. Needs the
  /// `com.apple.developer.usernotifications.critical-alerts` entitlement.
  final bool iosCritical;

  static const String channelId = 'new_orders';
  static const String keepAliveChannelId = 'board_live';

  /// Manager alerts, which Android shows by itself. The same id is the
  /// app's default push channel (`android-brand/channel.txt`).
  static const String managerChannelId = 'manager_alerts';

  /// Raw resource (Android) and bundle file (iOS) of the alarm sound.
  static const String soundName = 'new_order';

  /// Notification id of the foreground service ("board is live").
  static const int keepAliveId = 900;

  /// FLAG_INSISTENT: the sound repeats until the notification is cancelled.
  static const int _flagInsistent = 4;

  Future<void>? _started;

  /// Initialises the plugin and creates the channels. Safe to call more than
  /// once: the first call counts, and calls made meanwhile wait for it (a
  /// second one would take [onTap] away again).
  ///
  /// [onTap] receives the order code when staff tap a notification (or the
  /// full-screen intent opens the app). [managerChannelName] creates the
  /// channel for manager alerts; the background isolate, which has no
  /// translations, leaves it alone.
  Future<void> init({
    String channelName = 'New orders',
    String channelDescription = 'Rings until a new order is accepted or rejected',
    String? managerChannelName,
    String? managerChannelDescription,
    ValueChanged<String?>? onTap,
  }) async {
    final started = _started ??= _start(
      channelName: channelName,
      channelDescription: channelDescription,
      managerChannelName: managerChannelName,
      managerChannelDescription: managerChannelDescription,
      onTap: onTap,
    );
    try {
      await started;
    } on Object {
      // The next call tries again.
      if (identical(_started, started)) _started = null;
      rethrow;
    }
  }

  Future<void> _start({
    required String channelName,
    required String channelDescription,
    required String? managerChannelName,
    required String? managerChannelDescription,
    required ValueChanged<String?>? onTap,
  }) async {
    await _plugin.initialize(
      settings: const InitializationSettings(
        android: AndroidInitializationSettings(NotificationLook.icon),
        iOS: DarwinInitializationSettings(
          requestAlertPermission: false,
          requestBadgePermission: false,
          requestSoundPermission: false,
        ),
      ),
      onDidReceiveNotificationResponse: onTap == null
          ? null
          : (NotificationResponse response) => onTap(response.payload),
    );
    final android = _android;
    if (android != null) {
      await android.createNotificationChannel(
        AndroidNotificationChannel(
          channelId,
          channelName,
          description: channelDescription,
          importance: Importance.max,
          sound: const RawResourceAndroidNotificationSound(soundName),
          vibrationPattern: _vibration,
          audioAttributesUsage: AudioAttributesUsage.alarm,
        ),
      );
      if (managerChannelName != null) {
        // High importance: it pops up over other apps, with the usual sound.
        await android.createNotificationChannel(
          AndroidNotificationChannel(
            managerChannelId,
            managerChannelName,
            description: managerChannelDescription,
            importance: Importance.high,
          ),
        );
      }
    }
  }

  /// Asks for notification (Android 13+, iOS) and full-screen intent
  /// (Android 14+) permission. Returns false if notifications were denied.
  Future<bool> requestPermissions() async {
    final android = _android;
    if (android != null) {
      final granted = await android.requestNotificationsPermission() ?? true;
      await android.requestFullScreenIntentPermission();
      return granted;
    }
    final ios = _plugin
        .resolvePlatformSpecificImplementation<IOSFlutterLocalNotificationsPlugin>();
    if (ios != null) {
      return await ios.requestPermissions(
            alert: true,
            badge: true,
            sound: true,
            critical: iosCritical,
          ) ??
          false;
    }
    return true;
  }

  /// The order code of the notification that launched the app, if any
  /// (e.g. the full-screen intent fired while the screen was off).
  Future<String?> launchOrderCode() async {
    final details = await _plugin.getNotificationAppLaunchDetails();
    if (details == null || !details.didNotificationLaunchApp) return null;
    return details.notificationResponse?.payload;
  }

  /// Rings for [orderCode]: full-screen, insistent, over the lock screen.
  /// Showing it again for the same order (escalation) replaces it.
  Future<void> showNewOrder({
    required String orderCode,
    required String title,
    required String body,
    String channelName = 'New orders',
  }) async {
    await init();
    await _plugin.show(
      id: alarmNotificationId(orderCode),
      title: title,
      body: body,
      payload: orderCode,
      notificationDetails: NotificationDetails(
        android: AndroidNotificationDetails(
          channelId,
          channelName,
          importance: Importance.max,
          priority: Priority.max,
          category: AndroidNotificationCategory.call,
          fullScreenIntent: true,
          color: NotificationLook.color,
          ongoing: true,
          autoCancel: false,
          sound: const RawResourceAndroidNotificationSound(soundName),
          vibrationPattern: _vibration,
          audioAttributesUsage: AudioAttributesUsage.alarm,
          visibility: NotificationVisibility.public,
          additionalFlags: Int32List.fromList(const [_flagInsistent]),
          ticker: title,
        ),
        iOS: DarwinNotificationDetails(
          presentAlert: true,
          presentBanner: true,
          presentList: true,
          presentSound: true,
          sound: '$soundName.wav',
          interruptionLevel: iosCritical
              ? InterruptionLevel.critical
              : InterruptionLevel.timeSensitive,
          criticalSoundVolume: iosCritical ? 1.0 : null,
        ),
      ),
    );
  }

  /// A drive-thru car is at the window (or a held order's car set off, or
  /// the branch accepted an order automatically): a heads-up notification
  /// that wakes the screen and chimes once (not insistent, not ongoing).
  /// Tapping it opens the board.
  ///
  /// [id] defaults to the order's arrival id; a held order's "start now"
  /// passes [startNowNotificationId], and an order accepted automatically
  /// [autoAcceptedNotificationId], so they never replace each other.
  Future<void> showArrival({
    required String orderCode,
    required String title,
    required String body,
    String channelName = 'New orders',
    int? id,
  }) async {
    await init();
    await _plugin.show(
      id: id ?? arrivalNotificationId(orderCode),
      title: title,
      body: body,
      payload: orderCode,
      notificationDetails: NotificationDetails(
        android: AndroidNotificationDetails(
          channelId,
          channelName,
          importance: Importance.max,
          priority: Priority.max,
          fullScreenIntent: true,
          color: NotificationLook.color,
          sound: const RawResourceAndroidNotificationSound(soundName),
          audioAttributesUsage: AudioAttributesUsage.alarm,
          visibility: NotificationVisibility.public,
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

  /// Stops ringing for [orderCode] (accepted, rejected or cancelled).
  Future<void> cancelOrder(String orderCode) async {
    await init();
    await _plugin.cancel(id: alarmNotificationId(orderCode));
  }

  /// Removes every notification of this app.
  Future<void> cancelAll() async {
    await init();
    await _plugin.cancelAll();
  }

  /// Android: starts a foreground service with a quiet "board is live"
  /// notification so the process (and the realtime socket) survives in the
  /// background. No-op elsewhere.
  Future<void> startKeepAlive({
    required String title,
    required String body,
    String channelName = 'Live board',
  }) async {
    await init();
    final android = _android;
    if (android == null) return;
    await android.startForegroundService(
      id: keepAliveId,
      title: title,
      body: body,
      notificationDetails: AndroidNotificationDetails(
        keepAliveChannelId,
        channelName,
        importance: Importance.low,
        priority: Priority.low,
        color: NotificationLook.color,
        ongoing: true,
        autoCancel: false,
        playSound: false,
        enableVibration: false,
        showWhen: false,
      ),
      // Never "sticky": when Android kills the app it would restart this
      // service alone, without the details above, and the plugin crashes on
      // that. The crashed app then misses the next order's push. Left alone,
      // the push starts the app fresh and it rings.
      startType: AndroidServiceStartType.startNotSticky,
      foregroundServiceTypes: const {
        AndroidServiceForegroundType.foregroundServiceTypeSpecialUse,
      },
    );
  }

  /// Stops the service started by [startKeepAlive].
  Future<void> stopKeepAlive() async {
    final android = _android;
    if (android == null) return;
    await android.stopForegroundService();
  }

  AndroidFlutterLocalNotificationsPlugin? get _android {
    if (kIsWeb || defaultTargetPlatform != TargetPlatform.android) return null;
    return _plugin
        .resolvePlatformSpecificImplementation<AndroidFlutterLocalNotificationsPlugin>();
  }

  static final Int64List _vibration = Int64List.fromList(const [0, 700, 300, 700, 300, 700]);
}

/// Entry point for `FirebaseMessaging.onBackgroundMessage` (app in the
/// background, killed, or screen off). Rings for `order.new` and
/// `order.escalated`, stops ringing for `order.cancelled`, and wakes the
/// tablet with one chime for `order.auto_accepted`, `order.customer_arrived`
/// and `order.start_now`. Never throws.
///
/// Wire it from a top-level handler in `main.dart`:
/// ```dart
/// @pragma('vm:entry-point')
/// Future<void> onBackgroundPush(RemoteMessage message) =>
///     handleBackgroundPush(message.data);
/// ```
@pragma('vm:entry-point')
Future<void> handleBackgroundPush(Map<String, Object?> data) async {
  final event = AlarmPushEvent.tryParse(data);
  if (event == null) return;
  try {
    // Plugins in a background isolate need their Dart side registered.
    DartPluginRegistrant.ensureInitialized();
    final notifications = AlarmNotifications();
    switch (event.type) {
      case AlarmPushType.newOrder || AlarmPushType.escalated:
        await notifications.showNewOrder(
          orderCode: event.orderCode,
          title: event.title.isNotEmpty ? event.title : 'New order #${event.orderCode}',
          body: event.body,
        );
      case AlarmPushType.autoAccepted:
        await notifications.showArrival(
          orderCode: event.orderCode,
          title: event.title.isNotEmpty ? event.title : 'New order #${event.orderCode}',
          body: event.body,
          id: autoAcceptedNotificationId(event.orderCode),
        );
      case AlarmPushType.cancelled:
        await notifications.cancelOrder(event.orderCode);
      case AlarmPushType.customerArrived:
        await notifications.showArrival(
          orderCode: event.orderCode,
          title: event.title.isNotEmpty ? event.title : 'Car at the window · #${event.orderCode}',
          body: event.body,
        );
      case AlarmPushType.startNow:
        await notifications.showArrival(
          orderCode: event.orderCode,
          title: event.title.isNotEmpty
              ? event.title
              : 'Start #${event.orderCode} · the car set off',
          body: event.body,
          id: startNowNotificationId(event.orderCode),
        );
    }
  } on Object catch (e) {
    debugPrint('handleBackgroundPush failed: $e');
  }
}
