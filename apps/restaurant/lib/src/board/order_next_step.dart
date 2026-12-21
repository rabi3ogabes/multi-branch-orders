import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:ui_kit/ui_kit.dart';

import '../accept/kitchen_button.dart';
import '../data/models.dart';
import 'board_columns.dart';

/// Statuses a branch may cancel from. A new order is rejected instead; once
/// a driver has it, the driver flow decides.
const Set<OrderStatus> cancellableStatuses = {
  OrderStatus.accepted,
  OrderStatus.preparing,
  OrderStatus.ready,
};

/// The kitchen's buttons for one order, as on the web branch board:
/// accept or reject a new order; start preparing, ready, handed over; and a
/// quieter "Cancel order" under them. Draws nothing when the order has no
/// step left for the kitchen.
///
/// Pure: the caller runs the flows (sheets, the API, the board).
class OrderNextStep extends StatelessWidget {
  const OrderNextStep({
    super.key,
    required this.order,
    required this.onAccept,
    required this.onReject,
    required this.onAdvance,
    required this.onCancel,
    this.busy = false,
  });

  final Order order;
  final VoidCallback onAccept;
  final VoidCallback onReject;
  final ValueChanged<OrderStatus> onAdvance;
  final VoidCallback onCancel;

  /// A move is on its way: buttons wait.
  final bool busy;

  static const acceptKey = Key('next-step-accept');
  static const rejectKey = Key('next-step-reject');
  static const advanceKey = Key('next-step-advance');
  static const cancelKey = Key('next-step-cancel');

  /// Whether [order] has anything for the kitchen to press.
  static bool hasStep(Order order) =>
      order.status.awaitsAcceptance ||
      nextKitchenStatus(order) != null ||
      cancellableStatuses.contains(order.status);

  @override
  Widget build(BuildContext context) {
    if (!hasStep(order)) return const SizedBox.shrink();
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final next = nextKitchenStatus(order);

    return Container(
      padding: const EdgeInsets.all(AppSpace.lg),
      decoration: BoxDecoration(
        color: tokens.surfaceSunken,
        borderRadius: AppRadius.lgAll,
        border: Border.all(color: tokens.border),
      ),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(
            'restaurant.board.next_step'.tr(),
            style: theme.textTheme.labelLarge?.copyWith(
              color: tokens.textMuted,
              fontWeight: FontWeight.w800,
              letterSpacing: 0.6,
            ),
          ),
          const SizedBox(height: AppSpace.md),
          if (order.status.awaitsAcceptance)
            Row(
              children: [
                Expanded(
                  flex: 2,
                  child: KitchenButton(
                    key: rejectKey,
                    label: 'restaurant.accept.reject'.tr(),
                    icon: Icons.close_rounded,
                    tone: KitchenButtonTone.dangerOutline,
                    dense: true,
                    onPressed: busy ? null : onReject,
                  ),
                ),
                const SizedBox(width: AppSpace.sm),
                Expanded(
                  flex: 3,
                  child: KitchenButton(
                    key: acceptKey,
                    label: 'restaurant.accept.accept'.tr(),
                    icon: Icons.check_rounded,
                    tone: KitchenButtonTone.success,
                    dense: true,
                    isLoading: busy,
                    onPressed: busy ? null : onAccept,
                  ),
                ),
              ],
            )
          else if (next != null)
            _AdvanceButton(order: order, next: next, busy: busy, onAdvance: onAdvance),
          if (cancellableStatuses.contains(order.status)) ...[
            const SizedBox(height: AppSpace.sm),
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: TextButton.icon(
                key: cancelKey,
                onPressed: busy ? null : onCancel,
                icon: const Icon(Icons.block_rounded, size: 18),
                label: Text('restaurant.board.actions.cancel'.tr()),
                style: TextButton.styleFrom(
                  foregroundColor: tokens.danger,
                  minimumSize: const Size(48, 48),
                ),
              ),
            ),
          ],
        ],
      ),
    );
  }
}

class _AdvanceButton extends StatelessWidget {
  const _AdvanceButton({
    required this.order,
    required this.next,
    required this.busy,
    required this.onAdvance,
  });

  final Order order;
  final OrderStatus next;
  final bool busy;
  final ValueChanged<OrderStatus> onAdvance;

  @override
  Widget build(BuildContext context) {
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
    return KitchenButton(
      key: OrderNextStep.advanceKey,
      label: label,
      icon: icon,
      tone: tone,
      dense: true,
      isLoading: busy,
      onPressed: busy ? null : () => onAdvance(next),
    );
  }
}
