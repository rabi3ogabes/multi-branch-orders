import 'dart:async';

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/models.dart';
import '../location/location_providers.dart';
import '../shared/failure_text.dart';
import '../shared/formatters.dart';
import '../shared/ltr.dart';
import '../shell/app_routes.dart';
import 'address_text.dart';
import 'arrival.dart';
import 'context_action.dart';
import 'deliver_sheet.dart';
import 'fail_sheet.dart';
import 'navigation_launcher.dart';
import 'pickup_sheet.dart';
import 'stops_list.dart';
import 'toast.dart';
import 'trip_controller.dart';
import 'trip_notices.dart';

/// Keys for widget tests.
abstract final class TripKeys {
  static const swipe = ValueKey('trip-swipe');
  static const syncing = ValueKey('trip-syncing');
  static const problem = ValueKey('trip-problem');
  static const collect = ValueKey('trip-collect');
  static const navigate = ValueKey('trip-navigate');
  static const waze = ValueKey('trip-waze');
  static const call = ValueKey('trip-call');
  static const proximity = ValueKey('trip-proximity');
}

/// The active trip: where to go next, who to call, and one big swipe whose
/// label follows the server's `next_action`.
class TripScreen extends ConsumerStatefulWidget {
  const TripScreen({super.key});

  @override
  ConsumerState<TripScreen> createState() => _TripScreenState();
}

class _TripScreenState extends ConsumerState<TripScreen> {
  /// Bumped to reset the swipe when a step is cancelled or refused.
  int _swipeGeneration = 0;

  TripController get _controller => ref.read(tripControllerProvider.notifier);

  void _resetSwipe() {
    if (mounted) setState(() => _swipeGeneration++);
  }

  void _goHome() {
    final router = GoRouter.of(context);
    if (router.canPop()) {
      router.pop();
    } else {
      router.go(AppRoutes.home);
    }
  }

  /// Shows what a step did. Returns true when it went through (or queued).
  bool _report(StepResult result, Notify notify) {
    switch (result) {
      case StepDone():
        return true;
      case StepQueued():
        notify('driver.trip.queued'.tr());
        return true;
      case StepFailed(:final failure):
        unawaited(AppHaptics.error());
        notify(failureText(failure));
        _resetSwipe();
        return false;
    }
  }

  Future<void> _onSwipe(Trip trip, TripStepAction action) async {
    final notify = notifierFor(context);
    switch (action.handler) {
      case ContextHandler.arriveBranch:
        _report(await _controller.arriveBranch(), notify);
      case ContextHandler.waitReady:
        _resetSwipe();
      case ContextHandler.pickupSheet:
        // One order: the swipe was the confirmation, no checklist needed.
        final codes = pickupWithoutSheet(trip) ?? await showPickupSheet(context, trip);
        if (codes == null) {
          _resetSwipe();
          return;
        }
        _report(await _controller.pickup(codes), notify);
      case ContextHandler.arriveCustomer:
        _report(await _controller.arriveCustomer(), notify);
      case ContextHandler.deliverSheet:
        final stop = trip.currentStop;
        if (stop == null) {
          _resetSwipe();
          return;
        }
        final input = await showDeliverSheet(context, stop: stop, currency: trip.currency);
        if (input == null) {
          _resetSwipe();
          return;
        }
        final result = switch (input.method) {
          ProofMethod.otp => await _controller.deliverWithOtp(
            stop.orderCode,
            otp: input.otp ?? '',
            cashCollected: input.cashCollected,
          ),
          ProofMethod.handed => await _controller.deliverHanded(
            stop.orderCode,
            cashCollected: input.cashCollected,
          ),
          ProofMethod.photo => await _controller.deliverWithPhoto(
            stop.orderCode,
            photoPath: input.photoPath ?? '',
            cashCollected: input.cashCollected,
          ),
        };
        if (_report(result, notify)) {
          notify('driver.trip.delivered'.tr(args: [stop.orderCode]));
        }
      case ContextHandler.finish:
        _controller.dismiss();
        if (mounted) _goHome();
    }
  }

