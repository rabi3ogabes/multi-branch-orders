import 'dart:ui' show Color;

/// How the apps' own Android notifications look: the Sufra mark in the brand
/// colour. Android draws only the shape of a notification icon, so the
/// full-colour app icon would show as a plain white square.
abstract final class NotificationLook {
  /// `res/drawable/ic_stat_sufra.xml` in each app's Android project.
  static const String icon = 'ic_stat_sufra';

  /// Sufra maroon, the same as `notification_accent` in the Android project.
  static const Color color = Color(0xFF8A1538);
}
