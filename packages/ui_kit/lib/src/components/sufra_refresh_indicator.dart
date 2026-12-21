import 'dart:async';
import 'dart:math' as math;

import 'package:flutter/material.dart';

import '../motion/motion.dart';
import '../tokens/app_colors.dart';
import '../utils/app_haptics.dart';
import 'sufra_mark.dart';

/// Pull to refresh, signed with the Sufra mark.
///
/// A drop-in for [RefreshIndicator]: as the page is pulled past its top a
/// small pearl disc follows the finger (with growing resistance), the woven
/// rings draw themselves in and wind a quarter turn, and the gold dish springs
/// into place the moment letting go will refresh. While [onRefresh] runs the
/// rings step round a quarter at a time and the dish breathes; when it is
/// done the dish gives one last beat and the disc leaves the way it came.
///
/// Turns follow the reading direction (anticlockwise in Arabic). Under
/// reduced motion the mark still draws in with the finger but holds still
/// while loading and simply fades away.
class SufraRefreshIndicator extends StatefulWidget {
  const SufraRefreshIndicator({
    super.key,
    required this.child,
    required this.onRefresh,
    this.edgeOffset = 0,
    this.notificationPredicate = defaultScrollNotificationPredicate,
    this.plate,
    this.rim,
    this.semanticsLabel,
  });

  /// The scrollable page.
  final Widget child;

  /// Runs when the page is pulled far enough and let go; the mark loops
  /// until the returned future completes.
  final RefreshCallback onRefresh;

  /// How far below the top of this widget the disc appears (a pinned header).
  final double edgeOffset;

  /// Which scroll notifications to follow (the outermost scrollable by default).
  final ScrollNotificationPredicate notificationPredicate;

  /// The rings' colour: maroon in light mode, gold in dark mode by default.
  final Color? plate;

  /// The dish's colour: gold in light mode, cream in dark mode by default.
  final Color? rim;

  /// Read by screen readers while refreshing; the platform's own words by
  /// default.
  final String? semanticsLabel;

  /// How far the page is pulled, in logical pixels, before letting go
  /// refreshes it.
  static const double triggerDistance = 88;

  @override
  State<SufraRefreshIndicator> createState() => _SufraRefreshIndicatorState();
}

enum _Phase { idle, drag, armed, cancel, refresh, settle }

