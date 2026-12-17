import 'dart:async';

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/models.dart';
import '../shared/failure_text.dart';
import '../shared/ltr.dart';
import 'manager_logic.dart';
import 'manager_providers.dart';
import 'order_detail_sheet.dart';

/// Finished orders: date range (up to 92 days), status and code search,
/// with infinite scroll. Tapping an order opens it read-only.
class OrderHistoryScreen extends ConsumerStatefulWidget {
  const OrderHistoryScreen({super.key});

  @override
  ConsumerState<OrderHistoryScreen> createState() => _OrderHistoryScreenState();
}

class _OrderHistoryScreenState extends ConsumerState<OrderHistoryScreen> {
  final TextEditingController _code = TextEditingController();
  final ScrollController _scroll = ScrollController();
  Timer? _debounce;

  @override
  void initState() {
    super.initState();
    _scroll.addListener(_onScroll);
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _scroll
      ..removeListener(_onScroll)
      ..dispose();
    _code.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final state = ref.watch(orderHistoryProvider);
    final controller = ref.read(orderHistoryProvider.notifier);

    return Scaffold(
      appBar: AppBar(title: Text('restaurant.manager.history_title'.tr())),
      body: Align(
        alignment: AlignmentDirectional.topCenter,
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 960),
          child: Column(
            children: [
              _Filters(
                codeController: _code,
                state: state,
                onCodeChanged: _onCodeChanged,
                onPickRange: _pickRange,
                onStatus: controller.setStatus,
              ),
              if (state.isLoading && state.orders.isNotEmpty)
                const LinearProgressIndicator(minHeight: 2),
              Expanded(child: _list(state)),
            ],
          ),
        ),
      ),
    );
  }

  Widget _list(HistoryState state) {
    final controller = ref.read(orderHistoryProvider.notifier);
    final failure = state.failure;
    if (state.orders.isEmpty) {
      if (state.isLoading) return const _HistorySkeleton();
      if (failure != null) {
        return ErrorState(
          title: 'restaurant.manager.history_error_title'.tr(),
          message: failureText(failure),
          retryLabel: 'actions.retry'.tr(),
          onRetry: () => unawaited(controller.refresh()),
        );
      }
      return RefreshIndicator(
        onRefresh: controller.refresh,
        child: CustomScrollView(
          physics: const AlwaysScrollableScrollPhysics(),
          slivers: [
            SliverFillRemaining(
              hasScrollBody: false,
              child: EmptyState(
                icon: Icons.receipt_long_rounded,
                title: 'restaurant.manager.history_empty_title'.tr(),
                message: 'restaurant.manager.history_empty_message'.tr(),
              ),
            ),
          ],
        ),
      );
    }

    final showFooter = state.hasMore || state.isLoadingMore || state.loadMoreFailed;
    return RefreshIndicator(
      onRefresh: controller.refresh,
      child: ListView.separated(
        controller: _scroll,
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsetsDirectional.fromSTEB(
          AppSpace.lg,
          AppSpace.sm,
          AppSpace.lg,
          AppSpace.xxxl,
        ),
        itemCount: state.orders.length + (showFooter ? 1 : 0),
        separatorBuilder: (_, _) => const SizedBox(height: AppSpace.sm),
        itemBuilder: (context, index) {
          if (index >= state.orders.length) {
            return _Footer(
              failed: state.loadMoreFailed,
              onRetry: () => unawaited(controller.loadMore()),
            );
          }
          final order = state.orders[index];
          return _HistoryTile(
            key: ValueKey('history-${order.code}'),
            order: order,
            onTap: () => unawaited(showOrderDetailSheet(context, code: order.code)),
          );
        },
      ),
    );
  }

  void _onScroll() {
    if (!_scroll.hasClients) return;
    if (_scroll.position.extentAfter < 600) {
      unawaited(ref.read(orderHistoryProvider.notifier).loadMore());
    }
  }

  void _onCodeChanged(String value) {
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 350), () {
      if (mounted) ref.read(orderHistoryProvider.notifier).setCode(value);
    });
  }

  Future<void> _pickRange() async {
    final current = ref.read(orderHistoryProvider).range;
    final today = dateOnly(DateTime.now());
    final picked = await showDateRangePicker(
      context: context,
      firstDate: addDays(today, -730),
      lastDate: today,
      initialDateRange: DateTimeRange(start: current.from, end: current.to),
      helpText: 'restaurant.manager.history_range_help'.tr(),
    );
    if (picked == null || !mounted) return;
    final clamped = HistoryRange.clamp(picked.start, picked.end);
    ref.read(orderHistoryProvider.notifier).setRange(clamped.range);
    if (clamped.wasClamped) {
      ScaffoldMessenger.maybeOf(context)?.showSnackBar(
        SnackBar(
          content: Text('restaurant.manager.history_range_clamped'.tr(args: ['$kMaxHistoryDays'])),
        ),
      );
    }
  }
}

