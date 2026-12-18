import 'package:flutter/painting.dart';

/// Raw colour primitives. Never use these directly in widgets: read the
/// semantic colours from `Theme.of(context).colorScheme` or [AppTokens].
abstract final class AppPalette {
  // Warm neutrals: a touch of warmth reads more premium than pure grey.
  static const Color ink950 = Color(0xFF0E0D0C);
  static const Color ink900 = Color(0xFF171614);
  static const Color ink850 = Color(0xFF1E1C1A);
  static const Color ink800 = Color(0xFF282623);
  static const Color ink700 = Color(0xFF3A3733);
  static const Color ink600 = Color(0xFF55514B);
  static const Color ink500 = Color(0xFF75706A);
  static const Color ink400 = Color(0xFF9A958E);
  static const Color ink300 = Color(0xFFC2BDB6);
  static const Color ink200 = Color(0xFFE1DDD7);
  static const Color ink100 = Color(0xFFF0EDE8);
  static const Color ink50 = Color(0xFFF8F6F3);
  static const Color paper = Color(0xFFFFFFFF);

  // Sufra: Qatar maroon with a saffron-gold accent. Brands override the
  // primary inside their own storefront.
  static const Color maroon = Color(0xFF8A1538);
  static const Color maroonDeep = Color(0xFF5C0F26);
  static const Color gold = Color(0xFFD4A24E);
  static const Color cream = Color(0xFFF8F2E9);

  /// The earlier default accent, kept for brands that chose it.
  static const Color saffron = Color(0xFFD98A1F);
  static const Color charcoal = Color(0xFF2B2A28);

  // Semantic hues tuned for legibility in both light and dark modes.
  static const Color successLight = Color(0xFF1F8A55);
  static const Color successDark = Color(0xFF4CC38A);
  static const Color warningLight = Color(0xFFB7791F);
  static const Color warningDark = Color(0xFFF2B54A);
  static const Color dangerLight = Color(0xFFC2362F);
  static const Color dangerDark = Color(0xFFF2706A);
  static const Color infoLight = Color(0xFF2F6FC2);
  static const Color infoDark = Color(0xFF6EA8F2);
}
