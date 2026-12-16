import 'package:flutter/material.dart';

import '../theme/app_tokens.dart';
import '../tokens/app_dimens.dart';
import '../tokens/app_typography.dart';

/// How late an order is compared to its promise.
enum OrderUrgency { onTrack, atRisk, late }

/// Presentational order card used on the kitchen board and in history lists.
///
/// The card holds no data model. Apps map their own order entity to these
/// fields, so the design system stays independent of the API.
class OrderCard extends StatelessWidget {
  const OrderCard({
    super.key,
    required this.code,
    required this.itemsSummary,
    required this.elapsed,
    this.promise,
    this.channelLabel,
    this.channelIcon,
    this.note,
    this.status,
    this.footer,
    this.onTap,
    this.highlighted = false,
  });

  /// Short human code, e.g. `A-1042`.
  final String code;

  /// e.g. `2× Classic Burger · 1× Fries · 1× Cola`.
  final String itemsSummary;

  /// Time since the order was placed (or entered its current stage).
  final Duration elapsed;

  /// Target time for the current stage. Drives the timer colour.
  final Duration? promise;

  final String? channelLabel;
  final IconData? channelIcon;

  /// Customer notes. Always highlighted, because the kitchen must not miss them.
  final String? note;

  /// Usually a [StatusChip].
  final Widget? status;

  /// Extra row, e.g. assigned driver + ETA, or action buttons.
  final Widget? footer;

  final VoidCallback? onTap;

  /// Brand-coloured outline for a new order that still needs attention.
  final bool highlighted;

  /// The three-step colour rule for timers. Kept public so tests and the
  /// board's sorting logic share one definition.
  static OrderUrgency urgencyOf(Duration elapsed, Duration? promise) {
    if (promise == null || promise.inSeconds <= 0) return OrderUrgency.onTrack;
    final ratio = elapsed.inSeconds / promise.inSeconds;
    if (ratio >= 1) return OrderUrgency.late;
    if (ratio >= 0.75) return OrderUrgency.atRisk;
    return OrderUrgency.onTrack;
  }

  static String formatElapsed(Duration d) {
    final totalMinutes = d.inMinutes;
    final seconds = (d.inSeconds % 60).toString().padLeft(2, '0');
    if (totalMinutes >= 60) {
      final hours = d.inHours;
      final minutes = (totalMinutes % 60).toString().padLeft(2, '0');
      return '$hours:$minutes:$seconds';
    }
    return '${totalMinutes.toString().padLeft(2, '0')}:$seconds';
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final scheme = theme.colorScheme;

    final urgency = urgencyOf(elapsed, promise);
    final timerColor = switch (urgency) {
      OrderUrgency.onTrack => tokens.textMuted,
      OrderUrgency.atRisk => tokens.warning,
      OrderUrgency.late => tokens.danger,
    };

    final borderColor = highlighted
        ? scheme.primary
        : urgency == OrderUrgency.late
        ? tokens.danger.withValues(alpha: 0.6)
        : tokens.border.withValues(alpha: 0.7);

    return AnimatedContainer(
      duration: AppMotion.base,
      curve: AppMotion.standard,
      decoration: BoxDecoration(
        color: tokens.surfaceRaised,
        borderRadius: AppRadius.lgAll,
        border: Border.all(color: borderColor, width: highlighted ? 2 : 1),
        boxShadow: highlighted ? AppShadows.md : AppShadows.sm,
      ),
      child: Material(
        type: MaterialType.transparency,
        child: InkWell(
          onTap: onTap,
          borderRadius: AppRadius.lgAll,
          child: Padding(
            padding: const EdgeInsets.all(AppSpace.lg),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              mainAxisSize: MainAxisSize.min,
              children: [
                Row(
                  children: [
                    Text(
                      code,
                      style: theme.textTheme.titleLarge?.copyWith(
                        fontFeatures: AppTypography.tabular,
                      ),
                    ),
                    if (channelIcon != null || channelLabel != null) ...[
                      const SizedBox(width: AppSpace.sm),
                      _ChannelTag(icon: channelIcon, label: channelLabel),
                    ],
                    const Spacer(),
                    Semantics(
                      label: 'elapsed ${formatElapsed(elapsed)}',
                      excludeSemantics: true,
                      child: Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Icon(Icons.schedule_rounded, size: 16, color: timerColor),
                          const SizedBox(width: AppSpace.xs),
                          Text(
                            formatElapsed(elapsed),
                            style: theme.textTheme.titleMedium?.copyWith(
                              color: timerColor,
                              fontFeatures: AppTypography.tabular,
                            ),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: AppSpace.sm),
                Text(
                  itemsSummary,
                  maxLines: 3,
                  overflow: TextOverflow.ellipsis,
                  style: theme.textTheme.bodyLarge,
                ),
                if (note != null && note!.trim().isNotEmpty) ...[
                  const SizedBox(height: AppSpace.md),
                  Container(
                    padding: const EdgeInsets.symmetric(
                      horizontal: AppSpace.md,
                      vertical: AppSpace.sm,
                    ),
                    decoration: BoxDecoration(
                      color: tokens.warningSoft,
                      borderRadius: AppRadius.mdAll,
                    ),
                    child: Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Icon(Icons.sticky_note_2_rounded, size: 18, color: tokens.warning),
                        const SizedBox(width: AppSpace.sm),
                        Expanded(
                          child: Text(
                            note!,
                            style: theme.textTheme.bodyMedium?.copyWith(
                              fontWeight: FontWeight.w600,
                            ),
                          ),
                        ),
                      ],
                    ),
                  ),
                ],
                if (status != null || footer != null) ...[
                  const SizedBox(height: AppSpace.md),
                  Row(
                    children: [
                      ?status,
                      if (status != null && footer != null) const SizedBox(width: AppSpace.sm),
                      if (footer != null) Expanded(child: footer!),
                    ],
                  ),
                ],
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _ChannelTag extends StatelessWidget {
  const _ChannelTag({this.icon, this.label});

  final IconData? icon;
  final String? label;

  @override
  Widget build(BuildContext context) {
    final tokens = AppTokens.of(context);
    final style = Theme.of(context).textTheme.labelSmall;
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: AppSpace.sm, vertical: AppSpace.xxs),
      decoration: BoxDecoration(color: tokens.surfaceSunken, borderRadius: AppRadius.smAll),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          if (icon != null) Icon(icon, size: 13, color: tokens.textMuted),
          if (icon != null && label != null) const SizedBox(width: AppSpace.xs),
          if (label != null) Text(label!, style: style),
        ],
      ),
    );
  }
}
