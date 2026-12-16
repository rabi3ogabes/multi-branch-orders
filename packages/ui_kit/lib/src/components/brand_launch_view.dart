import 'package:flutter/material.dart';

import '../theme/app_theme.dart';
import '../theme/app_tokens.dart';
import '../tokens/app_dimens.dart';
import 'app_button.dart';
import 'status_chip.dart';

enum LaunchStatus { checking, ok, down }

/// First screen of every app: brand mark, name, tagline and a live server
/// status. Entrance is a short staggered fade-up. With "reduce motion" on,
/// it appears instantly.
class BrandLaunchView extends StatelessWidget {
  const BrandLaunchView({
    super.key,
    required this.appName,
    required this.tagline,
    required this.icon,
    required this.status,
    required this.statusLabel,
    required this.retryLabel,
    required this.onRetry,
    required this.languageLabel,
    required this.onToggleLanguage,
    this.version,
  });

  final String appName;
  final String tagline;
  final IconData icon;
  final LaunchStatus status;
  final String statusLabel;
  final String retryLabel;
  final VoidCallback onRetry;
  final String languageLabel;
  final VoidCallback onToggleLanguage;
  final String? version;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final tokens = AppTokens.of(context);
    final reduceMotion = MediaQuery.disableAnimationsOf(context);

    Widget reveal(int index, Widget child) {
      if (reduceMotion) return child;
      return TweenAnimationBuilder<double>(
        tween: Tween(begin: 0, end: 1),
        duration: AppMotion.emphasis + Duration(milliseconds: 80 * index),
        curve: AppMotion.standard,
        builder: (context, t, child) => Opacity(
          opacity: t,
          child: Transform.translate(offset: Offset(0, 12 * (1 - t)), child: child),
        ),
        child: child,
      );
    }

    final (StatusTone tone, IconData? statusIcon) = switch (status) {
      LaunchStatus.checking => (StatusTone.neutral, null),
      LaunchStatus.ok => (StatusTone.success, Icons.check_circle_rounded),
      LaunchStatus.down => (StatusTone.danger, Icons.error_rounded),
    };

    return Scaffold(
      body: SafeArea(
        child: Stack(
          children: [
            PositionedDirectional(
              top: AppSpace.sm,
              end: AppSpace.sm,
              child: TextButton.icon(
                onPressed: onToggleLanguage,
                icon: const Icon(Icons.translate_rounded, size: 18),
                label: Text(languageLabel),
              ),
            ),
            Center(
              child: Padding(
                padding: const EdgeInsets.all(AppSpace.xl),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    reveal(
                      0,
                      Container(
                        width: 96,
                        height: 96,
                        decoration: BoxDecoration(
                          gradient: LinearGradient(
                            begin: AlignmentDirectional.topStart,
                            end: AlignmentDirectional.bottomEnd,
                            colors: [
                              scheme.primary,
                              Color.lerp(scheme.primary, scheme.secondary, 0.35)!,
                            ],
                          ),
                          borderRadius: AppRadius.xlAll,
                          boxShadow: AppShadows.lg,
                        ),
                        child: Icon(icon, size: 44, color: AppTheme.onColor(scheme.primary)),
                      ),
                    ),
                    const SizedBox(height: AppSpace.xl),
                    reveal(1, Text(appName, style: theme.textTheme.displaySmall)),
                    const SizedBox(height: AppSpace.sm),
                    reveal(
                      2,
                      Text(
                        tagline,
                        textAlign: TextAlign.center,
                        style: theme.textTheme.titleMedium?.copyWith(
                          color: tokens.textMuted,
                          fontWeight: FontWeight.w500,
                        ),
                      ),
                    ),
                    const SizedBox(height: AppSpace.xxl),
                    reveal(
                      3,
                      AnimatedSwitcher(
                        duration: AppMotion.base,
                        child: Column(
                          key: ValueKey(status),
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            StatusChip(
                              label: statusLabel,
                              tone: tone,
                              icon: statusIcon,
                              live: status == LaunchStatus.checking,
                              large: true,
                            ),
                            if (status == LaunchStatus.down) ...[
                              const SizedBox(height: AppSpace.md),
                              AppButton(
                                label: retryLabel,
                                icon: Icons.refresh_rounded,
                                variant: AppButtonVariant.ghost,
                                onPressed: onRetry,
                              ),
                            ],
                          ],
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ),
            if (version != null)
              Positioned(
                left: 0,
                right: 0,
                bottom: AppSpace.lg,
                child: Text(
                  version!,
                  textAlign: TextAlign.center,
                  style: theme.textTheme.bodySmall,
                ),
              ),
          ],
        ),
      ),
    );
  }
}
