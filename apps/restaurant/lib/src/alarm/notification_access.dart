import 'dart:async';

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_local_notifications/flutter_local_notifications.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

/// What the phone's own settings say about this app's notifications.
class NotificationAccess {
  const NotificationAccess();

  /// True while the phone blocks them ("Don't allow", or switched off in
  /// its settings). Ask only once the permission question was answered:
  /// before that they count as blocked too.
  Future<bool> isBlocked() async {
    final plugin = FlutterLocalNotificationsPlugin();
    // Null on every other platform.
    final android = plugin
        .resolvePlatformSpecificImplementation<AndroidFlutterLocalNotificationsPlugin>();
    if (android != null) return !(await android.areNotificationsEnabled() ?? true);
    final ios = plugin
        .resolvePlatformSpecificImplementation<IOSFlutterLocalNotificationsPlugin>();
    if (ios == null) return false;
    final permissions = await ios.checkPermissions();
    return !(permissions?.isEnabled ?? true);
  }

  /// Opens the phone's notification settings for this app.
  Future<void> openSettings() async {
    final plugin = FlutterLocalNotificationsPlugin();
    await plugin
        .resolvePlatformSpecificImplementation<AndroidFlutterLocalNotificationsPlugin>()
        ?.openAppNotificationSettings();
    await plugin
        .resolvePlatformSpecificImplementation<IOSFlutterLocalNotificationsPlugin>()
        ?.openAppNotificationSettings();
  }
}

/// Override in tests.
final notificationAccessProvider = Provider<NotificationAccess>(
  (ref) => const NotificationAccess(),
);

/// Whether this phone blocks the app's notifications: a new order would
/// make no sound while the app is closed. False until [check] says so.
class NotificationsBlocked extends Notifier<bool> {
  @override
  bool build() => false;

  /// Looks again: after the permission question, and whenever the app comes
  /// back to the front (staff may have just changed it).
  Future<void> check() async {
    try {
      final blocked = await ref.read(notificationAccessProvider).isBlocked();
      if (ref.mounted) state = blocked;
    } on Object catch (error) {
      debugPrint('Notification settings unreadable: $error');
    }
  }
}

final notificationsBlockedProvider = NotifierProvider<NotificationsBlocked, bool>(
  NotificationsBlocked.new,
);

/// The red bar over the app while the phone blocks its notifications, with
/// the way to allow them. It goes by itself once they are allowed.
class NotificationsBlockedBar extends ConsumerStatefulWidget {
  const NotificationsBlockedBar({super.key});

  @override
  ConsumerState<NotificationsBlockedBar> createState() => _NotificationsBlockedBarState();
}

class _NotificationsBlockedBarState extends ConsumerState<NotificationsBlockedBar>
    with WidgetsBindingObserver {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) {
      unawaited(ref.read(notificationsBlockedProvider.notifier).check());
    }
  }

  Future<void> _openSettings() async {
    try {
      await ref.read(notificationAccessProvider).openSettings();
    } on Object catch (error) {
      debugPrint('Cannot open the notification settings: $error');
    }
  }

  @override
  Widget build(BuildContext context) => AlertsBlockedBar(
    visible: ref.watch(notificationsBlockedProvider),
    title: 'restaurant.alarm.blocked_title'.tr(),
    message: 'restaurant.alarm.blocked_message'.tr(),
    actionLabel: 'restaurant.alarm.blocked_action'.tr(),
    onAction: () => unawaited(_openSettings()),
  );
}
