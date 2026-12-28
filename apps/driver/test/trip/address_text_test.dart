import 'package:driver/src/data/models.dart';
import 'package:driver/src/trip/address_text.dart';
import 'package:flutter_test/flutter_test.dart';

// Without the EasyLocalization widget `.tr()` gives the key: a label shows as
// `driver.trip.street`, free text as itself.
void main() {
  StopAddress address(Map<String, Object?> json) =>
      StopAddress.fromJson({'lat': 25.3, 'lng': 51.5, ...json});

  test('numbers and codes get a label, names read by themselves', () {
    for (final code in ['840', '25A', 'B-12', '12/3', '٨٤٠', 'G', 'P1']) {
      expect(addressPart('street', code), 'driver.trip.street', reason: code);
    }
    for (final name in ['Tahlia St', 'Al Corniche', 'شارع الكورنيش', 'Tower 2', 'Ground']) {
      expect(addressPart('street', name), name);
    }
  });

  test('an empty field has no label', () {
    expect(addressPart('street', null), isNull);
    expect(addressPart('street', '  '), isNull);
    expect(addressPlace(address({})), isEmpty);
    expect(addressDoor(address({'floor': '3'})), 'driver.trip.floor');
  });

  test('a whole address reads from the zone to the door', () {
    final home = address({
      'zone': '66',
      'line': '840',
      'building': '25',
      'floor': '3',
      'apartment': '12',
    });
    expect(addressPlace(home), 'driver.trip.zone · driver.trip.street · driver.trip.building');
    expect(addressDoor(home), 'driver.trip.floor · driver.trip.apartment');
    expect(
      addressPlace(address({'line': 'Tahlia St', 'building': '12'})),
      'Tahlia St · driver.trip.building',
    );
  });
}
