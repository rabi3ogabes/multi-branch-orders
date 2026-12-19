import 'package:customer/src/data/models.dart';
import 'package:customer/src/drive_thru/car_parts.dart';
import 'package:customer/src/drive_thru/my_cars_section.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import '../storefront/feature_harness.dart';

Future<void> _pumpCars(WidgetTester tester, FakeCustomerApi api) async {
  final container = featureContainer(api: api, session: signedInSession());
  await pumpFeature(
    tester,
    container,
    const Scaffold(
      body: SingleChildScrollView(
        padding: EdgeInsets.all(16),
        child: MyCarsCard(),
      ),
    ),
  );
  await settle(tester);
}

void main() {
  group('My cars', () {
    testWidgets('lists the saved cars, the default marked', (tester) async {
      final api = FakeCustomerApi()
        ..vehicleList = [
          Vehicle.fromJson(vehicleJson()),
          Vehicle.fromJson(
            vehicleJson(id: 6, plate: '777', color: 'Black', make: null, isDefault: false),
          ),
        ];
      await _pumpCars(tester, api);

      expect(api.calls, contains('vehicles'));
      expect(find.byKey(CarKeys.car(5)), findsOneWidget);
      expect(find.byKey(CarKeys.car(6)), findsOneWidget);
      expect(find.text('123456'), findsOneWidget);
      expect(find.text('777'), findsOneWidget);
      expect(find.text('Default'), findsOneWidget);
      expect(find.text('White · Land Cruiser'), findsOneWidget);
      expect(find.text('Black'), findsOneWidget);
      expect(find.byKey(CarKeys.empty), findsNothing);
      expect(tester.takeException(), isNull);
    });

    testWidgets('no cars yet shows the empty line', (tester) async {
      final api = FakeCustomerApi();
      await _pumpCars(tester, api);

      expect(find.byKey(CarKeys.empty), findsOneWidget);
      expect(find.text('No saved cars yet. Add one to order drive-thru in a tap.'), findsOneWidget);
      expect(find.byKey(CarKeys.add), findsOneWidget);
      expect(tester.takeException(), isNull);
    });

    testWidgets('"Add a car" saves it through the sheet and lists it', (tester) async {
      final api = FakeCustomerApi();
      await _pumpCars(tester, api);

      await tester.tap(find.byKey(CarKeys.add));
      await settle(tester);
      expect(find.byKey(CarKeys.sheet), findsOneWidget);
      // Account cars are always saved: no "Save this car" switch here.
      expect(find.byKey(CarKeys.save), findsNothing);

      await tester.enterText(find.byKey(CarKeys.plate), '55 qa');
      await tester.tap(find.byKey(CarKeys.color(CarColor.black)));
      await settle(tester);
      await tester.tap(find.byKey(CarKeys.submit));
      await settle(tester);

      expect(api.calls, contains('addVehicle:55 QA:Black'));
      expect(find.byKey(CarKeys.sheet), findsNothing);
      expect(api.calls.where((call) => call == 'vehicles'), hasLength(2));
      expect(find.byKey(CarKeys.car(90)), findsOneWidget);
      expect(find.text('55 QA'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });

    testWidgets('remove asks first, then deletes the car', (tester) async {
      final api = FakeCustomerApi()
        ..vehicleList = [
          Vehicle.fromJson(vehicleJson()),
          Vehicle.fromJson(vehicleJson(id: 6, plate: '777', isDefault: false)),
        ];
      await _pumpCars(tester, api);

      await tester.tap(find.byKey(CarKeys.remove(6)));
      await settle(tester);
      expect(find.byType(AlertDialog), findsOneWidget);
      expect(api.calls, isNot(contains('deleteVehicle:6')));

      await tester.tap(find.byKey(CarKeys.confirmRemove));
      await settle(tester);

      expect(api.calls, contains('deleteVehicle:6'));
      expect(find.byKey(CarKeys.car(6)), findsNothing);
      expect(find.byKey(CarKeys.car(5)), findsOneWidget);
      expect(tester.takeException(), isNull);
    });
  });
}
