import 'dart:async';

import 'package:core/core.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/data_providers.dart';
import '../data/models.dart';
import '../earnings/earnings_providers.dart';
import '../location/location_providers.dart';
import '../offer/offer_launcher.dart';
import '../shared/failure_text.dart';
import '../shared/formatters.dart';
import '../shell/app_routes.dart';
import '../trip/context_action.dart';
import '../trip/toast.dart';
import '../trip/trip_controller.dart';
import 'online_controller.dart';
import 'online_toggle.dart';

/// Keys for widget tests.
abstract final class HomeKeys {
  static const toggle = ValueKey('home-online-toggle');
  static const today = ValueKey('home-today');
  static const tripCard = ValueKey('home-trip-card');
  static const offlineByServer = ValueKey('home-offline-by-server');
}

/// Home: who is driving, the giant online toggle, today's earnings and the
/// current trip. A new offer opens full screen from here (see [OfferLauncher]).
class HomeScreen extends ConsumerStatefulWidget {
  const HomeScreen({super.key});

  @override
  ConsumerState<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends ConsumerState<HomeScreen> {
  Future<void> _toggle(bool goOnline) async {
    final notify = notifierFor(context);
    if (goOnline && !await _ensureLocation(notify)) return;
    final failure = await ref.read(onlineControllerProvider.notifier).setOnline(goOnline);
    if (failure == null) return;
    unawaited(AppHaptics.error());
    notify(
      failure is ConflictFailure && !goOnline
          ? 'driver.online.offline_on_trip'.tr()
          : failureText(failure),
    );
  }

  /// Location permission (and the background rationale) before going online.
  Future<bool> _ensureLocation(Notify notify) async {
    final gate = ref.read(locationPermissionGateProvider);
    final access = await gate.requestForeground();
    if (!mounted) return false;
    switch (access) {
      case LocationAccess.granted:
        break;
      case LocationAccess.denied:
        notify('driver.online.location_denied'.tr());
        return false;
      case LocationAccess.serviceDisabled:
        await _showLocationBlocked(
          title: 'driver.online.service_off_title'.tr(),
          message: 'driver.online.service_off_message'.tr(),
          action: gate.openLocationSettings,
        );
        return false;
      case LocationAccess.permanentlyDenied:
        await _showLocationBlocked(
          title: 'driver.online.blocked_title'.tr(),
          message: 'driver.online.blocked_message'.tr(),
          action: gate.openAppSettings,
        );
        return false;
    }
    final askBackground = await gate.shouldAskBackground();
    if (!mounted) return false;
    if (askBackground) {
      final allow = await showBackgroundRationale(context);
      if (allow == true) await gate.requestBackground();
    }
    return mounted;
  }

  Future<void> _showLocationBlocked({
    required String title,
    required String message,
    required Future<void> Function() action,
  }) async {
    final open = await showAppSheet<bool>(
      context,
      title: title,
      builder: (_) => _SheetBody(
        icon: Icons.location_off_rounded,
        message: message,
        primaryLabel: 'driver.online.open_settings'.tr(),
        secondaryLabel: 'actions.cancel'.tr(),
      ),
    );
    if (open == true) await action();
  }

  /// Opens the settings page that can bring location back: the phone's own
  /// switch when it is off, else this app's permissions. Coming back starts
  /// the sharing again.
  Future<void> _openLocationFix() async {
    final gate = ref.read(locationPermissionGateProvider);
    if (await gate.isServiceEnabled()) {
      await gate.openAppSettings();
    } else {
      await gate.openLocationSettings();
    }
  }

  Future<void> _refresh() async {
    ref.invalidate(earningsProvider(EarningsPeriod.today));
    await Future.wait([
      ref.read(driverProfileProvider.notifier).refresh(),
      ref.read(tripControllerProvider.notifier).refresh(),
    ]);
  }

  @override
  Widget build(BuildContext context) {
    // A finished trip changes today's totals and cash in hand.
    ref.listen<bool>(
      tripControllerProvider.select((state) => state.trip?.nextAction == NextAction.done),
      (previous, done) {
        if (!done) return;
        ref
          ..invalidate(earningsProvider(EarningsPeriod.today))
          ..invalidate(cashSummaryProvider);
      },
    );

    // A trip assigned elsewhere (dispatcher, another device): load it.
    ref.listen<int?>(
      driverProfileProvider.select((profile) => profile.value?.currentTripId),
      (previous, id) {
        if (id != null && id != previous && ref.read(tripControllerProvider).trip?.id != id) {
          unawaited(ref.read(tripControllerProvider.notifier).refresh());
        }
      },
    );

    final profile = ref.watch(driverProfileProvider);
    final online = ref.watch(onlineControllerProvider);
    final isOnline = ref.watch(isOnlineProvider);
    final trip = ref.watch(tripControllerProvider.select((state) => state.trip));
    final locationError = ref.watch(locationErrorProvider);
    // Loading after a sign-in, the old value is the last driver's.
    final value = profile.isLoading ? null : profile.value;

    return OfferLauncher(
      child: Scaffold(
        body: SafeArea(
          child: RefreshIndicator(
            onRefresh: _refresh,
            child: ListView(
              padding: const EdgeInsets.fromLTRB(
                AppSpace.lg,
                AppSpace.lg,
                AppSpace.lg,
                AppSpace.xxl,
              ),
              children: [
                _Greeting(profile: value, online: isOnline),
                const SizedBox(height: AppSpace.xl),
                OnlineToggle(
                  key: HomeKeys.toggle,
                  online: isOnline,
                  busy: online.isBusy,
                  queued: online.isQueued,
                  onChanged: value == null ? null : (next) => unawaited(_toggle(next)),
                ),
                if (online.offlineByServer && !isOnline) ...[
                  const SizedBox(height: AppSpace.md),
                  _InlineNotice(
                    key: HomeKeys.offlineByServer,
                    icon: Icons.location_disabled_rounded,
                    text: 'driver.online.offline_by_server'.tr(),
                    actionLabel: 'driver.online.go_online'.tr(),
                    onAction: () => unawaited(_toggle(true)),
                  ),
                ],
                if (profile.hasError && value == null) ...[
                  const SizedBox(height: AppSpace.md),
                  _InlineNotice(
                    icon: Icons.cloud_off_rounded,
                    text: 'driver.home.profile_failed'.tr(),
                    actionLabel: 'actions.retry'.tr(),
                    onAction: () => ref.invalidate(driverProfileProvider),
                  ),
                ],
                if (isOnline && locationError != null) ...[
                  const SizedBox(height: AppSpace.md),
                  _InlineNotice(
                    icon: Icons.location_disabled_rounded,
                    text: 'driver.home.location_problem'.tr(),
                    actionLabel: 'driver.online.open_settings'.tr(),
                    onAction: () => unawaited(_openLocationFix()),
                  ),
                ],
                const SizedBox(height: AppSpace.lg),
                if (trip != null && trip.isActive)
                  _CurrentTripCard(key: HomeKeys.tripCard, trip: trip)
                else if (isOnline)
                  const _WaitingCard(),
                const SizedBox(height: AppSpace.lg),
                const _TodaySummary(key: HomeKeys.today),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// Explains "Allow all the time" before Android asks. Returns true to ask.
Future<bool?> showBackgroundRationale(BuildContext context) => showAppSheet<bool>(
  context,
  title: 'driver.online.background_title'.tr(),
  builder: (_) => _SheetBody(
    icon: Icons.my_location_rounded,
    message: 'driver.online.background_message'.tr(),
    primaryLabel: 'driver.online.background_allow'.tr(),
    secondaryLabel: 'driver.online.background_later'.tr(),
  ),
);

class _SheetBody extends StatelessWidget {
  const _SheetBody({
    required this.icon,
    required this.message,
    required this.primaryLabel,
    required this.secondaryLabel,
  });

  final IconData icon;
  final String message;
  final String primaryLabel;
  final String secondaryLabel;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return SingleChildScrollView(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Icon(icon, size: 48, color: theme.colorScheme.primary),
          const SizedBox(height: AppSpace.lg),
          Text(message, style: theme.textTheme.bodyLarge),
          const SizedBox(height: AppSpace.xl),
          AppButton(
            label: primaryLabel,
            size: AppButtonSize.large,
            expand: true,
            onPressed: () => Navigator.of(context).pop(true),
          ),
          const SizedBox(height: AppSpace.sm),
          AppButton(
            label: secondaryLabel,
            variant: AppButtonVariant.ghost,
            expand: true,
            onPressed: () => Navigator.of(context).pop(false),
          ),
        ],
      ),
    );
  }
}

class _Greeting extends StatelessWidget {
  const _Greeting({required this.profile, required this.online});

  final DriverProfile? profile;
  final bool online;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final driver = profile;
    if (driver == null) {
      return const SkeletonScope(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Skeleton.line(width: 180, height: 24),
            SizedBox(height: AppSpace.sm),
            Skeleton.line(width: 120),
          ],
        ),
      );
    }
    final firstName = driver.displayName.split(' ').first;
    return Row(
      children: [
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                'driver.home.greeting'.tr(args: [firstName]),
                style: theme.textTheme.headlineSmall,
              ),
              const SizedBox(height: AppSpace.xxs),
              Text(
                [
                  'driver.vehicle.${_vehicleKey(driver.vehicle)}'.tr(),
                  '★ ${driver.rating.toStringAsFixed(1)}',
                ].join(' · '),
                style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
              ),
            ],
          ),
        ),
        StatusChip(
          label: switch (driver.status) {
            DriverStatus.onTrip => 'driver.home.status_on_trip'.tr(),
            _ when online => 'driver.home.status_available'.tr(),
            _ => 'driver.home.status_offline'.tr(),
          },
          tone: online ? StatusTone.success : StatusTone.neutral,
          live: online,
        ),
      ],
    );
  }

  static String _vehicleKey(String vehicle) =>
      const {'car', 'bicycle'}.contains(vehicle) ? vehicle : 'motorbike';
}

