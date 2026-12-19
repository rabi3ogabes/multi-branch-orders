import 'dart:math' as math;

import 'package:flutter/widgets.dart';

import 'motion.dart';

/// A ring of dots thrown out from the centre as [progress] runs from 0 to
/// 1, shrinking and fading as they go: a heart filling, a check landing.
class BurstPainter extends CustomPainter {
  const BurstPainter({
    required this.progress,
    required this.color,
    this.count = 8,
    this.from = 0.32,
    this.to = 0.9,
    this.dot = 3,
  });

  final double progress;
  final Color color;
  final int count;

  /// Where the dots start and stop, as a share of half the shorter side.
  final double from;
  final double to;

  /// The dots' starting radius.
  final double dot;

  @override
  void paint(Canvas canvas, Size size) {
    if (progress <= 0 || progress >= 1) return;
    final c = size.center(Offset.zero);
    final half = size.shortestSide / 2;
    final e = Curves.easeOutCubic.transform(progress);
    final r = half * Motion.lerp(from, to, e);
    final paint = Paint()..color = color.withValues(alpha: color.a * (1 - Motion.span(progress, 0.5, 1, Curves.linear)));
    for (var i = 0; i < count; i++) {
      final a = -math.pi / 2 + 2 * math.pi * i / count;
      canvas.drawCircle(c + Offset(math.cos(a), math.sin(a)) * r, dot * (1 - 0.6 * e), paint);
    }
  }

  @override
  bool shouldRepaint(BurstPainter oldDelegate) =>
      oldDelegate.progress != progress || oldDelegate.color != color || oldDelegate.count != count;
}

/// One expanding, fading ring: a pin landing, an avatar arriving, a home
/// pulsing. [progress] 0..1; drawn from [from] to [to] of half the shorter
/// side.
class RipplePainter extends CustomPainter {
  const RipplePainter({required this.progress, required this.color, this.from = 0.2, this.to = 1, this.width = 2});

  final double progress;
  final Color color;
  final double from;
  final double to;
  final double width;

  @override
  void paint(Canvas canvas, Size size) {
    if (progress <= 0 || progress >= 1) return;
    final half = size.shortestSide / 2;
    final e = Curves.easeOutCubic.transform(progress);
    canvas.drawCircle(
      size.center(Offset.zero),
      half * Motion.lerp(from, to, e),
      Paint()
        ..style = PaintingStyle.stroke
        ..strokeWidth = width * (1 - 0.5 * e)
        ..color = color.withValues(alpha: color.a * math.pow(1 - progress, 1.4).toDouble()),
    );
  }

  @override
  bool shouldRepaint(RipplePainter oldDelegate) => oldDelegate.progress != progress || oldDelegate.color != color;
}
