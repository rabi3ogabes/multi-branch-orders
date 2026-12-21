import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/models.dart';
import 'kitchen_button.dart';
import 'prep_time.dart';

/// A new order's buttons: Reject · the prep time · Accept.
///
/// Accept takes the suggested prep time in one tap; the time between them
/// shows which, and opens the picker for a kitchen that wants another.
class AcceptRow extends StatelessWidget {
  const AcceptRow({
    super.key,
    required this.order,
    required this.onAccept,
    required this.onReject,
    this.onChooseTime,
    this.height = 72,
    this.busy = false,
    this.acceptKey,
    this.rejectKey,
  });

  final Order order;
  final VoidCallback? onAccept;
  final VoidCallback? onReject;

  /// Opens the prep time picker; null hides the time.
  final VoidCallback? onChooseTime;
  final double height;
  final bool busy;
  final Key? acceptKey;
  final Key? rejectKey;

  static const timeKey = Key('accept-row-time');

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final minutes = initialPrepMinutes(order);
    final chooseTime = onChooseTime;

    return Row(
      children: [
        Expanded(
          flex: 2,
          child: KitchenButton(
            key: rejectKey,
            label: 'restaurant.accept.reject'.tr(),
            icon: Icons.close_rounded,
            tone: KitchenButtonTone.dangerOutline,
            height: height,
            dense: true,
            onPressed: busy ? null : onReject,
          ),
        ),
        const SizedBox(width: AppSpace.sm),
        if (chooseTime != null) ...[
          Semantics(
            button: true,
            label: 'restaurant.accept.change_time'.tr(args: ['$minutes']),
            excludeSemantics: true,
            child: SizedBox(
              width: height + 8,
              height: height,
              child: OutlinedButton(
                key: timeKey,
                onPressed: busy ? null : chooseTime,
                style: OutlinedButton.styleFrom(
                  padding: EdgeInsets.zero,
                  foregroundColor: tokens.success,
                  side: BorderSide(color: tokens.success.withValues(alpha: 0.5)),
                  shape: const RoundedRectangleBorder(borderRadius: AppRadius.lgAll),
                ),
                child: Column(
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: [
                    const Icon(Icons.timer_outlined, size: 20),
                    const SizedBox(height: AppSpace.xxs),
                    Text(
                      'restaurant.accept.minutes_short'.tr(args: ['$minutes']),
                      maxLines: 1,
                      style: theme.textTheme.labelLarge?.copyWith(
                        fontWeight: FontWeight.w800,
                        fontFeatures: AppTypography.tabular,
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ),
          const SizedBox(width: AppSpace.sm),
        ],
        Expanded(
          flex: 3,
          child: KitchenButton(
            key: acceptKey,
            label: 'restaurant.accept.accept'.tr(),
            icon: Icons.check_rounded,
            tone: KitchenButtonTone.success,
            height: height,
            dense: true,
            isLoading: busy,
            onPressed: busy ? null : onAccept,
          ),
        ),
      ],
    );
  }
}
