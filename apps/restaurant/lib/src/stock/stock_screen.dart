import 'dart:async';

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/models.dart';
import '../offline/offline_providers.dart';
import '../shared/failure_text.dart';
import '../shell/branch_status_pill.dart';
import 'stock_controller.dart';
import 'stock_search.dart';
import 'stock_until_sheet.dart';

/// Menu availability: search, then switch products and options off (until
/// tomorrow or until turned back on) and on again. Changes show at once,
/// sync through the offline queue and arrive live from other tablets.
class StockScreen extends ConsumerStatefulWidget {
  const StockScreen({super.key});

  @override
  ConsumerState<StockScreen> createState() => _StockScreenState();
}

class _StockScreenState extends ConsumerState<StockScreen> {
  final TextEditingController _search = TextEditingController();
  StockFilter _filter = const StockFilter();

  /// Products whose options the user opened.
  final Set<int> _expanded = <int>{};

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final state = ref.watch(stockControllerProvider);
    final queued = queuedStockKeys(ref.watch(pendingActionsProvider));
    final menu = state.menu;

    return Align(
      alignment: AlignmentDirectional.topCenter,
      child: ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: 960),
        child: Column(
          children: [
            _Toolbar(
              controller: _search,
              filter: _filter,
              soldOut: menu == null ? 0 : soldOutCount(menu),
              onQueryChanged: (query) => setState(() => _filter = _filter.copyWith(query: query)),
              onClear: _clearSearch,
              onSoldOutOnly: (on) {
                unawaited(AppHaptics.tap());
                setState(() => _filter = _filter.copyWith(soldOutOnly: on));
              },
            ),
            Expanded(child: _body(state, queued)),
          ],
        ),
      ),
    );
  }

  Widget _body(StockState state, Set<StockKey> queued) {
    final menu = state.menu;
    if (menu == null) {
      final failure = state.failure;
      if (failure != null && !state.isLoading) {
        return ErrorState(
          title: 'restaurant.stock.error_title'.tr(),
          message: failureText(failure),
          retryLabel: 'actions.retry'.tr(),
          onRetry: _reload,
        );
      }
      return const _StockSkeleton();
    }

    if (productCount(menu) == 0) {
      return _Refreshable(
        onRefresh: _refresh,
        child: EmptyState(
          icon: Icons.restaurant_menu_rounded,
          title: 'restaurant.stock.empty_title'.tr(),
          message: 'restaurant.stock.empty_message'.tr(),
        ),
      );
    }

    final sections = filterStock(menu, _filter);
    if (sections.isEmpty) {
      final onlySoldOut = _filter.soldOutOnly && _filter.query.trim().isEmpty;
      return _Refreshable(
        onRefresh: _refresh,
        child: EmptyState(
          icon: onlySoldOut ? Icons.check_circle_rounded : Icons.search_off_rounded,
          title: onlySoldOut
              ? 'restaurant.stock.no_sold_out_title'.tr()
              : 'restaurant.stock.no_results_title'.tr(),
          message: onlySoldOut
              ? 'restaurant.stock.no_sold_out_message'.tr()
              : 'restaurant.stock.no_results_message'.tr(),
          actionLabel: 'restaurant.stock.clear_filters'.tr(),
          onAction: _clearFilters,
        ),
      );
    }

    final entries = <Object>[
      for (final section in sections) ...[section, ...section.rows],
    ];

    return RefreshIndicator(
      onRefresh: _refresh,
      child: ListView.builder(
        key: const PageStorageKey<String>('stock-list'),
        physics: const AlwaysScrollableScrollPhysics(),
        keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
        padding: const EdgeInsetsDirectional.fromSTEB(
          AppSpace.lg,
          0,
          AppSpace.lg,
          AppSpace.xxxl,
        ),
        itemCount: entries.length,
        itemBuilder: (context, index) => switch (entries[index]) {
          final StockSection section => _SectionHeader(
            name: section.category.name,
            count: section.rows.length,
          ),
          final StockRow row => Padding(
            padding: const EdgeInsets.only(bottom: AppSpace.sm),
            child: _ProductCard(
              key: ValueKey('stock-product-${row.product.id}'),
              row: row,
              expanded: row.revealOptions || _expanded.contains(row.product.id),
              status: (key, available, until) => _status(state, queued, key, available, until),
              onToggleExpanded: () => setState(() {
                if (!_expanded.remove(row.product.id)) _expanded.add(row.product.id);
              }),
              onChanged: _setAvailability,
            ),
          ),
          _ => const SizedBox.shrink(),
        },
      ),
    );
  }

  _ItemStatus _status(
    StockState state,
    Set<StockKey> queued,
    StockKey key,
    bool available,
    DateTime? until,
  ) => _ItemStatus(
    available: available,
    label: availabilityLabel(
      context,
      available: available,
      until: until,
      choice: state.untilChoices[key],
    ),
    saving: state.inFlight.containsKey(key),
    queued: queued.contains(key),
  );

  Future<void> _setAvailability(StockKey key, String name, bool available) async {
    unawaited(AppHaptics.tap());
    var until = StockUntil.manual;
    if (!available) {
      final choice = await showStockUntilSheet(context, itemName: name);
      if (choice == null || !mounted) return;
      until = choice;
    }
    final failure = await ref
        .read(stockControllerProvider.notifier)
        .setAvailability(key, available: available, until: until);
    if (failure == null || !mounted) return;
    unawaited(AppHaptics.error());
    ScaffoldMessenger.maybeOf(context)?.showSnackBar(
      SnackBar(content: Text('restaurant.stock.failed'.tr(args: [name, failureText(failure)]))),
    );
  }

  Future<void> _refresh() async {
    final failure = await ref.read(stockControllerProvider.notifier).load();
    if (failure == null || !mounted) return;
    ScaffoldMessenger.maybeOf(context)?.showSnackBar(
      SnackBar(content: Text(failureText(failure))),
    );
  }

  void _reload() => unawaited(ref.read(stockControllerProvider.notifier).load());

  void _clearSearch() {
    _search.clear();
    setState(() => _filter = _filter.copyWith(query: ''));
  }

  void _clearFilters() {
    _search.clear();
    setState(() => _filter = const StockFilter());
  }
}

