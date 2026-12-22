import 'dart:async';

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';
import 'package:wakelock_plus/wakelock_plus.dart';

import '../accept/order_flows.dart';
import '../alarm/alarm_overlay.dart';
import '../alarm/alarm_providers.dart';
import '../alarm/platform/alarm_notifications.dart';
import '../controls/branch_controls_sheet.dart';
import '../session/session_controller.dart';
import '../shared/failure_text.dart';
import 'board_columns.dart';
import 'board_controller.dart';
import 'board_order_card.dart';
import 'board_ticker.dart';
import 'order_detail_sheet.dart';

/// Kanban side by side from this width; tabs below it.
const double kBoardKanbanBreakpoint = 840;

/// The live order board (Kanban: New / Preparing / Ready / Out).
///
/// Tablets show the four columns side by side; phones show one column at a
/// time behind tabs. While visible it keeps the screen awake and runs the
/// Android keep-alive service, and the new-order alarm takes over the
/// screen whenever an order waits for acceptance.
class BoardScreen extends ConsumerStatefulWidget {
  const BoardScreen({super.key});

  @override
  ConsumerState<BoardScreen> createState() => _BoardScreenState();
}

class _BoardScreenState extends ConsumerState<BoardScreen> with WidgetsBindingObserver {
  late final AlarmNotifications _notifications;
  BoardColumn? _tab;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _notifications = ref.read(alarmNotificationsProvider);
    // Starts the alarm (it then lives for the session).
    ref.read(alarmControllerProvider);
    final branchName = ref.read(currentBranchProvider)?.name ?? '';
    unawaited(_quietly(WakelockPlus.enable));
    unawaited(
      _quietly(
        () => _notifications.startKeepAlive(
          title: 'restaurant.board.keep_alive_title'.tr(),
          body: branchName.isEmpty
              ? 'restaurant.board.keep_alive_body'.tr()
              : 'restaurant.board.keep_alive_body_branch'.tr(args: [branchName]),
          channelName: 'restaurant.board.keep_alive_channel'.tr(),
        ),
      ),
    );
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    unawaited(_quietly(WakelockPlus.disable));
    unawaited(_quietly(_notifications.stopKeepAlive));
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) {
      unawaited(ref.read(boardControllerProvider.notifier).refresh());
      // Some OEMs drop the wake lock in the background.
      unawaited(_quietly(WakelockPlus.enable));
    }
  }

  static Future<void> _quietly(Future<void> Function() action) async {
    try {
      await action();
    } on Object catch (error) {
      debugPrint('Board: $error');
    }
  }

  @override
  Widget build(BuildContext context) {
    final board = ref.watch(boardControllerProvider);
    final controller = ref.read(boardControllerProvider.notifier);

    final Widget content;
    if (!board.hasData) {
      final failure = board.failure;
      content = failure != null
          ? ErrorState(
              title: 'restaurant.board.error_title'.tr(),
              message: failureText(failure),
              retryLabel: 'actions.retry'.tr(),
              onRetry: () => unawaited(controller.refresh()),
            )
          : const _BoardSkeleton();
    } else {
      content = Column(
        children: [
          const _BoardToolbar(),
          if (board.failure case final failure?)
            _StaleStrip(
              message: failureText(failure),
              syncedAt: board.syncedAt,
              onRetry: () => unawaited(controller.refresh()),
            ),
          Expanded(
            child: LayoutBuilder(
              builder: (context, constraints) {
                final columns = board.columns;
                if (constraints.maxWidth >= kBoardKanbanBreakpoint) {
                  return _KanbanRow(columns: columns, onRefresh: controller.refresh);
                }
                final tab = _tab ?? _defaultTab(columns);
                return _PhoneBoard(
                  columns: columns,
                  selected: tab,
                  onSelect: (column) => setState(() => _tab = column),
                  onRefresh: controller.refresh,
                );
              },
            ),
          ),
        ],
      );
    }

    return BoardTicker(
      child: AlarmOverlay(
        child: AnimatedSwitcher(
          duration: AppMotion.base,
          switchInCurve: AppMotion.standard,
          switchOutCurve: AppMotion.exit,
          child: KeyedSubtree(key: ValueKey(board.hasData), child: content),
        ),
      ),
    );
  }

  static BoardColumn _defaultTab(Map<BoardColumn, List<BoardEntry>> columns) =>
      columns[BoardColumn.incoming]!.isNotEmpty ? BoardColumn.incoming : BoardColumn.preparing;
}

/// Accent per column, from the status tokens.
Color _accentOf(BuildContext context, BoardColumn column) {
  final tokens = AppTokens.of(context);
  return switch (column) {
    BoardColumn.incoming => Theme.of(context).colorScheme.primary,
    BoardColumn.preparing => tokens.warning,
    BoardColumn.ready => tokens.success,
    BoardColumn.out => tokens.info,
  };
}

