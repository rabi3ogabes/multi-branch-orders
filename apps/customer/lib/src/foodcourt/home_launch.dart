import 'dart:math' as math;
import 'dart:ui' as ui;

import 'package:flutter/material.dart';
import 'package:ui_kit/ui_kit.dart';

import '../storefront/feature_kit.dart';

/// The app's own art for the launch and tracking motion, transparent WebP
/// in `assets/brand/`. Each is drawn with a fallback, so a file that fails
/// to load never leaves a hole.
abstract final class BrandArt {
  /// The home's hero dish, a fattoush bowl (720×617).
  static const heroDish = 'assets/brand/hero_dish.webp';

  /// A mint sprig thrown out when the dish lands (360×274).
  static const heroLeaf = 'assets/brand/hero_leaf.webp';

  /// The courier on a scooter, facing right (480×471).
  static const courier = 'assets/brand/courier.webp';

  /// A gift box for "enjoy your meal" (352×360).
  static const gift = 'assets/brand/gift.webp';
}

/// The home's launch timeline, 2.6 seconds, played once per app start. Every
/// part reads its frame from one controller ([LaunchClock]), so the whole
/// launch is deterministic and reduced motion simply shows its last frame.
abstract final class HomeLaunch {
  static const double seconds = 2.6;
  static const Duration duration = Duration(milliseconds: 2600);

  /// The idle loop after the launch (dish float, leaf drift, sheen).
  static const Duration loop = Duration(seconds: 6);

  /// When the ink drop hits the page.
  static const double splash = 0.16;

  /// When the dish lands.
  static const double land = 0.80;

  /// When the restaurant list (its title, filter bar and cards) starts to
  /// rise, just after the popular row: nothing of it shows over the splash.
  static const double listStart = 1.6;

  /// The launch's progress for the shell's bottom bar, which rises with it;
  /// null when no launch is playing (the bar simply sits in place).
  static final ValueNotifier<double?> progress = ValueNotifier<double?>(null);
}

/// The launch controller and the idle loop, read together.
class LaunchClock {
  LaunchClock(this.intro, this.loop) : both = Listenable.merge([intro, loop]);

  final Animation<double> intro;
  final Animation<double> loop;
  final Listenable both;

  /// Seconds into the launch.
  double get s => intro.value * HomeLaunch.seconds;

  /// 0 during the launch, easing to 1 as it ends: how much idle motion shows.
  double get idle => Motion.span(s, 2.1, HomeLaunch.seconds, Curves.easeInOut);

  /// A wave that is 0 at the start of each loop, [cycles] times per loop.
  double wave(double cycles, [double phase = 0]) =>
      math.sin(2 * math.pi * (loop.value * cycles + phase)) - math.sin(2 * math.pi * phase);
}

/// The ink drop that opens the app: it falls onto the page, splashes
/// (droplets and two shock rings) and blooms into a wash of the brand
/// colour that recedes. Drawn behind the content, for the first 1.3 s.
class LaunchInk extends StatelessWidget {
  const LaunchInk({super.key, required this.intro});

  final Animation<double> intro;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    return IgnorePointer(
      child: RepaintBoundary(
        child: CustomPaint(
          painter: _InkPainter(intro: intro, ink: scheme.primary, wash: scheme.secondary),
          size: Size.infinite,
        ),
      ),
    );
  }
}

class _InkPainter extends CustomPainter {
  _InkPainter({required this.intro, required this.ink, required this.wash}) : super(repaint: intro);

  final Animation<double> intro;
  final Color ink;
  final Color wash;

  static final _drops = () {
    final r = math.Random(11);
    return [
      for (var i = 0; i < 16; i++)
        (
          angle: -math.pi * (0.06 + 0.88 * (i / 15)) + (r.nextDouble() - 0.5) * 0.25,
          speed: 300 + r.nextDouble() * 380,
          size: 1.6 + r.nextDouble() * 3.4,
        ),
    ];
  }();

