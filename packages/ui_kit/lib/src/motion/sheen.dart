import 'dart:math' as math;

import 'package:flutter/widgets.dart';

/// A soft band of light that sweeps across [child] once as [progress] runs
/// from 0 to 1 (across the reading way, so it mirrors in Arabic). Only the
/// child's own pixels light up. Outside 0..1 the child is drawn as is, so
/// a resting sheen costs nothing.
class Sheen extends StatelessWidget {
  const Sheen({
    super.key,
    required this.progress,
    required this.child,
    this.color = const Color(0xFFFFFFFF),
    this.strength = 0.55,
    this.band = 0.28,
    this.angle = 0.35,
  });

  final double progress;
  final Widget child;
  final Color color;

  /// The band's brightest alpha.
  final double strength;

  /// The band's width as a share of the child's width.
  final double band;

  /// The band's slant, in radians.
  final double angle;

  @override
  Widget build(BuildContext context) {
    if (progress <= 0 || progress >= 1) return child;
    final rtl = Directionality.maybeOf(context) == TextDirection.rtl;
    final p = rtl ? 1 - progress : progress;
    return ShaderMask(
      blendMode: BlendMode.srcATop,
      shaderCallback: (bounds) {
        // The band's centre travels from just off the start to just past
        // the end.
        final centre = -band + (1 + 2 * band) * p;
        final dx = math.cos(angle);
        final dy = math.sin(angle);
        final start = Alignment(-dx, -dy);
        final end = Alignment(dx, dy);
        final a = (centre - band / 2).clamp(0.0, 1.0);
        final m = centre.clamp(0.0, 1.0);
        final b = (centre + band / 2).clamp(0.0, 1.0);
        final clear = color.withValues(alpha: 0);
        return LinearGradient(
          begin: start,
          end: end,
          colors: [clear, clear, color.withValues(alpha: strength), clear, clear],
          stops: [0, a, m, b, 1],
        ).createShader(bounds);
      },
      child: child,
    );
  }
}

/// The same band of light as [Sheen], painted over whatever is under it
/// (clip it to the shape it should light). Use it where wrapping the child
/// in a mask would rebuild it, e.g. over a button.
class SheenBandPainter extends CustomPainter {
  const SheenBandPainter({
    required this.progress,
    this.rtl = false,
    this.color = const Color(0xFFFFFFFF),
    this.strength = 0.35,
    this.band = 0.22,
  });

  final double progress;
  final bool rtl;
  final Color color;
  final double strength;
  final double band;

  @override
  void paint(Canvas canvas, Size size) {
    if (progress <= 0 || progress >= 1) return;
    final p = rtl ? 1 - progress : progress;
    final w = size.width * band;
    final x = -w + (size.width + 2 * w) * p;
    final rect = Rect.fromLTWH(x - w / 2, 0, w, size.height);
    final clear = color.withValues(alpha: 0);
    canvas.save();
    // A slight slant, like light across a glossy pill.
    canvas
      ..translate(size.height * 0.35 * 0.5, 0)
      ..skew(-0.35, 0);
    canvas.drawRect(
      rect,
      Paint()
        ..shader = LinearGradient(colors: [clear, color.withValues(alpha: strength), clear]).createShader(rect),
    );
    canvas.restore();
  }

  @override
  bool shouldRepaint(SheenBandPainter oldDelegate) => oldDelegate.progress != progress || oldDelegate.rtl != rtl;
}
