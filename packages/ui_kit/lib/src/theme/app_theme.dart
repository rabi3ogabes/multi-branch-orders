import 'package:flutter/material.dart';

import '../tokens/app_colors.dart';
import '../tokens/app_dimens.dart';
import '../tokens/app_typography.dart';
import 'app_tokens.dart';

/// Brand identity colours, as stored on the backend's `brands.colors_json`.
@immutable
class BrandColors {
  const BrandColors({required this.primary, this.secondary});

  /// Company default, used before a brand is known.
  static const BrandColors company = BrandColors(
    primary: AppPalette.saffron,
    secondary: AppPalette.charcoal,
  );

  /// Parses `#RRGGBB` / `RRGGBB` hex strings from the API. Falls back to
  /// [company] colours on bad input, so a typo never crashes the app.
  factory BrandColors.fromHex({required String primary, String? secondary}) {
    return BrandColors(
      primary: _parseHex(primary) ?? company.primary,
      secondary: secondary == null ? null : _parseHex(secondary),
    );
  }

  final Color primary;
  final Color? secondary;

  static Color? _parseHex(String value) {
    final hex = value.replaceFirst('#', '').trim();
    if (hex.length != 6) return null;
    final parsed = int.tryParse(hex, radix: 16);
    return parsed == null ? null : Color(0xFF000000 | parsed);
  }

  @override
  bool operator ==(Object other) =>
      other is BrandColors &&
      other.primary == primary &&
      other.secondary == secondary;

  @override
  int get hashCode => Object.hash(primary, secondary);
}

/// Builds light and dark themes for a brand.
abstract final class AppTheme {
  static ThemeData light(
    BrandColors brand, {
    bool arabic = false,
    bool useGoogleFonts = true,
  }) => _build(
    brand,
    Brightness.light,
    arabic: arabic,
    useGoogleFonts: useGoogleFonts,
  );

  static ThemeData dark(
    BrandColors brand, {
    bool arabic = false,
    bool useGoogleFonts = true,
  }) => _build(
    brand,
    Brightness.dark,
    arabic: arabic,
    useGoogleFonts: useGoogleFonts,
  );

  /// Readable foreground for any background colour.
  static Color onColor(Color background) =>
      background.computeLuminance() > 0.45 ? AppPalette.ink950 : AppPalette.paper;

  static ThemeData _build(
    BrandColors brand,
    Brightness brightness, {
    required bool arabic,
    required bool useGoogleFonts,
  }) {
    final isDark = brightness == Brightness.dark;
    final tokens = isDark ? AppTokens.dark : AppTokens.light;

    final seeded = ColorScheme.fromSeed(
      seedColor: brand.primary,
      brightness: brightness,
      dynamicSchemeVariant: DynamicSchemeVariant.fidelity,
    );

    final scheme = seeded.copyWith(
      // Keep the exact brand colour: brand owners notice any shift.
      primary: brand.primary,
      onPrimary: onColor(brand.primary),
      secondary: brand.secondary ?? seeded.secondary,
      onSecondary: brand.secondary == null
          ? seeded.onSecondary
          : onColor(brand.secondary!),
      surface: isDark ? AppPalette.ink900 : AppPalette.ink50,
      onSurface: isDark ? AppPalette.ink50 : AppPalette.ink950,
      onSurfaceVariant: tokens.textMuted,
      surfaceContainerLowest: isDark ? AppPalette.ink950 : AppPalette.paper,
      surfaceContainerLow: isDark ? AppPalette.ink850 : AppPalette.paper,
      surfaceContainer: isDark ? AppPalette.ink850 : AppPalette.ink100,
      surfaceContainerHigh: isDark ? AppPalette.ink800 : AppPalette.ink100,
      surfaceContainerHighest: isDark ? AppPalette.ink700 : AppPalette.ink200,
      outline: tokens.border,
      outlineVariant: tokens.border.withValues(alpha: 0.6),
      error: tokens.danger,
      onError: tokens.onDanger,
    );

    final textTheme = AppTypography.textTheme(
      color: scheme.onSurface,
      muted: tokens.textMuted,
      arabic: arabic,
      useGoogleFonts: useGoogleFonts,
    );

    return ThemeData(
      brightness: brightness,
      colorScheme: scheme,
      textTheme: textTheme,
      scaffoldBackgroundColor: scheme.surface,
      canvasColor: scheme.surface,
      splashFactory: InkSparkle.splashFactory,
      visualDensity: VisualDensity.standard,
      materialTapTargetSize: MaterialTapTargetSize.padded,
      extensions: [tokens],
      cardTheme: CardThemeData(
        color: tokens.surfaceRaised,
        elevation: 0,
        margin: EdgeInsets.zero,
        shape: RoundedRectangleBorder(
          borderRadius: AppRadius.lgAll,
          side: BorderSide(color: tokens.border.withValues(alpha: 0.7)),
        ),
      ),
      dividerTheme: DividerThemeData(
        color: tokens.border,
        thickness: 1,
        space: 1,
      ),
      bottomSheetTheme: BottomSheetThemeData(
        backgroundColor: tokens.surfaceRaised,
        surfaceTintColor: Colors.transparent,
        showDragHandle: true,
        dragHandleColor: tokens.border,
        shape: const RoundedRectangleBorder(
          borderRadius: BorderRadius.vertical(
            top: Radius.circular(AppRadius.xl),
          ),
        ),
      ),
      snackBarTheme: SnackBarThemeData(
        behavior: SnackBarBehavior.floating,
        backgroundColor: isDark ? AppPalette.ink100 : AppPalette.ink900,
        contentTextStyle: textTheme.bodyMedium?.copyWith(
          color: isDark ? AppPalette.ink950 : AppPalette.ink50,
        ),
        shape: const RoundedRectangleBorder(borderRadius: AppRadius.mdAll),
      ),
      progressIndicatorTheme: ProgressIndicatorThemeData(
        color: scheme.primary,
        linearTrackColor: tokens.surfaceSunken,
      ),
      pageTransitionsTheme: const PageTransitionsTheme(
        builders: {
          TargetPlatform.android: FadeForwardsPageTransitionsBuilder(),
          TargetPlatform.iOS: CupertinoPageTransitionsBuilder(),
        },
      ),
    );
  }
}
