import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';

/// Type scale. Latin text uses Manrope. Arabic uses IBM Plex Sans Arabic,
/// which pairs well with Manrope's geometric shapes.
abstract final class AppTypography {
  /// Tabular figures keep timers, prices and counters from jittering.
  static const List<FontFeature> tabular = [FontFeature.tabularFigures()];

  /// Builds the text theme.
  ///
  /// Set [useGoogleFonts] to false in tests or when fonts are bundled
  /// under a different family name. The platform font is then used.
  static TextTheme textTheme({
    required Color color,
    required Color muted,
    bool arabic = false,
    bool useGoogleFonts = true,
  }) {
    final base = TextTheme(
      displayLarge: _s(48, FontWeight.w700, 1.08, -1.0, color),
      displayMedium: _s(40, FontWeight.w700, 1.1, -0.8, color),
      displaySmall: _s(32, FontWeight.w700, 1.15, -0.5, color),
      headlineLarge: _s(28, FontWeight.w700, 1.2, -0.4, color),
      headlineMedium: _s(24, FontWeight.w700, 1.25, -0.3, color),
      headlineSmall: _s(20, FontWeight.w700, 1.3, -0.2, color),
      titleLarge: _s(18, FontWeight.w600, 1.35, -0.1, color),
      titleMedium: _s(16, FontWeight.w600, 1.4, 0, color),
      titleSmall: _s(14, FontWeight.w600, 1.4, 0, color),
      bodyLarge: _s(16, FontWeight.w400, 1.55, 0, color),
      bodyMedium: _s(14, FontWeight.w400, 1.5, 0, color),
      bodySmall: _s(12, FontWeight.w400, 1.45, 0.1, muted),
      labelLarge: _s(15, FontWeight.w600, 1.2, 0.1, color),
      labelMedium: _s(13, FontWeight.w600, 1.2, 0.2, color),
      labelSmall: _s(11, FontWeight.w600, 1.2, 0.4, muted),
    );

    if (!useGoogleFonts) return base;
    return arabic
        ? GoogleFonts.ibmPlexSansArabicTextTheme(base)
        : GoogleFonts.manropeTextTheme(base);
  }

  static TextStyle _s(
    double size,
    FontWeight weight,
    double height,
    double letterSpacing,
    Color color,
  ) {
    return TextStyle(
      fontSize: size,
      fontWeight: weight,
      height: height,
      letterSpacing: letterSpacing,
      color: color,
    );
  }
}
