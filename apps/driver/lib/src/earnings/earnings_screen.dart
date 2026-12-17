import 'dart:async';

import 'package:core/core.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/models.dart';
import '../shared/failure_text.dart';
import '../shared/formatters.dart';
import '../shell/app_routes.dart';
import 'earnings_providers.dart';

/// Keys for widget tests.
abstract final class EarningsKeys {
  static const period = ValueKey('earnings-period');
  static const total = ValueKey('earnings-total');
  static const cash = ValueKey('earnings-cash');
  static const shifts = ValueKey('earnings-shifts');
}

/// `5h 12m` / `5 س 12 د`.
String onlineTimeText(int minutes) {
  final split = splitMinutes(minutes);
  return split.hours == 0
      ? 'driver.common.minutes_short'.tr(args: ['${split.minutes}'])
      : 'driver.common.hours_minutes'.tr(args: ['${split.hours}', '${split.minutes}']);
}

/// Earnings: today or this week, the total large, the breakdown by type,
/// cash in hand (tap for the ledger), shift history and the trips.
class EarningsScreen extends ConsumerWidget {
  const EarningsScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final period = ref.watch(earningsPeriodProvider);
    final earnings = ref.watch(earningsProvider(period));

    Future<void> refresh() async {
      ref.invalidate(cashSummaryProvider);
      try {
        ref.invalidate(earningsProvider(period));
        await ref.read(earningsProvider(period).future);
      } on Object {
        // The error state below shows it, with a retry.
      }
    }

    return Scaffold(
      appBar: AppBar(title: Text('driver.earnings.title'.tr())),
      body: RefreshIndicator(
        onRefresh: refresh,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(AppSpace.lg, AppSpace.sm, AppSpace.lg, AppSpace.xxl),
          children: [
            SegmentedButton<EarningsPeriod>(
              key: EarningsKeys.period,
              segments: [
                ButtonSegment(
                  value: EarningsPeriod.today,
                  label: Text('driver.earnings.today'.tr()),
                ),
                ButtonSegment(
                  value: EarningsPeriod.week,
                  label: Text('driver.earnings.week'.tr()),
                ),
              ],
              selected: {period},
              showSelectedIcon: false,
              onSelectionChanged: (selection) {
                unawaited(AppHaptics.tap());
                ref.read(earningsPeriodProvider.notifier).choose(selection.first);
              },
            ),
            const SizedBox(height: AppSpace.lg),
            ...switch (earnings) {
              AsyncValue(:final value?) => <Widget>[
                _TotalCard(earnings: value),
                const SizedBox(height: AppSpace.lg),
                _Breakdown(earnings: value),
              ],
              AsyncValue(:final error?) => <Widget>[
                ErrorState(
                  title: 'driver.earnings.load_failed'.tr(),
                  message: error is AppFailure ? failureText(error) : null,
                  retryLabel: 'actions.retry'.tr(),
                  onRetry: () => ref.invalidate(earningsProvider(period)),
                ),
              ],
              _ => const <Widget>[_EarningsSkeleton()],
            },
            const SizedBox(height: AppSpace.lg),
            const _CashCard(key: EarningsKeys.cash),
            const SizedBox(height: AppSpace.sm),
            _LinkTile(
              key: EarningsKeys.shifts,
              icon: Icons.history_rounded,
              label: 'driver.earnings.shift_history'.tr(),
              onTap: () => GoRouter.of(context).go(AppRoutes.earningsShifts),
            ),
            if (earnings.value case final value?) ...[
              const SizedBox(height: AppSpace.xl),
              Text('driver.earnings.trips'.tr(), style: Theme.of(context).textTheme.titleMedium),
              const SizedBox(height: AppSpace.sm),
              if (value.trips.isEmpty)
                EmptyState(
                  icon: Icons.two_wheeler_rounded,
                  title: 'driver.earnings.no_trips'.tr(),
                  message: 'driver.earnings.no_trips_hint'.tr(),
                )
              else
                for (final trip in value.trips) ...[
                  _TripRow(trip: trip, currency: value.currency, period: value.period),
                  const SizedBox(height: AppSpace.sm),
                ],
            ],
          ],
        ),
      ),
    );
  }
}

class _TotalCard extends StatelessWidget {
  const _TotalCard({required this.earnings});

  final Earnings earnings;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final scheme = theme.colorScheme;
    final range = earnings.period == EarningsPeriod.today
        ? 'driver.earnings.today'.tr()
        : '${shortDate(earnings.from)} – ${shortDate(earnings.to)}';

