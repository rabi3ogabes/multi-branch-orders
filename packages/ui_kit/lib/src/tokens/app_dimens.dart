import 'package:flutter/animation.dart';
import 'package:flutter/painting.dart';

/// 4-point spacing scale.
abstract final class AppSpace {
  static const double xxs = 2;
  static const double xs = 4;
  static const double sm = 8;
  static const double md = 12;
  static const double lg = 16;
  static const double xl = 24;
  static const double xxl = 32;
  static const double xxxl = 48;
  static const double huge = 64;
}

/// Corner radii.
abstract final class AppRadius {
  static const double sm = 8;
  static const double md = 12;
  static const double lg = 18;
  static const double xl = 24;
  static const double pill = 999;

  static const BorderRadius smAll = BorderRadius.all(Radius.circular(sm));
  static const BorderRadius mdAll = BorderRadius.all(Radius.circular(md));
  static const BorderRadius lgAll = BorderRadius.all(Radius.circular(lg));
  static const BorderRadius xlAll = BorderRadius.all(Radius.circular(xl));
  static const BorderRadius pillAll = BorderRadius.all(Radius.circular(pill));
}

/// Minimum touch targets. Kitchen screens are used with wet or gloved
/// hands, so they get the larger target.
abstract final class AppTouch {
  static const double min = 48;
  static const double kitchen = 64;
}

/// Motion tokens. Keep UI motion short and ease-out; nothing over 400ms.
abstract final class AppMotion {
  static const Duration instant = Duration(milliseconds: 100);
  static const Duration fast = Duration(milliseconds: 180);
  static const Duration base = Duration(milliseconds: 240);
  static const Duration slow = Duration(milliseconds: 320);
  static const Duration emphasis = Duration(milliseconds: 400);

  /// Default for elements entering or changing state.
  static const Curve standard = Cubic(0.2, 0, 0, 1);

  /// For elements leaving the screen.
  static const Curve exit = Cubic(0.3, 0, 1, 1);

  /// Gentle overshoot for confirmations (swipe complete, accept).
  static const Curve spring = Cubic(0.34, 1.36, 0.64, 1);
}

/// Soft, layered shadows (two layers read more natural than one).
abstract final class AppShadows {
  static const List<BoxShadow> sm = [
    BoxShadow(color: Color(0x0F000000), blurRadius: 2, offset: Offset(0, 1)),
    BoxShadow(color: Color(0x0A000000), blurRadius: 8, offset: Offset(0, 4)),
  ];
  static const List<BoxShadow> md = [
    BoxShadow(color: Color(0x12000000), blurRadius: 4, offset: Offset(0, 2)),
    BoxShadow(color: Color(0x0F000000), blurRadius: 24, offset: Offset(0, 12)),
  ];
  static const List<BoxShadow> lg = [
    BoxShadow(color: Color(0x14000000), blurRadius: 8, offset: Offset(0, 4)),
    BoxShadow(color: Color(0x14000000), blurRadius: 48, offset: Offset(0, 24)),
  ];
}