  @override
  void paint(Canvas canvas, Size size) {
    final s = intro.value * HomeLaunch.seconds;
    if (s >= 1.3 || size.isEmpty) return;
    const splash = HomeLaunch.splash;
    final c = Offset(size.width / 2, math.min(size.height * 0.42, 360.0));
    final deep = Color.lerp(ink, Colors.black, 0.3)!;
    final bright = Color.lerp(ink, Colors.white, 0.3)!;
    final mist = Color.lerp(wash, Colors.white, 0.75)!;

    // The wash: a soft bloom of the brand colours that recedes.
    final bloom = Motion.span(s, splash, 0.95, Curves.easeOutCubic);
    final bloomAlpha = s < splash ? 0.0 : (1 - Motion.span(s, 0.7, 1.3, Curves.easeInOut));
    if (bloom > 0 && bloomAlpha > 0) {
      final r = 150 + 450 * bloom;
      canvas.drawCircle(
        c,
        r,
        Paint()
          ..shader = RadialGradient(
            colors: [ink.withValues(alpha: 0.16 * bloomAlpha), mist.withValues(alpha: 0.7 * bloomAlpha), mist.withValues(alpha: 0)],
            stops: const [0, 0.42, 1],
          ).createShader(Rect.fromCircle(center: c, radius: r)),
      );
    }

    // Two shock rings.
    for (final (delay, width, alpha) in const [(0.0, 9.0, 0.9), (0.09, 4.0, 0.55)]) {
      final q = Motion.span(s, splash + delay, splash + delay + 0.62, Curves.easeOutCubic);
      if (q <= 0 || q >= 1) continue;
      canvas.drawCircle(
        c,
        8 + 290 * q,
        Paint()
          ..style = PaintingStyle.stroke
          ..strokeWidth = width * (1 - q) + 0.6
          ..color = ink.withValues(alpha: alpha * math.pow(1 - q, 1.4).toDouble()),
      );
    }

    if (s < splash) {
      // The drop, already falling on the first frame, with a glow and two
      // target rings gathering where it will land.
      final e = (s / splash) * (s / splash);
      final y = Motion.lerp(c.dy - 190, c.dy, e);
      final glowR = Motion.lerp(230, 150, e);
      canvas.drawCircle(
        c,
        glowR,
        Paint()
          ..shader = RadialGradient(
            colors: [mist.withValues(alpha: Motion.lerp(0.75, 0.95, e)), mist.withValues(alpha: 0)],
          ).createShader(Rect.fromCircle(center: c, radius: glowR)),
      );
      for (final (k, a) in const [(1.0, 0.5), (1.9, 0.22)]) {
        canvas.drawCircle(
          c,
          Motion.lerp(84 * k, 16 * k, e),
          Paint()
            ..style = PaintingStyle.stroke
            ..strokeWidth = 1.6
            ..color = ink.withValues(alpha: a * Motion.lerp(0.45, 1, e)),
        );
      }
      // Its shadow tightens and darkens as it comes down.
      canvas.drawOval(
        Rect.fromCenter(center: c.translate(0, 4), width: Motion.lerp(64, 22, e), height: Motion.lerp(16, 7, e)),
        Paint()
          ..color = deep.withValues(alpha: Motion.lerp(0.08, 0.3, e))
          ..maskFilter = MaskFilter.blur(BlurStyle.normal, Motion.lerp(8, 3, e)),
      );
      final trail = Rect.fromLTRB(c.dx - 6.5, y - 40 - 80 * e, c.dx + 6.5, y);
      canvas.drawRRect(
        RRect.fromRectAndRadius(trail, const Radius.circular(5)),
        Paint()
          ..shader = LinearGradient(
            begin: Alignment.topCenter,
            end: Alignment.bottomCenter,
            colors: [ink.withValues(alpha: 0), ink.withValues(alpha: 0.45)],
          ).createShader(trail),
      );
      final stretch = 1 + 0.9 * e;
      canvas
        ..save()
        ..translate(c.dx, y)
        ..scale(1 / math.sqrt(stretch), stretch)
        ..drawCircle(
          Offset.zero,
          13,
          Paint()
            ..shader = RadialGradient(
              center: const Alignment(-0.35, -0.4),
              colors: [bright, ink, deep],
              stops: const [0, 0.55, 1],
            ).createShader(Rect.fromCircle(center: Offset.zero, radius: 13)),
        )
        ..drawCircle(const Offset(-4.2, -4.6), 3.3, Paint()..color = const Color(0xCCFFFFFF))
        ..restore();
      return;
    }

    // The splash: the drop flattens into a disc that sinks into the page...
    final flat = Motion.span(s, splash, splash + 0.13, Curves.easeOut);
    if (flat < 1) {
      canvas
        ..save()
        ..translate(c.dx, c.dy)
        ..scale(1 + 2.6 * flat, (1 + 2.6 * flat) * Motion.lerp(0.55, 0.35, flat))
        ..drawCircle(Offset.zero, 13, Paint()..color = ink.withValues(alpha: 0.85 * (1 - flat)))
        ..restore();
    }
    // ...and throws out droplets (ballistic, so any frame draws directly).
    final t = s - splash;
    if (t < 0.75) {
      final paint = Paint();
      final fade = 1 - Motion.span(t, 0.35, 0.75);
      for (final d in _drops) {
        final x = c.dx + math.cos(d.angle) * d.speed * t;
        final y = c.dy + math.sin(d.angle) * d.speed * t + 0.5 * 1500 * t * t;
        paint.color = ink.withValues(alpha: 0.9 * fade);
        canvas.drawCircle(Offset(x, y), d.size * (1 - 0.4 * Motion.span(t, 0.2, 0.75)), paint);
      }
    }
  }

