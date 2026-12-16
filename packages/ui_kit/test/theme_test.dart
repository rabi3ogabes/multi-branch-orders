import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:ui_kit/ui_kit.dart';

void main() {
  group('BrandColors.fromHex', () {
    test('parses hex with and without #', () {
      final brand = BrandColors.fromHex(primary: '#C8102E', secondary: '1A1A1A');
      expect(brand.primary, const Color(0xFFC8102E));
      expect(brand.secondary, const Color(0xFF1A1A1A));
    });

    test('falls back to company colours on invalid input', () {
      final brand = BrandColors.fromHex(primary: 'not-a-colour', secondary: '#12');
      expect(brand.primary, BrandColors.company.primary);
      expect(brand.secondary, isNull);
    });
  });

  group('AppTheme', () {
    const brand = BrandColors(primary: Color(0xFF0B6E4F));

    test('keeps the exact brand primary colour in light and dark', () {
      expect(AppTheme.light(brand, useGoogleFonts: false).colorScheme.primary, brand.primary);
      expect(AppTheme.dark(brand, useGoogleFonts: false).colorScheme.primary, brand.primary);
    });

    test('registers the AppTokens extension for each brightness', () {
      final light = AppTheme.light(brand, useGoogleFonts: false);
      final dark = AppTheme.dark(brand, useGoogleFonts: false);
      expect(light.extension<AppTokens>(), same(AppTokens.light));
      expect(dark.extension<AppTokens>(), same(AppTokens.dark));
      expect(dark.brightness, Brightness.dark);
    });

    test('onColor picks a readable foreground', () {
      expect(AppTheme.onColor(const Color(0xFFFFFFFF)), AppPalette.ink950);
      expect(AppTheme.onColor(const Color(0xFF000000)), AppPalette.paper);
    });
  });
}