/// "Available", "Back at 11:00", "Back tomorrow at 11:00", "Off until turned back on"…
String availabilityLabel(
  BuildContext context, {
  required bool available,
  DateTime? until,
  StockUntil? choice,
}) {
  if (available) return 'restaurant.stock.available'.tr();
  if (until != null) {
    final local = until.toLocal();
    final now = DateTime.now();
    final today = DateTime(now.year, now.month, now.day);
    final day = DateTime(local.year, local.month, local.day);
    final days = (day.difference(today).inHours / 24).round();
    final time = clockTime(local);
    if (days <= 0) return 'restaurant.stock.back_at'.tr(args: [time]);
    if (days == 1) return 'restaurant.stock.back_tomorrow_at'.tr(args: [time]);
    final date = MaterialLocalizations.of(context).formatShortMonthDay(local);
    return 'restaurant.stock.back_on'.tr(args: [date, time]);
  }
  if (choice == StockUntil.tomorrow) return 'restaurant.stock.back_at_opening'.tr();
  return 'restaurant.stock.off_manual'.tr();
}

@immutable
class _ItemStatus {
  const _ItemStatus({
    required this.available,
    required this.label,
    required this.saving,
    required this.queued,
  });

  final bool available;
  final String label;
  final bool saving;
  final bool queued;
}

typedef _StatusOf = _ItemStatus Function(StockKey key, bool available, DateTime? until);
typedef _OnChanged = Future<void> Function(StockKey key, String name, bool available);

class _Toolbar extends StatelessWidget {
  const _Toolbar({
    required this.controller,
    required this.filter,
    required this.soldOut,
    required this.onQueryChanged,
    required this.onClear,
    required this.onSoldOutOnly,
  });

