import 'package:flutter/material.dart';

import '../tokens/app_colors.dart';
import '../tokens/app_dimens.dart';
import '../tokens/app_typography.dart';
import 'app_tokens.dart';
import 'fresh_style.dart';

/// Brand identity colours, as stored on the backend's `brands.colors_json`.
@immutable
class BrandColors {
  const BrandColors({required this.primary, this.secondary});

  /// Company default, used before a brand is known.
  static const BrandColors company = BrandColors(
    primary: AppPalette.maroon,
    secondary: AppPalette.gold,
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
    bool fresh = false,
  }) => _build(
    brand,
    Brightness.light,
    arabic: arabic,
    useGoogleFonts: useGoogleFonts,
    fresh: fresh,
  );

  static ThemeData dark(
    BrandColors brand, {
    bool arabic = false,
    bool useGoogleFonts = true,
    bool fresh = false,
  }) => _build(
    brand,
    Brightness.dark,
    arabic: arabic,
    useGoogleFonts: useGoogleFonts,
    fresh: fresh,
  );

  /// Readable foreground for any background colour.
  static Color onColor(Color background) =>
      background.computeLuminance() > 0.45 ? AppPalette.ink950 : AppPalette.paper;

  static ThemeData _build(
    BrandColors brand,
    Brightness brightness, {
    required bool arabic,
    required bool useGoogleFonts,
    bool fresh = false,
  }) {
    final isDark = brightness == Brightness.dark;
    final freshStyle = isDark ? FreshStyle.dark : FreshStyle.light;
    final baseTokens = isDark ? AppTokens.dark : AppTokens.light;
    final tokens = fresh
        ? baseTokens.copyWith(
            border: freshStyle.line,
            surfaceRaised: freshStyle.card,
            surfaceSunken: freshStyle.tile,
            textMuted: freshStyle.sub,
            skeletonBase: freshStyle.tile,
            skeletonHighlight: freshStyle.tileHi,
          )
        : baseTokens;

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
      surface: fresh ? freshStyle.page : (isDark ? AppPalette.ink900 : AppPalette.ink50),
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
      fresh: fresh,
    );

    final base = ThemeData(
      brightness: brightness,
      colorScheme: scheme,
      textTheme: textTheme,
      scaffoldBackgroundColor: scheme.surface,
      canvasColor: scheme.surface,
      splashFactory: InkSparkle.splashFactory,
      visualDensity: VisualDensity.standard,
      materialTapTargetSize: MaterialTapTargetSize.padded,
      extensions: [tokens, if (fresh) freshStyle],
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
      // Platform default transitions: fade-forwards on Android, Cupertino slide on iOS.
    );
    return fresh ? _freshen(base, scheme, textTheme, freshStyle) : base;
  }

  /// The fresh look's component themes: lifted cards without borders, pill
  /// buttons and chips, a soft search field and an underline tab indicator.
  static ThemeData _freshen(ThemeData base, ColorScheme scheme, TextTheme text, FreshStyle fresh) {
    const pill = StadiumBorder();
    final buttonText = text.labelLarge;
    return base.copyWith(
      appBarTheme: AppBarTheme(
        backgroundColor: fresh.page,
        foregroundColor: fresh.ink,
        surfaceTintColor: Colors.transparent,
        scrolledUnderElevation: 0,
        elevation: 0,
        centerTitle: false,
        titleTextStyle: text.titleLarge,
      ),
      cardTheme: CardThemeData(
        color: fresh.card,
        elevation: 0,
        margin: EdgeInsets.zero,
        shape: const RoundedRectangleBorder(borderRadius: FreshStyle.cardRadius),
      ),
      chipTheme: ChipThemeData(
        shape: const StadiumBorder(),
        side: BorderSide(color: fresh.line, width: 1.1),
        backgroundColor: fresh.page,
        selectedColor: scheme.primary,
        checkmarkColor: scheme.onPrimary,
        showCheckmark: false,
        labelStyle: text.labelMedium?.copyWith(color: fresh.ink),
        secondaryLabelStyle: text.labelMedium?.copyWith(color: scheme.onPrimary),
        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
        labelPadding: EdgeInsets.zero,
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(shape: pill, textStyle: buttonText, minimumSize: const Size(48, 50)),
      ),
      elevatedButtonTheme: ElevatedButtonThemeData(
        style: ElevatedButton.styleFrom(shape: pill, textStyle: buttonText, elevation: 0, minimumSize: const Size(48, 50)),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: OutlinedButton.styleFrom(
          shape: pill,
          textStyle: buttonText,
          side: BorderSide(color: fresh.line, width: 1.2),
          foregroundColor: fresh.ink,
          minimumSize: const Size(48, 50),
        ),
      ),
      textButtonTheme: TextButtonThemeData(style: TextButton.styleFrom(shape: pill, textStyle: buttonText)),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: fresh.field,
        contentPadding: const EdgeInsets.symmetric(horizontal: 18, vertical: 16),
        hintStyle: text.bodyLarge?.copyWith(color: fresh.sub),
        border: OutlineInputBorder(borderRadius: const BorderRadius.all(Radius.circular(16)), borderSide: BorderSide(color: fresh.line)),
        enabledBorder: OutlineInputBorder(borderRadius: const BorderRadius.all(Radius.circular(16)), borderSide: BorderSide(color: fresh.line)),
        focusedBorder: OutlineInputBorder(borderRadius: const BorderRadius.all(Radius.circular(16)), borderSide: BorderSide(color: scheme.primary, width: 1.6)),
      ),
      tabBarTheme: TabBarThemeData(
        labelColor: fresh.ink,
        unselectedLabelColor: fresh.sub,
        labelStyle: text.titleSmall?.copyWith(fontWeight: FontWeight.w700),
        unselectedLabelStyle: text.titleSmall?.copyWith(fontWeight: FontWeight.w500),
        indicatorSize: TabBarIndicatorSize.label,
        dividerColor: fresh.line,
        indicator: UnderlineTabIndicator(
          borderSide: BorderSide(color: scheme.primary, width: 3.2),
          borderRadius: const BorderRadius.vertical(top: Radius.circular(3)),
        ),
      ),
      navigationBarTheme: NavigationBarThemeData(
        backgroundColor: fresh.card,
        surfaceTintColor: Colors.transparent,
        elevation: 0,
        height: 68,
        indicatorColor: scheme.primary.withValues(alpha: 0.12),
        indicatorShape: const StadiumBorder(),
        labelTextStyle: WidgetStateProperty.resolveWith(
          (states) => text.labelSmall?.copyWith(
            color: states.contains(WidgetState.selected) ? scheme.primary : fresh.sub,
            letterSpacing: 0,
          ),
        ),
        iconTheme: WidgetStateProperty.resolveWith(
          (states) => IconThemeData(color: states.contains(WidgetState.selected) ? scheme.primary : fresh.sub, size: 24),
        ),
      ),
      bottomSheetTheme: base.bottomSheetTheme.copyWith(
        backgroundColor: fresh.card,
        shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
      ),
      dialogTheme: DialogThemeData(
        backgroundColor: fresh.card,
        surfaceTintColor: Colors.transparent,
        shape: const RoundedRectangleBorder(borderRadius: BorderRadius.all(Radius.circular(24))),
      ),
      dividerTheme: DividerThemeData(color: fresh.line, thickness: 1, space: 1),
      listTileTheme: ListTileThemeData(
        shape: const RoundedRectangleBorder(borderRadius: BorderRadius.all(Radius.circular(16))),
        iconColor: fresh.ink,
        titleTextStyle: text.titleSmall,
        subtitleTextStyle: text.bodySmall,
      ),
      snackBarTheme: base.snackBarTheme.copyWith(shape: const StadiumBorder()),
    );
  }
}