class _Filters extends StatelessWidget {
  const _Filters({
    required this.codeController,
    required this.state,
    required this.onCodeChanged,
    required this.onPickRange,
    required this.onStatus,
  });

  final TextEditingController codeController;
  final HistoryState state;
  final ValueChanged<String> onCodeChanged;
  final VoidCallback onPickRange;
  final ValueChanged<HistoryFilter> onStatus;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final localizations = MaterialLocalizations.of(context);
    final range = state.range;
    final rangeLabel = isSameDay(range.from, range.to)
        ? localizations.formatMediumDate(range.from)
        : 'restaurant.manager.history_range'.tr(
            args: [
              localizations.formatShortMonthDay(range.from),
              localizations.formatShortMonthDay(range.to),
            ],
          );

    final search = TextField(
      controller: codeController,
      onChanged: onCodeChanged,
      textCapitalization: TextCapitalization.characters,
      textDirection: kLtr,
      textInputAction: TextInputAction.search,
      style: theme.textTheme.titleMedium,
      decoration: InputDecoration(
        hintText: 'restaurant.manager.history_search'.tr(),
        prefixIcon: const Icon(Icons.search_rounded),
        filled: true,
        fillColor: tokens.surfaceRaised,
        contentPadding: const EdgeInsets.symmetric(horizontal: AppSpace.lg, vertical: AppSpace.lg),
        border: OutlineInputBorder(
          borderRadius: AppRadius.lgAll,
          borderSide: BorderSide(color: tokens.border),
        ),
        enabledBorder: OutlineInputBorder(
          borderRadius: AppRadius.lgAll,
          borderSide: BorderSide(color: tokens.border),
        ),
      ),
    );

    final rangeButton = Material(
      color: tokens.surfaceRaised,
      shape: RoundedRectangleBorder(
        borderRadius: AppRadius.lgAll,
        side: BorderSide(color: tokens.border),
      ),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onPickRange,
        child: ConstrainedBox(
          constraints: const BoxConstraints(minHeight: 56),
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: AppSpace.lg),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                Icon(Icons.date_range_rounded, color: theme.colorScheme.primary),
                const SizedBox(width: AppSpace.sm),
                Flexible(
                  child: Text(
                    rangeLabel,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: theme.textTheme.titleSmall,
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );

    final statusPicker = SegmentedButton<HistoryFilter>(
      segments: [
        for (final filter in HistoryFilter.values)
          ButtonSegment<HistoryFilter>(
            value: filter,
            label: Text('restaurant.manager.history_status_${filter.wire}'.tr()),
          ),
      ],
      selected: {state.status},
      showSelectedIcon: false,
      onSelectionChanged: (selection) => onStatus(selection.first),
      style: const ButtonStyle(
        minimumSize: WidgetStatePropertyAll<Size>(Size(64, 52)),
        tapTargetSize: MaterialTapTargetSize.padded,
      ),
    );

    final total = Text(
      'restaurant.manager.history_total'.tr(args: ['${state.total}']),
      style: theme.textTheme.bodySmall,
    );

    return Padding(
      padding: const EdgeInsetsDirectional.fromSTEB(AppSpace.lg, AppSpace.lg, AppSpace.lg, AppSpace.sm),
      child: LayoutBuilder(
        builder: (context, constraints) {
          final wide = constraints.maxWidth >= 720;
          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              if (wide)
                Row(
                  children: [
                    Expanded(child: search),
                    const SizedBox(width: AppSpace.md),
                    rangeButton,
                  ],
                )
              else ...[
                search,
                const SizedBox(height: AppSpace.sm),
                rangeButton,
              ],
              const SizedBox(height: AppSpace.sm),
              Row(
                children: [
                  Expanded(child: Align(alignment: AlignmentDirectional.centerStart, child: statusPicker)),
                  if (!state.isLoading) ...[const SizedBox(width: AppSpace.sm), total],
                ],
              ),
            ],
          );
        },
      ),
    );
  }
}

