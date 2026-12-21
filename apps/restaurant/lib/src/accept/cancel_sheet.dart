import 'dart:async';

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/models.dart';
import 'kitchen_button.dart';
import 'reject_sheet.dart';

/// Opens the cancel sheet for an order the branch had accepted. Returns the
/// chosen reason, or null when dismissed.
Future<CancelReason?> showCancelSheet(BuildContext context, Order order) {
  return showAppSheet<CancelReason>(
    context,
    title: 'restaurant.cancel.title'.tr(args: [order.code]),
    builder: (_) => const CancelSheet(),
  );
}

/// A required reason, then a destructive confirm: the customer is told at
/// once and the order can't come back.
class CancelSheet extends StatefulWidget {
  const CancelSheet({super.key});

  /// The confirm button, for tests.
  static const confirmKey = Key('cancel-sheet-confirm');

  @override
  State<CancelSheet> createState() => _CancelSheetState();
}

class _CancelSheetState extends State<CancelSheet> {
  CancelReason? _reason;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final reason = _reason;

    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(
          'restaurant.cancel.hint'.tr(),
          style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
        ),
        const SizedBox(height: AppSpace.lg),
        Flexible(
          child: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final option in CancelReason.values) ...[
                  ReasonTile(
                    label: option.labelKey.tr(),
                    selected: option == reason,
                    onTap: () {
                      unawaited(AppHaptics.tap());
                      setState(() => _reason = option);
                    },
                  ),
                  const SizedBox(height: AppSpace.sm),
                ],
              ],
            ),
          ),
        ),
        const SizedBox(height: AppSpace.md),
        KitchenButton(
          key: CancelSheet.confirmKey,
          label: reason == null ? 'restaurant.cancel.pick'.tr() : 'restaurant.cancel.confirm'.tr(),
          icon: Icons.block_rounded,
          tone: KitchenButtonTone.danger,
          onPressed: reason == null ? null : () => Navigator.of(context).pop(reason),
        ),
      ],
    );
  }
}
