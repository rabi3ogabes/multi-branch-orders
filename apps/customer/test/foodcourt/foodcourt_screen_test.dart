import 'package:customer/src/data/models.dart';
import 'package:customer/src/foodcourt/foodcourt_screen.dart';
import 'package:customer/src/foodcourt/store_intro.dart';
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

  testWidgets('a live event shows its banner and offers on the home, even on a narrow phone', (tester) async {
    final api = FakeCustomerApi()
      ..themeResult = const StoreTheme(
        key: 'national_day-1',
        primary: '#8A1538',
        accent: '#FFFFFF',
        headline: 'Happy National Day, Qatar',
        icon: 'national_day',
      )
      ..offerList = [
        StoreOffer.fromJson({'code': 'WELCOME20', 'headline': '20% off your first order', 'type': 'percent', 'value': 20}),
      ];
    final container = featureContainer(api: api);
    await tester.runAsync(() => placeCustomer(container));
    await pumpFeature(tester, container, const FoodCourtScreen(), width: 360);
    await settle(tester, frames: 10);

    expect(find.byKey(StoreIntroKeys.event), findsOneWidget);
    expect(find.text('Happy National Day, Qatar'), findsOneWidget);
    expect(find.byKey(StoreIntroKeys.offer('WELCOME20')), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('outside events there is no banner', (tester) async {
    final api = FakeCustomerApi();
    final container = featureContainer(api: api);
    await tester.runAsync(() => placeCustomer(container));
    await pumpFeature(tester, container, const FoodCourtScreen());
    await settle(tester, frames: 10);

    expect(find.byKey(StoreIntroKeys.intro), findsOneWidget);
    expect(find.byKey(StoreIntroKeys.event), findsNothing);
  });
}
