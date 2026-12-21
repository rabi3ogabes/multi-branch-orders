import 'dart:async';
import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../data/data_providers.dart';
import '../data/json.dart';
import '../data/key_value_store.dart';

/// Device-level display preferences. The language lives in
/// easy_localization (`context.setLocale`), which persists it itself.
@immutable
class AppSettings {
  const AppSettings({this.themeMode = ThemeMode.system, this.largeText = false});

  /// Follows the device: light by day, dark at night (or as the phone is set).
  static const defaults = AppSettings();

  /// Multiplier applied on top of the system text scale in large-text mode.
  static const largeTextScale = 1.3;

  final ThemeMode themeMode;
  final bool largeText;

  AppSettings copyWith({ThemeMode? themeMode, bool? largeText}) => AppSettings(
    themeMode: themeMode ?? this.themeMode,
    largeText: largeText ?? this.largeText,
  );

  // `theme` replaced `theme_mode` when the default became the device's own
  // setting: a `dark` saved under the old key was mostly the old default.
  Json toJson() => {'theme': themeMode.name, 'large_text': largeText};

  factory AppSettings.fromJson(Json json) => AppSettings(
    themeMode: ThemeMode.values.firstWhere(
      (mode) => mode.name == json['theme'],
      orElse: () => ThemeMode.system,
    ),
    largeText: boolOr(json['large_text']),
  );

  @override
  bool operator ==(Object other) =>
      other is AppSettings && other.themeMode == themeMode && other.largeText == largeText;

  @override
  int get hashCode => Object.hash(themeMode, largeText);
}

/// Loads the saved settings on first read and persists every change.
class SettingsController extends Notifier<AppSettings> {
  @override
  AppSettings build() {
    unawaited(_load());
    return AppSettings.defaults;
  }

  KeyValueStore get _store => ref.read(keyValueStoreProvider);

  Future<void> setThemeMode(ThemeMode mode) => _update(state.copyWith(themeMode: mode));

  Future<void> setLargeText({required bool enabled}) =>
      _update(state.copyWith(largeText: enabled));

  Future<void> _update(AppSettings next) async {
    state = next;
    try {
      await _store.write(StoreKeys.settings, jsonEncode(next.toJson()));
    } on Object catch (error) {
      debugPrint('Settings: could not save: $error');
    }
  }

  Future<void> _load() async {
    final store = _store;
    try {
      final raw = await store.read(StoreKeys.settings);
      if (raw == null || !ref.mounted) return;
      state = AppSettings.fromJson(jsonObject(jsonDecode(raw)));
    } on Object catch (error) {
      debugPrint('Settings: ignoring unreadable settings: $error');
    }
  }
}

final settingsProvider = NotifierProvider<SettingsController, AppSettings>(
  SettingsController.new,
);