  Future<void> _onProblem(TripStop stop) async {
    final notify = notifierFor(context);
    final input = await showFailSheet(context, orderCode: stop.orderCode);
    if (input == null) return;
    _report(await _controller.fail(stop.orderCode, reason: input.reason, note: input.note), notify);
  }

  @override
  Widget build(BuildContext context) {
    ref.listen<String?>(tripControllerProvider.select((state) => state.withdrawnReason), (
      previous,
      reason,
    ) {
      if (reason == null || previous == reason) return;
      notifierFor(context)(tripWithdrawnKey(reason).tr());
      _controller.dismiss();
      _goHome();
    });
    ref.listen<TripNotice?>(tripControllerProvider.select((state) => state.notice), (_, notice) {
      if (notice == null || !isAppInFront()) return;
      // Ready food turns this screen's swipe on: no message over it.
      tellTripNotice(context, ref, notice, toast: notice != TripNotice.foodReady);
    });

    final state = ref.watch(tripControllerProvider);
    final trip = state.trip;

    return Scaffold(
      appBar: AppBar(
        title: Text('driver.trip.title'.tr()),
        actions: [
          if (ref.watch(tripSyncingProvider))
            Padding(
              padding: const EdgeInsetsDirectional.only(end: AppSpace.lg),
              child: StatusChip(
                key: TripKeys.syncing,
                label: 'driver.trip.will_sync'.tr(),
                tone: StatusTone.info,
                icon: Icons.sync_rounded,
              ),
            ),
        ],
      ),
      body: switch (trip) {
        final Trip active => _TripBody(
          trip: active,
          swipeGeneration: _swipeGeneration,
          busy: state.isBusy,
          onSwipe: (action) => _onSwipe(active, action),
          onProblem: (stop) => unawaited(_onProblem(stop)),
        ),
        null when state.isLoading => const _TripSkeleton(),
        null when state.failure != null => ErrorState(
          title: 'driver.trip.load_failed'.tr(),
          message: failureText(state.failure!),
          retryLabel: 'actions.retry'.tr(),
          onRetry: () => unawaited(_controller.refresh()),
        ),
        null => EmptyState(
          icon: Icons.two_wheeler_rounded,
          title: 'driver.trip.none_title'.tr(),
          message: 'driver.trip.none_message'.tr(),
          actionLabel: 'driver.trip.back_home'.tr(),
          onAction: _goHome,
        ),
      },
    );
  }
}

class _TripBody extends ConsumerWidget {
  const _TripBody({
    required this.trip,
    required this.swipeGeneration,
    required this.busy,
    required this.onSwipe,
    required this.onProblem,
  });

  final Trip trip;
  final int swipeGeneration;
  final bool busy;
  final Future<void> Function(TripStepAction action) onSwipe;
  final ValueChanged<TripStop> onProblem;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final stop = trip.currentStop;
    final action = TripStepAction.of(trip.nextAction, stop: stop);
    final beforePickup = switch (trip.nextAction) {
      NextAction.arriveBranch || NextAction.waitReady || NextAction.pickup => true,
      _ => false,
    };
    final done = trip.nextAction == NextAction.done;
    final locale = Localizations.localeOf(context).languageCode;
    final showCollect =
        !beforePickup && !done && stop != null && stop.isCash && stop.cashToCollect > 0;
    final canReportProblem =
        stop != null &&
        (trip.nextAction == NextAction.arriveCustomer || trip.nextAction == NextAction.deliver);
    final meters = metersToStep(trip, ref.watch(driverPositionProvider));
    final here = meters != null && meters <= hereRadius(trip);

