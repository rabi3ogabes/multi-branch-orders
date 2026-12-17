// Tests run without the EasyLocalization widget, so `.tr()` would show raw
// keys, which are far longer than the real text and break narrow layouts.
// This loads the app's real English strings so layouts are measured as
// users see them.
// ignore_for_file: implementation_imports

import 'dart:convert';
import 'dart:io';

import 'package:easy_localization/src/localization.dart';
import 'package:easy_localization/src/translations.dart';
import 'package:flutter/widgets.dart' show Locale;

/// Loads `packages/core/assets/translations/en.json` as the active strings.
/// `flutter test` runs from the package folder, two levels below the repo.
void loadEnglishStrings() {
  final file = File('../../packages/core/assets/translations/en.json');
  final strings = jsonDecode(file.readAsStringSync()) as Map<String, dynamic>;
  Localization.load(const Locale('en'), translations: Translations(strings));
}
