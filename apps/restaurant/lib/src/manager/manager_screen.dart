import 'dart:async';

import 'package:core/core.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/models.dart';
import '../shared/failure_text.dart';
import '../shared/ltr.dart';
import '../shell/app_routes.dart';
import 'hourly_orders_chart.dart';
import 'manager_logic.dart';
import 'manager_providers.dart';

/// Path of the order history, nested under the manager tab.
const String kManagerHistoryPath = '${AppRoutes.manager}/history';

/// Manager views: a day's KPIs, orders by hour, the cash summary and a way
/// into the order history. Phone-first; two or three columns on tablets.
/// Only reachable by branch managers and above (the router enforces it).
class ManagerScreen extends ConsumerWidget {
  const ManagerScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final report = ref.watch(managerReportProvider);
    final date = ref.watch(managerDateProvider);
    final result = report.value;

    final Widget body;
    if (result == null) {
      body = report.hasError
          ? _ReportError(
              message: null,
              onRetry: () => ref.invalidate(managerReportProvider),
            )
          : const _ManagerSkeleton();
    } else {
      body = switch (result) {
        Success(value: final data) => _ReportView(report: data),
        Failure(:final failure) => _ReportError(
          message: failureText(failure),
          onRetry: () => ref.invalidate(managerReportProvider),
        ),
      };
    }

    return Align(
      alignment: AlignmentDirectional.topCenter,
      child: ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: 1040),
        child: RefreshIndicator(
          onRefresh: () => ref.refresh(managerReportProvider.future),
          child: ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsetsDirectional.fromSTEB(
              AppSpace.lg,
              AppSpace.lg,
              AppSpace.lg,
              AppSpace.xxxl,
            ),
            children: [
              _Header(
                date: date,
                onSelect: ref.read(managerDateProvider.notifier).select,
              ),
              const SizedBox(height: AppSpace.sm),
              SizedBox(
                height: 2,
                child: report.isLoading && result != null
                    ? const LinearProgressIndicator(minHeight: 2)
                    : null,
              ),
              const SizedBox(height: AppSpace.md),
              AnimatedSwitcher(
                duration: MediaQuery.disableAnimationsOf(context) ? Duration.zero : AppMotion.base,
                switchInCurve: AppMotion.standard,
                child: KeyedSubtree(key: ValueKey(result.runtimeType), child: body),
              ),
              const SizedBox(height: AppSpace.lg),
              _HistoryLink(onTap: () => context.go(kManagerHistoryPath)),
            ],
          ),
        ),
      ),
    );
  }
}

class _Header extends StatelessWidget {
  const _Header({required this.date, required this.onSelect});

  final DateTime date;
  final ValueChanged<DateTime> onSelect;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final today = dateOnly(DateTime.now());
    final yesterday = addDays(today, -1);
    final isToday = isSameDay(date, today);
    final isYesterday = isSameDay(date, yesterday);
    final isOther = !isToday && !isYesterday;
    final localizations = MaterialLocalizations.of(context);

    Future<void> pick() async {
      final picked = await showDatePicker(
        context: context,
        initialDate: date,
        firstDate: addDays(today, -730),
        lastDate: today,
      );
      if (picked != null) onSelect(picked);
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text('restaurant.manager.title'.tr(), style: theme.textTheme.headlineMedium),
        const SizedBox(height: AppSpace.xxs),
        Text(
          localizations.formatFullDate(date),
          style: theme.textTheme.bodyMedium?.copyWith(color: AppTokens.of(context).textMuted),
        ),
        const SizedBox(height: AppSpace.lg),
        Wrap(
          spacing: AppSpace.sm,
          runSpacing: AppSpace.sm,
          children: [
            _DayChip(
              label: 'restaurant.manager.today'.tr(),
              selected: isToday,
              onTap: () => onSelect(today),
            ),
            _DayChip(
              label: 'restaurant.manager.yesterday'.tr(),
              selected: isYesterday,
              onTap: () => onSelect(yesterday),
            ),
            _DayChip(
              label: isOther
                  ? localizations.formatShortMonthDay(date)
                  : 'restaurant.manager.pick_date'.tr(),
              icon: Icons.calendar_month_rounded,
              selected: isOther,
              onTap: () => unawaited(pick()),
            ),
          ],
        ),
      ],
    );
  }
}

class _DayChip extends StatelessWidget {
  const _DayChip({required this.label, required this.selected, required this.onTap, this.icon});

