import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:ui_kit/ui_kit.dart';

import '../accept/accept_row.dart';
import '../accept/kitchen_button.dart';
import '../data/models.dart';
import 'board_columns.dart';
import 'board_state.dart';
import 'board_ticker.dart';
import 'drive_thru_line.dart';
import 'order_summary.dart';
import 'order_timing.dart';

/// Keys the widget tests look for.
abstract final class BoardCardKeys {
  static const timer = Key('board-card-timer');
  static const note = Key('board-card-note');
  static const code = Key('board-card-code');
  static const branch = Key('board-card-branch');
  static const assignDriver = Key('board-card-assign-driver');
}

/// One order on the board: big code, channel and type, items, customer,
/// a live timer (amber at 80% of the predicted prep, red when late),
/// highlighted notes, the driver for delivery orders, the car for
/// drive-thru orders (accent border once it is at the window; brand border
/// when a held order's car set off and it waits to be started), and the
/// column's primary action.
class BoardOrderCard extends StatelessWidget {
  const BoardOrderCard({
    super.key,
    required this.entry,
    this.onTap,
    this.onAccept,
    this.onAcceptWithTime,
    this.onReject,
    this.onAdvance,
    this.onAssignDriver,
    this.branchName,
    this.now,
  });

  final BoardEntry entry;
  final VoidCallback? onTap;
  final VoidCallback? onAccept;

  /// Opens the prep time picker before accepting.
  final VoidCallback? onAcceptWithTime;
  final VoidCallback? onReject;

  /// Moves the order to the given next status (start preparing, ready, handed over).
  final ValueChanged<OrderStatus>? onAdvance;

  /// Opens the driver picker for a delivery still waiting for a driver.
  final VoidCallback? onAssignDriver;

  /// The order's branch, on the "All branches" board; null on one branch's.
  final String? branchName;

  /// Fixed time for tests; otherwise the shared [BoardTicker].
  final DateTime? now;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final tokens = AppTokens.of(context);
    final order = entry.order;
    final time = now ?? BoardTicker.nowOf(context);
    final urgency = urgencyOf(order, time, skew: entry.skew);
    final elapsed = elapsedSincePlaced(order, time, skew: entry.skew);
    final waiting = order.status.awaitsAcceptance;
    // A car at the window outranks a late timer: someone has to walk out now.
    final carAtWindow = order.isCarAtWindow;
    final driveThru = order.driveThru;
    // A held order whose car set off: the kitchen should start it now.
    final startNow = order.startsNow;

    final (Color border, double width) = switch (urgency) {
      _ when carAtWindow => (scheme.secondary, 2.5),
      OrderUrgency.late => (tokens.danger, 2.0),
      _ when waiting || startNow => (scheme.primary, 2.0),
      OrderUrgency.atRisk => (tokens.warning.withValues(alpha: 0.7), 1.5),
      OrderUrgency.onTrack => (tokens.border, 1.0),
    };

    final firstName = customerFirstName(order);
    final note = order.notes;