class _HistoryTile extends StatelessWidget {
  const _HistoryTile({super.key, required this.order, required this.onTap});

  final Order order;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final details = [
      orderDateTime(context, order.timing.placedAt),
      'restaurant.manager.type_${order.isDelivery ? 'delivery' : 'pickup'}'.tr(),
      if (order.itemCount > 0) 'restaurant.manager.items_count'.tr(args: ['${order.itemCount}']),
    ].join(' · ');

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
            padding: const EdgeInsetsDirectional.fromSTEB(
              AppSpace.lg,
              AppSpace.md,
              AppSpace.md,
              AppSpace.md,
            ),
            child: Row(
              children: [
                Expanded(
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Ltr(
                        child: Text(
                          '#${order.code}',
                          style: theme.textTheme.titleMedium?.copyWith(
                            fontFeatures: AppTypography.tabular,
                            letterSpacing: 0.6,
                          ),
                        ),
                      ),
                      const SizedBox(height: AppSpace.xxs),
                      Text(
                        details,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: theme.textTheme.bodySmall,
                      ),
                    ],
                  ),
                ),
                const SizedBox(width: AppSpace.md),
                Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.end,
                  children: [
                    MoneyText(
                      order.money.total,
                      currency: order.money.currency,
                      style: theme.textTheme.titleMedium,
                    ),
                    const SizedBox(height: AppSpace.xs),
                    StatusChip(label: order.statusLabel, tone: orderStatusTone(order.status)),
                  ],
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _Footer extends StatelessWidget {
  const _Footer({required this.failed, required this.onRetry});

  final bool failed;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      height: 88,
      child: Center(
        child: failed
            ? AppButton(
                label: 'restaurant.manager.history_load_more_failed'.tr(),
                icon: Icons.refresh_rounded,
                variant: AppButtonVariant.secondary,
                onPressed: onRetry,
              )
            : const SizedBox.square(
                dimension: 28,
                child: CircularProgressIndicator(strokeWidth: 2.4),
              ),
      ),
    );
  }
}

class _HistorySkeleton extends StatelessWidget {
  const _HistorySkeleton();

  @override
  Widget build(BuildContext context) {
    final tokens = AppTokens.of(context);
    return SkeletonScope(
      child: ListView(
        physics: const NeverScrollableScrollPhysics(),
        padding: const EdgeInsetsDirectional.fromSTEB(AppSpace.lg, AppSpace.sm, AppSpace.lg, 0),
        children: [
          for (var i = 0; i < 7; i++)
            Container(
              height: 76,
              margin: const EdgeInsets.only(bottom: AppSpace.sm),
              padding: const EdgeInsets.all(AppSpace.lg),
              decoration: BoxDecoration(
                color: tokens.surfaceRaised,
                borderRadius: AppRadius.lgAll,
                border: Border.all(color: tokens.border),
              ),
              child: const Row(
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: [
                        Skeleton.line(width: 110, height: 16),
                        SizedBox(height: AppSpace.sm),
                        Skeleton.line(width: 200),
                      ],
                    ),
                  ),
                  Skeleton.line(width: 72, height: 16),
                ],
              ),
            ),
        ],
      ),
    );
  }
}
