import 'package:flutter/foundation.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'app_routes.dart';

/// Where easy_localization keeps the chosen language between visits.
const _savedLocaleKey = 'locale';

/// Saves the language a web link asks for (`/b/burger-house?lang=en`, as
/// search results and shared links do) before the app starts, so its first
/// screen is already in it.
///
/// Without this the app would start in the last language used, then switch:
/// two sets of words to download and every first request sent twice. The
/// router still takes `?lang=` out of the address, and handles links opened
/// while the app runs.
Future<void> saveLinkLanguage(Uri link) async {
  final language = readLinkParams(link).language;
  if (language == null) return;
  try {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_savedLocaleKey, language);
  } on Object catch (error) {
    // The router switches the language after the first screen instead.
    debugPrint('Link language: could not save: $error');
  }
}
