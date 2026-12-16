import 'dart:async';
import 'dart:math' as math;

import 'package:flutter/material.dart';

import '../theme/app_tokens.dart';
import '../tokens/app_typography.dart';
import '../utils/app_haptics.dart';

/// Circular countdown for time-boxed decisions: driver offers, order
/// acceptance.
///
/// Pass [startedAt] (from the server) so a ring opened late still shows the
/// real time left. The ring turns to the warning colour in the last third,
/// gives a haptic tick in the last 5 seconds, and calls [onCompleted] once
/// at zero.
class CountdownRing extends StatefulWidget {
  const CountdownRing({
    super.key,
    required this.total,
    this.startedAt,
    this.onCompleted,
    this.size = 72,
    this.strokeWidth = 6,
    this.clock = DateTime.now,
  });

  final Duration total;
  final DateTime? startedAt;
  final VoidCallback? onCompleted;
  final double size;
  final double strokeWidth;

  /// Injectable for tests.
  final DateTime Function() clock;

  @override
  State<CountdownRing> createState() => _CountdownRingState();
}

class _CountdownRingState extends State<CountdownRing>
    with SingleTickerProviderStateMixin {
  late final AnimationController _controller = AnimationController(
    vsync: this,
    duration: widget.total,
  );

  int _lastTickSecond = -1;
  bool _completed = false;

  @override
  void initState() {
    super.initState();
    _controller
      ..addListener(_onTick)
      ..addStatusListener((status) {
        if (status == AnimationStatus.completed) _complete();
      });
    _start();
  }

  @override
  void didUpdateWidget(CountdownRing oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.total != widget.total || oldWidget.startedAt != widget.startedAt) {
      _controller.duration = widget.total;
      _completed = false;
      _lastTickSecond = -1;
      _start();
    }
  }

  void _start() {
    final totalMs = widget.total.inMilliseconds;
    if (totalMs <= 0) {
      _controller.value = 1;
      _complete();
      return;
    }
    final elapsedMs = widget.startedAt == null
        ? 0
        : widget.clock().difference(widget.startedAt!).inMilliseconds;
    final from = (elapsedMs / totalMs).clamp(0.0, 1.0);
    _controller.value = from;
    if (from >= 1) {
      _complete();
    } else {
      unawaited(_controller.forward(from: from));
    }
  }

  void _onTick() {
    final remaining = _remainingSeconds;
    if (remaining <= 5 && remaining > 0 && remaining != _lastTickSecond) {
      _lastTickSecond = remaining;
      unawaited(AppHaptics.tap());
    }
  }

  void _complete() {
    if (_completed) return;
    _completed = true;
    // May be reached from initState/didUpdateWidget; defer so the callback
    // can safely call setState.
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) widget.onCompleted?.call();
    });
  }

  int get _remainingSeconds =>
      (widget.total.inMilliseconds * (1 - _controller.value) / 1000).ceil();

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);

    return Semantics(
      liveRegion: true,
      child: AnimatedBuilder(
        animation: _controller,
        builder: (context, _) {
          final remainingFraction = 1 - _controller.value;
          final color = remainingFraction <= 1 / 3 ? tokens.warning : theme.colorScheme.primary;
          return SizedBox.square(
            dimension: widget.size,
            child: CustomPaint(
              painter: _RingPainter(
                fraction: remainingFraction,
                color: color,
                track: tokens.surfaceSunken,
                strokeWidth: widget.strokeWidth,
              ),
              child: Center(
                child: Text(
                  '$_remainingSeconds',
                  semanticsLabel: '$_remainingSeconds seconds left',
                  style: theme.textTheme.titleLarge?.copyWith(
                    color: color,
                    fontFeatures: AppTypography.tabular,
                  ),
                ),
              ),
            ),
          );
        },
      ),
    );
  }
}

class _RingPainter extends CustomPainter {
  _RingPainter({
    required this.fraction,
    required this.color,
    required this.track,
    required this.strokeWidth,
  });

  final double fraction;
  final Color color;
  final Color track;
  final double strokeWidth;

  @override
  void paint(Canvas canvas, Size size) {
    final rect = Offset.zero & size;
    final arcRect = rect.deflate(strokeWidth / 2);
    final base = Paint()
      ..color = track
      ..style = PaintingStyle.stroke
      ..strokeWidth = strokeWidth;
    final progress = Paint()
      ..color = color
      ..style = PaintingStyle.stroke
      ..strokeCap = StrokeCap.round
      ..strokeWidth = strokeWidth;

    canvas.drawArc(arcRect, 0, math.pi * 2, false, base);
    if (fraction > 0) {
      canvas.drawArc(arcRect, -math.pi / 2, math.pi * 2 * fraction, false, progress);
    }
  }

  @override
  bool shouldRepaint(_RingPainter old) =>
      old.fraction != fraction || old.color != color || old.track != track;
}