class _SufraRefreshIndicatorState extends State<SufraRefreshIndicator>
    with TickerProviderStateMixin {
  static const double _disc = 46;
  static const double _quarter = math.pi / 2;

  /// Travel at which the disc rests while refreshing: where the trigger
  /// distance leaves it.
  static final double _rest = _rubber(SufraRefreshIndicator.triggerDistance);

  static const Duration _cycle = Duration(milliseconds: 1150);

  /// The finger's pull mapped to the disc's travel: one to one at first,
  /// then progressively stiffer, like a rubber band.
  static double _rubber(double pull) {
    const span = 190.0;
    return pull * span / (span + pull);
  }

  _Phase _phase = _Phase.idle;

  /// How far the page has been pulled past its top, in logical pixels.
  double _pull = 0;

  /// Where an animated phase starts from (travel, turn and drawn share).
  double _fromTravel = 0;
  double _fromTurn = 0;
  double _fromDraw = 0;

  /// Arrival, cancel and settle.
  late final AnimationController _move = AnimationController(vsync: this);

  /// The loading loop: one quarter turn and one breath per cycle.
  late final AnimationController _loop = AnimationController(vsync: this, duration: _cycle);

  /// The dish springing in once letting go will refresh.
  late final AnimationController _dish = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 380),
  );

  @override
  void dispose() {
    _move.dispose();
    _loop.dispose();
    _dish.dispose();
    super.dispose();
  }

  bool get _tracking => _phase == _Phase.drag || _phase == _Phase.armed;

  double get _progress => (_pull / SufraRefreshIndicator.triggerDistance).clamp(0.0, 1.0);

  bool _onScroll(ScrollNotification notification) {
    if (!widget.notificationPredicate(notification)) return false;
    final metrics = notification.metrics;
    if (metrics.axisDirection != AxisDirection.down) return false;

    if (_phase == _Phase.idle) {
      if (notification is ScrollStartNotification &&
          notification.dragDetails != null &&
          metrics.extentBefore == 0) {
        _start();
      }
      return false;
    }
    if (!_tracking) return false;

    if (notification is ScrollUpdateNotification) {
      if (metrics.pixels > metrics.minScrollExtent) {
        _cancel();
        return false;
      }
      _track(-(notification.scrollDelta ?? 0));
      // Bouncing physics: the first frame after the finger lifts.
      if (_phase == _Phase.armed && notification.dragDetails == null) {
        unawaited(_refresh());
      }
    } else if (notification is OverscrollNotification) {
      _track(-notification.overscroll);
    } else if (notification is ScrollEndNotification) {
      if (_phase == _Phase.armed) {
        unawaited(_refresh());
      } else {
        _cancel();
      }
    }
    return false;
  }

  bool _onGlow(OverscrollIndicatorNotification notification) {
    if (notification.depth != 0 || !notification.leading || !_tracking) return false;
    // The disc is the feedback: no glow or stretch under it.
    notification.disallowIndicator();
    return true;
  }

  void _start() {
    _move.stop();
    _loop.stop();
    _loop.value = 0;
    _dish.value = 0;
    setState(() {
      _phase = _Phase.drag;
      _pull = 0;
    });
  }

  void _track(double delta) {
    _pull = math.max(0, _pull + delta);
    final ready = _pull >= SufraRefreshIndicator.triggerDistance;
    if (ready && _phase == _Phase.drag) {
      _phase = _Phase.armed;
      unawaited(AppHaptics.tap());
      unawaited(_dish.forward());
    } else if (!ready && _phase == _Phase.armed) {
      _phase = _Phase.drag;
      unawaited(_dish.reverse());
    }
    setState(() {});
  }

  void _cancel() {
    _fromTravel = _rubber(_pull);
    _fromTurn = _dragTurn;
    _fromDraw = _progress;
    setState(() => _phase = _Phase.cancel);
    unawaited(_dish.reverse());
    _move.duration = Motion.of(context, 260);
    unawaited(
      _move.forward(from: 0).whenComplete(() {
        if (mounted && _phase == _Phase.cancel) _reset();
      }),
    );
  }

  Future<void> _refresh() async {
    final reduced = Motion.reduced(context);
    _fromTravel = _rubber(_pull);
    _fromTurn = _dragTurn % _quarter;
    setState(() => _phase = _Phase.refresh);
    _dish.value = 1;
    _move.duration = Motion.of(context, 360);
    unawaited(
      _move.forward(from: 0).whenComplete(() {
        if (mounted && _phase == _Phase.refresh && !reduced) unawaited(_loop.repeat());
      }),
    );
    try {
      await widget.onRefresh();
    } on Object {
      // The page shows its own failure state; the mark just bows out.
    }
    if (!mounted) return;
    await _finish(reduced);
  }

  Future<void> _finish(bool reduced) async {
    // Never leave mid-flight: finish arriving, then finish the current step.
    if (_move.value < 1) await _move.animateTo(1);
    if (!mounted) return;
    if (_loop.isAnimating) {
      final remaining = 1 - _loop.value;
      _loop.stop();
      await _loop.animateTo(1, duration: _cycle * remaining);
      if (!mounted) return;
    }
    setState(() => _phase = _Phase.settle);
    _move.duration = Duration(milliseconds: reduced ? 200 : 560);
    await _move.forward(from: 0);
    if (mounted && _phase == _Phase.settle) _reset();
  }

  void _reset() {
    _loop.value = 0;
    _dish.value = 0;
    setState(() {
      _phase = _Phase.idle;
      _pull = 0;
    });
  }

  /// The quarter turn the rings wind through while being pulled.
  double get _dragTurn => _pull / SufraRefreshIndicator.triggerDistance * _quarter;

  _Frame _frame(bool reduced) {
    final t = _move.value;
    switch (_phase) {
      case _Phase.idle:
        return const _Frame.hidden();
      case _Phase.drag:
      case _Phase.armed:
        final p = _progress;
        return _Frame(
          travel: _rubber(_pull),
          draw: p,
          dish: Motion.settle.transform(_dish.value),
          turn: reduced ? 0 : _dragTurn,
          opacity: Motion.span(p, 0, 0.35),
          scale: Motion.lerp(0.8, 1, Motion.span(p, 0, 1)),
        );
      case _Phase.cancel:
        final k = Motion.gentle.transform(t);
        return _Frame(
          travel: Motion.lerp(_fromTravel, 0, k),
          draw: _fromDraw * (1 - k),
          dish: Motion.settle.transform(_dish.value),
          turn: reduced ? 0 : _fromTurn * (1 - k),
          opacity: 1 - k,
          scale: Motion.lerp(1, 0.8, k),
        );
      case _Phase.refresh:
        final arriving = t < 1;
        final loop = _loop.value;
        final breath = math.sin(math.pi * Motion.span(loop, 0.5, 1, Motion.glide));
        return _Frame(
          travel: Motion.lerp(_fromTravel, _rest, Motion.swift.transform(t)),
          draw: 1,
          dish: reduced ? 1 : 1 - 0.16 * breath,
          turn: reduced
              ? 0
              : arriving
              ? Motion.lerp(_fromTurn, _quarter, Motion.swift.transform(t))
              : _quarter * Motion.span(loop, 0, 0.55, Motion.glide),
          opacity: 1,
          scale: 1,
        );
      case _Phase.settle:
        if (reduced) {
          return _Frame(travel: _rest, draw: 1, dish: 1, turn: 0, opacity: 1 - t, scale: 1);
        }
        final away = Motion.span(t, 0.28, 1, Curves.easeInCubic);
        return _Frame(
          travel: Motion.lerp(_rest, 0, away),
          draw: 1,
          dish: 1 + 0.2 * math.sin(math.pi * Motion.span(t, 0, 0.3)),
          turn: _quarter,
          opacity: 1 - Motion.span(t, 0.3, 0.9),
          scale: Motion.lerp(1, 0.55, away),
        );
    }
  }

  @override
  Widget build(BuildContext context) {
    final page = NotificationListener<ScrollNotification>(
      onNotification: _onScroll,
      child: NotificationListener<OverscrollIndicatorNotification>(
        onNotification: _onGlow,
        child: widget.child,
      ),
    );
    if (_phase == _Phase.idle) return Stack(children: [page]);

    final reduced = Motion.reduced(context);
    final dark = Theme.of(context).brightness == Brightness.dark;
    final plate = widget.plate ?? (dark ? AppPalette.gold : AppPalette.maroon);
    final rim = widget.rim ?? (dark ? AppPalette.cream : AppPalette.gold);
    final clockwise = Motion.dir(context) > 0;
    final label =
        widget.semanticsLabel ?? MaterialLocalizations.of(context).refreshIndicatorSemanticLabel;

    return Stack(
      children: [
        page,
        Positioned(
          top: widget.edgeOffset + MediaQuery.paddingOf(context).top,
          left: 0,
          right: 0,
          height: 220,
          child: IgnorePointer(
            child: ClipRect(
              child: AnimatedBuilder(
                animation: Listenable.merge([_move, _loop, _dish]),
                builder: (context, _) {
                  final frame = _frame(reduced);
                  return Align(
                    alignment: Alignment.topCenter,
                    child: Transform.translate(
                      offset: Offset(0, frame.travel - _disc),
                      child: Opacity(
                        opacity: frame.opacity.clamp(0.0, 1.0),
                        child: Transform.scale(
                          scale: frame.scale,
                          child: Semantics(
                            label: _phase == _Phase.refresh ? label : null,
                            liveRegion: _phase == _Phase.refresh,
                            child: _PearlDisc(
                              dark: dark,
                              child: CustomPaint(
                                painter: _RefreshMarkPainter(
                                  draw: frame.draw,
                                  dish: frame.dish,
                                  turn: clockwise ? frame.turn : -frame.turn,
                                  plate: plate,
                                  rim: rim,
                                  clockwise: clockwise,
                                ),
                              ),
                            ),
                          ),
                        ),
                      ),
                    ),
                  );
                },
              ),
            ),
          ),
        ),
      ],
    );
  }
}