  final String label;
  final bool selected;
  final VoidCallback onTap;
  final IconData? icon;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final tokens = AppTokens.of(context);
    final foreground = selected ? scheme.onPrimary : scheme.onSurface;
    return Semantics(
      button: true,
      selected: selected,
      child: Material(
        color: selected ? scheme.primary : tokens.surfaceRaised,
        shape: RoundedRectangleBorder(
          borderRadius: AppRadius.pillAll,
          side: BorderSide(color: selected ? scheme.primary : tokens.border),
        ),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: () {
            unawaited(AppHaptics.tap());
            onTap();
          },
          child: ConstrainedBox(
            constraints: const BoxConstraints(minHeight: 52, minWidth: 88),
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: AppSpace.lg),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  if (icon != null) ...[
                    Icon(icon, size: 20, color: foreground),
                    const SizedBox(width: AppSpace.sm),
                  ],
                  Text(label, style: theme.textTheme.labelLarge?.copyWith(color: foreground)),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class _ReportView extends StatelessWidget {
  const _ReportView({required this.report});

  final ManagerReport report;

  @override
  Widget build(BuildContext context) {
    final kpis = report.kpis;
    final hours = normalizeByHour(kpis.byHour);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _KpiGrid(kpis: kpis),
        const SizedBox(height: AppSpace.lg),
        LayoutBuilder(
          builder: (context, constraints) {
            final chart = _ChartCard(hours: hours);
            final cash = _CashCard(cash: report.cash);
            if (constraints.maxWidth < 840) {
              return Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [chart, const SizedBox(height: AppSpace.lg), cash],
              );
            }
            return Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Expanded(flex: 3, child: chart),
                const SizedBox(width: AppSpace.lg),
                Expanded(flex: 2, child: cash),
              ],
            );
          },
        ),
      ],
    );
  }
}

class _KpiGrid extends StatelessWidget {
  const _KpiGrid({required this.kpis});

  final Kpis kpis;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final valueStyle = theme.textTheme.headlineMedium?.copyWith(
      fontFeatures: AppTypography.tabular,
    );
    String? unit(String key, String? value) => value == null ? null : key.tr(args: [value]);

    final prep = unit('restaurant.manager.minutes_value', avgPrepValue(kpis));
    final lateShare = unit('restaurant.manager.percent_value', latePercentValue(kpis));
    final rating = ratingValue(kpis);

    final tiles = <Widget>[
      _KpiTile(
        icon: Icons.receipt_long_rounded,
        label: 'restaurant.manager.kpi_orders'.tr(),
        value: Text('${kpis.orders}', style: valueStyle),
        caption: 'restaurant.manager.kpi_orders_hint'.tr(
          args: ['${kpis.completed}', '${kpis.cancelled}'],
        ),
      ),
      _KpiTile(
        icon: Icons.payments_rounded,
        label: 'restaurant.manager.kpi_revenue'.tr(),
        value: MoneyText(kpis.revenue, currency: kpis.currency, style: valueStyle),
      ),
      _KpiTile(
        icon: Icons.shopping_bag_rounded,
        label: 'restaurant.manager.kpi_avg_ticket'.tr(),
        value: MoneyText(kpis.avgTicket, currency: kpis.currency, style: valueStyle),
      ),
      _KpiTile(
        icon: Icons.timer_rounded,
        label: 'restaurant.manager.kpi_avg_prep'.tr(),
        value: Text(prep ?? kNoValue, style: valueStyle),
      ),
      _KpiTile(
        icon: Icons.running_with_errors_rounded,
        label: 'restaurant.manager.kpi_late'.tr(),
        value: Text(lateShare ?? kNoValue, style: valueStyle),
        caption: 'restaurant.manager.kpi_late_hint'.tr(),
      ),
      _KpiTile(
        icon: Icons.star_rounded,
        label: 'restaurant.manager.kpi_rating'.tr(),
        value: Text(rating ?? kNoValue, style: valueStyle),
        caption: rating == null ? 'restaurant.manager.kpi_rating_soon'.tr() : null,
      ),
    ];

    return LayoutBuilder(
      builder: (context, constraints) {
        final columns = constraints.maxWidth >= 720 ? 3 : 2;
        const gap = AppSpace.md;
        final width = (constraints.maxWidth - gap * (columns - 1)) / columns;
        return Wrap(
          spacing: gap,
          runSpacing: gap,
          children: [for (final tile in tiles) SizedBox(width: width, child: tile)],
        );
      },
    );
  }
}

class _KpiTile extends StatelessWidget {
  const _KpiTile({required this.icon, required this.label, required this.value, this.caption});

