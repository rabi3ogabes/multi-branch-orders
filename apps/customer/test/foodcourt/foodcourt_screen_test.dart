import 'package:customer/src/data/models.dart';
import 'package:customer/src/foodcourt/foodcourt_screen.dart';
import 'package:flutter_test/flutter_test.dart';

import '../storefront/feature_harness.dart';

void main() {
  testWidgets('asks for a location first', (tester) async {
    final api = FakeCustomerApi();
    final container = featureContainer(api: api);
    await pumpFeature(tester, container, const FoodCourtScreen());
    await settle(tester);

    expect(find.byKey(FoodCourtKeys.detect), findsOneWidget);
    expect(find.byKey(FoodCourtKeys.pick), findsOneWidget);
    expect(api.calls, isNot(contains('foodCourt')));
    expect(tester.takeException(), isNull);
  });

  for (final width in [360.0, 1280.0]) {
    testWidgets('lists brands for the saved point at $width', (tester) async {
      final api = FakeCustomerApi()
        ..foodCourtEntries = [
          FoodCourtEntry.fromJson(foodCourtEntryJson()),
          FoodCourtEntry.fromJson(foodCourtEntryJson(slug: 'pizza-lab', name: 'Pizza Lab', open: false)),
        ];
      final container = featureContainer(api: api);
      await tester.runAsync(() => placeCustomer(container));
      final router = await pumpFeature(tester, container, const FoodCourtScreen(), width: width);
      await settle(tester, frames: 10);

      expect(find.byKey(FoodCourtKeys.brand('burger-house')), findsOneWidget);
      expect(find.byKey(FoodCourtKeys.brand('pizza-lab')), findsOneWidget);
      expect(find.byKey(FoodCourtKeys.change), findsOneWidget);
      expect(tester.takeException(), isNull);

      await tester.tap(find.byKey(FoodCourtKeys.brand('burger-house')));
      await settle(tester);
      expect(locationOf(router), '/b/burger-house');
    });
  }

  testWidgets('an uncovered point shows the empty state', (tester) async {
    final api = FakeCustomerApi()..foodCourtEntries = const [];
    final container = featureContainer(api: api);
    await tester.runAsync(() => placeCustomer(container));
    await pumpFeature(tester, container, const FoodCourtScreen());
    await settle(tester);
    expect(find.byKey(FoodCourtKeys.empty), findsOneWidget);
    expect(tester.takeException(), isNull);
  });
}
