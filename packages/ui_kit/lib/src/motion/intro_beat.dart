import 'dart:math' as math;

import 'package:flutter/widgets.dart';

import 'motion.dart';

/// A screen's opening, for the [IntroBeat]s under it: [intro] runs 0..1
/// over [seconds], and the optional [loop] keeps idle motion going after.
/// Without a scope every beat is simply in place.
class IntroScope extends InheritedWidget {
  const IntroScope({super.key, required this.intro, required this.seconds, this.loop, required super.child});

  final Animation<double> intro;
  final double seconds;

  /// The idle loop (0..1, repeating), if the screen has one.
  final Animation<double>? loop;

  static IntroScope? maybeOf(BuildContext context) => context.dependOnInheritedWidgetOfExactType<IntroScope>();

  /// Seconds into the opening ([seconds] once it has run, or with no scope).
  double get now => intro.value * seconds;

  @override
  bool updateShouldNotify(IntroScope oldWidget) =>
      oldWidget.intro != intro || oldWidget.seconds != seconds || oldWidget.loop != loop;
}

/// How an [IntroBeat] arrives.
enum BeatKind {
  /// Fades in and eases into place.
  rise,

  /// Fades in and springs into place, overshooting a little.
  spring,

  /// Grows from nothing with a spring: a button, a dot, a check.
  pop,

  /// Grows out from its start side: a line filling.
  grow,
}

/// One beat of a screen's opening (see [IntroScope]): between [start] and
/// [end] seconds [child] arrives the [kind] way, moving [dx] (along the
/// reading way, so mirrored in Arabic) and [dy] points into place.
class IntroBeat extends StatelessWidget {
  const IntroBeat({
    super.key,
    required this.start,
    required this.end,
    required this.child,
    this.kind = BeatKind.rise,
    this.dx = 0,
    this.dy = 0,
    this.bounce = 0.4,
    this.curve = Motion.gentle,
  });

  final double start;
  final double end;
  final BeatKind kind;
  final double dx;
  final double dy;

  /// For [BeatKind.spring] and [BeatKind.pop].
  final double bounce;

  /// For [BeatKind.rise] and [BeatKind.grow].
  final Curve curve;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    final scope = IntroScope.maybeOf(context);
    if (scope == null) return child;
    final dir = Motion.dir(context);
    return AnimatedBuilder(
      animation: scope.intro,
      builder: (context, child) {
        final s = scope.now;
        switch (kind) {
          case BeatKind.grow:
            return Transform(
              alignment: AlignmentDirectional.centerStart,
              transform: Matrix4.diagonal3Values(math.max(0.001, Motion.span(s, start, end, curve)), 1, 1),
              child: child,
            );
          case BeatKind.pop:
            return Opacity(
              opacity: Motion.span(s, start, start + 0.06, Curves.linear),
              // Never quite zero, so a tap mid-opening still lands.
              child: Transform.scale(
                scale: math.max(0.01, Motion.springIn(s, start, end, bounce: bounce)),
                child: child,
              ),
            );
          case BeatKind.rise:
          case BeatKind.spring:
            final v = kind == BeatKind.spring
                ? Motion.springIn(s, start, end, bounce: bounce)
                : Motion.span(s, start, end, curve);
            return Opacity(
              opacity: Motion.span(s, start, start + 0.16, Curves.linear),
              child: Transform.translate(offset: Offset(dx * dir * (1 - v), dy * (1 - v)), child: child),
            );
        }
      },
      child: child,
    );
  }
}
