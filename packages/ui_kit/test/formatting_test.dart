import 'package:flutter_test/flutter_test.dart';
import 'package:ui_kit/ui_kit.dart';

void main() {
  group('MoneyText.format', () {
    test('formats minor units with currency precision', () {
      expect(MoneyText.format(12345, currency: 'USD', locale: 'en'), r'$123.45');
    });

    test('respects three-decimal currencies', () {
      expect(MoneyText.format(12345, currency: 'KWD', locale: 'en'), contains('12.345'));
    });

    test('writes Gulf currencies the way customers do', () {
      expect(MoneyText.format(1000, currency: 'QAR', locale: 'en'), 'QAR\u00A010.00');
      expect(MoneyText.format(1000, currency: 'QAR', locale: 'ar'), contains('ر.ق'));
      expect(MoneyText.format(12345, currency: 'KWD', locale: 'en'), 'KWD\u00A012.345');
    });

    test('writes one whole unit for rates', () {
      expect(MoneyText.unit(currency: 'QAR', locale: 'en'), 'QAR\u00A01');
      expect(MoneyText.unit(currency: 'QAR', locale: 'ar'), allOf(contains('ر.ق'), contains('1'), isNot(contains('.00'))));
      expect(MoneyText.unit(currency: 'KWD', locale: 'en'), 'KWD\u00A01');
    });

    test('converts Arabic-Indic digits to Western digits', () {
      expect(MoneyText.toWesternDigits('١٢٣٫٤٥'), '123.45');
      expect(MoneyText.toWesternDigits('۱۲۳'), '123');
    });
  });

  group('OrderCard', () {
    test('urgency follows the 75% / 100% rule', () {
      const promise = Duration(minutes: 20);
      expect(OrderCard.urgencyOf(const Duration(minutes: 10), promise), OrderUrgency.onTrack);
      expect(OrderCard.urgencyOf(const Duration(minutes: 15), promise), OrderUrgency.atRisk);
      expect(OrderCard.urgencyOf(const Duration(minutes: 21), promise), OrderUrgency.late);
      expect(OrderCard.urgencyOf(const Duration(hours: 2), null), OrderUrgency.onTrack);
    });

    test('formats elapsed time', () {
      expect(OrderCard.formatElapsed(const Duration(minutes: 4, seconds: 7)), '04:07');
      expect(OrderCard.formatElapsed(const Duration(hours: 1, minutes: 2, seconds: 3)), '1:02:03');
    });
  });

  group('EtaText.minutesLeft', () {
    final now = DateTime.utc(2026, 1, 1, 12);

    test('rounds up partial minutes', () {
      expect(EtaText.minutesLeft(now.add(const Duration(seconds: 30)), now), 1);
      expect(EtaText.minutesLeft(now.add(const Duration(minutes: 12, seconds: 1)), now), 13);
    });

    test('is zero once due', () {
      expect(EtaText.minutesLeft(now.subtract(const Duration(minutes: 1)), now), 0);
    });
  });
}