  final TextEditingController controller;
  final StockFilter filter;
  final int soldOut;
  final ValueChanged<String> onQueryChanged;
  final VoidCallback onClear;
  final ValueChanged<bool> onSoldOutOnly;

  @override
  Widget build(BuildContext context) {
    final tokens = AppTokens.of(context);
    final theme = Theme.of(context);

    final field = TextField(
      key: const ValueKey('stock-search'),
      controller: controller,
      onChanged: onQueryChanged,
      textInputAction: TextInputAction.search,
      style: theme.textTheme.titleMedium,
      decoration: InputDecoration(
        hintText: 'restaurant.stock.search_hint'.tr(),
        prefixIcon: const Icon(Icons.search_rounded),
        suffixIcon: filter.query.isEmpty
            ? null
            : IconButton(
                tooltip: 'restaurant.stock.clear_search'.tr(),
                icon: const Icon(Icons.close_rounded),
                onPressed: onClear,
              ),
        filled: true,
        fillColor: tokens.surfaceRaised,
        contentPadding: const EdgeInsets.symmetric(
          horizontal: AppSpace.lg,
          vertical: AppSpace.lg,
        ),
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

    final chip = FilterChip(
      key: const ValueKey('stock-sold-out-only'),
      selected: filter.soldOutOnly,
      onSelected: onSoldOutOnly,
      showCheckmark: false,
      avatar: Icon(
        Icons.remove_shopping_cart_rounded,
        size: 20,
        color: soldOut > 0 ? tokens.danger : tokens.textMuted,
      ),
      label: Text(
        soldOut > 0
            ? 'restaurant.stock.sold_out_count'.tr(args: ['$soldOut'])
            : 'restaurant.stock.sold_out_only'.tr(),
      ),
      labelStyle: theme.textTheme.labelLarge,
      padding: const EdgeInsets.symmetric(horizontal: AppSpace.sm, vertical: AppSpace.md),
      shape: const StadiumBorder(),
    );

    return Padding(
      padding: const EdgeInsetsDirectional.fromSTEB(
        AppSpace.lg,
        AppSpace.lg,
        AppSpace.lg,
        AppSpace.sm,
      ),
      child: LayoutBuilder(
        builder: (context, constraints) {
          if (constraints.maxWidth < 560) {
            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                field,
                const SizedBox(height: AppSpace.sm),
                Align(alignment: AlignmentDirectional.centerStart, child: chip),
              ],
            );
          }
          return Row(
            children: [
              Expanded(child: field),
              const SizedBox(width: AppSpace.md),
              chip,
            ],
          );
        },
      ),
    );
  }
}

class _SectionHeader extends StatelessWidget {
  const _SectionHeader({required this.name, required this.count});

  final String name;
  final int count;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    return Semantics(
      header: true,
      child: Padding(
        padding: const EdgeInsetsDirectional.fromSTEB(
          AppSpace.xs,
          AppSpace.lg,
          AppSpace.xs,
          AppSpace.sm,
        ),
        child: Row(
          children: [
            Flexible(
              child: Text(
                name,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: theme.textTheme.titleLarge,
              ),
            ),
            const SizedBox(width: AppSpace.sm),
            Text('$count', style: theme.textTheme.titleMedium?.copyWith(color: tokens.textMuted)),
          ],
        ),
      ),
    );
  }
}

class _ProductCard extends StatelessWidget {
  const _ProductCard({
    super.key,
    required this.row,
    required this.expanded,
    required this.status,
    required this.onToggleExpanded,
    required this.onChanged,
  });

  final StockRow row;
  final bool expanded;
  final _StatusOf status;
  final VoidCallback onToggleExpanded;
  final _OnChanged onChanged;