class _CurrentTripCard extends StatelessWidget {
  const _CurrentTripCard({super.key, required this.trip});

  final Trip trip;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final brand = brandColor(trip.branch.brandColor);
    final action = TripStepAction.of(trip.nextAction, stop: trip.currentStop);
    return Material(
      color: tokens.surfaceRaised,
      shape: RoundedRectangleBorder(
        borderRadius: AppRadius.xlAll,
        side: BorderSide(color: theme.colorScheme.primary, width: 2),
      ),
      child: InkWell(
        borderRadius: AppRadius.xlAll,
        onTap: () => unawaited(GoRouter.of(context).push<void>(AppRoutes.trip)),
        child: Padding(
          padding: const EdgeInsets.all(AppSpace.lg),
          child: Row(
            children: [
              Container(
                width: 52,
                height: 52,
                decoration: BoxDecoration(color: brand, borderRadius: AppRadius.mdAll),
                child: Icon(action.icon, color: AppTheme.onColor(brand)),
              ),
              const SizedBox(width: AppSpace.md),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'driver.home.current_trip'.tr(),
                      style: theme.textTheme.labelSmall?.copyWith(
                        color: theme.colorScheme.primary,
                      ),
                    ),
                    const SizedBox(height: AppSpace.xxs),
                    Text(action.labelKey.tr(), style: theme.textTheme.titleLarge),
                    Text(
                      [
                        trip.branch.brand,
                        'driver.trip.orders'.tr(args: ['${trip.stops.length}']),
                      ].join(' · '),
                      style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
                    ),
                  ],
                ),
              ),
              const Icon(Icons.chevron_right_rounded),
            ],
          ),
        ),
      ),
    );
  }
}

