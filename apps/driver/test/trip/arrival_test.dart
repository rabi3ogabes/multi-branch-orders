import 'package:driver/src/data/models.dart';
import 'package:driver/src/trip/arrival.dart';
import 'package:flutter_test/flutter_test.dart';

import 'trip_fixtures.dart';

LocationPoint _at(double lat, double lng) =>
    LocationPoint(lat: lat, lng: lng, recordedAt: DateTime.utc(2026, 12, 21, 18));

void main() {
  group('distance to the next stop', () {
    test('measures to the branch before arriving there', () {
      final trip = makeTrip();
      // About 111 m north of the branch (24.7, 46.6).
      final meters = metersToStep(trip, _at(24.701, 46.6))!;
      expect(meters, closeTo(111, 2));
      expect(meters <= arrivalRadiusMeters, isTrue);
    });

    test('measures to the customer before arriving there', () {
      final trip = makeTrip(status: 'picked_up', nextAction: 'arrive_customer');
      // The stop is at 24.72, 46.68: a few km from the branch.
      final meters = metersToStep(trip, _at(24.7, 46.6))!;
      expect(meters, greaterThan(5000));
      expect(metersToStep(trip, _at(24.72, 46.68)), closeTo(0, 0.5));
    });

    test('"here" follows the radius the server checks, else 150 m', () {
      expect(makeTrip(arrivalRadiusM: 300).arrivalRadiusM, 300);
      expect(hereRadius(makeTrip(arrivalRadiusM: 300)), 300);
      expect(hereRadius(makeTrip()), arrivalRadiusMeters);
      // 250 m from the branch: inside a 300 m check, outside the 150 m default.
      final meters = metersToStep(makeTrip(), _at(24.70225, 46.6))!;
      expect(meters <= hereRadius(makeTrip(arrivalRadiusM: 300)), isTrue);
      expect(meters <= hereRadius(makeTrip()), isFalse);
    });

    test('has nothing to measure without a fix or a place to drive to', () {
      expect(metersToStep(makeTrip(), null), isNull);
      expect(metersToStep(makeTrip(nextAction: 'pickup'), _at(24.7, 46.6)), isNull);
      expect(metersToStep(makeTrip(nextAction: 'deliver'), _at(24.7, 46.6)), isNull);
    });
  });

  group('pickup', () {
    test('one order needs no checklist; a batch does', () {
      expect(pickupWithoutSheet(makeTrip(nextAction: 'pickup')), ['BH7K2Q']);
      final batch = makeTrip(
        nextAction: 'pickup',
        stops: [stopJson(), stopJson(sequence: 2, code: 'BH9X1C')],
      );
      expect(pickupWithoutSheet(batch), isNull);
    });
  });
}
