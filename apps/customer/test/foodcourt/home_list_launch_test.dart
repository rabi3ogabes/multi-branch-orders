import 'package:customer/src/foodcourt/foodcourt_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import '../storefront/feature_harness.dart';

/// How visible [finder] is: the product of every [Opacity] above it.
double _visibility(WidgetTester tester, Finder finder) {
  final layers = tester.widgetList<Opacity>(find.ancestor(of: finder, matching: find.byType(Opacity)));
  return layers.fold<double>(1, (shown, layer) => shown * layer.opacity);
}

void main() {
  // Its own file, so this is the app start's first home and the launch plays.
  testWidgets('the restaurant list stays out of sight under the splash, then rises', (tester) async {
    final container = featureContainer(api: FakeCustomerApi());
    await tester.runAsync(() => placeCustomer(container));
    await pumpFeature(tester, container, const FoodCourtScreen());
    await settle(tester, frames: 4);

    final title = find.text('Restaurants near you');
    final card = find.byKey(FoodCourtKeys.brand('burger-house'));
    expect(title, findsOneWidget);
    expect(_visibility(tester, title), 0);
    expect(_visibility(tester, card), 0);

    // The launch over: the title and the cards are fully in view.
    await settle(tester, frames: 30);
    expect(_visibility(tester, title), 1);
    expect(_visibility(tester, card), 1);
    expect(tester.takeException(), isNull);
  });
}
