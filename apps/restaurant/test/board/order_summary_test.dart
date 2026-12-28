import 'package:flutter_test/flutter_test.dart';
import 'package:restaurant/src/board/order_summary.dart';
import 'package:restaurant/src/data/models.dart';

import '../support/translations.dart';

void main() {
  setUpAll(loadEnglishStrings);

  group('addressLine', () {
    test('names every number of an address plate', () {
      const address = DeliveryAddress(
        zone: '66',
        street: '840',
        building: '25A',
        floor: '3',
        apartment: '12-B',
      );
      expect(
        addressLine(address),
        'Zone 66 · Street 840 · Building 25A · Floor 3 · Apartment 12-B',
      );
    });

    test('leaves out what is not there', () {
      expect(
        addressLine(const DeliveryAddress(zone: '66', street: '840', building: '25')),
        'Zone 66 · Street 840 · Building 25',
      );
      expect(addressLine(const DeliveryAddress(directions: 'Blue door')), '');
    });

    test('a part written in words stays as typed', () {
      const address = DeliveryAddress(
        street: 'Al Waab Street',
        building: 'Villa 7',
        floor: 'الطابق الأول',
        apartment: '5',
      );
      expect(addressLine(address), 'Al Waab Street · Villa 7 · الطابق الأول · Apartment 5');
    });
  });

  test('the zone is read from the order', () {
    final address = DeliveryAddress.fromJson(const {'zone': '66', 'street': '840'});
    expect(address.zone, '66');
  });
}
