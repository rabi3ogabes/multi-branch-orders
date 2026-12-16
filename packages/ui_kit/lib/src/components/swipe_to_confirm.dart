import 'dart:async';

import 'package:flutter/material.dart';

import '../theme/app_theme.dart';
import '../theme/app_tokens.dart';
import '../tokens/app_dimens.dart';
import '../utils/app_haptics.dart';

enum _SwipePhase { idle, confirming, done }

/// A slide-to-confirm control for actions that must not happen by accident
/// (Picked up, Delivered, Collect cash).
///
/// - Works left to right, and right to left in Arabic.
/// - Shows a spinner while [onConfirmed] runs and a check when it completes.
///   If [onConfirmed] throws, the thumb slides back and the error is reported
///   to [FlutterError.onError].
/// - Screen readers get a plain button action (double tap) instead of a swipe.
/// - Resets by itself when [label] changes, so the driver app can reuse one
///   instance for each step of a trip.
class SwipeToConfirm extends StatefulWidget {
  const SwipeToConfirm({
    super.key,
    required this.label,
    required this.onConfirmed,
    this.icon = Icons.arrow_forward_rounded,
    this.enabled = true,
    this.height = AppTouch.kitchen,
    this.color,
  });

  final String label;
  final Future<void> Function() onConfirmed;
  final IconData icon;
  final bool enabled;
  final double height;

  /// Track fill colour. Defaults to the brand primary.
  final Color? color;

  @override
  State<SwipeToConfirm> createState() => _SwipeToConfirmState();
}

class _SwipeToConfirmState extends State<SwipeToConfirm>
    with SingleTickerProviderStateMixin {
  static const double _inset = 4;
  static const double _confirmThreshold = 0.85;
  static const double _flingVelocity = 1100;

  late final AnimationController _progress = AnimationController(
    vsync: this,
    duration: AppMotion.base,
  );

  _SwipePhase _phase = _SwipePhase.idle;
  double _maxDrag = 1;

  bool get _interactive => widget.enabled && _phase == _SwipePhase.idle;

  @override
  void didUpdateWidget(SwipeToConfirm oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.label != widget.label) {
      _phase = _SwipePhase.idle;
      _progress.value = 0;
    }
  }

  @override
  void dispose() {
    _progress.dispose();
    super.dispose();
  }

  double _directional(double delta) =>
      Directionality.of(context) == TextDirection.rtl ? -delta : delta;

  void _onDragUpdate(DragUpdateDetails details) {
    if (!_interactive) return;
    final delta = _directional(details.primaryDelta ?? 0);
    _progress.value = (_progress.value + delta / _maxDrag).clamp(0.0, 1.0);
  }

  void _onDragEnd(DragEndDetails details) {
    if (!_interactive) return;
    final velocity = _directional(details.primaryVelocity ?? 0);
    final flung = velocity > _flingVelocity && _progress.value > 0.4;
    if (_progress.value >= _confirmThreshold || flung) {
      unawaited(_confirm());
    } else {
      unawaited(_progress.animateBack(0, curve: AppMotion.spring));
    }
  }

  Future<void> _confirm() async {
    if (!_interactive) return;
    setState(() => _phase = _SwipePhase.confirming);
    unawaited(AppHaptics.success());
    await _progress.animateTo(1, curve: AppMotion.standard);

    try {
      await widget.onConfirmed();
      if (!mounted) return;
      setState(() => _phase = _SwipePhase.done);
    } on Object catch (error, stack) {
      FlutterError.reportError(
        FlutterErrorDetails(
          exception: error,
          stack: stack,
          library: 'ui_kit',
          context: ErrorDescription('while running SwipeToConfirm.onConfirmed'),
        ),
      );
      if (!mounted) return;
      unawaited(AppHaptics.error());
      setState(() => _phase = _SwipePhase.idle);
      await _progress.animateBack(0, curve: AppMotion.spring);
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final fill = widget.color ?? theme.colorScheme.primary;
    final onFill = AppTheme.onColor(fill);
    final thumbSize = widget.height - _inset * 2;
    final disabled = !widget.enabled;

    return Semantics(
      button: true,
      enabled: _interactive,
      label: widget.label,
      onTap: _interactive ? () => unawaited(_confirm()) : null,
      excludeSemantics: true,
      child: LayoutBuilder(
        builder: (context, constraints) {
          _maxDrag = (constraints.maxWidth - thumbSize - _inset * 2).clamp(1.0, double.infinity);

          return GestureDetector(
            behavior: HitTestBehavior.opaque,
            onHorizontalDragUpdate: _onDragUpdate,
            onHorizontalDragEnd: _onDragEnd,
            child: AnimatedBuilder(
              animation: _progress,
              builder: (context, _) {
                final p = _progress.value;
                return Container(
                  height: widget.height,
                  decoration: BoxDecoration(
                    color: disabled ? tokens.surfaceSunken : fill.withValues(alpha: 0.12),
                    borderRadius: AppRadius.pillAll,
                  ),
                  child: Stack(
                    children: [
                      // Filled portion that follows the thumb.
                      PositionedDirectional(
                        start: 0,
                        top: 0,
                        bottom: 0,
                        width: thumbSize + _inset * 2 + p * _maxDrag,
                        child: DecoratedBox(
                          decoration: BoxDecoration(
                            color: disabled ? tokens.border : fill,
                            borderRadius: AppRadius.pillAll,
                          ),
                        ),
                      ),
                      // Label fades out as the swipe progresses.
                      Positioned.fill(
                        child: Padding(
                          padding: EdgeInsetsDirectional.only(
                            start: thumbSize + AppSpace.lg,
                            end: AppSpace.lg,
                          ),
                          child: Center(
                            child: Opacity(
                              opacity: (1 - p * 1.6).clamp(0.0, 1.0),
                              child: Text(
                                widget.label,
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: theme.textTheme.titleMedium?.copyWith(
                                  color: disabled ? tokens.textMuted : fill,
                                ),
                              ),
                            ),
                          ),
                        ),
                      ),
                      PositionedDirectional(
                        start: _inset + p * _maxDrag,
                        top: _inset,
                        child: _Thumb(
                          size: thumbSize,
                          phase: _phase,
                          icon: widget.icon,
                          iconColor: disabled ? tokens.textMuted : fill,
                          background: disabled ? tokens.surfaceRaised : onFill,
                        ),
                      ),
                    ],
                  ),
                );
              },
            ),
          );
        },
      ),
    );
  }
}

class _Thumb extends StatelessWidget {
  const _Thumb({
    required this.size,
    required this.phase,
    required this.icon,
    required this.iconColor,
    required this.background,
  });

  final double size;
  final _SwipePhase phase;
  final IconData icon;
  final Color iconColor;
  final Color background;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: size,
      height: size,
      decoration: BoxDecoration(
        color: background,
        shape: BoxShape.circle,
        boxShadow: AppShadows.sm,
      ),
      child: AnimatedSwitcher(
        duration: AppMotion.fast,
        transitionBuilder: (child, animation) =>
            ScaleTransition(scale: animation, child: child),
        child: switch (phase) {
          _SwipePhase.idle => Icon(icon, key: const ValueKey('idle'), color: iconColor),
          _SwipePhase.confirming => SizedBox.square(
            key: const ValueKey('busy'),
            dimension: size * 0.4,
            child: CircularProgressIndicator(strokeWidth: 2.4, color: iconColor),
          ),
          _SwipePhase.done => Icon(
            Icons.check_rounded,
            key: const ValueKey('done'),
            color: iconColor,
          ),
        },
      ),
    );
  }
}
