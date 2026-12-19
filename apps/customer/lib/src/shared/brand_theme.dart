import 'package:flutter/material.dart';
import 'package:ui_kit/ui_kit.dart';

/// Content never grows wider than this (contract §4: 360 → 1440 px).
const double kContentMaxWidth = 1100;

/// Widths at which layouts switch from phone to tablet to desktop.
abstract final class LayoutBreakpoints {
  static const double medium = 720;
  static const double expanded = 1024;
}

/// The platform's own colours, before a brand is known (food court,
/// account, wallet).
const BrandColors customerColors = BrandColors.company;

/// Off in tests: Google Fonts would fetch over the network.
bool brandThemeUsesGoogleFonts = true;

/// Brand colours from a `#RRGGBB` primary; the platform colours when the
/// brand has none.
BrandColors brandColorsFrom(String? primaryHex) {
  if (primaryHex == null || primaryHex.trim().isEmpty) return customerColors;
  return BrandColors.fromHex(primary: primaryHex);
}

/// The brand's primary colour, ready for markers and accents.
Color brandColor(String? primaryHex) => brandColorsFrom(primaryHex).primary;

final Map<(BrandColors, Brightness, bool), ThemeData> _cache = {};

/// The full theme for a brand: light or dark, Arabic or Latin type, in the
/// customer app's fresh look (Figtree, warm pages, soft cards, pills).
/// Cached, so rebuilding a brand page doesn't rebuild its theme.
ThemeData brandThemeData({
  String? primaryHex,
  BrandColors? colors,
  Brightness brightness = Brightness.light,
  bool arabic = false,
}) {
  final brand = colors ?? brandColorsFrom(primaryHex);
  final key = (brand, brightness, arabic);
  final cached = _cache[key];
  if (cached != null) return cached;
  if (_cache.length > 24) _cache.clear();
  final theme = brightness == Brightness.dark
      ? AppTheme.dark(brand, arabic: arabic, useGoogleFonts: brandThemeUsesGoogleFonts, fresh: true)
      : AppTheme.light(brand, arabic: arabic, useGoogleFonts: brandThemeUsesGoogleFonts, fresh: true);
  return _cache[key] = theme;
}

/// Re-themes [child] with a brand's colour, keeping the ambient brightness
/// and script. The storefront, its item sheet and tracking wrap their
/// content in it.
class BrandThemed extends StatelessWidget {
  const BrandThemed({super.key, required this.primaryColor, required this.child});

  /// `#RRGGBB`; null keeps the platform colours.
  final String? primaryColor;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    final ambient = Theme.of(context);
    final arabic = Localizations.maybeLocaleOf(context)?.languageCode == 'ar';
    return Theme(
      data: brandThemeData(
        primaryHex: primaryColor,
        brightness: ambient.brightness,
        arabic: arabic,
      ),
      child: child,
    );
  }
}

/// Centres [child] and caps it at [kContentMaxWidth] (or [maxWidth]), with
/// side padding that grows on wide screens.
class ContentFrame extends StatelessWidget {
  const ContentFrame({super.key, required this.child, this.maxWidth = kContentMaxWidth});

  final Widget child;
  final double maxWidth;

  /// Side padding for a screen [width] wide.
  static double gutterFor(double width) => width >= LayoutBreakpoints.medium ? AppSpace.xl : AppSpace.lg;

  @override
  Widget build(BuildContext context) {
    final width = MediaQuery.sizeOf(context).width;
    // heightFactor 1: the frame is as tall as its content. Without it the
    // Align fills any height it is offered, and in a Scaffold's bottom bar
    // that is the whole screen (the cart bar pushed the menu away).
    return Align(
      alignment: Alignment.topCenter,
      heightFactor: 1,
      child: ConstrainedBox(
        constraints: BoxConstraints(maxWidth: maxWidth),
        child: Padding(
          padding: EdgeInsets.symmetric(horizontal: gutterFor(width)),
          child: child,
        ),
      ),
    );
  }
}
