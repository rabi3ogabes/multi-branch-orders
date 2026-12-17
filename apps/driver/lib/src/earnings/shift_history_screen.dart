import 'dart:async';

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/data_providers.dart';
import '../data/models.dart';
import '../shared/failure_text.dart';
import '../shared/formatters.dart';
import 'earnings_providers.dart';
import 'earnings_screen.dart';

/// Past shifts, 20 at a time with infinite scroll: hours, orders, distance,
/// earnings and the cash collected versus handed in.
class ShiftHistoryScreen extends ConsumerStatefulWidget {
  const ShiftHistoryScreen({super.key});

  @override
  ConsumerState<ShiftHistoryScreen> createState() => _ShiftHistoryScreenState();
}

class _ShiftHistoryScreenState extends ConsumerState<ShiftHistoryScreen> {
  final ScrollController _scroll = ScrollController();

  @override
  void initState() {
    super.initState();
    _scroll.addListener(_onScroll);
  }

  @override
  void dispose() {
    _scroll
      ..removeListener(_onScroll)
      ..dispose();
    super.dispose();
  }

  void _onScroll() {
    if (_scroll.position.extentAfter < 400) {
      unawaited(ref.read(shiftHistoryProvider.notifier).loadMore());
    }
  }

  @override
  Widget build(BuildContext context) {
    final state = ref.watch(shiftHistoryProvider);
    final controller = ref.read(shiftHistoryProvider.notifier);
    final failure = state.failure;
    // D14 carries no currency: shifts are in the company currency.
    final currency = ref.watch(
      driverProfileProvider.select((profile) => profile.value?.currency ?? 'SAR'),
    );

    final Widget body;
    if (state.items.isEmpty && state.isLoading) {
      body = const _ShiftSkeleton();
    } else if (state.items.isEmpty && failure != null) {
      body = ErrorState(
        title: 'driver.shifts.load_failed'.tr(),
        message: failureText(failure),
        retryLabel: 'actions.retry'.tr(),
        onRetry: () => unawaited(controller.reload()),
      );
    } else if (state.items.isEmpty) {
      body = EmptyState(
        icon: Icons.history_rounded,
        title: 'driver.shifts.empty'.tr(),
        message: 'driver.shifts.empty_hint'.tr(),
      );
    } else {
      final footer = state.isLoading
          ? const Padding(
              padding: EdgeInsets.all(AppSpace.lg),
              child: Center(child: CircularProgressIndicator()),
            )
          : failure != null
          ? Center(
              child: TextButton.icon(
                onPressed: () => unawaited(controller.loadMore()),
                icon: const Icon(Icons.refresh_rounded),
                label: Text('actions.retry'.tr()),
              ),
            )
          : null;
      body = RefreshIndicator(
        onRefresh: controller.reload,
        child: ListView.separated(
          controller: _scroll,
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.fromLTRB(AppSpace.lg, AppSpace.sm, AppSpace.lg, AppSpace.xxl),
          itemCount: state.items.length + (footer == null ? 0 : 1),
          separatorBuilder: (_, _) => const SizedBox(height: AppSpace.sm),
          itemBuilder: (context, index) =>
              index < state.items.length
              ? _ShiftCard(shift: state.items[index], currency: currency)
              : footer!,
        ),
      );
    }

    return Scaffold(
      appBar: AppBar(title: Text('driver.shifts.title'.tr())),
      body: body,
    );
  }
}

class _ShiftCard extends StatelessWidget {
  const _ShiftCard({required this.shift, required this.currency});

  final ShiftRecord shift;
  final String currency;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final end = shift.endedAt;
    final minutes = (end ?? DateTime.now()).difference(shift.startedAt).inMinutes;
    final hours = end == null
        ? '${clockTime(shift.startedAt)} –'
        : '${clockTime(shift.startedAt)} – ${clockTime(end)}';
    final locale = Localizations.localeOf(context).languageCode;
    final short = shift.cashCollected - shift.cashHandedIn;

    final (String chipKey, StatusTone tone) = shift.isOpen
        ? ('driver.shifts.open', StatusTone.success)
        : shift.reconciled
        ? ('driver.shifts.reconciled', StatusTone.neutral)
        : ('driver.shifts.pending', StatusTone.warning);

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
          Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(shortDate(shift.startedAt), style: theme.textTheme.titleLarge),
                    Text(
                      '$hours · ${onlineTimeText(minutes)}',
                      style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
                    ),
                  ],
                ),
              ),
              StatusChip(label: chipKey.tr(), tone: tone, live: shift.isOpen),
            ],
          ),
          const SizedBox(height: AppSpace.md),
          Wrap(
            spacing: AppSpace.xl,
            runSpacing: AppSpace.sm,
            children: [
              _Figure(
                label: 'driver.earnings.title'.tr(),
                value: formatMoney(shift.earnings, currency, locale: locale),
                color: tokens.success,
              ),
              _Figure(label: 'driver.earnings.orders_count'.tr(), value: '${shift.ordersCount}'),
              _Figure(
                label: 'driver.earnings.distance'.tr(),
                value: 'driver.common.km'.tr(args: [formatKm(shift.distanceKm)]),
              ),
            ],
          ),
          const SizedBox(height: AppSpace.md),
          Divider(height: 1, color: tokens.border.withValues(alpha: 0.6)),
          const SizedBox(height: AppSpace.md),
          Wrap(
            spacing: AppSpace.xl,
            runSpacing: AppSpace.sm,
            children: [
              _Figure(
                label: 'driver.shifts.cash_collected'.tr(),
                value: formatMoney(shift.cashCollected, currency, locale: locale),
              ),
              _Figure(
                label: 'driver.shifts.cash_handed_in'.tr(),
                value: formatMoney(shift.cashHandedIn, currency, locale: locale),
              ),
              if (!shift.isOpen && short > 0)
                _Figure(
                  label: 'driver.shifts.cash_outstanding'.tr(),
                  value: formatMoney(short, currency, locale: locale),
                  color: tokens.danger,
                ),
            ],
          ),
        ],
      ),
    );
  }
}

class _Figure extends StatelessWidget {
  const _Figure({required this.label, required this.value, this.color});

  final String label;
  final String value;
  final Color? color;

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
          style: theme.textTheme.titleMedium?.copyWith(
            color: color,
            fontFeatures: AppTypography.tabular,
          ),
        ),
      ],
    );
  }
}

class _ShiftSkeleton extends StatelessWidget {
  const _ShiftSkeleton();

  @override
  Widget build(BuildContext context) {
    return SkeletonScope(
      child: ListView.separated(
        padding: const EdgeInsets.all(AppSpace.lg),
        itemCount: 4,
        separatorBuilder: (_, _) => const SizedBox(height: AppSpace.sm),
        itemBuilder: (_, _) => const Skeleton(height: 168, radius: AppRadius.xl),
      ),
    );
  }
}
