import 'dart:math' as math;

import 'package:flutter/widgets.dart';

/// The motion vocabulary of the fresh look: a few curves and the pure
/// functions every choreographed screen reads its frame from.
///
/// A timeline is one controller; each part asks "how far am I through my
/// window?" with [span] or [springIn], so any frame can be drawn directly
/// from the controller's value and the result is the same on every device.
abstract final class Motion {
  /// Soft ease-out: things arriving.
  static const Curve gentle = Cubic(0.22, 1, 0.32, 1);

  /// Quick start, long settle: sheets, bars, the leading edge of a stretch.
  static const Curve swift = Cubic(0.16, 0.9, 0.24, 1);

  /// A small overshoot: buttons springing back, a + turning.
  static const Curve settle = Cubic(0.34, 1.45, 0.42, 1);

  /// Symmetric ease for loops and paths.
  static const Curve glide = Cubic(0.65, 0, 0.35, 1);

  /// How far [t] is through the window from [begin] to [end], shaped by
  /// [curve]: 0 before it, 1 after it.
  static double span(double t, double begin, double end, [Curve curve = gentle]) {
    if (end <= begin) return t >= end ? 1 : 0;
    return curve.transform(((t - begin) / (end - begin)).clamp(0.0, 1.0));
  }

  /// [a] to [b] by [t] (not clamped, so springs may overshoot).
  static double lerp(double a, double b, double t) => a + (b - a) * t;

  /// An under-damped spring from 0 to 1 over [t] in 0..1, overshooting by
  /// about [bounce].
  static double spring(double t, {double bounce = 0.4, double freq = 3.2}) {
    if (t <= 0) return 0;
    if (t >= 1) return 1;
    return 1 - math.exp(-6.4 * t) * math.cos(freq * math.pi * t) * (1 + bounce * (1 - t));
  }

  /// [spring] played inside the window from [begin] to [end] of a timeline.
  static double springIn(double t, double begin, double end, {double bounce = 0.4, double freq = 3.2}) {
    if (t <= begin) return 0;
    if (t >= end) return 1;
    return spring((t - begin) / (end - begin), bounce: bounce, freq: freq);
  }

  /// A damped ring that starts at 1 and dies away, [t] seconds after an
  /// impulse: a landing squash, a bump, a rock.
  static double ring(double t, {double freq = 2.6, double decay = 7.5}) {
    if (t < 0) return 0;
    return math.exp(-decay * t) * math.cos(2 * math.pi * freq * t);
  }

  /// The point at [t] on the quadratic curve from [a] to [b] pulled towards
  /// [c].
  static Offset bezier(Offset a, Offset c, Offset b, double t) {
    final u = 1 - t;
    return a * (u * u) + c * (2 * u * t) + b * (t * t);
  }

  /// Whether the system asks for reduced motion: choreography then jumps to
  /// its end state and loops stand still.
  static bool reduced(BuildContext context) => MediaQuery.maybeDisableAnimationsOf(context) ?? false;

  /// [ms] for implicit animations, or zero under reduced motion.
  static Duration of(BuildContext context, int ms) => reduced(context) ? Duration.zero : Duration(milliseconds: ms);

  /// +1 in left-to-right text, -1 in right-to-left: multiply horizontal
  /// motion paths by it so they mirror in Arabic.
  static double dir(BuildContext context) => Directionality.maybeOf(context) == TextDirection.rtl ? -1 : 1;
}