  @override
  bool shouldRepaint(_InkPainter oldDelegate) => oldDelegate.ink != ink || oldDelegate.wash != wash;
}

/// The wordmark's entrance: it appears large in the middle of the screen
/// (the plate stamps in, the name rises), then shrinks and flies along a
/// curve into its place in the header (0.54–1.12 s).
class LaunchWordmark extends StatefulWidget {
  const LaunchWordmark({super.key, required this.intro, required this.child});

  final Animation<double> intro;
  final Widget child;

  @override
  State<LaunchWordmark> createState() => _LaunchWordmarkState();
}

class _LaunchWordmarkState extends State<LaunchWordmark> {
  /// From the wordmark's place to the middle of the screen; null until
  /// measured after the first frame.
  Offset? _toCentre;
  bool _measuring = false;

  static const _fly = Cubic(0.6, 0, 0.2, 1);

  void _measure() {
    if (_measuring) return;
    _measuring = true;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      _measuring = false;
      if (!mounted) return;
      final box = context.findRenderObject();
      if (box is! RenderBox || !box.hasSize) return;
      final slot = box.localToGlobal(box.size.center(Offset.zero));
      final screen = MediaQuery.sizeOf(context);
      setState(() => _toCentre = Offset(screen.width / 2, math.min(screen.height * 0.42, 360.0)) - slot);
    });
  }

  @override
  Widget build(BuildContext context) {
    return AnimatedBuilder(
      animation: widget.intro,
      builder: (context, child) {
        final s = widget.intro.value * HomeLaunch.seconds;
        final toCentre = _toCentre;
        if (s >= 1.12) return Transform.translate(offset: Offset.zero, child: child);
        if (toCentre == null) {
          _measure();
          return Transform.translate(offset: Offset.zero, child: Opacity(opacity: 0, child: child));
        }
        final p = Motion.span(s, 0.54, 1.12, _fly);
        final width = MediaQuery.sizeOf(context).width;
        // The curve bows towards the start side and up on its way home.
        final control = toCentre + Offset(-170 * Motion.dir(context) * (width / 393).clamp(0.6, 1.4), -40);
        final at = Motion.bezier(toCentre, control, Offset.zero, p);
        return Transform.translate(
          offset: at,
          child: Opacity(opacity: 1, child: Transform.scale(scale: Motion.lerp(1.95, 1, p), child: child)),
        );
      },
      child: widget.child,
    );
  }
}

