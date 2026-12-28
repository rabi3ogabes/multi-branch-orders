import 'package:flutter/material.dart';

import '../theme/app_tokens.dart';
import '../tokens/app_dimens.dart';
import 'app_button.dart';

/// A slim bar that offers a newer version of the app, with a way to put it
/// off. It sits above the content and never blocks it: a kitchen in the
/// middle of an order updates when it can.
class UpdateBar extends StatelessWidget {
  const UpdateBar({
    super.key,
    required this.visible,
    required this.title,
    required this.message,
    required this.updateLabel,
    required this.laterLabel,
    required this.onUpdate,
    required this.onLater,
  });

  /// Below this width the bar keeps to the title and its buttons.
  static const double _roomy = 480;

  final bool visible;
  final String title;
  final String message;
  final String updateLabel;

  /// Accessible label of the close button.
  final String laterLabel;
  final VoidCallback onUpdate;
  final VoidCallback onLater;

  @override
  Widget build(BuildContext context) => AnimatedSize(
    duration: AppMotion.base,
    curve: AppMotion.standard,
    alignment: AlignmentDirectional.topCenter,
    child: visible ? _bar(context) : const SizedBox(width: double.infinity),
  );

  Widget _bar(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final tokens = AppTokens.of(context);

    return Semantics(
      liveRegion: true,
      container: true,
      child: DecoratedBox(
        decoration: BoxDecoration(
          color: tokens.surfaceRaised,
          border: Border(bottom: BorderSide(color: tokens.border)),
        ),
        child: Padding(
          padding: const EdgeInsetsDirectional.fromSTEB(
            AppSpace.lg,
            AppSpace.sm,
            AppSpace.xs,
            AppSpace.sm,
          ),
          child: LayoutBuilder(
            builder: (context, constraints) {
              final roomy = constraints.maxWidth >= _roomy;
              return Row(
                children: [
                  if (roomy) ...[
                    DecoratedBox(
                      decoration: BoxDecoration(
                        color: scheme.primary.withValues(alpha: 0.12),
                        shape: BoxShape.circle,
                      ),
                      child: SizedBox.square(
                        dimension: 40,
                        child: Icon(Icons.system_update_rounded, size: 20, color: scheme.primary),
                      ),
                    ),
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
                          style: theme.textTheme.titleSmall,
                        ),
                        if (roomy)
                          Text(
                            message,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: theme.textTheme.bodySmall?.copyWith(color: tokens.textMuted),
                          ),
                      ],
                    ),
                  ),
                  const SizedBox(width: AppSpace.sm),
                  AppButton(label: updateLabel, onPressed: onUpdate),
                  Semantics(
                    button: true,
                    label: laterLabel,
                    excludeSemantics: true,
                    onTap: onLater,
                    child: IconButton(
                      onPressed: onLater,
                      constraints: const BoxConstraints(
                        minWidth: AppTouch.min,
                        minHeight: AppTouch.min,
                      ),
                      icon: Icon(Icons.close_rounded, size: 20, color: tokens.textMuted),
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
