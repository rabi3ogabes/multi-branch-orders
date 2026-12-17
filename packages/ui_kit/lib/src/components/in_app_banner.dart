import 'package:flutter/material.dart';

import '../theme/app_tokens.dart';
import '../tokens/app_dimens.dart';

/// A floating card for something that just happened while the app is open
/// (an order update). Tap it to open what it is about; the close button
/// dismisses it. Place it near the top edge, e.g. with [InAppBannerSlot].
class InAppBanner extends StatelessWidget {
  const InAppBanner({
    super.key,
    required this.title,
    required this.dismissLabel,
    this.message,
    this.icon = Icons.notifications_active_rounded,
    this.onTap,
    this.onDismiss,
  });

  final String title;
  final String? message;
  final IconData icon;

  /// Accessible label of the close button.
  final String dismissLabel;
  final VoidCallback? onTap;
  final VoidCallback? onDismiss;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final tokens = AppTokens.of(context);
    final text = message;

    return Semantics(
      liveRegion: true,
      container: true,
      child: ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: 560),
        child: DecoratedBox(
          decoration: const BoxDecoration(borderRadius: AppRadius.lgAll, boxShadow: AppShadows.lg),
          child: Material(
            color: tokens.surfaceRaised,
            shape: RoundedRectangleBorder(
              borderRadius: AppRadius.lgAll,
              side: BorderSide(color: tokens.border),
            ),
            clipBehavior: Clip.antiAlias,
            child: InkWell(
              onTap: onTap,
              child: Padding(
                padding: const EdgeInsetsDirectional.fromSTEB(
                  AppSpace.md,
                  AppSpace.md,
                  AppSpace.xs,
                  AppSpace.md,
                ),
                child: Row(
                  children: [
                    DecoratedBox(
                      decoration: BoxDecoration(
                        color: scheme.primary.withValues(alpha: 0.12),
                        shape: BoxShape.circle,
                      ),
                      child: SizedBox.square(
                        dimension: 40,
                        child: Icon(icon, size: 20, color: scheme.primary),
                      ),
                    ),
                    const SizedBox(width: AppSpace.md),
                    Expanded(
                      child: Column(
                        mainAxisSize: MainAxisSize.min,
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            title,
                            maxLines: 2,
                            overflow: TextOverflow.ellipsis,
                            style: theme.textTheme.titleSmall,
                          ),
                          if (text != null) ...[
                            const SizedBox(height: AppSpace.xxs),
                            Text(
                              text,
                              maxLines: 2,
                              overflow: TextOverflow.ellipsis,
                              style: theme.textTheme.bodySmall?.copyWith(color: tokens.textMuted),
                            ),
                          ],
                        ],
                      ),
                    ),
                    if (onDismiss != null)
                      Semantics(
                        button: true,
                        label: dismissLabel,
                        excludeSemantics: true,
                        child: IconButton(
                          onPressed: onDismiss,
                          constraints: const BoxConstraints(minWidth: 48, minHeight: 48),
                          icon: Icon(Icons.close_rounded, size: 20, color: tokens.textMuted),
                        ),
                      ),
                  ],
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// Shows [banner] (or nothing) at the top of the screen, dropping it in and
/// fading it out with the standard motion. Instant when "reduce motion" is
/// on. Give each banner its own key so a new one replaces the old.
class InAppBannerSlot extends StatelessWidget {
  const InAppBannerSlot({super.key, required this.banner});

  final Widget? banner;

  @override
  Widget build(BuildContext context) {
    final reduceMotion = MediaQuery.disableAnimationsOf(context);
    return SafeArea(
      bottom: false,
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: AppSpace.md, vertical: AppSpace.sm),
        child: Align(
          alignment: Alignment.topCenter,
          child: AnimatedSwitcher(
            duration: reduceMotion ? Duration.zero : AppMotion.base,
            switchInCurve: AppMotion.standard,
            switchOutCurve: AppMotion.exit,
            transitionBuilder: (child, animation) => FadeTransition(
              opacity: animation,
              child: SlideTransition(
                position: Tween<Offset>(
                  begin: const Offset(0, -0.35),
                  end: Offset.zero,
                ).animate(animation),
                child: child,
              ),
            ),
            child: banner ?? const SizedBox.shrink(),
          ),
        ),
      ),
    );
  }
}