/// A headline line rising through a slot with a spring and coming into
/// focus (blur to sharp), starting [start] seconds into the launch.
class LaunchLine extends StatelessWidget {
  const LaunchLine({super.key, required this.intro, required this.start, required this.child});

  final Animation<double> intro;
  final double start;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    return AnimatedBuilder(
      animation: intro,
      builder: (context, child) {
        final s = intro.value * HomeLaunch.seconds;
        final v = Motion.springIn(s, start, start + 0.52, bounce: 0.32, freq: 2.4);
        final sigma = 7 * (1 - Motion.span(s, start, start + 0.3, Curves.easeOut));
        final done = s >= start + 0.52;
        Widget line = FractionalTranslation(translation: Offset(0, done ? 0 : (1 - v) * 1.1), child: child);
        // The blur only while it focuses: never a live filter at rest.
        line = ImageFiltered(
          enabled: !done && s > start && sigma > 0.05,
          imageFilter: ui.ImageFilter.blur(sigmaX: sigma * 0.6, sigmaY: math.max(sigma, 0.01)),
          child: line,
        );
        return ClipRect(clipBehavior: done ? Clip.none : Clip.hardEdge, child: line);
      },
      child: child,
    );
  }
}

/// Speed streaks that sweep across the headline's last line as it lands
/// (1.10–1.75 s), in the reading direction.
class LaunchStreaks extends StatelessWidget {
  const LaunchStreaks({super.key, required this.intro, required this.child});

  final Animation<double> intro;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final rtl = Directionality.of(context) == TextDirection.rtl;
    return CustomPaint(
      painter: _StreakPainter(intro: intro, color: scheme.primary, glow: scheme.secondary, rtl: rtl),
      child: child,
    );
  }
}

class _StreakPainter extends CustomPainter {
  _StreakPainter({required this.intro, required this.color, required this.glow, required this.rtl}) : super(repaint: intro);

  final Animation<double> intro;
  final Color color;
  final Color glow;
  final bool rtl;

  // (height share, thickness, delay)
  static const _lines = <(double, double, double)>[
    (0.30, 2.6, 0.0),
    (0.42, 3.6, 0.05),
    (0.54, 2.2, 0.11),
    (0.66, 3.0, 0.03),
    (0.76, 2.0, 0.08),
  ];

  @override
  void paint(Canvas canvas, Size size) {
    final s = intro.value * HomeLaunch.seconds;
    if (s < 1.1 || s > 1.8) return;
    for (final (share, th, delay) in _lines) {
      final q = Motion.span(s, 1.1 + delay, 1.52 + delay, Curves.easeOutCubic);
      if (q <= 0 || q >= 1) continue;
      final head = Motion.lerp(-30, size.width * 0.9, q);
      final len = Motion.lerp(150, 30, q);
      final a = math.sin(math.pi * q);
      final y = size.height * share;
      var r = Rect.fromLTRB(head - len, y - th / 2, head, y + th / 2);
      var colors = [color.withValues(alpha: 0), glow.withValues(alpha: 0.85 * a)];
      if (rtl) {
        r = Rect.fromLTRB(size.width - r.right, r.top, size.width - r.left, r.bottom);
        colors = colors.reversed.toList();
      }
      canvas.drawRRect(
        RRect.fromRectAndRadius(r, Radius.circular(th)),
        Paint()..shader = LinearGradient(colors: colors).createShader(r),
      );
    }
  }

  @override
  bool shouldRepaint(_StreakPainter oldDelegate) => oldDelegate.color != color || oldDelegate.rtl != rtl;
}

/// The light that sweeps across the headline's accent line as the launch
/// ends (2.08–2.55 s), then again at the start of every idle loop.
class LaunchSheen extends StatelessWidget {
  const LaunchSheen({super.key, required this.clock, required this.child});

