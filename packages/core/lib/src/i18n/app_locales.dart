import 'package:flutter/widgets.dart';

/// Supported languages. Arabic is first-class: full RTL, never an afterthought.
abstract final class AppLocales {
  static const ar = Locale('ar');
  static const en = Locale('en');
  static const supported = [ar, en];
  static const fallback = en;

  /// Shared translations live in the core package, so every app uses one
  /// vocabulary for order states, errors and actions.
  static const assetPath = 'packages/core/assets/translations';

  static bool isRtl(Locale locale) =>
      const {'ar', 'fa', 'he', 'ur'}.contains(locale.languageCode);
}
