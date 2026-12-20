import 'dart:math' as math;

import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../tokens/app_typography.dart';

/// Displays money stored as integer minor units (e.g. halalas, cents, fils).
/// The API never sends floating point amounts.
class MoneyText extends StatelessWidget {
  const MoneyText(
    this.amountMinor, {
    super.key,
    required this.currency,
    this.style,
    this.westernDigits = true,
    this.strikethrough = false,
  });

  final int amountMinor;

  /// ISO 4217 code, e.g. `SAR`, `KWD`, `USD`.
  final String currency;
  final TextStyle? style;

  /// Most Gulf apps show 0-9 even in Arabic. Set false for Arabic-Indic digits.
  final bool westernDigits;

  final bool strikethrough;

  /// Pure formatter, shared with non-widget code (receipts, share text).
  static String format(
    int amountMinor, {
    required String currency,
    required String locale,
    bool westernDigits = true,
  }) {
    final symbol = _gulfSymbols[currency.toUpperCase()];
    final formatter = symbol == null
        ? NumberFormat.simpleCurrency(locale: locale, name: currency)
        : NumberFormat.currency(
            locale: locale,
            name: currency,
            symbol: locale.startsWith('ar') ? symbol.ar : symbol.en,
            decimalDigits: symbol.digits,
          );
    final digits = formatter.decimalDigits ?? 2;
    final value = amountMinor / math.pow(10, digits);
    final text = formatter.format(value);
    return westernDigits ? toWesternDigits(text) : text;
  }

  /// One whole unit of [currency], with no decimals: `QAR 1`, `1 ر.ق`. For
  /// rates such as "a point for every QAR 1 spent".
  static String unit({required String currency, required String locale, bool westernDigits = true}) {
    final symbol = _gulfSymbols[currency.toUpperCase()];
    final formatter = symbol == null
        ? NumberFormat.simpleCurrency(locale: locale, name: currency, decimalDigits: 0)
        : NumberFormat.currency(
            locale: locale,
            name: currency,
            symbol: locale.startsWith('ar') ? symbol.ar : symbol.en,
            decimalDigits: 0,
          );
    final text = formatter.format(1);
    return westernDigits ? toWesternDigits(text) : text;
  }

  /// How Gulf customers write their own currency. Intl's short symbols are
  /// ambiguous here (it prints "Riyal" for QAR), so these are fixed.
  static const Map<String, ({String en, String ar, int digits})> _gulfSymbols = {
    'QAR': (en: 'QAR\u00A0', ar: 'ر.ق\u00A0', digits: 2),
    'SAR': (en: 'SAR\u00A0', ar: 'ر.س\u00A0', digits: 2),
    'AED': (en: 'AED\u00A0', ar: 'د.إ\u00A0', digits: 2),
    'KWD': (en: 'KWD\u00A0', ar: 'د.ك\u00A0', digits: 3),
    'BHD': (en: 'BHD\u00A0', ar: 'د.ب\u00A0', digits: 3),
    'OMR': (en: 'OMR\u00A0', ar: 'ر.ع\u00A0', digits: 3),
  };

  /// Converts Arabic-Indic and Eastern Arabic-Indic digits and separators to
  /// their Western forms.
  static String toWesternDigits(String input) {
    final buffer = StringBuffer();
    for (final rune in input.runes) {
      if (rune >= 0x0660 && rune <= 0x0669) {
        buffer.writeCharCode(0x30 + rune - 0x0660);
      } else if (rune >= 0x06F0 && rune <= 0x06F9) {
        buffer.writeCharCode(0x30 + rune - 0x06F0);
      } else if (rune == 0x066B) {
        buffer.write('.');
      } else if (rune == 0x066C) {
        buffer.write(',');
      } else {
        buffer.writeCharCode(rune);
      }
    }
    return buffer.toString();
  }

  @override
  Widget build(BuildContext context) {
    final locale = Localizations.maybeLocaleOf(context)?.toLanguageTag() ?? 'en';
    final text = format(
      amountMinor,
      currency: currency,
      locale: locale,
      westernDigits: westernDigits,
    );
    final base = style ?? DefaultTextStyle.of(context).style;
    return Text(
      text,
      style: base.copyWith(
        fontFeatures: AppTypography.tabular,
        decoration: strikethrough ? TextDecoration.lineThrough : null,
      ),
    );
  }
}