  final LaunchClock clock;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    return RepaintBoundary(
      child: AnimatedBuilder(
        animation: clock.both,
        builder: (context, child) {
          final s = clock.s;
          final first = Motion.span(s, 2.08, 2.55, Curves.easeInOut);
          final again = clock.idle >= 1 ? Motion.span(clock.loop.value, 0.04, 0.3, Curves.easeInOut) : 0.0;
          final p = first > 0 && first < 1 ? first : again;
          return Sheen(progress: p, strength: 0.6, band: 0.3, child: child!);
        },
        child: child,
      ),
    );
  }
}

/// Pops [child] in with a spring between [start] and [end] seconds, with an
/// optional ring that spreads from it as it lands.
class LaunchPop extends StatelessWidget {
  const LaunchPop({
    super.key,
    required this.intro,
    required this.start,
    required this.end,
    required this.child,
    this.bounce = 0.5,
    this.ring = false,
  });

  final Animation<double> intro;
  final double start;
  final double end;
  final double bounce;
  final bool ring;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    final color = Theme.of(context).colorScheme.primary;
    return AnimatedBuilder(
      animation: intro,
      builder: (context, child) {
        final s = intro.value * HomeLaunch.seconds;
        final v = Motion.springIn(s, start, end, bounce: bounce, freq: 2.6);
        final halo = ring ? Motion.span(s, start + 0.2, end + 0.32, Curves.linear) : 0.0;
        return CustomPaint(
          foregroundPainter: RipplePainter(progress: halo, color: color.withValues(alpha: 0.5), from: 1, to: 1.6),
          child: Opacity(
            opacity: Motion.span(s, start, start + 0.08, Curves.linear),
            child: Transform.scale(scale: math.max(0.0, v), child: child),
          ),
        );
      },
      child: child,
    );
  }
}

/// The home's hero dish: it falls in with gravity, spinning a little and
/// stretched by its speed, lands at 0.80 s with a squash that rings out,
/// throws out bits, specks and mint leaves, and then floats over a soft
/// glow while the home is open. Falls back to [photoUrl] (a restaurant's
/// cover, round) if the art cannot load.
class LaunchDish extends StatelessWidget {
  const LaunchDish({super.key, required this.clock, required this.size, this.photoUrl});

  final LaunchClock clock;