    return Column(
      children: [
        Expanded(
          child: ListView(
            padding: const EdgeInsets.fromLTRB(AppSpace.lg, AppSpace.sm, AppSpace.lg, AppSpace.xl),
            children: [
              _TripHeader(trip: trip),
              const SizedBox(height: AppSpace.lg),
              if (done)
                _CompletedCard(trip: trip)
              else if (beforePickup)
                _BranchTarget(trip: trip)
              else if (stop != null)
                _CustomerTarget(stop: stop),
              if (showCollect) ...[
                const SizedBox(height: AppSpace.lg),
                CollectCashBanner(
                  key: TripKeys.collect,
                  amount: formatMoney(stop.cashToCollect, trip.currency, locale: locale),
                ),
              ],
              if (trip.nextAction == NextAction.waitReady) ...[
                const SizedBox(height: AppSpace.lg),
                _Notice(
                  icon: Icons.hourglass_top_rounded,
                  text: 'driver.trip.waiting_kitchen'.tr(),
                ),
              ],
              if (!done && (trip.isBatch || beforePickup)) ...[
                const SizedBox(height: AppSpace.xl),
                Text(
                  trip.isBatch
                      ? 'driver.trip.stops_batch'.tr(args: ['${trip.stops.length}'])
                      : 'driver.trip.stops_single'.tr(),
                  style: Theme.of(context).textTheme.titleMedium,
                ),
                const SizedBox(height: AppSpace.sm),
                StopsList(trip: trip, showReadiness: beforePickup),
              ],
            ],
          ),
        ),
        Material(
          color: Theme.of(context).colorScheme.surface,
          elevation: 8,
          child: SafeArea(
            top: false,
            child: Padding(
              padding: const EdgeInsets.fromLTRB(AppSpace.lg, AppSpace.md, AppSpace.lg, AppSpace.md),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  if (canReportProblem)
                    Align(
                      alignment: AlignmentDirectional.centerEnd,
                      child: TextButton.icon(
                        key: TripKeys.problem,
                        onPressed: busy ? null : () => onProblem(stop),
                        icon: const Icon(Icons.report_problem_rounded),
                        label: Text('driver.trip.problem'.tr()),
                        style: TextButton.styleFrom(
                          foregroundColor: AppTokens.of(context).danger,
                          minimumSize: const Size(AppTouch.min, AppTouch.min),
                        ),
                      ),
                    ),
                  if (meters != null) ...[
                    _Proximity(meters: meters, here: here),
                    const SizedBox(height: AppSpace.sm),
                  ],
                  KeyedSubtree(
                    key: TripKeys.swipe,
                    child: SwipeToConfirm(
                      key: ValueKey(swipeGeneration),
                      label: action.labelKey.tr(),
                      icon: action.icon,
                      enabled: action.enabled && !busy,
                      color: done || here ? AppTokens.of(context).success : null,
                      onConfirmed: () => onSwipe(action),
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
      ],
    );
  }
}

/// "1.2 km away", or "You're here" in green within [hereRadius]
/// of the next stop: the swipe below is then the obvious next move.
class _Proximity extends StatelessWidget {
  const _Proximity({required this.meters, required this.here});

  final double meters;
  final bool here;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final color = here ? tokens.success : tokens.textMuted;
    final distance = meters < 1000
        ? 'driver.common.meters'.tr(args: ['${(meters / 10).round() * 10}'])
        : 'driver.common.km'.tr(args: [formatKm(meters / 1000)]);
    return Semantics(
      liveRegion: here,
      child: Row(
        key: TripKeys.proximity,
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          Icon(here ? Icons.where_to_vote_rounded : Icons.near_me_rounded, size: 18, color: color),
          const SizedBox(width: AppSpace.xs),
          Text(
            here ? 'driver.trip.you_are_here'.tr() : 'driver.trip.distance_away'.tr(args: [distance]),
            style: theme.textTheme.labelLarge?.copyWith(
              color: color,
              fontWeight: here ? FontWeight.w800 : FontWeight.w600,
              fontFeatures: AppTypography.tabular,
            ),
          ),
        ],
      ),
    );
  }
}

class _TripHeader extends StatelessWidget {
  const _TripHeader({required this.trip});

  final Trip trip;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final brand = brandColor(trip.branch.brandColor);
    final distance = trip.distanceKm;
    return Container(
      padding: const EdgeInsets.all(AppSpace.lg),
      decoration: BoxDecoration(
        color: tokens.surfaceRaised,
        borderRadius: AppRadius.xlAll,
        border: BorderDirectional(start: BorderSide(color: brand, width: 6)),
        boxShadow: AppShadows.sm,
      ),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(trip.branch.brand, style: theme.textTheme.titleLarge),
                const SizedBox(height: AppSpace.xxs),
                Text(
                  [
                    trip.branch.name,
                    'driver.trip.orders'.tr(args: ['${trip.stops.length}']),
                    if (distance != null) 'driver.common.km'.tr(args: [formatKm(distance)]),
                  ].join(' · '),
                  style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
                ),
              ],
            ),
          ),
          const SizedBox(width: AppSpace.md),
          Column(
            crossAxisAlignment: CrossAxisAlignment.end,
            children: [
              Text(
                'driver.trip.you_earn'.tr(),
                style: theme.textTheme.labelSmall,
              ),
              MoneyText(
                trip.earnings,
                currency: trip.currency,
                style: theme.textTheme.headlineSmall?.copyWith(color: tokens.success),
              ),
            ],
          ),
        ],
      ),
    );
  }
}

