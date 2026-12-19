import 'dart:async';
import 'dart:math' as math;

import 'package:flutter/widgets.dart';

import 'motion.dart';

/// Flies a picture over the app along an arc: an item photo tossed into the
/// basket, a card photo growing into a page's header. The flight runs in
/// the overlay, touches nothing underneath and removes itself when it lands.
abstract final class ArcFlight {
  /// Flies [child] from [from] to [to] (global rects) over [duration] and
  /// completes when it lands. [lift] raises the arc's middle above the
  /// higher end (points); [spins] turns it on the way; [radius] rounds its
  /// corners from the first to the second value; [fadeOut] fades the last
  /// part of the flight. Under reduced motion, or without an overlay, it
  /// completes at once and shows nothing.
  static Future<void> fly(
    BuildContext context, {
    required Rect from,
    required Rect to,
    required Widget child,
    Duration duration = const Duration(milliseconds: 620),
    double lift = 150,
    double spins = 0,
    (double, double) radius = (0, 0),
    double fadeOut = 0.1,
    Curve curve = Curves.easeInOutCubic,
    bool rootOverlay = false,
  }) {
    final overlay = Overlay.maybeOf(context, rootOverlay: rootOverlay);
    if (overlay == null || Motion.reduced(context)) return Future.value();
    final done = Completer<void>();
    late final OverlayEntry entry;
    entry = OverlayEntry(
      builder: (context) => _Flight(
        from: from,
        to: to,
        duration: duration,
        lift: lift,
        spins: spins,
        radius: radius,
        fadeOut: fadeOut,
        curve: curve,
        onDone: () {
          entry
            ..remove()
            ..dispose();
          if (!done.isCompleted) done.complete();
        },
        onGone: () {
          if (!done.isCompleted) done.complete();
        },
        child: child,
      ),
    );
    overlay.insert(entry);
    return done.future;
  }

  /// The global rect of the render box under [context], or null before it
  /// is laid out.
  static Rect? rectOf(BuildContext context) {
    final box = context.findRenderObject();
    if (box is! RenderBox || !box.hasSize || !box.attached) return null;
    return box.localToGlobal(Offset.zero) & box.size;
  }
}

class _Flight extends StatefulWidget {
  const _Flight({
    required this.from,
    required this.to,
    required this.duration,
    required this.lift,
    required this.spins,
    required this.radius,
    required this.fadeOut,
    required this.curve,
    required this.onDone,
    required this.onGone,
    required this.child,
  });

  final Rect from;
  final Rect to;
  final Duration duration;
  final double lift;
  final double spins;
  final (double, double) radius;
  final double fadeOut;
  final Curve curve;
  /// Landed: takes the flight out of the overlay.
  final VoidCallback onDone;

  /// The overlay went away first (the app or page closed).
  final VoidCallback onGone;
  final Widget child;

  @override
  State<_Flight> createState() => _FlightState();
}

class _FlightState extends State<_Flight> with SingleTickerProviderStateMixin {
  late final AnimationController _c = AnimationController(vsync: this, duration: widget.duration);
  bool _finished = false;

  @override
  void initState() {
    super.initState();
    unawaited(_c.forward().whenComplete(_finish));
  }

  void _finish() {
    if (_finished) return;
    _finished = true;
    // The overlay defers the removal itself if it is mid-build.
    if (mounted) widget.onDone();
  }

  @override
  void dispose() {
    _c.dispose();
    widget.onGone();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final from = widget.from;
    final to = widget.to;
    // The arc's control point: midway across, above the higher end.
    final control = Offset(
      (from.center.dx + to.center.dx) / 2,
      math.min(from.center.dy, to.center.dy) - widget.lift,
    );
    return Positioned.fill(
      child: IgnorePointer(
        child: RepaintBoundary(
          child: AnimatedBuilder(
            animation: _c,
            builder: (context, child) {
              final raw = _c.value;
              final e = widget.curve.transform(raw);
              final centre = Motion.bezier(from.center, control, to.center, e);
              final size = Size.lerp(from.size, to.size, e)!;
              final fade = widget.fadeOut <= 0 ? 1.0 : (1 - Motion.span(raw, 1 - widget.fadeOut, 1, Curves.linear));
              final (r0, r1) = widget.radius;
              return Stack(
                children: [
                  Positioned.fromRect(
                    rect: Rect.fromCenter(center: centre, width: size.width, height: size.height),
                    child: Opacity(
                      opacity: fade,
                      child: Transform.rotate(
                        angle: widget.spins * 2 * math.pi * e,
                        child: ClipRRect(
                          borderRadius: BorderRadius.circular(Motion.lerp(r0, r1, e)),
                          child: child,
                        ),
                      ),
                    ),
                  ),
                ],
              );
            },
            child: widget.child,
          ),
        ),
      ),
    );
  }
}
