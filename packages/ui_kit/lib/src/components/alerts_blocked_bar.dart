import 'package:flutter/material.dart';

import '../theme/app_tokens.dart';
import '../tokens/app_dimens.dart';
import 'app_button.dart';

/// A red bar that says this phone blocks the app's notifications, with the
/// way to allow them. It can't be put off: a new order or a new trip would
/// make no sound. It goes away by itself once [visible] is false.
class AlertsBlockedBar extends StatelessWidget {
  const AlertsBlockedBar({
    super.key,
    required this.visible,
    required this.title,
    required this.message,
    required this.actionLabel,
    required this.onAction,
  });

  /// Below this width the bar keeps to the title and its button.
  static const double _roomy = 480;

  final bool visible;

  /// What is wrong: "Notifications are blocked".
  final String title;

  /// What it costs: "New orders won't ring while the app is closed."
  final String message;

  /// The button that opens the phone's settings.
  final String actionLabel;
  final VoidCallback onAction;

  @override
  Widget build(BuildContext context) => AnimatedSize(
    duration: AppMotion.base,
    curve: AppMotion.standard,
    alignment: AlignmentDirectional.topCenter,
    child: visible ? _bar(context) : const SizedBox(width: double.infinity),
  );

  Widget _bar(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);

    return Semantics(
      liveRegion: true,
      container: true,
      child: ColoredBox(
        color: tokens.danger,
        child: Padding(
          padding: const EdgeInsetsDirectional.symmetric(
            horizontal: AppSpace.lg,
            vertical: AppSpace.sm,
          ),
          child: LayoutBuilder(
            builder: (context, constraints) {
              final roomy = constraints.maxWidth >= _roomy;
              return Row(
                children: [
                  if (roomy) ...[
                    Icon(Icons.notifications_off_rounded, size: 24, color: tokens.onDanger),
                    const SizedBox(width: AppSpace.md),
                  ],
                  Expanded(
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          title,
                          maxLines: 2,
                          overflow: TextOverflow.ellipsis,
                          style: theme.textTheme.titleSmall?.copyWith(color: tokens.onDanger),
                        ),
                        if (roomy)
                          Text(
                            message,
                            maxLines: 2,
                            overflow: TextOverflow.ellipsis,
                            style: theme.textTheme.bodySmall?.copyWith(color: tokens.onDanger),
                          ),
                      ],
                    ),
                  ),
                  const SizedBox(width: AppSpace.sm),
                  // A long label in large text leaves room for the title.
                  ConstrainedBox(
                    constraints: BoxConstraints(maxWidth: constraints.maxWidth * 0.6),
                    child: AppButton(
                      label: actionLabel,
                      variant: AppButtonVariant.secondary,
                      onPressed: onAction,
                    ),
                  ),
                ],
              );
            },
          ),
        ),
      ),
    );
  }
}