IconData _iconOf(BoardColumn column) => switch (column) {
  BoardColumn.incoming => Icons.notifications_active_rounded,
  BoardColumn.preparing => Icons.local_fire_department_rounded,
  BoardColumn.ready => Icons.check_circle_rounded,
  BoardColumn.out => Icons.delivery_dining_rounded,
};

class _KanbanRow extends StatelessWidget {
  const _KanbanRow({required this.columns, required this.onRefresh});

  final Map<BoardColumn, List<BoardEntry>> columns;
  final Future<void> Function() onRefresh;

  @override
  Widget build(BuildContext context) {
    final tokens = AppTokens.of(context);
    return ColoredBox(
      color: tokens.surfaceSunken,
      child: Padding(
        padding: const EdgeInsetsDirectional.fromSTEB(
          AppSpace.md,
          AppSpace.md,
          AppSpace.md,
          0,
        ),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (final (index, column) in BoardColumn.values.indexed) ...[
              if (index > 0) const SizedBox(width: AppSpace.md),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    _ColumnHeader(column: column, count: columns[column]!.length),
                    const SizedBox(height: AppSpace.sm),
                    Expanded(
                      child: _ColumnList(
                        column: column,
                        entries: columns[column]!,
                        onRefresh: onRefresh,
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

class _ColumnHeader extends StatelessWidget {
  const _ColumnHeader({required this.column, required this.count});

  final BoardColumn column;
  final int count;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final accent = _accentOf(context, column);
    return Semantics(
      header: true,
      label: '${column.labelKey.tr()}: $count',
      excludeSemantics: true,
      child: Container(
        height: 56,
        padding: const EdgeInsets.symmetric(horizontal: AppSpace.md),
        decoration: BoxDecoration(
          color: tokens.surfaceRaised,
          borderRadius: AppRadius.mdAll,
        ),
        child: Row(
          children: [
            Container(
              width: 4,
              height: 28,
              decoration: BoxDecoration(color: accent, borderRadius: AppRadius.pillAll),
            ),
            const SizedBox(width: AppSpace.md),
            Icon(_iconOf(column), color: accent, size: 22),
            const SizedBox(width: AppSpace.sm),
            Expanded(
              child: Text(
                column.labelKey.tr(),
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: theme.textTheme.titleLarge,
              ),
            ),
            _CountBadge(count: count, color: accent),
          ],
        ),
      ),
    );
  }
}

class _CountBadge extends StatelessWidget {
  const _CountBadge({required this.count, required this.color, this.selected = false});

  final int count;
  final Color color;
  final bool selected;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final active = count > 0;
    return AnimatedContainer(
      duration: AppMotion.fast,
      constraints: const BoxConstraints(minWidth: 32),
      padding: const EdgeInsets.symmetric(horizontal: AppSpace.sm, vertical: AppSpace.xxs),
      decoration: BoxDecoration(
        color: active ? color.withValues(alpha: selected ? 0.28 : 0.16) : Colors.transparent,
        borderRadius: AppRadius.pillAll,
      ),
      child: Text(
        '$count',
        textAlign: TextAlign.center,
        style: theme.textTheme.titleMedium?.copyWith(
          color: active ? color : AppTokens.of(context).textMuted,
          fontFeatures: AppTypography.tabular,
        ),
      ),
    );
  }
}

class _ColumnList extends ConsumerWidget {
  const _ColumnList({required this.column, required this.entries, required this.onRefresh});

  final BoardColumn column;
  final List<BoardEntry> entries;
  final Future<void> Function() onRefresh;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final allBranches = ref.watch(effectiveBoardScopeProvider) == BoardScope.all;
    final branchNames = allBranches ? ref.watch(staffBranchNamesProvider) : const <int, String>{};
    return RefreshIndicator(
      onRefresh: onRefresh,
      child: entries.isEmpty
          ? LayoutBuilder(
              builder: (context, constraints) => SingleChildScrollView(
                physics: const AlwaysScrollableScrollPhysics(),
                child: SizedBox(
                  height: constraints.maxHeight,
                  child: _ColumnEmpty(column: column),
                ),
              ),
            )
          : ListView.separated(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: const EdgeInsetsDirectional.only(bottom: AppSpace.xl),
              itemCount: entries.length,
              separatorBuilder: (_, _) => const SizedBox(height: AppSpace.md),
              itemBuilder: (context, index) {
                final entry = entries[index];
                final order = entry.order;
                return BoardOrderCard(
                  key: ValueKey(order.code),
                  entry: entry,
                  branchName: allBranches ? (order.branch?.name ?? branchNames[order.branchId]) : null,
                  onTap: () => unawaited(showOrderDetailSheet(context, order)),
                  onAccept: () => unawaited(startAccept(context, ref, order)),
                  onAcceptWithTime: () => unawaited(startAcceptWithTime(context, ref, order)),
                  onReject: () => unawaited(startReject(context, ref, order)),
                  onAdvance: (next) => unawaited(startAdvance(context, ref, order, next)),
                  onAssignDriver: () => unawaited(startAssignDriver(context, ref, order)),
                );
              },
            ),
    );
  }
}

class _ColumnEmpty extends StatelessWidget {
  const _ColumnEmpty({required this.column});

  final BoardColumn column;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(AppSpace.xl),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(_iconOf(column), size: 40, color: tokens.textMuted.withValues(alpha: 0.5)),
            const SizedBox(height: AppSpace.md),
            Text(
              column.emptyKey.tr(),
              textAlign: TextAlign.center,
              style: theme.textTheme.bodyLarge?.copyWith(color: tokens.textMuted),
            ),
          ],
        ),
      ),
    );
  }
}

