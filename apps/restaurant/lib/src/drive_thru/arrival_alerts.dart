import 'dart:async';

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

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
/// `order.customer_arrived` push, which also refreshes the board in case the
/// socket missed it. An arrival chimes once per car; a close car is told
/// once per order, without a sound. `located` only moves the card (the
/// board refetches on every check-in). The home shell shows the toast.
class ArrivalAlerts extends Notifier<ArrivalNotice?> {
  late ArrivalAnnouncer _announcer;

  @override
  ArrivalNotice? build() {
    _announcer = ArrivalAnnouncer(chime: ref.watch(arrivalChimeProvider));
    ref.listen<AsyncValue<BranchEvent>>(branchEventsProvider, (_, next) {
      if (next case AsyncData(value: final CustomerCheckedIn event)) {
        if (event.isArrival) {
          _announce(event.code, lane: event.lane);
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
    if (push == null || push.type != AlarmPushType.customerArrived || !ref.mounted) return;
    final branchId = ref.read(currentBranchProvider)?.id;
    if (push.branchId != null && branchId != null && push.branchId != branchId) return;
    ref.read(boardControllerProvider.notifier).scheduleRefresh();
    _announce(push.orderCode, opened: message.opened);
  }

  void _announce(String code, {int? lane, bool opened = false}) {
    final notice = _announcer.announce(code, lane: lane, opened: opened);
    if (notice != null && ref.mounted) state = notice;
  }

  void _approach(String code, {int? distanceM}) {
    final notice = _announcer.approach(code, distanceM: distanceM);
    if (notice != null && ref.mounted) state = notice;
  }
}

final arrivalAlertsProvider = NotifierProvider<ArrivalAlerts, ArrivalNotice?>(
  ArrivalAlerts.new,
);

/// The toast's content: "Car at the window · #K7Q4MZ" (or, softer, "Car
/// close · #K7Q4MZ") and, when the board knows the order, the car to look
/// for ("White Land Cruiser · 123456 · Lane 2"; a close car adds how far
/// it is).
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
    // The accent as ink, pulled toward the toast's text colour so it keeps
    // its contrast on the toast (light in dark mode, dark in light mode).
    final ink = Color.lerp(scheme.secondary, base.color, 0.35) ?? scheme.secondary;
    final distance = notice.distanceM ?? details?.distanceM;
    final detail = [
      if (details != null) ?driveThruSummary(details, lane: notice.lane),
      if (close && distance != null) formatDriveThruDistance(distance),
    ].join(' · ');
    final title = close
        ? 'restaurant.drive_thru.close_alert'.tr(args: [notice.orderCode])
        : 'restaurant.drive_thru.arrived_alert'.tr(args: [notice.orderCode]);

    return Row(
      children: [
        DecoratedBox(
          // A close car gets the accent as a tint, an arrival the solid accent.
          decoration: close
              ? BoxDecoration(
                  color: scheme.secondary.withValues(alpha: 0.2),
                  shape: BoxShape.circle,
                  border: Border.all(color: ink.withValues(alpha: 0.6)),
                )
              : BoxDecoration(color: scheme.secondary, shape: BoxShape.circle),
          child: Padding(
            padding: const EdgeInsetsDirectional.all(AppSpace.sm),
            child: Icon(
              close ? Icons.near_me_rounded : Icons.directions_car_rounded,
              size: 22,
              color: close ? ink : scheme.onSecondary,
            ),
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