    return Container(
      padding: const EdgeInsets.all(AppSpace.xl),
      decoration: BoxDecoration(
        borderRadius: AppRadius.xlAll,
        gradient: LinearGradient(
          begin: AlignmentDirectional.topStart,
          end: AlignmentDirectional.bottomEnd,
          colors: [
            scheme.primary.withValues(alpha: 0.22),
            scheme.primary.withValues(alpha: 0.06),
          ],
        ),
        border: Border.all(color: scheme.primary.withValues(alpha: 0.35)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(range, style: theme.textTheme.titleSmall?.copyWith(color: tokens.textMuted)),
          const SizedBox(height: AppSpace.xs),
          FittedBox(
            fit: BoxFit.scaleDown,
            alignment: AlignmentDirectional.centerStart,
            child: MoneyText(
              earnings.total,
              key: EarningsKeys.total,
              currency: earnings.currency,
              style: theme.textTheme.displayMedium,
            ),
          ),
          const SizedBox(height: AppSpace.lg),
          Wrap(
            spacing: AppSpace.xl,
            runSpacing: AppSpace.md,
            children: [
              _Stat(label: 'driver.earnings.trips_count'.tr(), value: '${earnings.tripsCount}'),
              _Stat(label: 'driver.earnings.orders_count'.tr(), value: '${earnings.ordersCount}'),
              _Stat(
                label: 'driver.earnings.distance'.tr(),
                value: 'driver.common.km'.tr(args: [formatKm(earnings.distanceKm)]),
              ),
              _Stat(
                label: 'driver.earnings.online_time'.tr(),
                value: onlineTimeText(earnings.onlineMinutes),
              ),
            ],
          ),
        ],
      ),
    );
  }
}

class _Stat extends StatelessWidget {
  const _Stat({required this.label, required this.value});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      mainAxisSize: MainAxisSize.min,
      children: [
        Text(
          label,
          style: theme.textTheme.labelMedium?.copyWith(color: AppTokens.of(context).textMuted),
        ),
        Text(
          value,
          style: theme.textTheme.titleLarge?.copyWith(fontFeatures: AppTypography.tabular),
        ),
      ],
    );
  }
}

/// Base, distance, per order, peak bonus and adjustments, each with its
/// share of the total.
class _Breakdown extends StatelessWidget {
  const _Breakdown({required this.earnings});

  final Earnings earnings;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final keys = [
      ...Earnings.typeOrder,
      for (final key in earnings.byType.keys)
        if (!Earnings.typeOrder.contains(key)) key,
    ];
    final positive = earnings.byType.values.where((v) => v > 0).fold<int>(0, (a, b) => a + b);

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
          Text('driver.earnings.breakdown'.tr(), style: theme.textTheme.titleMedium),
          const SizedBox(height: AppSpace.md),
          for (final key in keys) ...[
            _BreakdownRow(
              label: 'driver.earnings.type.$key'.tr(),
              amount: earnings.byType[key] ?? 0,
              share: positive == 0
                  ? 0.0
                  : ((earnings.byType[key] ?? 0) / positive).clamp(0.0, 1.0).toDouble(),
              currency: earnings.currency,
            ),
            const SizedBox(height: AppSpace.md),
          ],
        ],
      ),
    );
  }
}

class _BreakdownRow extends StatelessWidget {
  const _BreakdownRow({
    required this.label,
    required this.amount,
    required this.share,
    required this.currency,
  });

  final String label;
  final int amount;
  final double share;
  final String currency;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final muted = amount == 0;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Row(
          children: [
            Expanded(
              child: Text(
                label,
                style: theme.textTheme.bodyLarge?.copyWith(
                  color: muted ? tokens.textMuted : null,
                ),
              ),
            ),
            MoneyText(
              amount,
              currency: currency,
              style: theme.textTheme.titleMedium?.copyWith(
                color: amount < 0 ? tokens.danger : (muted ? tokens.textMuted : null),
              ),
            ),
          ],
        ),
        const SizedBox(height: AppSpace.xs),
        ClipRRect(
          borderRadius: AppRadius.pillAll,
          child: LinearProgressIndicator(
            value: share,
            minHeight: 6,
            backgroundColor: tokens.surfaceSunken,
            color: theme.colorScheme.primary,
          ),
        ),
      ],
    );
  }
}

