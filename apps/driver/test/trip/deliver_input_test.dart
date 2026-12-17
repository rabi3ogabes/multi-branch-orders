import 'package:driver/src/trip/deliver_sheet.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  group('cash input', () {
    test('minor units show with the currency decimals', () {
      expect(minorToInput(6400, 'SAR'), '64.00');
      expect(minorToInput(6450, 'SAR'), '64.50');
      expect(minorToInput(0, 'SAR'), '0.00');
    });

    test('parses Western and Arabic digits, dot or comma', () {
      expect(inputToMinor('64', 'SAR'), 6400);
      expect(inputToMinor('64.5', 'SAR'), 6450);
      expect(inputToMinor('64,50', 'SAR'), 6450);
      expect(inputToMinor(' 64.05 ', 'SAR'), 6405);
      expect(inputToMinor('٦٤', 'SAR'), 6400);
    });

    test('rejects what is not a plain amount', () {
      expect(inputToMinor('', 'SAR'), isNull);
      expect(inputToMinor('-5', 'SAR'), isNull);
      expect(inputToMinor('64.555', 'SAR'), isNull);
      expect(inputToMinor('abc', 'SAR'), isNull);
      expect(inputToMinor('6.4.1', 'SAR'), isNull);
    });

    test('round-trips', () {
      for (final minor in [0, 1, 99, 6400, 123456]) {
        expect(inputToMinor(minorToInput(minor, 'SAR'), 'SAR'), minor);
      }
    });
  });
}