    return AnimatedContainer(
      duration: AppMotion.base,
      curve: AppMotion.standard,
      decoration: BoxDecoration(
        color: carAtWindow
            ? Color.alphaBlend(scheme.secondary.withValues(alpha: 0.08), tokens.surfaceRaised)
            : tokens.surfaceRaised,
        borderRadius: AppRadius.lgAll,
        border: Border.all(color: border, width: width),
        boxShadow: waiting || carAtWindow || startNow ? AppShadows.md : AppShadows.sm,
      ),
      child: Material(
        type: MaterialType.transparency,
        child: InkWell(
          onTap: onTap,
          borderRadius: AppRadius.lgAll,
          child: Padding(
            padding: const EdgeInsetsDirectional.all(AppSpace.lg),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              mainAxisSize: MainAxisSize.min,
              children: [
                if (branchName case final name? when name.isNotEmpty) ...[
                  _BranchTag(name: name),
                  const SizedBox(height: AppSpace.sm),
                ],
                Row(
                  crossAxisAlignment: CrossAxisAlignment.center,
                  children: [
                    Expanded(
                      child: Text(
                        order.code,
                        key: BoardCardKeys.code,
                        maxLines: 1,
                        overflow: TextOverflow.fade,
                        softWrap: false,
                        style: theme.textTheme.headlineMedium?.copyWith(
                          fontWeight: FontWeight.w800,
                          letterSpacing: 0.5,
                          fontFeatures: AppTypography.tabular,
                        ),
                      ),
                    ),
                    const SizedBox(width: AppSpace.sm),
                    _TimerBadge(elapsed: elapsed, urgency: urgency),
                  ],
                ),
                const SizedBox(height: AppSpace.sm),
                Wrap(
                  spacing: AppSpace.sm,
                  runSpacing: AppSpace.xs,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  children: [
                    _IconTag(
                      icon: channelIcon(order.channel),
                      label: channelLabelKey(order.channel).tr(),
                    ),
                    _IconTag(icon: typeIcon(order.type), label: typeLabelKey(order.type).tr()),
                    if (firstName != null)
                      Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Icon(Icons.person_rounded, size: 18, color: tokens.textMuted),
                          const SizedBox(width: AppSpace.xs),
                          Text(
                            firstName,
                            style: theme.textTheme.bodyLarge?.copyWith(color: tokens.textMuted),
                          ),
                        ],
                      ),
                    if (order.customer?.ordersCount == 1)
                      StatusChip(
                        label: 'restaurant.board.first_order'.tr(),
                        tone: StatusTone.brand,
                        icon: Icons.auto_awesome_rounded,
                      ),
                    if (entry.pendingSync)
                      StatusChip(
                        label: 'restaurant.board.pending_sync'.tr(),
                        tone: StatusTone.warning,
                        icon: Icons.cloud_upload_rounded,
                      ),
                  ],
                ),
                if (driveThru != null) ...[
                  const SizedBox(height: AppSpace.md),
                  DriveThruLine(driveThru: driveThru, hold: DriveThruHold.of(order)),
                ],
                const SizedBox(height: AppSpace.md),
                Text(
                  itemsSummary(order.items),
                  maxLines: 4,
                  overflow: TextOverflow.ellipsis,
                  style: theme.textTheme.titleMedium?.copyWith(height: 1.45),
                ),
                if (note != null) ...[
                  const SizedBox(height: AppSpace.md),
                  OrderNoteBanner(key: BoardCardKeys.note, note: note),
                ],
                // Drive-thru shows its car above instead of who collects it.
                if (!order.isDriveThru &&
                    (entry.column == BoardColumn.ready || entry.column == BoardColumn.out)) ...[
                  const SizedBox(height: AppSpace.md),
                  Row(
                    children: [
                      Expanded(child: DriverLine(order: order)),
                      if (onAssignDriver != null && order.canAssignDriver) ...[
                        const SizedBox(width: AppSpace.sm),
                        TextButton.icon(
                          key: BoardCardKeys.assignDriver,
                          onPressed: onAssignDriver,
                          icon: const Icon(Icons.person_add_alt_1_rounded, size: 20),
                          label: Text('restaurant.assign.open_short'.tr()),
                          style: TextButton.styleFrom(minimumSize: const Size(0, 44)),
                        ),
                      ],
                    ],
                  ),
                ],
                ..._actions(context, order),
              ],
            ),
          ),
        ),
      ),
    );
  }

  List<Widget> _actions(BuildContext context, Order order) {
    if (order.status.awaitsAcceptance) {
      if (onAccept == null && onReject == null) return const [];
      return [
        const SizedBox(height: AppSpace.lg),
        AcceptRow(
          order: order,
          onAccept: onAccept,
          onReject: onReject,
          onChooseTime: onAcceptWithTime,
        ),
      ];
    }

    final next = nextKitchenStatus(order);
    final advance = onAdvance;
    if (next == null || advance == null) return const [];
    final (String label, IconData icon, KitchenButtonTone tone) = switch (next) {
      OrderStatus.preparing => (
        'restaurant.board.actions.start_preparing'.tr(),
        Icons.local_fire_department_rounded,
        KitchenButtonTone.neutral,
      ),
      OrderStatus.ready => (
        'restaurant.board.actions.ready'.tr(),
        Icons.check_circle_rounded,
        KitchenButtonTone.success,
      ),
      _ when order.isDriveThru => (
        'restaurant.drive_thru.hand_to_car'.tr(),
        Icons.drive_eta_rounded,
        KitchenButtonTone.primary,
      ),
      _ => (
        'restaurant.board.actions.handed_over'.tr(),
        Icons.handshake_rounded,
        KitchenButtonTone.primary,
      ),
    };
    return [
      const SizedBox(height: AppSpace.lg),
      KitchenButton(
        label: label,
        icon: icon,
        tone: tone,
        height: 64,
        dense: true,
        onPressed: () => advance(next),
      ),
    ];
  }
}

/// Small icon chip with a screen-reader label (channel, order type).
/// Which branch the order is for, on the "All branches" board.
class _BranchTag extends StatelessWidget {
  const _BranchTag({required this.name});