  /// The dish's height; it is a little wider than tall.
  final double size;
  final String? photoUrl;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final fresh = FreshStyle.of(context);
    final dir = Motion.dir(context);
    final h = size;
    final w = size * 1.17;
    final photo = photoUrl;
    final Widget fallback = photo == null
        ? SizedBox(width: w, height: h)
        : Center(
            child: Container(
              width: h,
              height: h,
              padding: const EdgeInsets.all(4),
              decoration: BoxDecoration(shape: BoxShape.circle, color: fresh.card, boxShadow: fresh.cardShadow),
              child: ClipOval(
                child: ColoredBox(
                  color: fresh.tile,
                  child: CoverImage(
                    url: photo,
                    fallback: Center(child: Icon(Icons.restaurant_rounded, size: h * 0.3, color: fresh.sub)),
                  ),
                ),
              ),
            ),
          );
    final dish = Image.asset(
      BrandArt.heroDish,
      width: w,
      height: h,
      fit: BoxFit.contain,
      filterQuality: FilterQuality.medium,
      gaplessPlayback: true,
      errorBuilder: (_, _, _) => fallback,
    );
    final leafW = w * 0.3;
    final leaf = Transform.flip(
      flipX: dir < 0,
      child: Image.asset(
        BrandArt.heroLeaf,
        width: leafW,
        height: leafW * 274 / 360,
        filterQuality: FilterQuality.medium,
        gaplessPlayback: true,
        errorBuilder: (_, _, _) => const SizedBox.shrink(),
      ),
    );
    return ExcludeSemantics(
      child: RepaintBoundary(
        child: SizedBox(
          width: w,
          height: h,
          child: AnimatedBuilder(
            animation: clock.both,
            builder: (context, _) {
              final s = clock.s;
              final idle = clock.idle;
              final p = Motion.span(s, 0.4, HomeLaunch.land, Curves.linear);
              final gone = s < 0.4;
              final squash = s >= HomeLaunch.land ? Motion.ring(s - HomeLaunch.land, freq: 2.3, decay: 6.2) : 0.0;
              final speed = s < HomeLaunch.land ? p * p : 0.0;
              final floatY = -4 * clock.wave(1) * idle;
              final tilt = 0.016 * clock.wave(1, 0.15) * idle;
              final lifted = (-floatY / 4).clamp(-1.0, 1.0);
              return Stack(
                clipBehavior: Clip.none,
                children: [
                  // The glow behind the dish, breathing when idle.
                  Positioned.fill(
                    child: CustomPaint(
                      painter: _GlowPainter(
                        glow: Motion.span(s, 0.5, 1.5, Curves.easeOut),
                        breathe: 1 + 0.08 * math.sin(2 * math.pi * clock.loop.value) * idle,
                        color: scheme.secondary,
                        deep: scheme.primary,
                      ),
                    ),
                  ),
                  // The contact shadow: wide and faint high up, tight at touchdown.
                  Positioned.fill(
                    child: CustomPaint(
                      painter: _ShadowPainter(p: gone ? 0 : p * p, squash: squash, lifted: lifted, light: scheme.primary),
                    ),
                  ),
                  Opacity(
                    opacity: gone ? 0 : 1,
                    child: Transform.translate(
                      offset: Offset(
                        170 * dir * math.pow(1 - p, 1.25).toDouble(),
                        -(h * 2 + 320) * (1 - p * p) + floatY,
                      ),
                      child: Transform.rotate(
                        angle: dir * (-0.62 * math.pow(1 - p, 1.6).toDouble() + tilt),
                        alignment: const Alignment(0, 0.8),
                        child: Transform.scale(
                          scaleX: 1 - 0.045 * speed + 0.085 * squash,
                          scaleY: 1 + 0.07 * speed - 0.13 * squash,
                          alignment: const Alignment(0, 0.8),
                          child: dish,
                        ),
                      ),
                    ),
                  ),
                  Positioned.fill(
                    child: IgnorePointer(
                      child: CustomPaint(
                        painter: _BitsPainter(clock: clock, dir: dir, scheme: scheme),
                      ),
                    ),
                  ),
                  for (final l in _leaves) _leaf(l, w, h, leafW, dir, leaf),
                ],
              );
            },
          ),
        ),
      ),
    );
  }

  // (end as a share of the dish width from its rim, end scale, spin turns,
  // duration, fades out, delay)
  static const _leaves = <(Offset, double, double, double, bool, double)>[
    (Offset(-0.62, -0.42), 1.0, -1.15, 0.62, false, 0.0),
    (Offset(-1.25, -0.95), 0.62, 1.6, 0.86, true, 0.03),
    (Offset(-0.8, -0.55), 0.5, -2.1, 0.74, true, 0.06),
    (Offset(0.55, -1.0), 0.44, 1.3, 0.7, true, 0.02),
  ];

  Widget _leaf((Offset, double, double, double, bool, double) l, double w, double h, double leafW, double dir, Widget leaf) {
    final (end, endScale, spin, dur, fades, delay) = l;
    final s = clock.s;
    final t = s - HomeLaunch.land - delay;
    final origin = Offset(w / 2, h * 0.4);
    final leafH = leafW * 274 / 360;
    if (t <= 0) return const Positioned(left: 0, top: 0, child: SizedBox.shrink());
    final q = (t / dur).clamp(0.0, 1.0);
    if (fades && q >= 1) return const Positioned(left: 0, top: 0, child: SizedBox.shrink());
    final e = fades ? Curves.easeOutQuad.transform(q) : Curves.easeOutCubic.transform(q);
    final b = origin + Offset(end.dx * w * dir, end.dy * w);
    final control = Offset(Motion.lerp(origin.dx, b.dx, 0.55), math.min(origin.dy, b.dy) - (fades ? 110 : 70));
    var c = Motion.bezier(origin, control, b, e);
    var rot = spin * 2 * math.pi * (1 - e);
    if (!fades) {
      // It settles with a little rocking, then drifts on the idle loop.
      rot += q >= 1 ? 0.16 * Motion.ring(t - dur, freq: 1.8, decay: 4.5) : 0;
      final idle = clock.idle;
      c = c.translate(1.5 * clock.wave(1, 0.3) * idle, -4 * clock.wave(2) * idle);
      rot += 0.07 * clock.wave(1) * idle;
    }
    final scale = Motion.lerp(0.35, endScale, math.min(1.0, e * 1.4));
    final opacity = fades ? (1 - Curves.easeIn.transform(q)).clamp(0.0, 1.0) : math.min(1.0, q * 5);
    return Positioned(
      left: c.dx - leafW / 2,
      top: c.dy - leafH / 2,
      child: Opacity(
        opacity: opacity,
        child: Transform.rotate(angle: rot * dir, child: Transform.scale(scale: scale, child: leaf)),
      ),
    );
  }
}

