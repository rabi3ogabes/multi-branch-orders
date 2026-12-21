import 'package:customer/src/location/address_plate.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  testWidgets('the plate form takes digits only and reports each field', (tester) async {
    final typed = <String, String>{};
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: Center(
            child: SizedBox(
              width: 320,
              child: AddressPlateForm(values: const {'zone': '66'}, onChanged: (field, value) => typed[field] = value),
            ),
          ),
        ),
      ),
    );

    expect(find.text('66'), findsOneWidget);
    expect(find.text('رقم المنطقة'), findsOneWidget);

    await tester.enterText(find.byKey(const ValueKey('checkout.detail.building')), '12a');
    await tester.enterText(find.byKey(const ValueKey('checkout.detail.street')), '820');
    expect(typed, {'building': '12', 'street': '820'});
    expect(tester.takeException(), isNull);
  });

  testWidgets('a saved address plate shows its three numbers', (tester) async {
    await tester.pumpWidget(
      const MaterialApp(
        home: Scaffold(
          body: Center(child: AddressPlate(zone: '66', street: '820', building: '12')),
        ),
      ),
    );

    expect(find.text('66'), findsOneWidget);
    expect(find.text('820'), findsOneWidget);
    expect(find.text('12'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });
}
