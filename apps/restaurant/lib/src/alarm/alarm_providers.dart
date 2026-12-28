import 'dart:async';

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../board/board_controller.dart';
import '../realtime/branch_event.dart';
import '../realtime/branch_feed.dart';
import '../session/session_controller.dart';
import '../shared/listenable_bridge.dart';
import 'alarm_controller.dart';
import 'platform/alarm_notifications.dart';
import 'platform/alarm_sound.dart';

export 'alarm_controller.dart';

/// The looping chime. Override with `SilentAlarmSound` in tests.
final alarmSoundProvider = Provider<AlarmSound>((ref) {
  final sound = AudioPlayersAlarmSound();
  ref.onDispose(() => unawaited(sound.dispose()));
  return sound;
});

/// System notifications (full-screen alarm, keep-alive service).
final alarmNotificationsProvider = Provider<AlarmNotifications>((ref) => AlarmNotifications());

/// The alarm, fed by the board's New column and `order.escalated` events.
///
/// Created by the board screen and kept for the session, so it keeps ringing
/// while staff are on another tab. Signing out, an expired session and the
/// branch picker end it on this device.
final alarmControllerProvider = Provider<AlarmController>((ref) {
  final notifications = ref.watch(alarmNotificationsProvider);
  final controller = AlarmController(
    sound: ref.watch(alarmSoundProvider),
    onStopped: (code) => unawaited(_quietly(() => notifications.cancelOrder(code))),
  );

  ref.listen<BoardState>(boardControllerProvider, (_, board) {
    // Nothing to compare against until the first load: don't stop ringing
    // because the list is still empty.
    if (board.hasData) controller.sync(board.awaiting);
  }, fireImmediately: true);

  ref.listen<SessionState>(sessionControllerProvider, (previous, next) {
    if (previous is! SessionSignedIn || next is SessionSignedIn) return;
    controller.clear();
    // Also the ones that arrived while the app was closed.
    unawaited(_quietly(notifications.cancelAll));
  });

  // Every branch on the board, so an escalation at another branch rings too.
  ref.listen<AsyncValue<BranchEvent>>(boardEventsProvider, (_, next) {
    if (next case AsyncData(value: final OrderEscalated event)) {
      controller.escalate(event.code, event.level);
    }
  });

  // Tapping an alarm notification (or its full-screen intent) focuses that order.
  unawaited(
    _quietly(
      () => notifications.init(
        channelName: 'restaurant.alarm.channel_name'.tr(),
        channelDescription: 'restaurant.alarm.channel_description'.tr(),
        managerChannelName: 'restaurant.push.channel_name'.tr(),
        managerChannelDescription: 'restaurant.push.channel_description'.tr(),
        onTap: (code) {
          if (code != null && code.isNotEmpty) controller.focus(code);
        },
      ),
    ),
  );
  unawaited(
    _quietly(() async {
      final code = await notifications.launchOrderCode();
      if (code != null && code.isNotEmpty) controller.focus(code);
    }),
  );

  ref.onDispose(() => unawaited(controller.dispose()));
  return controller;
});

/// The alarm's current state, for widgets.
final alarmStateProvider = Provider<AlarmSnapshot>(
  (ref) => watchListenable(ref, ref.watch(alarmControllerProvider).state),
);

/// Plugin calls fail in tests and on platforms without notifications.
Future<void> _quietly(Future<void> Function() action) async {
  try {
    await action();
  } on Object catch (error) {
    debugPrint('Alarm notifications: $error');
  }
}
