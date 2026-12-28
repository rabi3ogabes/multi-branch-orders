import 'dart:async';

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import '../alarm/alarm_providers.dart';
import '../alarm/platform/alarm_push_event.dart';
import '../alarm/platform/alarm_sound.dart';
import '../board/board_controller.dart';
import '../board/drive_thru_line.dart';
import '../board/order_summary.dart';
import '../data/models.dart';
import '../push/manager_push.dart';
import '../realtime/branch_event.dart';
import '../realtime/branch_feed.dart';
import '../session/push_registrar.dart';
import '../session/session_controller.dart';
import '../shell/branch_status_pill.dart';
import 'arrival_announcer.dart';

export 'arrival_announcer.dart';

/// The one-shot arrival chime. Override with `SilentChimeSound` in tests.
final arrivalChimeProvider = Provider<ChimeSound>((ref) {
  final chime = AudioPlayersChimeSound();
  ref.onDispose(() => unawaited(chime.dispose()));
  return chime;
});

/// Drive-thru arrivals for the UI: the latest [ArrivalNotice], or null.
///
/// Fed by `order.customer_checked_in` on the branch socket (kind `arrived`,
/// and `close` for a car inside the approach distance) and by the
/// `order.customer_arrived` push. Every order push that arrives while the app
/// is open also refreshes the board, in case the socket missed it. An arrival
/// chimes once per car; a close car is told once per order, without a sound.
/// `located` only moves the card (the board refetches on every check-in). The
/// home shell shows the toast.
///
/// A held order ("start when I set off") released by a check-in
/// (`released: true`, any kind but `arrived`, which chimes anyway) or by
/// the `order.start_now` push chimes once per order: start cooking. So does
/// a pickup-time order ("at a time I choose") whose kitchen start came
/// (kind `start`, always released): never a car arrival, close or on the
/// way, and its toast says the pickup time.
class ArrivalAlerts extends Notifier<ArrivalNotice?> {
  late ArrivalAnnouncer _announcer;

  @override
  ArrivalNotice? build() {
    _announcer = ArrivalAnnouncer(chime: ref.watch(arrivalChimeProvider));
    ref.listen<AsyncValue<BranchEvent>>(branchEventsProvider, (_, next) {
      if (next case AsyncData(value: final CustomerCheckedIn event)) {
        if (event.isArrival) {
          _announce(event.code, lane: event.lane);
        } else if (event.released) {
          _release(event.code, distanceM: event.distanceM, scheduled: event.isKitchenStart);
        } else if (event.isClose) {
          _approach(event.code, distanceM: event.distanceM);
        }
      }
    });
    final subscription = ref.watch(pushRegistrarProvider).messages.listen(_receive);
    ref.onDispose(() => unawaited(subscription.cancel()));
    return null;
  }

  void _receive(PushMessage message) {
    final push = AlarmPushEvent.tryParse(message.data);
    if (push == null || !ref.mounted) return;
    // Every order push means the board changed, and the live feed may be
    // down: a new order must not wait for the next poll to ring.
    ref.read(boardControllerProvider.notifier).scheduleRefresh();
    if (push.type == AlarmPushType.cancelled) unawaited(_silence(push.orderCode));
    if (!push.type.chimes) return;
    final branchId = ref.read(currentBranchProvider)?.id;
    if (push.branchId != null && branchId != null && push.branchId != branchId) return;
    if (push.type == AlarmPushType.startNow) {
      _release(push.orderCode, opened: message.opened);
    } else {
      _announce(push.orderCode, opened: message.opened);
    }
  }

  /// Stops the notification of an order that rang while the app was closed
  /// and was answered on another device before the board loaded it.
  Future<void> _silence(String code) async {
    try {
      await ref.read(alarmNotificationsProvider).cancelOrder(code);
    } on Object catch (error) {
      debugPrint('Alarm notifications: $error');
    }
  }

  void _announce(String code, {int? lane, bool opened = false}) {
    final notice = _announcer.announce(code, lane: lane, opened: opened);
    if (notice != null && ref.mounted) state = notice;
  }

  void _approach(String code, {int? distanceM}) {
    final notice = _announcer.approach(code, distanceM: distanceM);
    if (notice != null && ref.mounted) state = notice;
  }

