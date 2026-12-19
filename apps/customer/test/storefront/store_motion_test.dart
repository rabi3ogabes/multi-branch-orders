import 'package:customer/src/data/key_value_store.dart';
import 'package:customer/src/storefront/store_motion.dart';
import 'package:customer/src/storefront/storefront_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'feature_harness.dart';

/// [StoreBeat] at [value] of the opening, in [direction].
Future<void> _pumpBeat(WidgetTester tester, {required double value, TextDirection direction = TextDirection.ltr}) {
  final intro = AlwaysStoppedAnimation<double>(value);
  final scroll = ScrollController();
  addTearDown(scroll.dispose);
  return tester.pumpWidget(
    Directionality(
      textDirection: direction,
      child: StoreMotion(
        intro: intro,
        scroll: scroll,
        child: const Center(
          child: StoreBeat(start: 0.4, end: 0.9, dx: 30, child: SizedBox(width: 10, height: 10)),
        ),
      ),
    ),
  );
}

Offset _shift(WidgetTester tester) {
  final transform = tester.widget<Transform>(
    find.descendant(of: find.byType(StoreBeat), matching: find.byType(Transform)).first,
  );
  final t = transform.transform.getTranslation();
  return Offset(t.x, t.y);
}

void main() {
  testWidgets('an opening beat slides in along the reading way', (tester) async {
    await _pumpBeat(tester, value: 0);
    expect(_shift(tester).dx, closeTo(30, 0.01));

    await _pumpBeat(tester, value: 0, direction: TextDirection.rtl);
    expect(_shift(tester).dx, closeTo(-30, 0.01));
  });

  testWidgets('once the opening has run every beat is in place', (tester) async {
    await _pumpBeat(tester, value: 1);
    expect(_shift(tester), Offset.zero);
    expect(tester.widget<Opacity>(find.byType(Opacity)).opacity, 1);
  });

  testWidgets('the heart saves the restaurant on the device and lets it go', (tester) async {
    final store = InMemoryKeyValueStore();
    final container = featureContainer(api: FakeCustomerApi(), store: store);
    await pumpFeature(tester, container, const StorefrontScreen(slug: 'burger-house'));
    await settle(tester, frames: 16);

    expect(find.byTooltip('Save to favourites'), findsOneWidget);
    await tester.tap(find.byKey(StorefrontKeys.favourite));
    await settle(tester, frames: 8);
    expect(container.read(favouritesProvider), {'burger-house'});
    expect(store.values[FavouritesController.key], '["burger-house"]');
    expect(find.byTooltip('Remove from favourites'), findsOneWidget);

    await tester.tap(find.byKey(StorefrontKeys.favourite));
    await settle(tester, frames: 8);
    expect(container.read(favouritesProvider), isEmpty);
    expect(tester.takeException(), isNull);
  });
}