  @override
  Widget build(BuildContext context) {
    final tokens = AppTokens.of(context);
    final product = row.product;
    final itemKey = (type: StockItemType.product, id: product.id);
    final info = status(itemKey, product.isAvailable, product.outOfStockUntil);
    final hasOptions = row.optionCount > 0;
    final reduceMotion = MediaQuery.disableAnimationsOf(context);

    return Material(
      color: tokens.surfaceRaised,
      shape: RoundedRectangleBorder(
        borderRadius: AppRadius.lgAll,
        side: BorderSide(color: info.available ? tokens.border : tokens.danger.withValues(alpha: 0.4)),
      ),
      clipBehavior: Clip.antiAlias,
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          InkWell(
            onTap: hasOptions
                ? onToggleExpanded
                : (info.saving ? null : () => unawaited(onChanged(itemKey, product.name, !info.available))),
            child: ConstrainedBox(
              constraints: const BoxConstraints(minHeight: 88),
              child: Padding(
                padding: const EdgeInsetsDirectional.fromSTEB(
                  AppSpace.md,
                  AppSpace.md,
                  AppSpace.sm,
                  AppSpace.md,
                ),
                child: Row(
                  children: [
                    _Thumb(url: product.imageUrl, dimmed: !info.available),
                    const SizedBox(width: AppSpace.md),
                    Expanded(
                      child: Column(
                        mainAxisSize: MainAxisSize.min,
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            product.name,
                            maxLines: 2,
                            overflow: TextOverflow.ellipsis,
                            style: Theme.of(context).textTheme.titleMedium,
                          ),
                          const SizedBox(height: AppSpace.xxs),
                          _StatusLine(info: info),
                        ],
                      ),
                    ),
                    if (hasOptions)
                      _OptionsButton(
                        count: row.optionCount,
                        expanded: expanded,
                        onPressed: onToggleExpanded,
                      ),
                    _BigSwitch(
                      switchKey: ValueKey('stock-switch-product-${product.id}'),
                      label: product.name,
                      value: info.available,
                      onChanged: info.saving
                          ? null
                          : (on) => unawaited(onChanged(itemKey, product.name, on)),
                    ),
                  ],
                ),
              ),
            ),
          ),
          AnimatedSize(
            duration: reduceMotion ? Duration.zero : AppMotion.base,
            curve: AppMotion.standard,
            alignment: AlignmentDirectional.topCenter,
            child: expanded && hasOptions
                ? _OptionList(groups: row.groups, status: status, onChanged: onChanged)
                : const SizedBox(width: double.infinity),
          ),
        ],
      ),
    );
  }
}

class _OptionList extends StatelessWidget {
  const _OptionList({required this.groups, required this.status, required this.onChanged});

  final List<StockOptionGroup> groups;
  final _StatusOf status;
  final _OnChanged onChanged;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    return DecoratedBox(
      decoration: BoxDecoration(
        color: tokens.surfaceSunken.withValues(alpha: 0.5),
        border: Border(top: BorderSide(color: tokens.border)),
      ),
      child: Padding(
        padding: const EdgeInsetsDirectional.fromSTEB(
          AppSpace.xl,
          AppSpace.sm,
          AppSpace.sm,
          AppSpace.sm,
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (final group in groups) ...[
              Padding(
                padding: const EdgeInsetsDirectional.only(
                  top: AppSpace.sm,
                  bottom: AppSpace.xs,
                ),
                child: Text(
                  group.name,
                  style: theme.textTheme.labelLarge?.copyWith(color: tokens.textMuted),
                ),
              ),
              for (final option in group.options)
                _OptionRow(option: option, status: status, onChanged: onChanged),
            ],
          ],
        ),
      ),
    );
  }
}

class _OptionRow extends StatelessWidget {
  const _OptionRow({required this.option, required this.status, required this.onChanged});

  final StockOption option;
  final _StatusOf status;
  final _OnChanged onChanged;

