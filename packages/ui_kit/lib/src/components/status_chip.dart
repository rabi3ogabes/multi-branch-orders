import 'package:flutter/material.dart';

import '../theme/app_tokens.dart';
import '../tokens/app_dimens.dart';

enum StatusTone { neutral, brand, info, success, warning, danger }

/// A compact status pill (order status, driver state, branch open/busy).
///
/// Set [live] for states that are actively progressing. A soft pulsing dot
/// then shows that the state is live, not historical.
class StatusChip extends StatelessWidget {
  const StatusChip({
    super.key,
    required this.label,
    this.tone = StatusTone.neutral,
    this.icon,
    this.live = false,
    this.large = false,
  });

  final String label;
  final StatusTone tone;
  final IconData? icon;
  final bool live;
  final bool large;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final scheme = theme.colorScheme;

    final (Color fg, Color bg) = switch (tone) {
      StatusTone.neutral => (scheme.onSurfaceVariant, tokens.surfaceSunken),
      StatusTone.brand => (scheme.primary, scheme.primary.withValues(alpha: 0.12)),
      StatusTone.info => (tokens.info, tokens.infoSoft),
      StatusTone.success => (tokens.success, tokens.successSoft),
      StatusTone.warning => (tokens.warning, tokens.warningSoft),
      StatusTone.danger => (tokens.danger, tokens.dangerSoft),
    };

    return Semantics(
      label: label,
      excludeSemantics: true,
      child: Container(
        padding: EdgeInsets.symmetric(
          horizontal: large ? AppSpace.md : AppSpace.sm + AppSpace.xxs,
          vertical: large ? AppSpace.sm : AppSpace.xs,
        ),
        decoration: BoxDecoration(color: bg, borderRadius: AppRadius.pillAll),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            if (live) ...[
              _PulseDot(color: fg),
              const SizedBox(width: AppSpace.sm - 2),
            ] else if (icon != null) ...[
              Icon(icon, size: large ? 16 : 14, color: fg),
              const SizedBox(width: AppSpace.xs),
            ],
            // A long label (or a narrow card) ends in an ellipsis instead of
            // overflowing.
            Flexible(
              child: Text(
                label,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: (large ? theme.textTheme.labelLarge : theme.textTheme.labelMedium)
                    ?.copyWith(color: fg),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _PulseDot extends StatefulWidget {
  const _PulseDot({required this.color});

  final Color color;

  @override
  State<_PulseDot> createState() => _PulseDotState();
}

class _PulseDotState extends State<_PulseDot> with SingleTickerProviderStateMixin {
  late final AnimationController _controller = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 1400),
  );

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    // Respect the OS "reduce motion" setting.
    if (MediaQuery.disableAnimationsOf(context)) {
      _controller.stop();
    } else if (!_controller.isAnimating) {
      _controller.repeat();
    }
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return SizedBox.square(
      dimension: 8,
      child: AnimatedBuilder(
        animation: _controller,
        builder: (context, _) {
          final t = _controller.value;
          return Stack(
            alignment: Alignment.center,
            clipBehavior: Clip.none,
            children: [
              Transform.scale(
                scale: 1 + t * 1.4,
                child: DecoratedBox(
                  decoration: BoxDecoration(
                    shape: BoxShape.circle,
                    color: widget.color.withValues(alpha: (1 - t) * 0.35),
                  ),
                  child: const SizedBox.square(dimension: 8),
                ),
              ),
              DecoratedBox(
                decoration: BoxDecoration(shape: BoxShape.circle, color: widget.color),
                child: const SizedBox.square(dimension: 8),
              ),
            ],
          );
        },
      ),
    );
  }
}