/// One frame of the indicator, read straight from the phase and controllers.
@immutable
class _Frame {
  const _Frame({
    required this.travel,
    required this.draw,
    required this.dish,
    required this.turn,
    required this.opacity,
    required this.scale,
  });

  const _Frame.hidden() : travel = 0, draw = 0, dish = 0, turn = 0, opacity = 0, scale = 0.8;

  /// How far the disc has come down from just above the edge.
  final double travel;

  /// How much of the rings is drawn, 0..1.
  final double draw;

  /// The dish's scale (springs past 1).
  final double dish;

  /// Radians, unsigned; mirrored for right-to-left by the caller.
  final double turn;
  final double opacity;
  final double scale;
}

/// The small pearl the mark sits on: the page's surface, a gold hairline and
/// a soft drop shadow, so it reads over photos and text alike.
class _PearlDisc extends StatelessWidget {
  const _PearlDisc({required this.dark, required this.child});

  final bool dark;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    return DecoratedBox(
      decoration: BoxDecoration(
        color: dark ? AppPalette.ink850 : AppPalette.paper,
        shape: BoxShape.circle,
        border: Border.all(
          color: AppPalette.gold.withValues(alpha: dark ? 0.34 : 0.4),
          width: 0.8,
        ),
        boxShadow: [
          BoxShadow(
            color: Colors.black.withValues(alpha: dark ? 0.45 : 0.12),
            blurRadius: 18,
            offset: const Offset(0, 6),
          ),
          BoxShadow(
            color: AppPalette.maroonDeep.withValues(alpha: dark ? 0 : 0.06),
            blurRadius: 2,
            offset: const Offset(0, 1),
          ),
        ],
      ),
      child: SizedBox.square(
        dimension: _SufraRefreshIndicatorState._disc,
        child: Padding(padding: const EdgeInsets.all(10), child: child),
      ),
    );
  }
}