  @override
  Widget build(BuildContext context) {
    final itemKey = (type: StockItemType.option, id: option.id);
    final info = status(itemKey, option.isAvailable, option.outOfStockUntil);
    return InkWell(
      key: ValueKey('stock-option-${option.id}'),
      borderRadius: AppRadius.mdAll,
      onTap: info.saving ? null : () => unawaited(onChanged(itemKey, option.name, !info.available)),
      child: ConstrainedBox(
        constraints: const BoxConstraints(minHeight: AppTouch.kitchen),
        child: Row(
          children: [
            Expanded(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(option.name, style: Theme.of(context).textTheme.bodyLarge),
                  _StatusLine(info: info),
                ],
              ),
            ),
            _BigSwitch(
              switchKey: ValueKey('stock-switch-option-${option.id}'),
              label: option.name,
              value: info.available,
              onChanged: info.saving
                  ? null
                  : (on) => unawaited(onChanged(itemKey, option.name, on)),
            ),
          ],
        ),
      ),
    );
  }
}

class _StatusLine extends StatelessWidget {
  const _StatusLine({required this.info});

  final _ItemStatus info;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final color = info.available ? tokens.success : tokens.danger;
    final style = theme.textTheme.bodySmall?.copyWith(color: color);
    return Wrap(
      spacing: AppSpace.sm,
      runSpacing: AppSpace.xxs,
      crossAxisAlignment: WrapCrossAlignment.center,
      children: [
        Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(
              info.available ? Icons.check_circle_rounded : Icons.do_not_disturb_on_rounded,
              size: 14,
              color: color,
            ),
            const SizedBox(width: AppSpace.xs),
            Flexible(child: Text(info.label, style: style)),
          ],
        ),
        if (info.saving)
          Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              SizedBox.square(
                dimension: 12,
                child: CircularProgressIndicator(strokeWidth: 1.6, color: tokens.textMuted),
              ),
              const SizedBox(width: AppSpace.xs),
              Text(
                'restaurant.stock.saving'.tr(),
                style: theme.textTheme.bodySmall?.copyWith(color: tokens.textMuted),
              ),
            ],
          )
        else if (info.queued)
          Row(
            key: const ValueKey('stock-queued'),
            mainAxisSize: MainAxisSize.min,
            children: [
              Icon(Icons.cloud_upload_rounded, size: 14, color: tokens.warning),
              const SizedBox(width: AppSpace.xs),
              Text(
                'restaurant.stock.syncing'.tr(),
                style: theme.textTheme.bodySmall?.copyWith(color: tokens.warning),
              ),
            ],
          ),
      ],
    );
  }
}

class _OptionsButton extends StatelessWidget {
  const _OptionsButton({required this.count, required this.expanded, required this.onPressed});