  final IconData icon;
  final String label;
  final Widget value;
  final String? caption;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final captionText = caption;
    return MergeSemantics(
      child: Container(
        constraints: const BoxConstraints(minHeight: 128),
        padding: const EdgeInsets.all(AppSpace.lg),
        decoration: BoxDecoration(
          color: tokens.surfaceRaised,
          borderRadius: AppRadius.lgAll,
          border: Border.all(color: tokens.border),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Icon(icon, size: 18, color: theme.colorScheme.primary),
                const SizedBox(width: AppSpace.sm),
                Expanded(
                  child: Text(
                    label,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: theme.textTheme.labelLarge?.copyWith(color: tokens.textMuted),
                  ),
                ),
              ],
            ),
            const SizedBox(height: AppSpace.md),
            FittedBox(
              fit: BoxFit.scaleDown,
              alignment: AlignmentDirectional.centerStart,
              child: value,
            ),
            if (captionText != null) ...[
              const SizedBox(height: AppSpace.xs),
              Text(
                captionText,
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                style: theme.textTheme.bodySmall,
              ),
            ],
          ],
        ),
      ),
    );
  }
}

class _Card extends StatelessWidget {
  const _Card({required this.title, required this.child, this.trailing});

  final String title;
  final Widget child;
  final Widget? trailing;

  @override
  Widget build(BuildContext context) {
    final tokens = AppTokens.of(context);
    final trailingWidget = trailing;
    return Container(
      padding: const EdgeInsets.all(AppSpace.lg),
      decoration: BoxDecoration(
        color: tokens.surfaceRaised,
        borderRadius: AppRadius.lgAll,
        border: Border.all(color: tokens.border),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Expanded(
                child: Semantics(
                  header: true,
                  child: Text(title, style: Theme.of(context).textTheme.titleLarge),
                ),
              ),
              ?trailingWidget,
            ],
          ),
          const SizedBox(height: AppSpace.lg),
          child,
        ],
      ),
    );
  }
}

class _ChartCard extends StatelessWidget {
  const _ChartCard({required this.hours});

  final List<KpiHour> hours;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final peak = peakHour(hours);
    if (peak == null) {
      return _Card(
        title: 'restaurant.manager.chart_title'.tr(),
        child: SizedBox(
          height: 120,
          child: Center(
            child: Text(
              'restaurant.manager.chart_empty'.tr(),
              style: theme.textTheme.bodyMedium?.copyWith(color: AppTokens.of(context).textMuted),
            ),
          ),
        ),
      );
    }

    final breakdown = [
      for (final h in hours)
        if (h.orders > 0)
          'restaurant.manager.chart_hour'.tr(args: [hourLabel(h.hour), '${h.orders}']),
    ].join(', ');
    final semantics = '${'restaurant.manager.chart_semantics'.tr(
      args: [hourLabel(peak.hour), '${peak.orders}'],
    )} $breakdown';

    return _Card(
      title: 'restaurant.manager.chart_title'.tr(),
      trailing: Text(
        'restaurant.manager.chart_peak'.tr(args: [hourLabel(peak.hour)]),
        style: theme.textTheme.labelLarge?.copyWith(color: theme.colorScheme.primary),
      ),
      child: Ltr(child: HourlyOrdersChart(hours: hours, semanticLabel: semantics)),
    );
  }
}

class _CashCard extends StatelessWidget {
  const _CashCard({required this.cash});

  final CashSummary cash;