/// The branch to drive to, with its phone and navigation.
class _BranchTarget extends StatelessWidget {
  const _BranchTarget({required this.trip});

  final Trip trip;

  @override
  Widget build(BuildContext context) {
    final branch = trip.branch;
    return _TargetCard(
      eyebrow: 'driver.trip.go_to_branch'.tr(),
      title: branch.name,
      lines: [?branch.address],
      phone: branch.phone,
      lat: branch.lat,
      lng: branch.lng,
    );
  }
}

/// The customer of the current stop.
class _CustomerTarget extends StatelessWidget {
  const _CustomerTarget({required this.stop});

  final TripStop stop;

  @override
  Widget build(BuildContext context) {
    final address = stop.address;
    final place = addressPlace(address);
    final door = addressDoor(address);
    return _TargetCard(
      eyebrow: 'driver.trip.stop_of'.tr(args: ['${stop.sequence}']),
      title: stop.customerName ?? address.area ?? stop.orderCode,
      lines: [
        if (address.area != null && stop.customerName != null) address.area!,
        if (place.isNotEmpty) place,
        if (door.isNotEmpty) door,
        if (address.carPlate != null) 'driver.trip.car_plate'.tr(args: [address.carPlate!]),
      ],
      notes: [?address.notes, ?stop.notes],
      phone: stop.customerPhone,
      lat: address.lat,
      lng: address.lng,
    );
  }
}

class _TargetCard extends ConsumerWidget {
  const _TargetCard({
    required this.eyebrow,
    required this.title,
    required this.lat,
    required this.lng,
    this.lines = const [],
    this.notes = const [],
    this.phone,
  });

  final String eyebrow;
  final String title;
  final List<String> lines;
  final List<String> notes;
  final String? phone;
  final double lat;
  final double lng;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final launcher = ref.read(navigationLauncherProvider);
    final notify = notifierFor(context);
    final failed = 'driver.trip.cannot_open'.tr();
    final number = phone;

    Future<void> open(Future<bool> Function() action) async {
      if (!await action()) notify(failed);
    }