class _GlowPainter extends CustomPainter {
  const _GlowPainter({required this.glow, required this.breathe, required this.color, required this.deep});

  final double glow;
  final double breathe;
  final Color color;
  final Color deep;

  @override
  void paint(Canvas canvas, Size size) {
    if (glow <= 0) return;
    final c = size.center(Offset.zero);
    final r = size.width * 0.95 * breathe;
    canvas.drawCircle(
      c,
      r,
      Paint()
        ..shader = RadialGradient(
          colors: [color.withValues(alpha: 0.24 * glow), deep.withValues(alpha: 0.05 * glow), deep.withValues(alpha: 0)],
          stops: const [0, 0.55, 1],
        ).createShader(Rect.fromCircle(center: c, radius: r)),
    );
  }

  @override
  bool shouldRepaint(_GlowPainter oldDelegate) =>
      oldDelegate.glow != glow || oldDelegate.breathe != breathe || oldDelegate.color != color || oldDelegate.deep != deep;
}

class _ShadowPainter extends CustomPainter {
  const _ShadowPainter({required this.p, required this.squash, required this.lifted, required this.light});

  final double p;
  final double squash;
  final double lifted;
  final Color light;

  @override
  void paint(Canvas canvas, Size size) {
    if (p <= 0) return;
    final c = Offset(size.width / 2, size.height * 0.95);
    final w = Motion.lerp(size.width * 1.3, size.width * 0.95, p) * (1 + 0.06 * squash) * (1 + 0.03 * lifted);
    final h = Motion.lerp(30, 12, p);
    canvas
      ..drawOval(
        Rect.fromCenter(center: c, width: w, height: h),
        Paint()
          ..color = const Color(0xFF46322A).withValues(alpha: 0.26 * p * p * p * p * (1 - 0.2 * lifted))
          ..maskFilter = const MaskFilter.blur(BlurStyle.normal, 9),
      )
      // A bounce of the brand colour under the dish.
      ..drawOval(
        Rect.fromCenter(center: c.translate(size.width * 0.3, 4), width: size.width * 0.45, height: 24),
        Paint()
          ..color = light.withValues(alpha: 0.22 * p)
          ..maskFilter = const MaskFilter.blur(BlurStyle.normal, 14),
      );
  }

  @override
  bool shouldRepaint(_ShadowPainter oldDelegate) =>
      oldDelegate.p != p || oldDelegate.squash != squash || oldDelegate.lifted != lifted || oldDelegate.light != light;
}

/// Bits thrown out by the landing (drag and gravity, in closed form) and
/// the specks that fly to rest beside the dish and drift when idle.
class _BitsPainter extends CustomPainter {
  _BitsPainter({required this.clock, required this.dir, required this.scheme});

  final LaunchClock clock;
  final double dir;
  final ColorScheme scheme;

