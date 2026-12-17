/// Display helpers shared by every driver screen. Digits stay Western in
/// both languages, as drivers read amounts and codes at a glance.
library;

import 'package:flutter/painting.dart' show Color;
import 'package:ui_kit/ui_kit.dart';

/// `SAR 64.00` from minor units, in [locale] (`en` or `ar`).
String formatMoney(int amountMinor, String currency, {String locale = 'en'}) =>
    MoneyText.format(amountMinor, currency: currency, locale: locale);

/// `5.9` (one decimal; whole numbers lose the `.0`). Add the unit in the UI.
String formatKm(double km) {
  final rounded = (km * 10).round() / 10;
  return rounded == rounded.roundToDouble()
      ? rounded.toStringAsFixed(0)
      : rounded.toStringAsFixed(1);
}

/// `HH:mm` in device local time.
String clockTime(DateTime time) {
  final local = time.toLocal();
  final h = local.hour.toString().padLeft(2, '0');
  final m = local.minute.toString().padLeft(2, '0');
  return '$h:$m';
}

/// `dd/MM` in device local time.
String shortDate(DateTime time) {
  final local = time.toLocal();
  final d = local.day.toString().padLeft(2, '0');
  final m = local.month.toString().padLeft(2, '0');
  return '$d/$m';
}

/// Whole hours and the remaining minutes, e.g. 312 → (hours: 5, minutes: 12).
({int hours, int minutes}) splitMinutes(int totalMinutes) {
  final safe = totalMinutes < 0 ? 0 : totalMinutes;
  return (hours: safe ~/ 60, minutes: safe % 60);
}

/// `0:27` countdown text for [remaining] (minutes:seconds).
String countdownText(Duration remaining) {
  final total = remaining.isNegative ? 0 : remaining.inSeconds;
  final seconds = (total % 60).toString().padLeft(2, '0');
  return '${total ~/ 60}:$seconds';
}

/// The brand's colour from `#RRGGBB`, or the company colour when missing.
Color brandColor(String? hex) {
  if (hex == null || hex.trim().isEmpty) return BrandColors.company.primary;
  return BrandColors.fromHex(primary: hex).primary;
}