    return Container(
      padding: const EdgeInsets.all(AppSpace.lg),
      decoration: BoxDecoration(
        color: tokens.surfaceRaised,
        borderRadius: AppRadius.xlAll,
        border: Border.all(color: tokens.border.withValues(alpha: 0.6)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(
            eyebrow.toUpperCase(),
            style: theme.textTheme.labelSmall?.copyWith(color: theme.colorScheme.primary),
          ),
          const SizedBox(height: AppSpace.xs),
          Text(title, style: theme.textTheme.headlineSmall),
          for (final line in lines) ...[
            const SizedBox(height: AppSpace.xxs),
            Text(line, style: theme.textTheme.bodyLarge?.copyWith(color: tokens.textMuted)),
          ],
          for (final note in notes) ...[
            const SizedBox(height: AppSpace.sm),
            _Notice(icon: Icons.sticky_note_2_rounded, text: note, warning: true),
          ],
          const SizedBox(height: AppSpace.lg),
          Row(
            children: [
              Expanded(
                flex: 3,
                child: AppButton(
                  key: TripKeys.navigate,
                  label: 'driver.trip.navigate'.tr(),
                  icon: Icons.navigation_rounded,
                  size: AppButtonSize.large,
                  expand: true,
                  onPressed: () => unawaited(open(() => launcher.googleMaps(lat, lng))),
                ),
              ),
              const SizedBox(width: AppSpace.sm),
              Expanded(
                flex: 2,
                child: AppButton(
                  key: TripKeys.waze,
                  label: 'driver.trip.waze'.tr(),
                  icon: Icons.alt_route_rounded,
                  variant: AppButtonVariant.secondary,
                  size: AppButtonSize.large,
                  expand: true,
                  onPressed: () => unawaited(open(() => launcher.waze(lat, lng))),
                ),
              ),
              if (number != null) ...[
                const SizedBox(width: AppSpace.sm),
                Tooltip(
                  message: 'driver.trip.call'.tr(),
                  child: SizedBox.square(
                    dimension: 56,
                    child: IconButton.filledTonal(
                      key: TripKeys.call,
                      onPressed: () => unawaited(open(() => launcher.call(number))),
                      icon: const Icon(Icons.call_rounded),
                    ),
                  ),
                ),
              ],
            ],
          ),
          if (number != null) ...[
            const SizedBox(height: AppSpace.sm),
            Ltr(
              child: Text(
                number,
                textAlign: TextAlign.center,
                style: theme.textTheme.bodySmall?.copyWith(fontFeatures: AppTypography.tabular),
              ),
            ),
          ],
        ],
      ),
    );
  }
}

class _CompletedCard extends StatelessWidget {
  const _CompletedCard({required this.trip});

  final Trip trip;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    return Container(
      padding: const EdgeInsets.all(AppSpace.xl),
      decoration: BoxDecoration(color: tokens.successSoft, borderRadius: AppRadius.xlAll),
      child: Column(
        children: [
          Icon(Icons.verified_rounded, size: 56, color: tokens.success),
          const SizedBox(height: AppSpace.md),
          Text(
            'driver.trip.completed_title'.tr(),
            textAlign: TextAlign.center,
            style: theme.textTheme.headlineSmall,
          ),
          const SizedBox(height: AppSpace.sm),
          Text(
            'driver.trip.completed_earned'.tr(
              args: [formatMoney(trip.earnings, trip.currency, locale: Localizations.localeOf(context).languageCode)],
            ),
            textAlign: TextAlign.center,
            style: theme.textTheme.titleMedium?.copyWith(color: tokens.success),
          ),
        ],
      ),
    );
  }
}

class _Notice extends StatelessWidget {
  const _Notice({required this.icon, required this.text, this.warning = false});

  final IconData icon;
  final String text;
  final bool warning;

  @override
  Widget build(BuildContext context) {
    final tokens = AppTokens.of(context);
    final color = warning ? tokens.warning : tokens.info;
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: AppSpace.md, vertical: AppSpace.sm),
      decoration: BoxDecoration(
        color: warning ? tokens.warningSoft : tokens.infoSoft,
        borderRadius: AppRadius.mdAll,
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(icon, size: 18, color: color),
          const SizedBox(width: AppSpace.sm),
          Expanded(
            child: Text(
              text,
              style: Theme.of(context).textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w600),
            ),
          ),
        ],
      ),
    );
  }
}

class _TripSkeleton extends StatelessWidget {
  const _TripSkeleton();

  @override
  Widget build(BuildContext context) {
    return const SkeletonScope(
      child: Padding(
        padding: EdgeInsets.all(AppSpace.lg),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Skeleton(height: 88, radius: AppRadius.xl),
            SizedBox(height: AppSpace.lg),
            Skeleton(height: 180, radius: AppRadius.xl),
            SizedBox(height: AppSpace.lg),
            Skeleton(height: 64, radius: AppRadius.lg),
            SizedBox(height: AppSpace.sm),
            Skeleton(height: 64, radius: AppRadius.lg),
          ],
        ),
      ),
    );
  }
}