class _WaitingCard extends StatelessWidget {
  const _WaitingCard();

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    return Container(
      padding: const EdgeInsets.all(AppSpace.lg),
      decoration: BoxDecoration(
        color: tokens.surfaceRaised,
        borderRadius: AppRadius.xlAll,
        border: Border.all(color: tokens.border.withValues(alpha: 0.6)),
      ),
      child: Row(
        children: [
          StatusChip(label: 'driver.home.searching'.tr(), tone: StatusTone.success, live: true),
          const SizedBox(width: AppSpace.md),
          Expanded(
            child: Text(
              'driver.home.searching_hint'.tr(),
              style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
            ),
          ),
        ],
      ),
    );
  }
}

/// Today's earnings and trips; opens the earnings tab.
class _TodaySummary extends ConsumerWidget {
  const _TodaySummary({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final today = ref.watch(earningsProvider(EarningsPeriod.today));
    final earnings = today.value;

    final Widget content;
    if (earnings != null) {
      content = Row(
        children: [
          Expanded(
            child: _Figure(
              label: 'driver.home.today_earnings'.tr(),
              value: MoneyText(
                earnings.total,
                currency: earnings.currency,
                style: theme.textTheme.headlineMedium,
              ),
            ),
          ),
          Container(width: 1, height: 48, color: tokens.border),
          const SizedBox(width: AppSpace.lg),
          Expanded(
            child: _Figure(
              label: 'driver.home.today_trips'.tr(),
              value: Text(
                '${earnings.tripsCount}',
                style: theme.textTheme.headlineMedium?.copyWith(
                  fontFeatures: AppTypography.tabular,
                ),
              ),
            ),
          ),
        ],
      );
    } else if (today.hasError) {
      content = Text(
        'driver.home.today_failed'.tr(),
        style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
      );
    } else {
      content = const SkeletonScope(
        child: Row(
          children: [
            Expanded(child: Skeleton(height: 52)),
            SizedBox(width: AppSpace.lg),
            Expanded(child: Skeleton(height: 52)),
          ],
        ),
      );
    }

    return Material(
      color: tokens.surfaceRaised,
      shape: RoundedRectangleBorder(
        borderRadius: AppRadius.xlAll,
        side: BorderSide(color: tokens.border.withValues(alpha: 0.6)),
      ),
      child: InkWell(
        borderRadius: AppRadius.xlAll,
        onTap: () => GoRouter.of(context).go(AppRoutes.earnings),
        child: Padding(
          padding: const EdgeInsets.all(AppSpace.lg),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Expanded(
                    child: Text('driver.home.today'.tr(), style: theme.textTheme.titleMedium),
                  ),
                  Icon(Icons.chevron_right_rounded, color: tokens.textMuted),
                ],
              ),
              const SizedBox(height: AppSpace.md),
              content,
            ],
          ),
        ),
      ),
    );
  }
}

