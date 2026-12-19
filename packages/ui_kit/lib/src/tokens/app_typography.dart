import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';

/// Type scale. Latin text uses Manrope. Arabic uses IBM Plex Sans Arabic,
/// which pairs well with Manrope's geometric shapes.
///
/// The customer app's fresh look ([fresh]) sets Latin text in Figtree,
/// geometric and slightly tight, with heavier headlines; Arabic keeps IBM
/// Plex Sans Arabic, a touch bolder to sit beside it.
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
    bool fresh = false,
  }) {
    if (fresh) {
      return _fresh(color: color, muted: muted, arabic: arabic, useGoogleFonts: useGoogleFonts);
    }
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

  static TextTheme _fresh({
    required Color color,
    required Color muted,
    required bool arabic,
    required bool useGoogleFonts,
  }) {
    // Latin tracking is tightened in proportion to size (about -1.5 % to
    // -2.5 %); Arabic is never tracked: it would break the joins.
    double t(double size, double em) => arabic ? 0 : size * em;
    final base = TextTheme(
      displayLarge: _s(46, FontWeight.w800, 1.04, t(46, -0.03), color),
      displayMedium: _s(38, FontWeight.w800, 1.06, t(38, -0.03), color),
      displaySmall: _s(31, FontWeight.w800, 1.1, t(31, -0.028), color),
      headlineLarge: _s(27.5, FontWeight.w800, 1.15, t(27.5, -0.025), color),
      headlineMedium: _s(23.5, FontWeight.w700, 1.2, t(23.5, -0.025), color),
      headlineSmall: _s(20.5, FontWeight.w700, 1.25, t(20.5, -0.022), color),
      titleLarge: _s(18, FontWeight.w700, 1.3, t(18, -0.02), color),
      titleMedium: _s(16.5, FontWeight.w700, 1.35, t(16.5, -0.018), color),
      titleSmall: _s(14.5, FontWeight.w600, 1.4, t(14.5, -0.012), color),
      bodyLarge: _s(16, FontWeight.w400, 1.5, t(16, -0.01), color),
      bodyMedium: _s(14.5, FontWeight.w400, 1.48, t(14.5, -0.008), color),
      bodySmall: _s(12.8, FontWeight.w400, 1.42, t(12.8, -0.004), muted),
      labelLarge: _s(15.5, FontWeight.w700, 1.2, t(15.5, -0.015), color),
      labelMedium: _s(13.5, FontWeight.w600, 1.2, t(13.5, -0.01), color),
      labelSmall: _s(11.5, FontWeight.w700, 1.2, t(11.5, 0.01), muted),
    );
    if (!useGoogleFonts) return base;
    return arabic ? GoogleFonts.ibmPlexSansArabicTextTheme(base) : GoogleFonts.figtreeTextTheme(base);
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
