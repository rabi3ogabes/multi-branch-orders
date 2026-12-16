import 'package:flutter/services.dart';

/// Haptics vocabulary. Feedback means the same thing in every app.
abstract final class AppHaptics {
  /// Set to false from user settings to silence all haptics.
  static bool enabled = true;

  /// Light tick for taps and selection changes.
  static Future<void> tap() =>
      enabled ? HapticFeedback.selectionClick() : Future.value();

  /// Confirmation of a committed action (accept, picked up, delivered).
  static Future<void> success() =>
      enabled ? HapticFeedback.mediumImpact() : Future.value();

  /// Something needs attention (new order, offer about to expire).
  static Future<void> warning() =>
      enabled ? HapticFeedback.heavyImpact() : Future.value();

  /// An action failed.
  static Future<void> error() =>
      enabled ? HapticFeedback.vibrate() : Future.value();
}
