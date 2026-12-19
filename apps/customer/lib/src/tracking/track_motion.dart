import 'dart:async';
import 'dart:math' as math;

import 'package:flutter/material.dart';
import 'package:ui_kit/ui_kit.dart';

import '../foodcourt/home_launch.dart';
import '../shared/map_tiles.dart';

/// The tracking page's opening, 1.4 s, after the kit: the map is revealed
/// in a wave from the courier, who rides in, the route draws itself, the
/// home pin drops with a ripple, the ETA counts down to the real one and
/// the cards rise with their avatar, call button and progress checks
/// popping in turn. An idle loop then keeps pulses flowing along the route,
/// the home pin rippling and the courier bobbing.
abstract final class TrackIntro {
  static const double seconds = 1.4;
  static const Duration duration = Duration(milliseconds: 1400);

  /// The idle loop after the opening.
  static const Duration loop = Duration(seconds: 6);
}

/// "12 min" that, as the page opens, counts down from six minutes more to
/// the real time left, rolling like an odometer, then keeps itself fresh.
class EtaCountdown extends StatefulWidget {
  const EtaCountdown({
    super.key,
    required this.at,
    required this.minutesLabel,
    required this.dueLabel,
    this.style,
  });

  /// When the order is promised.
  final DateTime at;
  final String Function(int minutes) minutesLabel;

  /// Shown once the time is reached.
  final String dueLabel;
  final TextStyle? style;

  @override
  State<EtaCountdown> createState() => _EtaCountdownState();
}

class _EtaCountdownState extends State<EtaCountdown> {
  Timer? _tick;

  @override
  void initState() {
    super.initState();
    _tick = Timer.periodic(const Duration(seconds: 15), (_) {
      if (mounted) setState(() {});
    });
  }

  @override
  void dispose() {
    _tick?.cancel();
    super.dispose();
  }

  String _label(int minutes) => minutes <= 0 ? widget.dueLabel : widget.minutesLabel(minutes);

  @override
  Widget build(BuildContext context) {
    final real = EtaText.minutesLeft(widget.at, DateTime.now());
    final style = (widget.style ?? DefaultTextStyle.of(context).style).copyWith(fontFeatures: AppTypography.tabular);
    final scope = IntroScope.maybeOf(context);
    if (scope == null) return OdometerText(_label(real), style: style);
    return AnimatedBuilder(
      animation: scope.intro,
      builder: (context, _) {
        final extra = 6 - (6 * Motion.span(scope.now, 0.15, 1.05, Curves.easeOut)).round();
        return OdometerText(_label(real + extra), style: style);
      },
    );
  }
}

/// The map coming into view in a wave from [origin] (a share of its size).
class MapReveal extends StatelessWidget {
  const MapReveal({super.key, required this.origin, required this.child});

  final Offset origin;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    final scope = IntroScope.maybeOf(context);
    if (scope == null) return child;
    return AnimatedBuilder(
      animation: scope.intro,
      builder: (context, child) {
        final p = Motion.span(scope.now, 0, 0.9, Curves.easeOutCubic);
        final done = p >= 1;
        // One widget type throughout, so the map underneath keeps its state.
        return ClipPath(
          clipper: done ? null : _RevealClipper(progress: p, origin: origin),
          clipBehavior: done ? Clip.none : Clip.antiAlias,
          child: child,
        );
      },
      child: child,
    );
  }
}

class _RevealClipper extends CustomClipper<Path> {
  const _RevealClipper({required this.progress, required this.origin});

  final double progress;
  final Offset origin;

  @override
  Path getClip(Size size) {
    // The map fits its points with 56 px of padding.
    final c = Offset(
      56 + origin.dx.clamp(0.0, 1.0) * math.max(0.0, size.width - 112),
      56 + origin.dy.clamp(0.0, 1.0) * math.max(0.0, size.height - 112),
    );
    final far = [
      Offset.zero,
      Offset(size.width, 0),
      Offset(0, size.height),
      Offset(size.width, size.height),
    ].map((corner) => (corner - c).distance).reduce(math.max);
    return Path()..addOval(Rect.fromCircle(center: c, radius: far * progress));
  }

  @override
  bool shouldReclip(_RevealClipper oldClipper) => oldClipper.progress != progress || oldClipper.origin != origin;
}

/// The courier on the map: the app's scooter art, facing the way it rides
/// ([faceLeft]). It rides in from behind as the page opens, juddering to a
/// stop, then bobs gently.
class CourierRider extends StatelessWidget {
  const CourierRider({super.key, required this.faceLeft, this.size = 64});

  final bool faceLeft;
  final double size;

  @override
  Widget build(BuildContext context) {
    final success = AppTokens.of(context).success;
    final art = Transform.flip(
      flipX: faceLeft,
      child: Image.asset(
        BrandArt.courier,
        width: size,
        height: size,
        fit: BoxFit.contain,
        // Only if the file fails to load: the old scooter pin.
        errorBuilder: (_, _, _) => MapPin(color: success, icon: Icons.two_wheeler_rounded, size: 48),
      ),
    );
    final scope = IntroScope.maybeOf(context);
    if (scope == null) return art;
    final loop = scope.loop;
    final back = faceLeft ? 1.0 : -1.0;
    return AnimatedBuilder(
      animation: loop == null ? scope.intro : Listenable.merge([scope.intro, loop]),
      builder: (context, child) {
        final s = scope.now;
        final ride = Motion.span(s, 0.04, 0.82, Curves.easeOutCubic);
        final judder = 1.4 * math.sin(s * 38) * (1 - ride);
        final bob = loop == null ? 0.0 : 1.1 * math.sin(2 * math.pi * loop.value * 4) * ride;
        return Transform.translate(offset: Offset(150 * back * (1 - ride), judder + bob), child: child);
      },
      child: art,
    );
  }
}

