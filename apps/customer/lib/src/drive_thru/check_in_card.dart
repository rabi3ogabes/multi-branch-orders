import 'dart:async';

import 'package:core/core.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/data_providers.dart';
import '../data/models.dart';
import '../orders/orders_providers.dart';
import '../shared/failure_text.dart';
import '../shared/soft_section.dart';
import 'car_parts.dart';

/// Stable keys for tests.
abstract final class CheckInKeys {
  static const card = ValueKey('check_in.card');
  static const onTheWay = ValueKey('check_in.on_the_way');
  static const onTheWayDone = ValueKey('check_in.on_the_way.done');
  static const here = ValueKey('check_in.here');
  static const hereDone = ValueKey('check_in.here.done');
  static const changeLane = ValueKey('check_in.lane.change');
  static const lanes = ValueKey('check_in.lanes');

  /// Lane [lane], 1-based like the API.
  static ValueKey<String> lane(int lane) => ValueKey('check_in.lane.$lane');
}

/// A drive-thru order as its owner sees it (the car, the lanes, the
/// check-ins), kept current by the two check-ins.
class CheckInController extends AsyncNotifier<CustomerOrder> {
  CheckInController(this.code);

  final String code;

  @override
  Future<CustomerOrder> build() => ref.watch(orderDetailProvider(code).future);

  /// "I'm on my way": the kitchen times the bag to it.
  Future<void> onTheWay() async {
    final order = await ref.read(customerApiProvider).onTheWay(code);
    if (ref.mounted) state = AsyncData(order);
  }

  /// "I'm here", in [lane] (1-based) when the branch has several.
  Future<void> arrived({int? lane}) async {
    final order = await ref.read(customerApiProvider).arrived(code, lane: lane);
    if (ref.mounted) state = AsyncData(order);
  }
}

final checkInProvider = AsyncNotifierProvider.autoDispose
    .family<CheckInController, CustomerOrder, String>(CheckInController.new);

enum _Busy { none, onTheWay, here }

/// Drive-thru on the tracking page: the car the team looks out for, "I'm on
/// my way" and "I'm here" (asking which lane when there are several), then
/// the promise that the bag is coming out. Draws nothing until the order is
/// loaded, or when it isn't the customer's own.
class DriveThruCheckInCard extends ConsumerStatefulWidget {
  const DriveThruCheckInCard({super.key, required this.code, this.arrived = false});

  final String code;

  /// The public tracking already says the customer is here.
  final bool arrived;

  @override
  ConsumerState<DriveThruCheckInCard> createState() => _DriveThruCheckInCardState();
}

class _DriveThruCheckInCardState extends ConsumerState<DriveThruCheckInCard> {
  _Busy _busy = _Busy.none;
  String? _error;

  CheckInController get _controller => ref.read(checkInProvider(widget.code).notifier);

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

  @override
  Widget build(BuildContext context) {
    final order = ref.watch(checkInProvider(widget.code)).value;
    final info = order?.driveThru;
    if (order == null || info == null) return const SizedBox.shrink();

    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final fresh = FreshStyle.of(context);
    final still = MediaQuery.disableAnimationsOf(context);
    final car = info.vehicle;
    final arrived = info.hasArrived || widget.arrived;
    final error = _error;

    final Widget actions;
    if (arrived) {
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
      actions = Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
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
            child: info.isOnTheWay
                ? Padding(
                    key: CheckInKeys.onTheWayDone,
                    padding: const EdgeInsets.symmetric(vertical: AppSpace.sm),
                    child: Row(
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: [
                        Icon(Icons.check_circle_rounded, size: 18, color: tokens.success),
                        const SizedBox(width: AppSpace.xs),
                        Flexible(
                          child: Text(
                            'customer.drive_thru.on_way_done'.tr(),
                            textAlign: TextAlign.center,
                            style: theme.textTheme.bodyMedium?.copyWith(
                              color: fresh.sub,
                              fontWeight: FontWeight.w600,
                            ),
                          ),
                        ),
                      ],
                    ),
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
              child: actions,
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
            GridView.count(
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
                    onTap: () => Navigator.of(context).pop(i + 1),
                  ),
              ],
            ),
          ],
        );
      },
    );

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
  final VoidCallback onTap;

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