/// The Sufra mark mid-gesture: a faint ghost of the rings, the drawn share
/// swept in from twelve o'clock, and the dish scaled about the centre.
class _RefreshMarkPainter extends CustomPainter {
  const _RefreshMarkPainter({
    required this.draw,
    required this.dish,
    required this.turn,
    required this.plate,
    required this.rim,
    required this.clockwise,
  });

  final double draw;
  final double dish;
  final double turn;
  final Color plate;
  final Color rim;
  final bool clockwise;

  static const double _grid = SufraMarkShapes.grid;
  static const double _c = _grid / 2;

  @override
  void paint(Canvas canvas, Size size) {
    final rings = SufraMarkShapes.rings;
    final ink = Paint()
      ..color = plate
      ..isAntiAlias = true;
    canvas
      ..save()
      ..scale(size.shortestSide / _grid)
      ..translate(_c, _c)
      ..rotate(turn)
      ..translate(-_c, -_c)
      ..drawPath(
        rings,
        Paint()
          ..color = plate.withValues(alpha: plate.a * 0.14)
          ..isAntiAlias = true,
      );
    if (draw >= 0.999) {
      canvas.drawPath(rings, ink);
    } else if (draw > 0.001) {
      final sweep = draw * 2 * math.pi * (clockwise ? 1 : -1);
      final wedge = Path()
        ..moveTo(_c, _c)
        ..arcTo(
          Rect.fromCircle(center: const Offset(_c, _c), radius: _grid),
          -math.pi / 2,
          sweep,
          false,
        )
        ..close();
      canvas
        ..save()
        ..clipPath(wedge)
        ..drawPath(rings, ink)
        ..restore();
    }
    if (dish > 0.001) {
      canvas
        ..save()
        ..translate(_c, _c)
        ..scale(dish)
        ..translate(-_c, -_c)
        ..drawPath(
          SufraMarkShapes.dish,
          Paint()
            ..color = rim
            ..isAntiAlias = true,
        )
        ..restore();
    }
    canvas.restore();
  }

  @override
  bool shouldRepaint(_RefreshMarkPainter old) =>
      old.draw != draw ||
      old.dish != dish ||
      old.turn != turn ||
      old.plate != plate ||
      old.rim != rim ||
      old.clockwise != clockwise;
}
