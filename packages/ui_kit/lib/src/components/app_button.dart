import 'dart:async';

import 'package:flutter/material.dart';

import '../theme/app_tokens.dart';
import '../theme/fresh_style.dart';
import '../tokens/app_dimens.dart';
import '../utils/app_haptics.dart';

enum AppButtonVariant { primary, secondary, ghost, destructive }

enum AppButtonSize {
  /// 48dp: default in-app actions.
  regular,

  /// 56dp: primary call to action on a screen.
  large,

  /// 64dp: kitchen tablets and driver one-hand use.
  kitchen,
}

/// The single button component for every app.
///
/// While [isLoading] is true the button keeps its size and colour, shows a
/// spinner and ignores taps. This stops double submits without layout jumps.
class AppButton extends StatelessWidget {
  const AppButton({
    super.key,
    required this.label,
    required this.onPressed,
    this.icon,
    this.variant = AppButtonVariant.primary,
    this.size = AppButtonSize.regular,
    this.isLoading = false,
    this.expand = false,
  });

  final String label;
  final VoidCallback? onPressed;
  final IconData? icon;
  final AppButtonVariant variant;
  final AppButtonSize size;
  final bool isLoading;
  final bool expand;

  double get _height => switch (size) {
    AppButtonSize.regular => AppTouch.min,
    AppButtonSize.large => 56,
    AppButtonSize.kitchen => AppTouch.kitchen,
  };

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final tokens = AppTokens.of(context);

    final (Color bg, Color fg, BorderSide side) = switch (variant) {
      AppButtonVariant.primary => (scheme.primary, scheme.onPrimary, BorderSide.none),
      AppButtonVariant.secondary => (
        tokens.surfaceRaised,
        scheme.onSurface,
        BorderSide(color: tokens.border),
      ),
      AppButtonVariant.ghost => (Colors.transparent, scheme.primary, BorderSide.none),
      AppButtonVariant.destructive => (tokens.danger, tokens.onDanger, BorderSide.none),
    };

    final textStyle = (size == AppButtonSize.regular
            ? theme.textTheme.labelLarge
            : theme.textTheme.titleMedium)
        ?.copyWith(color: fg);

    final content = AnimatedSwitcher(
      duration: AppMotion.fast,
      switchInCurve: AppMotion.standard,
      switchOutCurve: AppMotion.exit,
      child: isLoading
          ? SizedBox.square(
              key: const ValueKey('loading'),
              dimension: 22,
              child: CircularProgressIndicator(strokeWidth: 2.4, color: fg),
            )
          : Row(
              key: const ValueKey('label'),
              mainAxisSize: MainAxisSize.min,
              children: [
                if (icon != null) ...[
                  Icon(icon, size: size == AppButtonSize.regular ? 20 : 24),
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
    );

    final disabled = onPressed == null;

    return Semantics(
      button: true,
      enabled: !disabled && !isLoading,
      label: label,
      excludeSemantics: true,
      child: AbsorbPointer(
        absorbing: isLoading,
        child: SizedBox(
          height: _height,
          width: expand ? double.infinity : null,
          child: TextButton(
            onPressed: disabled ? null : _handlePressed,
            style: TextButton.styleFrom(
              backgroundColor: bg,
              foregroundColor: fg,
              disabledBackgroundColor: variant == AppButtonVariant.ghost
                  ? Colors.transparent
                  : tokens.surfaceSunken,
              disabledForegroundColor: tokens.textMuted,
              side: side,
              minimumSize: Size(_height, _height),
              padding: EdgeInsets.symmetric(
                horizontal: size == AppButtonSize.regular ? AppSpace.lg : AppSpace.xl,
              ),
              // The customer app's fresh look uses pill buttons.
              shape: FreshStyle.maybeOf(context) != null
                  ? const StadiumBorder()
                  : const RoundedRectangleBorder(borderRadius: AppRadius.mdAll),
              textStyle: textStyle,
              animationDuration: AppMotion.fast,
            ),
            child: content,
          ),
        ),
      ),
    );
  }

  void _handlePressed() {
    if (isLoading) return;
    unawaited(AppHaptics.tap());
    onPressed?.call();
  }
}