class _PhoneBoard extends StatelessWidget {
  const _PhoneBoard({
    required this.columns,
    required this.selected,
    required this.onSelect,
    required this.onRefresh,
  });

  final Map<BoardColumn, List<BoardEntry>> columns;
  final BoardColumn selected;
  final ValueChanged<BoardColumn> onSelect;
  final Future<void> Function() onRefresh;

  @override
  Widget build(BuildContext context) {
    final tokens = AppTokens.of(context);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Padding(
          padding: const EdgeInsetsDirectional.fromSTEB(
            AppSpace.md,
            AppSpace.md,
            AppSpace.md,
            AppSpace.sm,
          ),
          child: Container(
            padding: const EdgeInsets.all(AppSpace.xs),
            decoration: BoxDecoration(color: tokens.surfaceSunken, borderRadius: AppRadius.lgAll),
            child: Row(
              children: [
                for (final column in BoardColumn.values)
                  Expanded(
                    child: _PhoneTab(
                      column: column,
                      count: columns[column]!.length,
                      selected: column == selected,
                      onTap: () => onSelect(column),
                    ),
                  ),
              ],
            ),
          ),
        ),
        Expanded(
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: AppSpace.md),
            child: AnimatedSwitcher(
              duration: AppMotion.fast,
              switchInCurve: AppMotion.standard,
              switchOutCurve: AppMotion.exit,
              child: KeyedSubtree(
                key: ValueKey(selected),
                child: _ColumnList(
                  column: selected,
                  entries: columns[selected]!,
                  onRefresh: onRefresh,
                ),
              ),
            ),
          ),
        ),
      ],
    );
  }
}

class _PhoneTab extends StatelessWidget {
  const _PhoneTab({
    required this.column,
    required this.count,
    required this.selected,
    required this.onTap,
  });