  // Where the specks rest, from the rim, as a share of the dish width.
  static const _rest = <(Offset, double, Color)>[
    (Offset(0.01, -0.45), 2.6, Color(0xFF8C4A26)),
    (Offset(0.16, -0.44), 1.1, Color(0xFF9A5A33)),
    (Offset(-0.03, -0.33), 1.4, Color(0xFF8C4A26)),
    (Offset(-0.02, -0.39), 0.9, Color(0xFFA8643A)),
    (Offset(-0.09, -0.27), 1.6, Color(0xFF7E3F1E)),
    (Offset(-0.15, -0.2), 1.3, Color(0xFF94502A)),
    (Offset(-0.24, -0.12), 1.6, Color(0xFF8C4A26)),
    (Offset(-0.38, -0.02), 1.5, Color(0xFF7E3F1E)),
    (Offset(-0.41, 0.03), 1.0, Color(0xFF9A5A33)),
    (Offset(-0.29, -0.07), 1.1, Color(0xFFB0532C)),
  ];

  static final _bits = () {
    final r = math.Random(7);
    return [
      for (var i = 0; i < 22; i++)
        (
          angle: -math.pi * (0.18 + 0.78 * r.nextDouble()),
          speed: 160 + r.nextDouble() * 300,
          size: 1.4 + r.nextDouble() * 2.6,
          tone: r.nextInt(6),
          life: 0.8 + r.nextDouble() * 0.5,
          spin: (r.nextDouble() - 0.5) * 14,
          long: r.nextDouble() < 0.4,
        ),
    ];
  }();

  @override
  void paint(Canvas canvas, Size size) {
    final s = clock.s;
    final t = s - HomeLaunch.land;
    if (t <= 0) return;
    final o = Offset(size.width / 2, size.height * 0.4);
    final paint = Paint();
    final tones = [
      scheme.primary,
      Color.lerp(scheme.primary, Colors.black, 0.3)!,
      scheme.secondary,
      Color.lerp(scheme.secondary, Colors.white, 0.35)!,
      const Color(0xFFE2402B),
      const Color(0xFF8C4A26),
    ];

    const k = 2.4;
    const g = 980.0;
    for (final b in _bits) {
      if (t > b.life) continue;
      final vx = math.cos(b.angle) * b.speed * dir;
      final vy = math.sin(b.angle) * b.speed;
      final e = (1 - math.exp(-k * t)) / k;
      final x = o.dx + vx * e;
      final y = o.dy + vy * e + g * (t / k - e / k);
      paint.color = tones[b.tone].withValues(alpha: 1 - Motion.span(t, b.life * 0.55, b.life));
      if (b.long) {
        canvas
          ..save()
          ..translate(x, y)
          ..rotate(b.spin * t)
          ..drawOval(Rect.fromCenter(center: Offset.zero, width: b.size * 2.6, height: b.size * 1.2), paint)
          ..restore();
      } else {
        canvas.drawCircle(Offset(x, y), b.size, paint);
      }
    }

    final idle = clock.idle;
    for (var i = 0; i < _rest.length; i++) {
      final (share, r, color) = _rest[i];
      final q = Motion.span(t, 0.02 * i, 0.42 + 0.03 * i, Curves.easeOutCubic);
      if (q <= 0) continue;
      final end = o + Offset(share.dx * size.width * dir, share.dy * size.width);
      final control = Offset(Motion.lerp(o.dx, end.dx, 0.5), math.min(o.dy, end.dy) - 40 - 6.0 * i);
      final drift = idle * (0.8 + 0.15 * i);
      final p = Motion.bezier(o, control, end, q).translate(
        1.2 * math.sin(2 * math.pi * (clock.loop.value + i * 0.13)) * drift,
        -1.8 * math.sin(2 * math.pi * (clock.loop.value * 2 + i * 0.07)) * drift,
      );
      paint.color = color.withValues(alpha: math.min(1.0, q * 4));
      canvas.drawCircle(p, r * Motion.lerp(1.6, 1, q), paint);
    }
  }

  // Rebuilt with the dish on every frame of the launch and idle loop.
  @override
  bool shouldRepaint(_BitsPainter oldDelegate) => true;
}