  final String name;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    return Align(
      alignment: AlignmentDirectional.centerStart,
      child: Container(
        key: BoardCardKeys.branch,
        padding: const EdgeInsetsDirectional.fromSTEB(AppSpace.sm, AppSpace.xxs, AppSpace.md, AppSpace.xxs),
        decoration: BoxDecoration(
          color: scheme.primary.withValues(alpha: 0.10),
          borderRadius: AppRadius.pillAll,
        ),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(Icons.storefront_rounded, size: 18, color: scheme.primary),
            const SizedBox(width: AppSpace.xs),
            Flexible(
              child: Text(
                name,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: theme.textTheme.labelLarge?.copyWith(
                  color: scheme.primary,
                  fontWeight: FontWeight.w700,
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _IconTag extends StatelessWidget {
  const _IconTag({required this.icon, required this.label});

  final IconData icon;
  final String label;

  @override
  Widget build(BuildContext context) {
    final tokens = AppTokens.of(context);
    return Tooltip(
      message: label,
      child: Semantics(
        label: label,
        excludeSemantics: true,
        child: Container(
          padding: const EdgeInsetsDirectional.all(AppSpace.xs + AppSpace.xxs),
          decoration: BoxDecoration(color: tokens.surfaceSunken, borderRadius: AppRadius.smAll),
          child: Icon(icon, size: 20, color: tokens.textMuted),
        ),
      ),
    );
  }
}

class _TimerBadge extends StatelessWidget {
  const _TimerBadge({required this.elapsed, required this.urgency});

  final Duration elapsed;
  final OrderUrgency urgency;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final (Color fg, Color bg) = switch (urgency) {
      OrderUrgency.onTrack => (tokens.textMuted, tokens.surfaceSunken),
      OrderUrgency.atRisk => (tokens.warning, tokens.warningSoft),
      OrderUrgency.late => (tokens.danger, tokens.dangerSoft),
    };
    final text = OrderCard.formatElapsed(elapsed);
    final stateLabel = switch (urgency) {
      OrderUrgency.onTrack => '',
      OrderUrgency.atRisk => 'restaurant.board.timer.at_risk'.tr(),
      OrderUrgency.late => 'restaurant.board.timer.late'.tr(),
    };

    return Semantics(
      label: '${'restaurant.board.timer.elapsed'.tr()} $text $stateLabel'.trim(),
      excludeSemantics: true,
      child: AnimatedContainer(
        duration: AppMotion.base,
        padding: const EdgeInsets.symmetric(
          horizontal: AppSpace.sm + AppSpace.xxs,
          vertical: AppSpace.xs,
        ),
        decoration: BoxDecoration(color: bg, borderRadius: AppRadius.pillAll),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(
              urgency == OrderUrgency.late ? Icons.alarm_rounded : Icons.schedule_rounded,
              size: 18,
              color: fg,
            ),
            const SizedBox(width: AppSpace.xs),
            Text(
              text,
              key: BoardCardKeys.timer,
              style: theme.textTheme.titleMedium?.copyWith(
                color: fg,
                fontWeight: FontWeight.w700,
                fontFeatures: AppTypography.tabular,
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Customer notes: accent background and an icon, so the kitchen can't miss them.
class OrderNoteBanner extends StatelessWidget {
  const OrderNoteBanner({super.key, required this.note, this.large = false});

  final String note;
  final bool large;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    return Semantics(
      label: '${'restaurant.board.note'.tr()}: $note',
      excludeSemantics: true,
      child: Container(
        padding: const EdgeInsetsDirectional.fromSTEB(
          AppSpace.md,
          AppSpace.sm,
          AppSpace.md,
          AppSpace.sm,
        ),
        decoration: BoxDecoration(
          color: tokens.warningSoft,
          borderRadius: AppRadius.mdAll,
        ),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Icon(Icons.sticky_note_2_rounded, size: large ? 24 : 20, color: tokens.warning),
            const SizedBox(width: AppSpace.sm),
            Expanded(
              child: Text(
                note,
                style: (large ? theme.textTheme.titleMedium : theme.textTheme.bodyLarge)
                    ?.copyWith(fontWeight: FontWeight.w700),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Ready and out-for-delivery orders: who is collecting it.
class DriverLine extends StatelessWidget {
  const DriverLine({super.key, required this.order});

  final Order order;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final driver = order.driver;

    if (order.isCollected) {
      return _line(
        theme,
        icon: order.isDriveThru ? Icons.directions_car_rounded : Icons.storefront_rounded,
        color: tokens.info,
        text: 'restaurant.board.pickup_waiting'.tr(),
      );
    }
    if (driver == null) {
      return _line(
        theme,
        icon: Icons.hourglass_top_rounded,
        color: tokens.textMuted,
        text: 'restaurant.board.waiting_for_driver'.tr(),
      );
    }
    final eta = driver.etaToBranchMin;
    final atBranch = order.status == OrderStatus.driverAtBranch;
    final String? detail;
    if (atBranch) {
      detail = 'restaurant.board.driver_here'.tr();
    } else if (order.status == OrderStatus.ready || order.status == OrderStatus.driverAssigned) {
      if (eta == null) {
        detail = null;
      } else if (eta <= 0) {
        detail = 'restaurant.board.driver_arriving'.tr();
      } else {
        detail = 'restaurant.board.driver_eta'.tr(args: ['$eta']);
      }
    } else {
      detail = order.status.labelKey.tr();
    }
    return _line(
      theme,
      icon: Icons.two_wheeler_rounded,
      color: atBranch ? tokens.success : tokens.info,
      text: driver.name,
      detail: detail,
    );
  }

  Widget _line(
    ThemeData theme, {
    required IconData icon,
    required Color color,
    required String text,
    String? detail,
  }) {
    return Row(
      children: [
        Icon(icon, size: 22, color: color),
        const SizedBox(width: AppSpace.sm),
        Flexible(
          child: Text(
            text,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: theme.textTheme.titleSmall?.copyWith(color: color),
          ),
        ),
        if (detail != null) ...[
          const SizedBox(width: AppSpace.sm),
          Flexible(
            child: Text(
              '· $detail',
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: theme.textTheme.bodyMedium,
            ),
          ),
        ],
      ],
    );
  }
}