  @override
  Widget build(BuildContext context) {
    final tokens = AppTokens.of(context);
    final collect = cash.pickupCashToCollect;
    return _Card(
      title: 'restaurant.manager.cash_title'.tr(),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          _CashRow(
            icon: Icons.payments_rounded,
            label: 'restaurant.manager.cash_cash'.tr(),
            line: cash.cash,
            currency: cash.currency,
          ),
          _CashRow(
            icon: Icons.credit_card_rounded,
            label: 'restaurant.manager.cash_card'.tr(),
            line: cash.card,
            currency: cash.currency,
          ),
          _CashRow(
            icon: Icons.undo_rounded,
            label: 'restaurant.manager.cash_refunds'.tr(),
            line: cash.refunds,
            currency: cash.currency,
            color: cash.refunds.amount > 0 ? tokens.danger : null,
            negative: true,
          ),
          const SizedBox(height: AppSpace.md),
          Container(
            padding: const EdgeInsets.all(AppSpace.md),
            decoration: BoxDecoration(
              color: collect > 0 ? tokens.warningSoft : tokens.surfaceSunken,
              borderRadius: AppRadius.mdAll,
            ),
            child: Row(
              children: [
                Icon(
                  Icons.storefront_rounded,
                  color: collect > 0 ? tokens.warning : tokens.textMuted,
                ),
                const SizedBox(width: AppSpace.md),
                Expanded(
                  child: Text(
                    'restaurant.manager.cash_pickup'.tr(),
                    style: Theme.of(context).textTheme.bodyLarge,
                  ),
                ),
                MoneyText(
                  collect,
                  currency: cash.currency,
                  style: Theme.of(context).textTheme.titleMedium?.copyWith(
                    color: collect > 0 ? tokens.warning : null,
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _CashRow extends StatelessWidget {
  const _CashRow({
    required this.icon,
    required this.label,
    required this.line,
    required this.currency,
    this.color,
    this.negative = false,
  });

  final IconData icon;
  final String label;
  final CashLine line;
  final String currency;
  final Color? color;
  final bool negative;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    return MergeSemantics(
      child: ConstrainedBox(
        constraints: const BoxConstraints(minHeight: 56),
        child: Row(
          children: [
            Icon(icon, color: color ?? tokens.textMuted),
            const SizedBox(width: AppSpace.md),
            Expanded(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(label, style: theme.textTheme.bodyLarge),
                  Text(
                    'restaurant.manager.cash_orders'.tr(args: ['${line.orders}']),
                    style: theme.textTheme.bodySmall,
                  ),
                ],
              ),
            ),
            MoneyText(
              negative && line.amount > 0 ? -line.amount : line.amount,
              currency: currency,
              style: theme.textTheme.titleMedium?.copyWith(color: color),
            ),
          ],
        ),
      ),
    );
  }
}

class _HistoryLink extends StatelessWidget {
  const _HistoryLink({required this.onTap});

  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    return Material(
      color: tokens.surfaceRaised,
      shape: RoundedRectangleBorder(
        borderRadius: AppRadius.lgAll,
        side: BorderSide(color: tokens.border),
      ),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: ConstrainedBox(
          constraints: const BoxConstraints(minHeight: 76),
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: AppSpace.lg),
            child: Row(
              children: [
                Container(
                  width: 44,
                  height: 44,
                  decoration: BoxDecoration(
                    color: theme.colorScheme.primary.withValues(alpha: 0.12),
                    borderRadius: AppRadius.mdAll,
                  ),
                  child: Icon(Icons.history_rounded, color: theme.colorScheme.primary),
                ),
                const SizedBox(width: AppSpace.lg),
                Expanded(
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text('restaurant.manager.history_link'.tr(), style: theme.textTheme.titleMedium),
                      Text('restaurant.manager.history_link_hint'.tr(), style: theme.textTheme.bodySmall),
                    ],
                  ),
                ),
                Icon(Icons.chevron_right_rounded, color: tokens.textMuted),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _ReportError extends StatelessWidget {
  const _ReportError({required this.message, required this.onRetry});

  final String? message;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      height: 360,
      child: ErrorState(
        title: 'restaurant.manager.error_title'.tr(),
        message: message,
        retryLabel: 'actions.retry'.tr(),
        onRetry: onRetry,
      ),
    );
  }
}

class _ManagerSkeleton extends StatelessWidget {
  const _ManagerSkeleton();

  @override
  Widget build(BuildContext context) {
    final tokens = AppTokens.of(context);
    Widget box(double height) => Container(
      height: height,
      padding: const EdgeInsets.all(AppSpace.lg),
      decoration: BoxDecoration(
        color: tokens.surfaceRaised,
        borderRadius: AppRadius.lgAll,
        border: Border.all(color: tokens.border),
      ),
      child: const Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Skeleton.line(width: 90),
          SizedBox(height: AppSpace.md),
          Skeleton.line(width: 120, height: 26),
        ],
      ),
    );

    return SkeletonScope(
      child: LayoutBuilder(
        builder: (context, constraints) {
          final columns = constraints.maxWidth >= 720 ? 3 : 2;
          const gap = AppSpace.md;
          final width = (constraints.maxWidth - gap * (columns - 1)) / columns;
          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Wrap(
                spacing: gap,
                runSpacing: gap,
                children: [for (var i = 0; i < 6; i++) SizedBox(width: width, child: box(128))],
              ),
              const SizedBox(height: AppSpace.lg),
              box(260),
            ],
          );
        },
      ),
    );
  }
}
