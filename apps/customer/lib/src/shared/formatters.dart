/// Display helpers shared by every customer screen. Digits stay Western in
/// both languages, as most Gulf apps show them.
library;

import 'package:ui_kit/ui_kit.dart';

/// `SAR 64.00` from minor units, in [locale] (`en` or `ar`).
String formatMoney(int amountMinor, String currency, {String locale = 'en'}) =>
    MoneyText.format(amountMinor, currency: currency, locale: locale);

/// `2.4` (one decimal; whole numbers lose the `.0`). Add the unit in the UI.
String formatKm(double km) {
  final rounded = (km * 10).round() / 10;
  return rounded == rounded.roundToDouble()
      ? rounded.toStringAsFixed(0)
      : rounded.toStringAsFixed(1);
}

/// [text] as its own direction run, for a name set beside numbers or other
/// words. Without it an English branch name in an Arabic line pulls the
/// distance after it out of order ("0.7 · West Bay كم").
String isolated(String text) => '\u2068$text\u2069';

/// [items] as one list in [languageCode]: `Large, Cheese` or `كبير، جبنة`.
String listOf(Iterable<String> items, String languageCode) =>
    items.join(languageCode == 'ar' ? '، ' : ', ');

/// `HH:mm` in device local time.
String clockTime(DateTime time) {
  final local = time.toLocal();
  final h = local.hour.toString().padLeft(2, '0');
  final m = local.minute.toString().padLeft(2, '0');
  return '$h:$m';
}

/// `dd/MM/yyyy` in device local time.
String shortDate(DateTime time) {
  final local = time.toLocal();
  final d = local.day.toString().padLeft(2, '0');
  final m = local.month.toString().padLeft(2, '0');
  return '$d/$m/${local.year}';
}

/// `dd/MM/yyyy HH:mm` in device local time.
String dateTimeText(DateTime time) => '${shortDate(time)} ${clockTime(time)}';

/// `1,240` with Western digits and thousands separators.
String formatCount(int value) {
  final digits = value.abs().toString();
  final buffer = StringBuffer(value < 0 ? '-' : '');
  for (var i = 0; i < digits.length; i++) {
    if (i > 0 && (digits.length - i) % 3 == 0) buffer.write(',');
    buffer.write(digits[i]);
  }
  return buffer.toString();
}

/// Search key for menu filtering: lower case, Arabic diacritics and tatweel
/// removed, alef/hamza forms, taa marbuta and alef maqsura folded, Arabic
/// digits made Western, spaces collapsed. "بُرْجَر" and "برجر" match.
String normalizeForSearch(String input) {
  final buffer = StringBuffer();
  for (final rune in input.toLowerCase().runes) {
    // Harakat, tanween, shadda, sukun, superscript alef, Quranic marks, tatweel.
    if ((rune >= 0x064B && rune <= 0x065F) ||
        rune == 0x0670 ||
        (rune >= 0x06D6 && rune <= 0x06ED) ||
        rune == 0x0640) {
      continue;
    }
    switch (rune) {
      case 0x0622 || 0x0623 || 0x0625 || 0x0671: // آ أ إ ٱ → ا
        buffer.writeCharCode(0x0627);
      case 0x0629: // ة → ه
        buffer.writeCharCode(0x0647);
      case 0x0649: // ى → ي
        buffer.writeCharCode(0x064A);
      case 0x0624: // ؤ → و
        buffer.writeCharCode(0x0648);
      case 0x0626: // ئ → ي
        buffer.writeCharCode(0x064A);
      case >= 0x0660 && <= 0x0669: // ٠-٩
        buffer.writeCharCode(0x30 + rune - 0x0660);
      case >= 0x06F0 && <= 0x06F9: // ۰-۹
        buffer.writeCharCode(0x30 + rune - 0x06F0);
      default:
        buffer.writeCharCode(rune);
    }
  }
  return buffer.toString().replaceAll(RegExp(r'\s+'), ' ').trim();
}

/// Whether [text] contains [query], both normalised (see [normalizeForSearch]).
bool matchesSearch(String text, String query) {
  final needle = normalizeForSearch(query);
  if (needle.isEmpty) return true;
  return normalizeForSearch(text).contains(needle);
}