/// Cash in hand, with the limit, opening the ledger.
class _CashCard extends ConsumerWidget {
  const _CashCard({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final cash = ref.watch(cashSummaryProvider).value;
    final usage = cash?.limitUsage;
    final over = cash?.overLimit ?? false;

    return Material(
      color: tokens.surfaceRaised,
      shape: RoundedRectangleBorder(
        borderRadius: AppRadius.xlAll,
        side: BorderSide(
          color: over ? tokens.danger : tokens.border.withValues(alpha: 0.6),
          width: over ? 2 : 1,
        ),
      ),
      child: InkWell(
        borderRadius: AppRadius.xlAll,
        onTap: () => GoRouter.of(context).go(AppRoutes.earningsCash),
        child: Padding(
          padding: const EdgeInsets.all(AppSpace.lg),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Row(
                children: [
                  Icon(Icons.payments_rounded, color: over ? tokens.danger : tokens.warning),
                  const SizedBox(width: AppSpace.md),
                  Expanded(
                    child: Text('driver.cash.in_hand'.tr(), style: theme.textTheme.titleMedium),
                  ),
                  if (cash != null)
                    MoneyText(
                      cash.cashInHand,
                      currency: cash.currency,
                      style: theme.textTheme.titleLarge,
                    )
                  else
                    const SizedBox(width: 80, child: Skeleton.line(height: 20)),
                  Icon(Icons.chevron_right_rounded, color: tokens.textMuted),
                ],
              ),
              if (usage != null && cash != null) ...[
                const SizedBox(height: AppSpace.md),
                ClipRRect(
                  borderRadius: AppRadius.pillAll,
                  child: LinearProgressIndicator(
                    value: usage,
                    minHeight: 6,
                    backgroundColor: tokens.surfaceSunken,
                    color: over ? tokens.danger : (usage >= 0.8 ? tokens.warning : tokens.success),
                  ),
                ),
                const SizedBox(height: AppSpace.xs),
                Text(
                  over
                      ? 'driver.cash.over_limit'.tr()
                      : 'driver.cash.limit'.tr(
                          args: [
                            formatMoney(
                              cash.cashLimit ?? 0,
                              cash.currency,
                              locale: Localizations.localeOf(context).languageCode,
                            ),
                          ],
                        ),
                  style: theme.textTheme.bodySmall?.copyWith(color: over ? tokens.danger : null),
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }
}

class _LinkTile extends StatelessWidget {
  const _LinkTile({super.key, required this.icon, required this.label, required this.onTap});

  final IconData icon;
  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final tokens = AppTokens.of(context);
    return Material(
      color: tokens.surfaceRaised,
      shape: RoundedRectangleBorder(
        borderRadius: AppRadius.xlAll,
        side: BorderSide(color: tokens.border.withValues(alpha: 0.6)),
      ),
      child: ListTile(
        onTap: onTap,
        minTileHeight: AppTouch.kitchen,
        shape: const RoundedRectangleBorder(borderRadius: AppRadius.xlAll),
        leading: Icon(icon),
        title: Text(label, style: Theme.of(context).textTheme.titleMedium),
        trailing: Icon(Icons.chevron_right_rounded, color: tokens.textMuted),
      ),
    );
  }
}

class _TripRow extends StatelessWidget {
  const _TripRow({required this.trip, required this.currency, required this.period});

  final EarningsTrip trip;
  final String currency;
  final EarningsPeriod period;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final when = period == EarningsPeriod.today
        ? clockTime(trip.completedAt)
        : '${shortDate(trip.completedAt)} ${clockTime(trip.completedAt)}';
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: AppSpace.lg, vertical: AppSpace.md),
      decoration: BoxDecoration(
        color: tokens.surfaceRaised,
        borderRadius: AppRadius.lgAll,
        border: Border.all(color: tokens.border.withValues(alpha: 0.5)),
      ),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(trip.branch, style: theme.textTheme.titleMedium),
                const SizedBox(height: AppSpace.xxs),
                Text(
                  [
                    when,
                    'driver.trip.orders'.tr(args: ['${trip.ordersCount}']),
                    'driver.common.km'.tr(args: [formatKm(trip.distanceKm)]),
                  ].join(' · '),
                  style: theme.textTheme.bodySmall,
                ),
              ],
            ),
          ),
          MoneyText(
            trip.earnings,
            currency: currency,
            style: theme.textTheme.titleMedium?.copyWith(color: tokens.success),
          ),
        ],
      ),
    );
  }
}

class _EarningsSkeleton extends StatelessWidget {
  const _EarningsSkeleton();

  @override
  Widget build(BuildContext context) {
    return const SkeletonScope(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Skeleton(height: 168, radius: AppRadius.xl),
          SizedBox(height: AppSpace.lg),
          Skeleton(height: 240, radius: AppRadius.xl),
        ],
      ),
    );
  }
}
