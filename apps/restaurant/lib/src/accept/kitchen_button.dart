import 'dart:async';

import 'package:flutter/material.dart';
import 'package:ui_kit/ui_kit.dart';

enum KitchenButtonTone { primary, success, danger, dangerOutline, neutral }

/// The big decision button of the kitchen (Accept, Reject, Ready). Taller
/// than `AppButton.kitchen` (72 dp by default) for wet or gloved hands.
class KitchenButton extends StatelessWidget {
  const KitchenButton({
    super.key,
    required this.label,
    required this.onPressed,
    this.icon,
    this.tone = KitchenButtonTone.primary,
    this.height = 72,
    this.isLoading = false,
    this.dense = false,
  });

  final String label;
  final VoidCallback? onPressed;
  final IconData? icon;
  final KitchenButtonTone tone;
  final double height;
  final bool isLoading;

  /// Smaller text for card-sized buttons.
  final bool dense;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final tokens = AppTokens.of(context);

    final (Color bg, Color fg, BorderSide side) = switch (tone) {
      KitchenButtonTone.primary => (scheme.primary, scheme.onPrimary, BorderSide.none),
      KitchenButtonTone.success => (tokens.success, tokens.onSuccess, BorderSide.none),
      KitchenButtonTone.danger => (tokens.danger, tokens.onDanger, BorderSide.none),
      KitchenButtonTone.dangerOutline => (
        tokens.dangerSoft,
        tokens.danger,
        BorderSide(color: tokens.danger.withValues(alpha: 0.5), width: 1.5),
      ),
      KitchenButtonTone.neutral => (
        tokens.surfaceSunken,
        scheme.onSurface,
        BorderSide(color: tokens.border),
      ),
    };
    final textStyle = (dense ? theme.textTheme.titleMedium : theme.textTheme.titleLarge)
        ?.copyWith(color: fg, fontWeight: FontWeight.w700);
    final disabled = onPressed == null;

    return Semantics(
      button: true,
      enabled: !disabled && !isLoading,
      label: label,
      excludeSemantics: true,
      child: SizedBox(
        height: height,
        child: TextButton(
          onPressed: disabled || isLoading ? null : _handlePressed,
          style: TextButton.styleFrom(
            backgroundColor: bg,
            foregroundColor: fg,
            disabledBackgroundColor: isLoading ? bg : tokens.surfaceSunken,
            disabledForegroundColor: isLoading ? fg : tokens.textMuted,
            side: side,
            minimumSize: Size(height, height),
            padding: const EdgeInsets.symmetric(horizontal: AppSpace.lg),
            shape: const RoundedRectangleBorder(borderRadius: AppRadius.lgAll),
            textStyle: textStyle,
            animationDuration: AppMotion.fast,
          ),
          child: AnimatedSwitcher(
            duration: AppMotion.fast,
            switchInCurve: AppMotion.standard,
            switchOutCurve: AppMotion.exit,
            child: isLoading
                ? SizedBox.square(
                    key: const ValueKey('loading'),
                    dimension: 24,
                    child: CircularProgressIndicator(strokeWidth: 2.6, color: fg),
                  )
                : Row(
                    key: const ValueKey('label'),
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      if (icon != null) ...[
                        Icon(icon, size: dense ? 22 : 28),
                        const SizedBox(width: AppSpace.sm),
                      ],
                      Flexible(
                        child: Text(
                          label,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: textStyle,
                        ),
                      ),
                    ],
                  ),
          ),
        ),
      ),
    );
  }

  void _handlePressed() {
    unawaited(AppHaptics.tap());
    onPressed?.call();
  }
}
