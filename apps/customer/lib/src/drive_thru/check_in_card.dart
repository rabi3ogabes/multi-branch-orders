import 'dart:async';

import 'package:core/core.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/models.dart';
import '../orders/orders_providers.dart';
import '../shared/failure_text.dart';
import '../shared/formatters.dart';
import '../shared/soft_section.dart';
import '../tracking/tracking_controller.dart';
import 'car_parts.dart';
import 'check_in_controller.dart';
import 'location_share.dart';
import 'pickup_time_sheet.dart';

/// Stable keys for tests.
abstract final class CheckInKeys {
  static const card = ValueKey('check_in.card');
  static const onTheWay = ValueKey('check_in.on_the_way');
  static const onTheWayDone = ValueKey('check_in.on_the_way.done');
  static const here = ValueKey('check_in.here');
  static const hereDone = ValueKey('check_in.here.done');
  static const changeLane = ValueKey('check_in.lane.change');
  static const lanes = ValueKey('check_in.lanes');
  static const share = ValueKey('check_in.share');
  static const sharing = ValueKey('check_in.sharing');
  static const stopSharing = ValueKey('check_in.sharing.stop');
  static const distance = ValueKey('check_in.distance');
  static const locationOff = ValueKey('check_in.location_off');
  static const closeDone = ValueKey('check_in.close.done');

  /// "Waiting for you to set off": the kitchen holds a "When I set off"
  /// order until "I'm on my way", a shared location or "I'm here".
  static const held = ValueKey('check_in.held');

  /// "Pickup at 19:30": the kitchen starts an "At a time I choose" order in
  /// time for its pickup time, or when the customer taps "I'm here".
  static const scheduled = ValueKey('check_in.scheduled');

  /// The lane tiles on the card, after the shared location checked the
  /// customer in without knowing the lane.
  static const pickLane = ValueKey('check_in.pick_lane');

  /// Lane [lane], 1-based like the API.
  static ValueKey<String> lane(int lane) => ValueKey('check_in.lane.$lane');
}

enum _Busy { none, onTheWay, here }

/// "{} away" for [meters] to the branch: metres rounded to 10 under a
/// kilometre, then kilometres with one decimal under 10 km.
String driveThruDistance(int meters) {
  final metres = (meters / 10).round() * 10;
  if (metres < 1000) {
    return 'customer.drive_thru.away'.tr(args: ['customer.drive_thru.m'.tr(args: ['$metres'])]);
  }
  final tenths = (meters / 100).round();
  final km = tenths < 100 ? '${tenths ~/ 10}.${tenths % 10}' : '${(meters / 1000).round()}';
  return 'customer.drive_thru.away'.tr(args: ['customer.drive_thru.km'.tr(args: [km])]);
}

/// Drive-thru on the tracking page: the car the team looks out for, sharing
/// the location on the way (the distance, then "you're close"), "I'm on my
/// way" and "I'm here" (asking which lane when there are several), then the
/// promise that the bag is coming out. A "When I set off" order the kitchen
/// is still holding, or an "At a time I choose" order waiting for its
/// kitchen start, says so above the actions, and says once when the kitchen
/// starts it. Draws nothing until the order is loaded, or when it isn't the
/// customer's own.
class DriveThruCheckInCard extends ConsumerStatefulWidget {
  const DriveThruCheckInCard({
    super.key,
    required this.code,
    this.arrived = false,
    this.tracking,
  });

  final String code;

  /// The public tracking already says the customer is here.
  final bool arrived;

  /// The tracking page the card sits on. While the kitchen waits, what the
  /// page hears (a new status, the kitchen start of a pickup time) re-reads
  /// the order, so a start the customer didn't trigger shows too.
  final TrackingKey? tracking;

  @override
  ConsumerState<DriveThruCheckInCard> createState() => _DriveThruCheckInCardState();
}

class _DriveThruCheckInCardState extends ConsumerState<DriveThruCheckInCard> {
  _Busy _busy = _Busy.none;
  String? _error;

