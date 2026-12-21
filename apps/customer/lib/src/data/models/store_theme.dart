import 'package:flutter/foundation.dart';

import '../json.dart';

/// The look the store wears right now (`GET /app-theme`): an event's
/// colours, banner and launcher icon, or the everyday look HQ picked when no
/// event is on.
@immutable
class StoreTheme {
  const StoreTheme({
    required this.key,
    required this.primary,
    required this.accent,
    this.name,
    this.headline,
    this.icon = 'default',
    this.brandedRefresh = true,
  });

  factory StoreTheme.fromJson(Json json) {
    final colors = jsonObject(json['colors']);
    return StoreTheme(
      key: stringOr(json['key'], 'default'),
      name: optText(json['name']),
      headline: optText(json['headline']),
      primary: stringOr(colors['primary'], '#8A1538'),
      accent: stringOr(colors['accent'], '#D4A24E'),
      icon: stringOr(json['icon'], 'default'),
      brandedRefresh: boolOr(json['branded_refresh'], true),
    );
  }

  final String key;
  final String? name;

  /// The event's banner line; null outside events.
  final String? headline;

  /// `#RRGGBB`.
  final String primary;
  final String accent;

  /// Launcher icon: `default`, `national_day`, `ramadan` or `eid`.
  final String icon;

  /// Whether pulling a page down to refresh it shows the Sufra mark (HQ's
  /// switch in the admin) or the platform's standard spinner. On by default.
  final bool brandedRefresh;

  bool get isEvent => key != 'default';
}
