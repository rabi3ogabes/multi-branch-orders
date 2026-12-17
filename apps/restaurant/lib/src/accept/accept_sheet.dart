import 'dart:async';

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:ui_kit/ui_kit.dart';

import '../board/order_summary.dart';
import '../data/models.dart';
import 'kitchen_button.dart';
import 'prep_time.dart';

/// Opens the accept sheet for [order]. Returns the chosen prep minutes, or
/// null when dismissed.
Future<int?> showAcceptSheet(BuildContext context, Order order) {
  return showAppSheet<int>(
    context,
    title: 'restaurant.accept.title'.tr(args: [order.code]),
    builder: (_) => AcceptSheet(order: order),
  );
}

/// Prep time prefilled from the AI prediction, ±5 / ±10 chips, one big
/// confirm.
class AcceptSheet extends StatefulWidget {
  const AcceptSheet({super.key, required this.order});

  final Order order;

  @override
  State<AcceptSheet> createState() => _AcceptSheetState();
}

class _AcceptSheetState extends State<AcceptSheet> {
  late int _minutes = initialPrepMinutes(widget.order);

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final order = widget.order;

    return SingleChildScrollView(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Icon(typeIcon(order.type), color: tokens.textMuted),
              const SizedBox(width: AppSpace.sm),
              Expanded(
                child: Text(
                  itemsSummary(order.items),
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  style: theme.textTheme.bodyLarge,
                ),
              ),
              const SizedBox(width: AppSpace.md),
              MoneyText(
                order.money.total,
                currency: order.money.currency,
                style: theme.textTheme.titleMedium,
              ),
            ],
          ),
          const SizedBox(height: AppSpace.xl),
          PrepTimePicker(
            minutes: _minutes,
            predicted: order.timing.predictedPrepMin,
            onChanged: (value) => setState(() => _minutes = value),
          ),
          const SizedBox(height: AppSpace.xl),
          KitchenButton(
            label: 'restaurant.accept.confirm'.tr(args: ['$_minutes']),
            icon: Icons.check_rounded,
            tone: KitchenButtonTone.success,
            height: 76,
            onPressed: () => Navigator.of(context).pop(_minutes),
          ),
        ],
      ),
    );
  }
}

/// Big prep-time readout with the −10 −5 +5 +10 chips. Shared by the accept
/// sheet and the alarm takeover.
class PrepTimePicker extends StatelessWidget {
  const PrepTimePicker({
    super.key,
    required this.minutes,
    required this.onChanged,
    this.predicted,
    this.compact = false,
  });

  final int minutes;
  final ValueChanged<int> onChanged;

  /// The AI prediction, shown as a hint when the value differs.
  final int? predicted;

  /// Smaller readout for tight layouts.
  final bool compact;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final numberStyle = (compact ? theme.textTheme.displaySmall : theme.textTheme.displayMedium)
        ?.copyWith(fontWeight: FontWeight.w800, fontFeatures: AppTypography.tabular);
    final hint = predicted == null
        ? 'restaurant.accept.prep_default'.tr()
        : 'restaurant.accept.prep_predicted'.tr(args: ['${clampPrepMinutes(predicted!)}']);

    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(
          'restaurant.accept.prep_label'.tr(),
          textAlign: TextAlign.center,
          style: theme.textTheme.titleSmall?.copyWith(color: tokens.textMuted),
        ),
        const SizedBox(height: AppSpace.xs),
        Semantics(
          liveRegion: true,
          label: 'restaurant.accept.minutes'.tr(args: ['$minutes']),
          excludeSemantics: true,
          child: Row(
            mainAxisAlignment: MainAxisAlignment.center,
            crossAxisAlignment: CrossAxisAlignment.baseline,
            textBaseline: TextBaseline.alphabetic,
            children: [
              AnimatedSwitcher(
                duration: AppMotion.fast,
                transitionBuilder: (child, animation) =>
                    FadeTransition(opacity: animation, child: child),
                child: Text('$minutes', key: ValueKey(minutes), style: numberStyle),
              ),
              const SizedBox(width: AppSpace.sm),
              Text(
                'restaurant.accept.min'.tr(),
                style: theme.textTheme.titleLarge?.copyWith(color: tokens.textMuted),
              ),
            ],
          ),
        ),
        Text(
          hint,
          textAlign: TextAlign.center,
          style: theme.textTheme.bodySmall,
        ),
        const SizedBox(height: AppSpace.lg),
        Row(
          children: [
            for (final (index, delta) in kPrepChipDeltas.indexed) ...[
              if (index > 0) const SizedBox(width: AppSpace.sm),
              Expanded(
                child: _DeltaChip(
                  delta: delta,
                  onPressed: canApplyPrepDelta(minutes, delta)
                      ? () => onChanged(applyPrepDelta(minutes, delta))
                      : null,
                ),
              ),
            ],
          ],
        ),
      ],
    );
  }
}

class _DeltaChip extends StatelessWidget {
  const _DeltaChip({required this.delta, required this.onPressed});

  final int delta;
  final VoidCallback? onPressed;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final scheme = theme.colorScheme;
    return Semantics(
      button: true,
      label: 'restaurant.accept.delta'.tr(args: [prepDeltaLabel(delta)]),
      excludeSemantics: true,
      child: SizedBox(
        height: 60,
        child: TextButton(
          onPressed: onPressed == null
              ? null
              : () {
                  unawaited(AppHaptics.tap());
                  onPressed!();
                },
          style: TextButton.styleFrom(
            backgroundColor: tokens.surfaceSunken,
            foregroundColor: scheme.onSurface,
            disabledForegroundColor: tokens.textMuted.withValues(alpha: 0.5),
            side: BorderSide(color: tokens.border),
            shape: const RoundedRectangleBorder(borderRadius: AppRadius.mdAll),
            textStyle: theme.textTheme.titleLarge?.copyWith(fontFeatures: AppTypography.tabular),
          ),
          child: Text(prepDeltaLabel(delta)),
        ),
      ),
    );
  }
}