  void _release(String code, {int? distanceM, bool scheduled = false, bool opened = false}) {
    final notice = _announcer.release(
      code,
      distanceM: distanceM,
      scheduled: scheduled,
      opened: opened,
    );
    if (notice != null && ref.mounted) state = notice;
  }
}

final arrivalAlertsProvider = NotifierProvider<ArrivalAlerts, ArrivalNotice?>(
  ArrivalAlerts.new,
);

/// The toast's title: "Car at the window · #K7Q4MZ", "Car close ·
/// #K7Q4MZ", "Start #K7Q4MZ · the car set off" for a held order whose car
/// set off, or "Start #K7Q4MZ · pickup at 19:30" (device local time) for a
/// pickup-time order whose kitchen start came. [driveThru] is the order as
/// the board knows it: it holds the pickup time, so a `order.start_now`
/// push for a pickup-time order says it too.
String arrivalTitle(ArrivalNotice notice, {DriveThru? driveThru}) {
  final code = notice.orderCode;
  switch (notice.kind) {
    case ArrivalKind.close:
      return 'restaurant.drive_thru.close_alert'.tr(args: [code]);
    case ArrivalKind.arrived:
      return 'restaurant.drive_thru.arrived_alert'.tr(args: [code]);
    case ArrivalKind.released:
      final pickupAt = driveThru?.pickupAt;
      if (pickupAt != null) {
        return 'restaurant.drive_thru.start_scheduled_alert'.tr(
          args: [code, clockTime(pickupAt)],
        );
      }
      // A kitchen start the board hasn't loaded yet: start it, but never
      // claim the car set off.
      if (notice.scheduled) {
        return '${'restaurant.board.actions.start_preparing'.tr()} · #$code';
      }
      return 'restaurant.drive_thru.start_alert'.tr(args: [code]);
  }
}

/// The toast's content: its [arrivalTitle] and, when the board knows the
/// order, the car to look for ("White Land Cruiser · 123456 · Lane 2"; a
/// close car, or a released one that set off, adds how far it is).
class ArrivalSnackContent extends StatelessWidget {
  const ArrivalSnackContent({super.key, required this.notice, this.driveThru});

  final ArrivalNotice notice;

  /// The order's drive-thru details from the board, when it has them.
  final DriveThru? driveThru;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final base = DefaultTextStyle.of(context).style;
    final details = driveThru;
    final close = notice.isClose;
    final release = notice.isRelease;
    // Started by its pickup time, not by its car: no distance to tell.
    final kitchenStart = release && (notice.scheduled || (details?.hasPickupTime ?? false));
    // The accent as ink, pulled toward the toast's text colour so it keeps
    // its contrast on the toast (light in dark mode, dark in light mode).
    final ink = Color.lerp(scheme.secondary, base.color, 0.35) ?? scheme.secondary;
    final distance = notice.distanceM ?? details?.distanceM;
    final detail = [
      if (details != null) ?driveThruSummary(details, lane: notice.lane),
      if ((close || release) && !kitchenStart && distance != null)
        formatDriveThruDistance(distance),
    ].join(' · ');
    final title = arrivalTitle(notice, driveThru: details);
    final icon = switch (notice.kind) {
      ArrivalKind.close => Icons.near_me_rounded,
      ArrivalKind.released => Icons.local_fire_department_rounded,
      ArrivalKind.arrived => Icons.directions_car_rounded,
    };

    return Row(
      children: [
        DecoratedBox(
          // A close car gets the accent as a tint; an arrival or a released
          // order (both chime) the solid accent.
          decoration: close
              ? BoxDecoration(
                  color: scheme.secondary.withValues(alpha: 0.2),
                  shape: BoxShape.circle,
                  border: Border.all(color: ink.withValues(alpha: 0.6)),
                )
              : BoxDecoration(color: scheme.secondary, shape: BoxShape.circle),
          child: Padding(
            padding: const EdgeInsetsDirectional.all(AppSpace.sm),
            child: Icon(icon, size: 22, color: close ? ink : scheme.onSecondary),
          ),
        ),
        const SizedBox(width: AppSpace.md),
        Expanded(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(title, style: base.copyWith(fontWeight: FontWeight.w700)),
              if (detail.isNotEmpty)
                Text(detail, maxLines: 2, overflow: TextOverflow.ellipsis, style: base),
            ],
          ),
        ),
      ],
    );
  }
}