  final int count;
  final bool expanded;
  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) {
    final tokens = AppTokens.of(context);
    final label = 'restaurant.stock.options_count'.tr(args: ['$count']);
    return Semantics(
      button: true,
      expanded: expanded,
      label: label,
      excludeSemantics: true,
      child: InkWell(
        onTap: onPressed,
        borderRadius: AppRadius.pillAll,
        child: ConstrainedBox(
          constraints: const BoxConstraints(minHeight: AppTouch.min, minWidth: AppTouch.min),
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: AppSpace.sm),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                Text(
                  label,
                  style: Theme.of(context).textTheme.labelMedium?.copyWith(color: tokens.textMuted),
                ),
                AnimatedRotation(
                  turns: expanded ? 0.5 : 0,
                  duration: MediaQuery.disableAnimationsOf(context) ? Duration.zero : AppMotion.fast,
                  child: Icon(Icons.expand_more_rounded, color: tokens.textMuted),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// A switch scaled up for wet hands, with check / cross icons so the state
/// reads without colour.
class _BigSwitch extends StatelessWidget {
  const _BigSwitch({
    required this.switchKey,
    required this.label,
    required this.value,
    required this.onChanged,
  });

  final Key switchKey;
  final String label;
  final bool value;
  final ValueChanged<bool>? onChanged;

  @override
  Widget build(BuildContext context) {
    final tokens = AppTokens.of(context);
    return SizedBox(
      width: 84,
      height: AppTouch.kitchen,
      child: Center(
        child: Transform.scale(
          scale: 1.3,
          child: Semantics(
            label: label,
            child: Switch(
              key: switchKey,
              value: value,
              onChanged: onChanged,
              thumbIcon: WidgetStateProperty.resolveWith<Icon?>(
                (states) => states.contains(WidgetState.selected)
                    ? const Icon(Icons.check_rounded)
                    : const Icon(Icons.close_rounded),
              ),
              trackColor: WidgetStateProperty.resolveWith<Color?>(
                (states) => states.contains(WidgetState.selected) ? tokens.success : tokens.dangerSoft,
              ),
              thumbColor: WidgetStateProperty.resolveWith<Color?>(
                (states) => states.contains(WidgetState.selected) ? tokens.onSuccess : tokens.danger,
              ),
              trackOutlineColor: WidgetStateProperty.resolveWith<Color?>(
                (states) => states.contains(WidgetState.selected)
                    ? tokens.success
                    : tokens.danger.withValues(alpha: 0.5),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class _Thumb extends StatelessWidget {
  const _Thumb({required this.url, required this.dimmed});

  final String? url;
  final bool dimmed;

  @override
  Widget build(BuildContext context) {
    final tokens = AppTokens.of(context);
    final fallback = ColoredBox(
      color: tokens.surfaceSunken,
      child: Center(child: Icon(Icons.restaurant_rounded, color: tokens.textMuted)),
    );
    final image = url;
    return ExcludeSemantics(
      child: AnimatedOpacity(
        opacity: dimmed ? 0.45 : 1,
        duration: AppMotion.fast,
        child: ClipRRect(
          borderRadius: AppRadius.mdAll,
          child: SizedBox.square(
            dimension: 60,
            child: image == null
                ? fallback
                : Image.network(
                    image,
                    fit: BoxFit.cover,
                    cacheWidth: 180,
                    errorBuilder: (_, _, _) => fallback,
                  ),
          ),
        ),
      ),
    );
  }
}

/// Makes a non-list child pullable (empty states keep pull-to-refresh).
class _Refreshable extends StatelessWidget {
  const _Refreshable({required this.onRefresh, required this.child});

  final RefreshCallback onRefresh;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    return RefreshIndicator(
      onRefresh: onRefresh,
      child: CustomScrollView(
        physics: const AlwaysScrollableScrollPhysics(),
        slivers: [SliverFillRemaining(hasScrollBody: false, child: child)],
      ),
    );
  }
}

class _StockSkeleton extends StatelessWidget {
  const _StockSkeleton();

  @override
  Widget build(BuildContext context) {
    final tokens = AppTokens.of(context);
    return SkeletonScope(
      child: ListView(
        physics: const NeverScrollableScrollPhysics(),
        padding: const EdgeInsetsDirectional.fromSTEB(AppSpace.lg, AppSpace.lg, AppSpace.lg, 0),
        children: [
          const Skeleton.line(width: 140, height: 18),
          const SizedBox(height: AppSpace.md),
          for (var i = 0; i < 6; i++)
            Container(
              margin: const EdgeInsets.only(bottom: AppSpace.sm),
              padding: const EdgeInsets.all(AppSpace.md),
              decoration: BoxDecoration(
                color: tokens.surfaceRaised,
                borderRadius: AppRadius.lgAll,
                border: Border.all(color: tokens.border),
              ),
              child: const Row(
                children: [
                  Skeleton(width: 60, height: 60, radius: AppRadius.md),
                  SizedBox(width: AppSpace.md),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Skeleton.line(width: 180, height: 16),
                        SizedBox(height: AppSpace.sm),
                        Skeleton.line(width: 96),
                      ],
                    ),
                  ),
                  Skeleton(width: 60, height: 34, radius: AppRadius.pill),
                ],
              ),
            ),
        ],
      ),
    );
  }
}
