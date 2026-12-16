import 'package:flutter/material.dart';
import 'package:ui_kit/ui_kit.dart';

/// Wraps [child] in a themed app. Google Fonts is off so tests never hit the network.
Widget wrap(
  Widget child, {
  TextDirection direction = TextDirection.ltr,
  Brightness brightness = Brightness.light,
}) {
  final theme = brightness == Brightness.light
      ? AppTheme.light(BrandColors.company, useGoogleFonts: false)
      : AppTheme.dark(BrandColors.company, useGoogleFonts: false);
  return MaterialApp(
    theme: theme,
    home: Directionality(
      textDirection: direction,
      child: Scaffold(
        body: Center(
          child: Padding(padding: const EdgeInsets.all(24), child: child),
        ),
      ),
    ),
  );
}
