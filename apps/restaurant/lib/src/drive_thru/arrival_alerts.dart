import 'dart:async';

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import '../alarm/platform/alarm_push_event.dart';
import '../alarm/platform/alarm_sound.dart';
import '../board/board_controller.dart';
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
/// Fed by `order.customer_checked_in` (kind `arrived`) on the branch socket
/// and by the `order.customer_arrived` push, which also refreshes the board
/// in case the socket missed it. Chimes once per car; the home shell shows
/// the toast.
class ArrivalAlerts extends Notifier<ArrivalNotice?> {
  late ArrivalAnnouncer _announcer;

  @override
  ArrivalNotice? build() {
    _announcer = ArrivalAnnouncer(chime: ref.watch(arrivalChimeProvider));
    ref.listen<AsyncValue<BranchEvent>>(branchEventsProvider, (_, next) {
      if (next case AsyncData(value: final CustomerCheckedIn event) when event.isArrival) {
        _announce(event.code, lane: event.lane);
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
}

final arrivalAlertsProvider = NotifierProvider<ArrivalAlerts, ArrivalNotice?>(
  ArrivalAlerts.new,
);

/// The toast's content: "Car at the window · #K7Q4MZ" and, when the board
/// knows the order, the car to look for ("White Land Cruiser · 123456 ·
/// Lane 2").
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
    final detail = details == null ? null : driveThruSummary(details, lane: notice.lane);

    return Row(
      children: [
        DecoratedBox(
          decoration: BoxDecoration(color: scheme.secondary, shape: BoxShape.circle),
          child: Padding(
            padding: const EdgeInsetsDirectional.all(AppSpace.sm),
            child: Icon(Icons.directions_car_rounded, size: 22, color: scheme.onSecondary),
          ),
        ),
        const SizedBox(width: AppSpace.md),
        Expanded(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                'restaurant.drive_thru.arrived_alert'.tr(args: [notice.orderCode]),
                style: base.copyWith(fontWeight: FontWeight.w700),
              ),
              if (detail != null)
                Text(detail, maxLines: 2, overflow: TextOverflow.ellipsis, style: base),
            ],
          ),
        ),
      ],
    );
  }
}