  /// "The kitchen has started your order" was shown on this page.
  bool _startedShown = false;

  CheckInController get _controller => ref.read(checkInProvider(widget.code).notifier);

  LocationShare get _share => ref.read(locationShareProvider(widget.code).notifier);

  @override
  void didUpdateWidget(DriveThruCheckInCard oldWidget) {
    super.didUpdateWidget(oldWidget);
    // The window saw the car: nothing left to share.
    if (widget.arrived && !oldWidget.arrived) _share.stop();
  }

  Future<void> _run(_Busy busy, Future<void> Function() action) async {
    if (_busy != _Busy.none) return;
    setState(() {
      _busy = busy;
      _error = null;
    });
    try {
      await action();
      unawaited(AppHaptics.success());
      if (mounted) setState(() => _busy = _Busy.none);
    } on AppFailure catch (failure) {
      unawaited(AppHaptics.warning());
      if (!mounted) return;
      setState(() {
        _busy = _Busy.none;
        _error = failureText(failure);
      });
    }
  }

  Future<void> _here(DriveThruInfo info) async {
    int? lane;
    if (info.needsLane) {
      lane = await _pickLane(context, info.lanes, current: info.lane);
      if (lane == null || !mounted) return;
    }
    await _run(_Busy.here, () => _controller.arrived(lane: lane));
  }