  final BoardColumn column;
  final int count;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final accent = _accentOf(context, column);
    return Semantics(
      selected: selected,
      button: true,
      label: '${column.labelKey.tr()}: $count',
      excludeSemantics: true,
      child: Material(
        color: selected ? tokens.surfaceRaised : Colors.transparent,
        borderRadius: AppRadius.mdAll,
        elevation: selected ? 1 : 0,
        child: InkWell(
          borderRadius: AppRadius.mdAll,
          onTap: () {
            unawaited(AppHaptics.tap());
            onTap();
          },
          child: SizedBox(
            height: 56,
            child: Column(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                Text(
                  column.labelKey.tr(),
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: theme.textTheme.labelLarge?.copyWith(
                    color: selected ? theme.colorScheme.onSurface : tokens.textMuted,
                  ),
                ),
                const SizedBox(height: AppSpace.xxs),
                _CountBadge(count: count, color: accent, selected: selected),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// Slim bar above the columns: branch controls (busy / pause / close today).
/// Keys the widget tests look for.
abstract final class BoardScreenKeys {
  static const scope = Key('board-scope');
}

class _BoardToolbar extends ConsumerWidget {
  const _BoardToolbar();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tokens = AppTokens.of(context);
    final canShowAll = ref.watch(canShowAllBranchesProvider);
    return ColoredBox(
      color: tokens.surfaceSunken,
      child: Padding(
        padding: const EdgeInsetsDirectional.fromSTEB(
          AppSpace.md,
          AppSpace.xs,
          AppSpace.md,
          0,
        ),
        child: Row(
          children: [
            if (canShowAll)
              const Expanded(
                child: Align(alignment: AlignmentDirectional.centerStart, child: _ScopeToggle()),
              )
            else
              const Spacer(),
            SizedBox.square(
              dimension: 56,
              child: IconButton(
                tooltip: 'restaurant.controls.title'.tr(),
                icon: const Icon(Icons.tune_rounded),
                iconSize: 28,
                onPressed: () => unawaited(showBranchControlsSheet(context)),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// "This branch" or "All branches": every branch the staff member works at,
/// on one board, each card tagged with its branch.
class _ScopeToggle extends ConsumerWidget {
  const _ScopeToggle();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final scope = ref.watch(effectiveBoardScopeProvider);
    final branchCount = ref.watch(staffBranchNamesProvider.select((names) => names.length));
    final branchName = ref.watch(currentBranchProvider.select((branch) => branch?.name)) ?? '';
    return SegmentedButton<BoardScope>(
      key: BoardScreenKeys.scope,
      showSelectedIcon: false,
      style: const ButtonStyle(
        visualDensity: VisualDensity.standard,
        minimumSize: WidgetStatePropertyAll(Size(0, 48)),
      ),
      segments: [
        ButtonSegment(
          value: BoardScope.branch,
          icon: const Icon(Icons.storefront_rounded),
          label: Text(
            branchName.isEmpty ? 'restaurant.board.scope_branch'.tr() : branchName,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
          ),
        ),
        ButtonSegment(
          value: BoardScope.all,
          icon: const Icon(Icons.dashboard_rounded),
          label: Text(
            'restaurant.board.scope_all'.tr(args: ['$branchCount']),
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
          ),
        ),
      ],
      selected: {scope},
      onSelectionChanged: (selection) =>
          unawaited(ref.read(boardScopeProvider.notifier).set(selection.first)),
    );
  }
}

/// The last refresh failed but older data is on screen.
class _StaleStrip extends StatelessWidget {
  const _StaleStrip({required this.message, required this.syncedAt, required this.onRetry});

  final String message;
  final DateTime? syncedAt;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final at = syncedAt;
    final text = at == null
        ? message
        : 'restaurant.board.stale'.tr(args: [DateFormat.Hm().format(at)]);
    return Material(
      color: tokens.warningSoft,
      child: Padding(
        padding: const EdgeInsetsDirectional.fromSTEB(
          AppSpace.lg,
          AppSpace.xs,
          AppSpace.sm,
          AppSpace.xs,
        ),
        child: Row(
          children: [
            Icon(Icons.sync_problem_rounded, color: tokens.warning),
            const SizedBox(width: AppSpace.sm),
            Expanded(
              child: Text(
                text,
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                style: theme.textTheme.bodyMedium?.copyWith(color: tokens.warning),
              ),
            ),
            AppButton(
              label: 'actions.retry'.tr(),
              icon: Icons.refresh_rounded,
              variant: AppButtonVariant.ghost,
              onPressed: onRetry,
            ),
          ],
        ),
      ),
    );
  }
}

class _BoardSkeleton extends StatelessWidget {
  const _BoardSkeleton();

  @override
  Widget build(BuildContext context) {
    return SkeletonScope(
      child: LayoutBuilder(
        builder: (context, constraints) {
          final wide = constraints.maxWidth >= kBoardKanbanBreakpoint;
          final columns = wide ? BoardColumn.values.length : 1;
          return Padding(
            padding: const EdgeInsets.all(AppSpace.md),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                for (var i = 0; i < columns; i++) ...[
                  if (i > 0) const SizedBox(width: AppSpace.md),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        const Skeleton(height: 56, radius: AppRadius.md),
                        const SizedBox(height: AppSpace.md),
                        for (var j = 0; j < (wide ? 2 - i % 2 : 3); j++) ...[
                          const _CardSkeleton(),
                          const SizedBox(height: AppSpace.md),
                        ],
                      ],
                    ),
                  ),
                ],
              ],
            ),
          );
        },
      ),
    );
  }
}

class _CardSkeleton extends StatelessWidget {
  const _CardSkeleton();

  @override
  Widget build(BuildContext context) {
    final tokens = AppTokens.of(context);
    return Container(
      padding: const EdgeInsets.all(AppSpace.lg),
      decoration: BoxDecoration(
        color: tokens.surfaceRaised,
        borderRadius: AppRadius.lgAll,
        border: Border.all(color: tokens.border),
      ),
      child: const Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Skeleton(width: 110, height: 28),
              Spacer(),
              Skeleton(width: 72, height: 26, radius: AppRadius.pill),
            ],
          ),
          SizedBox(height: AppSpace.md),
          Skeleton.line(),
          SizedBox(height: AppSpace.sm),
          Skeleton.line(width: 160),
          SizedBox(height: AppSpace.lg),
          Skeleton(height: 56, radius: AppRadius.md),
        ],
      ),
    );
  }
}
