import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/data_providers.dart';
import '../data/models.dart';
import '../shared/brand_theme.dart';

/// The store's look right now. Null until it loads, and when it can't:
/// the app then simply wears Sufra's own colours.
final storeThemeProvider = FutureProvider<StoreTheme?>((ref) async {
  try {
    return await ref.watch(customerApiProvider).appTheme();
  } on Object {
    return null;
  }
}, retry: (_, _) => null);

/// The platform colours (food court, account, wallet): the live event's,
/// else the everyday look HQ picked in the admin (Sufra's maroon and gold
/// by default). Brand pages keep their brand colour.
BrandColors storeColors(StoreTheme? theme) {
  if (theme == null) return customerColors;
  return BrandColors.fromHex(primary: theme.primary, secondary: theme.accent);
}

/// Switches the Android launcher icon to the event's. Every icon ships
/// inside the app; this only picks one. Does nothing on the web and iOS.
abstract final class AppIconSwitcher {
  static const MethodChannel _channel = MethodChannel('sufra/app_icon');
  static String? _applied;

  static Future<void> apply(String icon) async {
    if (kIsWeb || defaultTargetPlatform != TargetPlatform.android) return;
    if (_applied == icon) return;
    _applied = icon;
    try {
      await _channel.invokeMethod<bool>('set', {'icon': icon});
    } on Object {
      // An older build without the switcher: keep the current icon.
    }
  }
}
