import 'dart:async';

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/models.dart';
import 'kitchen_button.dart';

/// Opens the reject sheet for [order]. Returns the chosen reason, or null
/// when dismissed.
Future<RejectReason?> showRejectSheet(BuildContext context, Order order) {
  return showAppSheet<RejectReason>(
    context,
    title: 'restaurant.accept.reject_title'.tr(args: [order.code]),
    builder: (_) => const RejectSheet(),
  );
}

/// A required reason, then a destructive confirm.
class RejectSheet extends StatefulWidget {
  const RejectSheet({super.key});

  @override
  State<RejectSheet> createState() => _RejectSheetState();
}

class _RejectSheetState extends State<RejectSheet> {
  RejectReason? _reason;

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
          'restaurant.accept.reject_hint'.tr(),
          style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
        ),
        const SizedBox(height: AppSpace.lg),
        Flexible(
          child: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final option in RejectReason.values) ...[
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
          label: reason == null
              ? 'restaurant.accept.reject_pick'.tr()
              : 'restaurant.accept.reject_confirm'.tr(),
          icon: Icons.block_rounded,
          tone: KitchenButtonTone.danger,
          onPressed: reason == null ? null : () => Navigator.of(context).pop(reason),
        ),
      ],
    );
  }
}

/// One reason in a reject or cancel sheet: a large radio row.
class ReasonTile extends StatelessWidget {
  const ReasonTile({
    super.key,
    required this.label,
    required this.selected,
    required this.onTap,
  });

  final String label;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    return Semantics(
      inMutuallyExclusiveGroup: true,
      checked: selected,
      button: true,
      label: label,
      excludeSemantics: true,
      child: Material(
        color: selected ? tokens.dangerSoft : tokens.surfaceSunken,
        shape: RoundedRectangleBorder(
          borderRadius: AppRadius.mdAll,
          side: BorderSide(
            color: selected ? tokens.danger : tokens.border,
            width: selected ? 2 : 1,
          ),
        ),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onTap,
          child: ConstrainedBox(
            constraints: const BoxConstraints(minHeight: 60),
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: AppSpace.lg),
              child: Row(
                children: [
                  Icon(
                    selected ? Icons.radio_button_checked_rounded : Icons.radio_button_off_rounded,
                    color: selected ? tokens.danger : tokens.textMuted,
                  ),
                  const SizedBox(width: AppSpace.md),
                  Expanded(child: Text(label, style: theme.textTheme.titleMedium)),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}