class _Figure extends StatelessWidget {
  const _Figure({required this.label, required this.value});

  final String label;
  final Widget value;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          label,
          style: theme.textTheme.labelMedium?.copyWith(color: AppTokens.of(context).textMuted),
        ),
        const SizedBox(height: AppSpace.xs),
        FittedBox(fit: BoxFit.scaleDown, alignment: AlignmentDirectional.centerStart, child: value),
      ],
    );
  }
}

class _InlineNotice extends StatelessWidget {
  const _InlineNotice({
    super.key,
    required this.icon,
    required this.text,
    required this.actionLabel,
    required this.onAction,
  });

  final IconData icon;
  final String text;
  final String actionLabel;
  final VoidCallback onAction;

  @override
  Widget build(BuildContext context) {
    final tokens = AppTokens.of(context);
    return Container(
      padding: const EdgeInsetsDirectional.fromSTEB(
        AppSpace.md,
        AppSpace.sm,
        AppSpace.xs,
        AppSpace.sm,
      ),
      decoration: BoxDecoration(color: tokens.dangerSoft, borderRadius: AppRadius.mdAll),
      child: Row(
        children: [
          Icon(icon, color: tokens.danger),
          const SizedBox(width: AppSpace.sm),
          Expanded(child: Text(text, style: Theme.of(context).textTheme.bodyMedium)),
          TextButton(onPressed: onAction, child: Text(actionLabel)),
        ],
      ),
    );
  }
}
