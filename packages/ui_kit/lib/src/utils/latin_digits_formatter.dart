import 'package:flutter/services.dart';

/// Turns the digits an Arabic keyboard types (٠-٩, and the Persian ۰-۹) into
/// 0-9 as they are typed, so a phone number, a code or a house number can be
/// entered with either. Put it before any filter that only lets 0-9 through:
/// without it, those filters throw every Arabic digit away.
class LatinDigitsFormatter extends TextInputFormatter {
  const LatinDigitsFormatter();

  @override
  TextEditingValue formatEditUpdate(TextEditingValue oldValue, TextEditingValue newValue) {
    final text = latinDigits(newValue.text);
    // One character for one: the cursor and what is being composed stay put.
    return text == newValue.text ? newValue : newValue.copyWith(text: text);
  }
}

/// [text] with its Arabic and Persian digits as 0-9.
String latinDigits(String text) => String.fromCharCodes([
  for (final unit in text.codeUnits)
    switch (unit) {
      >= 0x0660 && <= 0x0669 => 0x30 + unit - 0x0660,
      >= 0x06F0 && <= 0x06F9 => 0x30 + unit - 0x06F0,
      _ => unit,
    },
]);