  /// A held or scheduled order was started while the page is open (the
  /// customer set off or pulled in, or its kitchen start came): say so, once.
  void _onOrder(AsyncValue<CustomerOrder>? previous, AsyncValue<CustomerOrder> next) {
    final wasWaiting = previous?.value?.driveThru?.isWaiting ?? false;
    final order = next.value;
    final info = order?.driveThru;
    if (_startedShown || !wasWaiting || order == null || info == null) return;
    // Still waiting, or closed (rejected, cancelled) rather than started.
    if (info.isWaiting || order.isFinal) return;
    _startedShown = true;
    ScaffoldMessenger.maybeOf(context)
      ?..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text('customer.drive_thru.started'.tr())));
  }

  /// The tracking page heard of the order. While the kitchen waits, re-read
  /// it on a new status (accepting sets the kitchen start) and once the
  /// kitchen start is due (the server starts it then; two minutes' grace for
  /// the phone's clock).
  void _onTracking(AsyncValue<Tracking>? previous, AsyncValue<Tracking> next) {
    final info = ref.read(checkInProvider(widget.code)).value?.driveThru;
    if (info == null || !info.isWaiting) return;
    final moved = previous?.value?.status != next.value?.status;
    final start = info.kitchenStartAt;
    final due =
        start != null &&
        DateTime.now().toUtc().isAfter(start.subtract(const Duration(minutes: 2)));
    if (moved || due) ref.invalidate(orderDetailProvider(widget.code));
  }

  void _startSharing() {
    unawaited(AppHaptics.tap());
    setState(() => _error = null);
    _share.start();
  }

  @override
  Widget build(BuildContext context) {
    ref.listen(checkInProvider(widget.code), _onOrder);
    if (widget.tracking case final tracking?) {
      ref.listen(trackingControllerProvider(tracking), _onTracking);
    }
    final order = ref.watch(checkInProvider(widget.code)).value;
    final share = ref.watch(locationShareProvider(widget.code));
    final info = order?.driveThru;
    if (order == null || info == null) return const SizedBox.shrink();

    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final fresh = FreshStyle.of(context);
    final still = MediaQuery.disableAnimationsOf(context);
    final car = info.vehicle;
    final arrived = info.hasArrived || widget.arrived;
    final held = info.held && !arrived;
    final scheduled = info.scheduled && !arrived && !held;
    final error = _error;

    final Widget actions;
    if (arrived && info.needsLane && info.lane == null) {
      // The shared location checked them in; only the lane is missing.
      actions = Column(
        key: CheckInKeys.pickLane,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Semantics(
            header: true,
            liveRegion: true,
            child: Text(
              'customer.drive_thru.pick_lane'.tr(),
              style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800),
            ),
          ),
          const SizedBox(height: AppSpace.md),
          _LaneGrid(
            lanes: info.lanes,
            onPick: _busy == _Busy.none
                ? (lane) => unawaited(_run(_Busy.here, () => _controller.arrived(lane: lane)))
                : null,
          ),
        ],
      );
    } else if (arrived) {
      final laneName = info.laneName;
      actions = Column(
        key: CheckInKeys.hereDone,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          _Promise(
            text: info.needsLane && laneName != null
                ? 'customer.drive_thru.here_done_lane'.tr(args: [laneName])
                : 'customer.drive_thru.here_done'.tr(),
          ),
          if (info.needsLane) ...[
            const SizedBox(height: AppSpace.sm),
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: TextButton.icon(
                key: CheckInKeys.changeLane,
                onPressed: _busy == _Busy.none ? () => unawaited(_here(info)) : null,
                icon: const Icon(Icons.swap_horiz_rounded),
                label: Text('customer.drive_thru.here_title'.tr()),
              ),
            ),
          ],
        ],
      );
    } else {
      final distance = info.distanceM;
      final close = info.isClose;
      actions = Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          AnimatedSwitcher(
            duration: still ? Duration.zero : AppMotion.base,
            switchInCurve: AppMotion.standard,
            switchOutCurve: AppMotion.exit,
            child: share == LocationShareStatus.sharing
                ? _SharingPanel(
                    key: CheckInKeys.sharing,
                    distance: distance == null ? null : driveThruDistance(distance),
                    onStop: _share.stop,
                  )
                : _ShareRow(
                    key: CheckInKeys.share,
                    off: share == LocationShareStatus.off,
                    onTap: _startSharing,
                  ),
          ),
          const SizedBox(height: AppSpace.lg),
          Text(
            'customer.drive_thru.here_hint'.tr(),
            style: theme.textTheme.bodyMedium?.copyWith(color: fresh.sub),
          ),
          const SizedBox(height: AppSpace.md),
          AppButton(
            key: CheckInKeys.here,
            label: 'customer.drive_thru.here'.tr(),
            icon: Icons.where_to_vote_rounded,
            size: AppButtonSize.large,
            expand: true,
            isLoading: _busy == _Busy.here,
            onPressed: _busy == _Busy.none ? () => unawaited(_here(info)) : null,
          ),
          const SizedBox(height: AppSpace.sm),
          AnimatedSwitcher(
            duration: still ? Duration.zero : AppMotion.base,
            switchInCurve: AppMotion.standard,
            switchOutCurve: AppMotion.exit,
            child: close || info.isOnTheWay
                ? _Done(
                    key: close ? CheckInKeys.closeDone : CheckInKeys.onTheWayDone,
                    text: close
                        ? 'customer.drive_thru.close_done'.tr()
                        : 'customer.drive_thru.on_way_done'.tr(),
                  )
                : AppButton(
                    key: CheckInKeys.onTheWay,
                    label: 'customer.drive_thru.on_way'.tr(),
                    icon: Icons.near_me_rounded,
                    variant: AppButtonVariant.secondary,
                    expand: true,
                    isLoading: _busy == _Busy.onTheWay,
                    onPressed: _busy == _Busy.none
                        ? () => unawaited(_run(_Busy.onTheWay, _controller.onTheWay))
                        : null,
                  ),
          ),
        ],
      );
    }

    return Padding(
      padding: const EdgeInsets.only(top: AppSpace.lg),
      child: SoftSection(
        key: CheckInKeys.card,
        title: 'customer.drive_thru.car_title'.tr(),
        icon: Icons.directions_car_filled_rounded,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (car != null) ...[
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: CarSummary(car: car, large: true),
              ),
              const SizedBox(height: AppSpace.lg),
            ],
            AnimatedSize(
              duration: still ? Duration.zero : AppMotion.base,
              curve: AppMotion.standard,
              alignment: AlignmentDirectional.topStart,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  if (held) ...[
                    _WaitingBanner(
                      key: CheckInKeys.held,
                      icon: Icons.hourglass_top_rounded,
                      title: 'customer.drive_thru.held_title'.tr(),
                      body: 'customer.drive_thru.held_body'.tr(),
                    ),
                    const SizedBox(height: AppSpace.lg),
                  ] else if (scheduled) ...[
                    _WaitingBanner(
                      key: CheckInKeys.scheduled,
                      icon: Icons.schedule_rounded,
                      title: scheduledTitle(info),
                      body: scheduledBody(info),
                    ),
                    const SizedBox(height: AppSpace.lg),
                  ],
                  actions,
                ],
              ),
            ),
            if (error != null) ...[
              const SizedBox(height: AppSpace.sm),
              Text(
                error,
                style: theme.textTheme.bodySmall?.copyWith(color: tokens.danger),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

/// "We're bringing it out to your car": a calm, tinted confirmation.
class _Promise extends StatelessWidget {
  const _Promise({required this.text});

  final String text;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    return Semantics(
      liveRegion: true,
      child: Container(
        padding: const EdgeInsets.all(AppSpace.md),
        decoration: BoxDecoration(
          color: tokens.success.withValues(alpha: 0.1),
          borderRadius: FreshStyle.cardRadius,
        ),
        child: Row(
          children: [
            SoftIconDisc(
              icon: Icons.check_rounded,
              size: 40,
              color: Colors.white,
              background: tokens.success,
            ),
            const SizedBox(width: AppSpace.md),
            Expanded(
              child: Text(
                text,
                style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// "Pickup at 19:30" ("Pickup at Tomorrow · 19:30" for another day), on
/// the phone's clock.
String scheduledTitle(DriveThruInfo info) {
  final at = info.pickupAt;
  if (at == null) return 'customer.drive_thru.start_scheduled'.tr();
  final when = pickupDayOffset(at) == 0 ? clockTime(at) : pickupTimeLabel(at);
  return 'customer.drive_thru.scheduled_title'.tr(args: [when]);
}

/// When the kitchen starts it, once the branch has accepted the order.
String scheduledBody(DriveThruInfo info) {
  final start = info.kitchenStartAt;
  return start == null
      ? 'customer.drive_thru.scheduled_body_pending'.tr()
      : 'customer.drive_thru.scheduled_body'.tr(args: [clockTime(start)]);
}

/// The kitchen is waiting: "Waiting for you to set off", or "Pickup at
/// 19:30" with when it starts. A calm, gold-tinted note above the actions.
class _WaitingBanner extends StatelessWidget {
  const _WaitingBanner({
    super.key,
    required this.icon,
    required this.title,
    required this.body,
  });

  final IconData icon;
  final String title;
  final String body;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final gold = theme.colorScheme.secondary;
    return Semantics(
      liveRegion: true,
      child: Container(
        padding: const EdgeInsets.all(AppSpace.md),
        decoration: BoxDecoration(
          color: gold.withValues(alpha: 0.1),
          borderRadius: FreshStyle.cardRadius,
          border: Border.all(color: gold.withValues(alpha: 0.3)),
        ),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            SoftIconDisc(
              icon: icon,
              size: 40,
              color: Color.lerp(gold, Colors.black, 0.3),
              background: gold.withValues(alpha: 0.2),
            ),
            const SizedBox(width: AppSpace.md),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    title,
                    style: theme.textTheme.titleSmall?.copyWith(
                      color: fresh.ink,
                      fontWeight: FontWeight.w800,
                      fontFeatures: AppTypography.tabular,
                    ),
                  ),
                  const SizedBox(height: AppSpace.xxs),
                  Text(
                    body,
                    style: theme.textTheme.bodySmall?.copyWith(color: fresh.sub),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// "Share my location": one tap starts sharing. Says location is off, and
/// stays ready to try again, after the customer refused or it was off.
class _ShareRow extends StatelessWidget {
  const _ShareRow({super.key, required this.off, required this.onTap});

  final bool off;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final fresh = FreshStyle.of(context);
    final primary = theme.colorScheme.primary;
    return MergeSemantics(
      child: Semantics(
        button: true,
        // Its own Material, so the ink shows on the tile.
        child: Material(
          color: fresh.tileHi,
          shape: const RoundedRectangleBorder(borderRadius: FreshStyle.cardRadius),
          clipBehavior: Clip.antiAlias,
          child: InkWell(
            onTap: onTap,
            child: Padding(
              padding: const EdgeInsets.all(AppSpace.md),
              child: Row(
                children: [
                  SoftIconDisc(
                    icon: off ? Icons.location_disabled_rounded : Icons.my_location_rounded,
                    size: 40,
                    color: off ? tokens.warning : primary,
                  ),
                  const SizedBox(width: AppSpace.md),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          'customer.drive_thru.share_location'.tr(),
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: theme.textTheme.titleSmall?.copyWith(
                            color: fresh.ink,
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                        const SizedBox(height: AppSpace.xxs),
                        if (off)
                          Semantics(
                            liveRegion: true,
                            child: Text(
                              'customer.drive_thru.location_off'.tr(),
                              key: CheckInKeys.locationOff,
                              style: theme.textTheme.bodySmall?.copyWith(
                                color: fresh.ink,
                                fontWeight: FontWeight.w600,
                              ),
                            ),
                          )
                        else
                          Text(
                            'customer.drive_thru.share_hint'.tr(),
                            style: theme.textTheme.bodySmall?.copyWith(color: fresh.sub),
                          ),
                      ],
                    ),
                  ),
                  const SizedBox(width: AppSpace.sm),
                  Icon(Icons.chevron_right_rounded, color: fresh.sub),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// While sharing: a live pill with a pulsing dot, "Stop", and how far away
/// the car is once the server knows.
class _SharingPanel extends StatelessWidget {
  const _SharingPanel({super.key, required this.distance, required this.onStop});

  /// "2.4 km away", or null until a recent location reached the server.
  final String? distance;
  final VoidCallback onStop;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final primary = theme.colorScheme.primary;
    final distance = this.distance;
    return Container(
      padding: const EdgeInsetsDirectional.fromSTEB(
        AppSpace.md,
        AppSpace.sm,
        AppSpace.xs,
        AppSpace.md,
      ),
      decoration: BoxDecoration(
        color: primary.withValues(alpha: 0.05),
        borderRadius: FreshStyle.cardRadius,
        border: Border.all(color: primary.withValues(alpha: 0.12)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Expanded(
                child: Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: Semantics(
                    liveRegion: true,
                    child: StatusChip(
                      label: 'customer.drive_thru.sharing'.tr(),
                      tone: StatusTone.brand,
                      live: true,
                      large: true,
                    ),
                  ),
                ),
              ),
              TextButton(
                key: CheckInKeys.stopSharing,
                onPressed: onStop,
                child: Text('customer.drive_thru.stop_sharing'.tr()),
              ),
            ],
          ),
          if (distance != null)
            Padding(
              padding: const EdgeInsetsDirectional.only(top: AppSpace.sm, end: AppSpace.sm),
              child: Semantics(
                liveRegion: true,
                label: distance,
                excludeSemantics: true,
                child: Row(
                  key: CheckInKeys.distance,
                  children: [
                    Icon(Icons.near_me_rounded, size: 20, color: primary),
                    const SizedBox(width: AppSpace.sm),
                    Flexible(
                      child: Text(
                        distance,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: theme.textTheme.titleLarge?.copyWith(
                          color: fresh.ink,
                          fontWeight: FontWeight.w800,
                          letterSpacing: -0.3,
                          fontFeatures: AppTypography.tabular,
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ),
        ],
      ),
    );
  }
}

/// A check-in the kitchen already has: "The kitchen knows you're coming",
/// or "You're close, the kitchen is on it".
class _Done extends StatelessWidget {
  const _Done({super.key, required this.text});

  final String text;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final fresh = FreshStyle.of(context);
    return Semantics(
      liveRegion: true,
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: AppSpace.sm),
        child: Row(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            Icon(Icons.check_circle_rounded, size: 18, color: tokens.success),
            const SizedBox(width: AppSpace.xs),
            Flexible(
              child: Text(
                text,
                textAlign: TextAlign.center,
                style: theme.textTheme.bodyMedium?.copyWith(
                  color: fresh.sub,
                  fontWeight: FontWeight.w600,
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// "Which lane are you in?": one big tile per lane. Returns the lane,
/// 1-based, or null when dismissed.
Future<int?> _pickLane(BuildContext context, List<String> lanes, {int? current}) =>
    showAppSheet<int>(
      context,
      builder: (context) {
        final theme = Theme.of(context);
        return Column(
          key: CheckInKeys.lanes,
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Semantics(
              header: true,
              child: Text(
                'customer.drive_thru.here_title'.tr(),
                style: theme.textTheme.headlineSmall?.copyWith(
                  fontWeight: FontWeight.w800,
                  letterSpacing: -0.4,
                ),
              ),
            ),
            const SizedBox(height: AppSpace.xl),
            _LaneGrid(
              lanes: lanes,
              current: current,
              onPick: (lane) => Navigator.of(context).pop(lane),
            ),
          ],
        );
      },
    );

/// One big tile per lane; [onPick] gets the lane, 1-based. Disabled while
/// [onPick] is null.
class _LaneGrid extends StatelessWidget {
  const _LaneGrid({required this.lanes, required this.onPick, this.current});

  final List<String> lanes;
  final ValueChanged<int>? onPick;
  final int? current;

  @override
  Widget build(BuildContext context) {
    final onPick = this.onPick;
    return GridView.count(
      crossAxisCount: lanes.length > 4 ? 3 : 2,
      shrinkWrap: true,
      physics: const NeverScrollableScrollPhysics(),
      mainAxisSpacing: AppSpace.md,
      crossAxisSpacing: AppSpace.md,
      childAspectRatio: 1.6,
      children: [
        for (final (i, name) in lanes.indexed)
          _LaneTile(
            key: CheckInKeys.lane(i + 1),
            number: i + 1,
            name: name,
            current: current == i + 1,
            onTap: onPick == null ? null : () => onPick(i + 1),
          ),
      ],
    );
  }
}

class _LaneTile extends StatelessWidget {
  const _LaneTile({
    super.key,
    required this.number,
    required this.name,
    required this.current,
    required this.onTap,
  });

  final int number;
  final String name;
  final bool current;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final primary = theme.colorScheme.primary;
    return Semantics(
      button: true,
      selected: current,
      label: name,
      onTap: onTap,
      child: ExcludeSemantics(
        child: Material(
          color: current ? primary.withValues(alpha: 0.08) : fresh.tileHi,
          shape: RoundedRectangleBorder(
            borderRadius: FreshStyle.cardRadius,
            side: BorderSide(color: current ? primary : fresh.tileHi, width: 2),
          ),
          clipBehavior: Clip.antiAlias,
          child: InkWell(
            onTap: onTap,
            child: Padding(
              padding: const EdgeInsets.all(AppSpace.md),
              child: Column(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  Text(
                    '$number',
                    style: theme.textTheme.displaySmall?.copyWith(
                      color: primary,
                      fontWeight: FontWeight.w800,
                      height: 1,
                      fontFeatures: AppTypography.tabular,
                    ),
                  ),
                  const SizedBox(height: AppSpace.xs),
                  Text(
                    name,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: theme.textTheme.titleSmall?.copyWith(
                      color: fresh.ink,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}