/// "1.8 km" over the courier: pops in, then bobs.
class DistanceBubble extends StatelessWidget {
  const DistanceBubble({super.key, required this.label});

  final String label;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final bubble = DecoratedBox(
      decoration: BoxDecoration(color: fresh.card, borderRadius: FreshStyle.pill, boxShadow: fresh.floatShadow),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
        child: Text(
          label,
          maxLines: 1,
          style: theme.textTheme.labelLarge?.copyWith(
            color: theme.colorScheme.primary,
            fontWeight: FontWeight.w800,
            fontFeatures: AppTypography.tabular,
          ),
        ),
      ),
    );
    final scope = IntroScope.maybeOf(context);
    if (scope == null) return bubble;
    final loop = scope.loop;
    return AnimatedBuilder(
      animation: loop == null ? scope.intro : Listenable.merge([scope.intro, loop]),
      builder: (context, child) {
        final s = scope.now;
        final pop = Motion.springIn(s, 0.72, 1.12, bounce: 0.5);
        final bob = loop == null ? 0.0 : -3 * math.sin(2 * math.pi * loop.value * 2) * pop;
        return Opacity(
          opacity: Motion.span(s, 0.72, 0.8, Curves.linear),
          child: Transform.translate(
            offset: Offset(0, bob),
            child: Transform.scale(scale: math.max(0.01, pop), alignment: Alignment.bottomCenter, child: child),
          ),
        );
      },
      child: bubble,
    );
  }
}

/// The home pin: drops in with a spring, lands with a ripple, and keeps
/// rippling every few seconds while the order is on its way.
class HomePinDrop extends StatelessWidget {
  const HomePinDrop({super.key, required this.color, this.size = 40});

  final Color color;
  final double size;

  @override
  Widget build(BuildContext context) {
    final pin = MapPin(color: color, icon: Icons.home_rounded, size: size);
    final scope = IntroScope.maybeOf(context);
    if (scope == null) return Center(child: pin);
    final loop = scope.loop;
    return AnimatedBuilder(
      animation: loop == null ? scope.intro : Listenable.merge([scope.intro, loop]),
      builder: (context, child) {
        final s = scope.now;
        final drop = Motion.springIn(s, 0.86, 1.3, bounce: 0.45);
        final ripple = s < TrackIntro.seconds || loop == null
            ? Motion.span(s, 1.0, 1.4, Curves.linear)
            : (loop.value * 2) % 1;
        return CustomPaint(
          painter: RipplePainter(progress: ripple, color: color.withValues(alpha: 0.55), from: 0.3, to: 1),
          child: Center(
            child: Opacity(
              opacity: Motion.span(s, 0.86, 0.95, Curves.linear),
              child: Transform.translate(offset: Offset(0, -46 * (1 - drop)), child: child),
            ),
          ),
        );
      },
      child: pin,
    );
  }
}

/// The route's glowing head while it draws itself.
class RouteHead extends StatelessWidget {
  const RouteHead({super.key, required this.color});

  final Color color;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Container(
        width: 12,
        height: 12,
        decoration: BoxDecoration(
          color: Colors.white,
          shape: BoxShape.circle,
          border: Border.all(color: color, width: 3),
          boxShadow: [BoxShadow(color: color.withValues(alpha: 0.6), blurRadius: 8, spreadRadius: 2)],
        ),
      ),
    );
  }
}

/// A small white light flowing along the route; [glow] 0..1 fades it at
/// the ends.
class RoutePulse extends StatelessWidget {
  const RoutePulse({super.key, required this.glow});

  final double glow;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Container(
        width: 6,
        height: 6,
        decoration: BoxDecoration(
          color: Colors.white.withValues(alpha: 0.95 * glow),
          shape: BoxShape.circle,
        ),
      ),
    );
  }
}

/// The "enjoy your meal" gift: the app's gift-box art pops in and gives a
/// little wiggle every four seconds. [fallback] shows only if the file
/// fails to load.
class GiftArt extends StatefulWidget {
  const GiftArt({super.key, required this.fallback, this.size = 60});

  final Widget fallback;
  final double size;

  @override
  State<GiftArt> createState() => _GiftArtState();
}

class _GiftArtState extends State<GiftArt> with TickerProviderStateMixin {
  late final AnimationController _pop = AnimationController(vsync: this, duration: const Duration(milliseconds: 460));
  late final AnimationController _wiggle = AnimationController(vsync: this, duration: const Duration(seconds: 4));
  bool _started = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    if (Motion.reduced(context)) {
      _pop.value = 1;
    } else {
      unawaited(_pop.forward());
      unawaited(_wiggle.repeat());
    }
  }

  @override
  void dispose() {
    _pop.dispose();
    _wiggle.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final art = Image.asset(
      BrandArt.gift,
      width: widget.size,
      height: widget.size * 360 / 352,
      fit: BoxFit.contain,
      errorBuilder: (_, _, _) => widget.fallback,
    );
    return AnimatedBuilder(
      animation: Listenable.merge([_pop, _wiggle]),
      builder: (context, child) {
        final scale = Motion.springIn(_pop.value, 0, 1, bounce: 0.3);
        final t = _wiggle.value * 4;
        final angle = t < 1.2 ? 0.16 * math.sin(2 * math.pi * 3 * t) * math.exp(-4 * t) : 0.0;
        return Transform.rotate(
          angle: angle,
          alignment: Alignment.bottomCenter,
          child: Transform.scale(scale: math.max(0.01, scale), child: child),
        );
      },
      child: art,
    );
  }
}
