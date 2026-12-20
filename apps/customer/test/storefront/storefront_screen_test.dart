import 'package:customer/src/cart/cart_controller.dart';
import 'package:customer/src/data/models.dart';
import 'package:customer/src/foodcourt/brand_ratings.dart';
import 'package:customer/src/shared/formatters.dart';
import 'package:customer/src/storefront/cart_drawer.dart';
import 'package:customer/src/storefront/item_sheet.dart';
import 'package:customer/src/storefront/storefront_controller.dart';
import 'package:customer/src/storefront/storefront_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:ui_kit/ui_kit.dart';

import 'feature_harness.dart';

/// The fixture store plus a drinks section with two popular, one-tap dishes.
Storefront _storeWithDrinks() {
  final json = storefrontJson();
  final menu = Map<String, Object?>.of(json['menu']! as Map<String, Object?>);
  menu['categories'] = [
    ...(menu['categories']! as List<Object?>),
    {
      'id': 20,
      'name': 'Drinks',
      'products': [
        {'id': 21, 'name': 'Karak', 'price': 400, 'is_featured': true, 'is_available': true},
        {'id': 22, 'name': 'Mint Lemonade', 'price': 1200, 'is_featured': true, 'is_available': true},
      ],
    },
  ];
  return Storefront.fromJson({...json, 'menu': menu});
}

void main() {
  testWidgets('popular dishes lead the menu, and the dish sheet suggests what goes with it', (tester) async {
    final api = FakeCustomerApi()..storefronts = {'burger-house': _storeWithDrinks()};
    final container = featureContainer(api: api);
    await pumpFeature(tester, container, const StorefrontScreen(slug: 'burger-house'));
    await settle(tester);

    expect(find.byKey(StorefrontKeys.popular), findsOneWidget);
    expect(find.text('Most loved'), findsOneWidget);
    expect(find.byKey(StorefrontKeys.popularItem(10)), findsOneWidget);

    await tester.tap(find.byKey(StorefrontKeys.popularItem(10)));
    await settle(tester);
    await tester.ensureVisible(find.byKey(ItemSheetKeys.pairings));
    await tester.pump();
    expect(find.text('Goes well with'), findsOneWidget);
    // Only dishes from other sections: drinks, not another burger.
    expect(find.byKey(ItemSheetKeys.pairing(21)), findsOneWidget);
    expect(find.byKey(ItemSheetKeys.pairing(10)), findsNothing);

    await tester.tap(
      find.descendant(of: find.byKey(ItemSheetKeys.pairing(21)), matching: find.byIcon(Icons.add_rounded)),
    );
    await settle(tester);
    final cart = container.read(cartControllerProvider);
    expect(cart.lines.map((l) => l.product.id), [21]);
    expect(
      find.descendant(of: find.byKey(ItemSheetKeys.pairing(21)), matching: find.byIcon(Icons.check_rounded)),
      findsOneWidget,
    );
    expect(tester.takeException(), isNull);
  });

  for (final width in [360.0, 1280.0]) {
    testWidgets('renders header, tabs and products at $width', (tester) async {
      final container = featureContainer(api: FakeCustomerApi());
      await pumpFeature(tester, container, const StorefrontScreen(slug: 'burger-house'), width: width);
      await settle(tester);

      expect(find.byKey(StorefrontKeys.header), findsOneWidget);
      expect(find.byKey(StorefrontKeys.search), findsOneWidget);
      expect(find.byKey(StorefrontKeys.tab(11)), findsOneWidget);
      expect(find.byKey(StorefrontKeys.product(10)), findsOneWidget);
      expect(find.byKey(StorefrontKeys.product(12)), findsOneWidget);
      // Sold out: no quick add; with options: opens the sheet instead.
      expect(find.byKey(StorefrontKeys.quickAdd(12)), findsNothing);
      expect(find.byKey(StorefrontKeys.quickAdd(10)), findsNothing);
      expect(find.byKey(StorefrontKeys.cartBar), findsNothing);
      // A dish without a photo shows its initial in place of one.
      expect(
        find.descendant(of: find.byKey(StorefrontKeys.product(10)), matching: find.text('C')),
        findsOneWidget,
      );
      // The delivery fee and the minimum order share one line in the brand
      // colour under the name; the back button floats over the photo.
      expect(find.byKey(StorefrontKeys.fee), findsOneWidget);
      expect(
        find.descendant(of: find.byKey(StorefrontKeys.fee), matching: find.textContaining('Min. order')),
        findsOneWidget,
      );
      expect(find.byKey(StorefrontKeys.back), findsOneWidget);
      // Share is offered on the web only.
      expect(find.byKey(StorefrontKeys.share), findsNothing);
      expect(tester.takeException(), isNull);
    });

    testWidgets('search narrows the menu and shows a no-results state at $width', (tester) async {
      final container = featureContainer(api: FakeCustomerApi());
      await pumpFeature(tester, container, const StorefrontScreen(slug: 'burger-house'), width: width);
      await settle(tester);

      await tester.enterText(find.byKey(StorefrontKeys.search), 'fries');
      await settle(tester);
      expect(find.byKey(StorefrontKeys.product(12)), findsOneWidget);
      expect(find.byKey(StorefrontKeys.product(10)), findsNothing);

      await tester.enterText(find.byKey(StorefrontKeys.search), 'sushi');
      await settle(tester);
      expect(find.byKey(StorefrontKeys.noResults), findsOneWidget);
      expect(tester.takeException(), isNull);
    });
  }

  testWidgets('the item sheet adds a configured item to the cart', (tester) async {
    final container = featureContainer(api: FakeCustomerApi());
    // The cart is created inside the test's fake clock (not runAsync), so the
    // item sheet's `await ready` resumes when the test pumps.
    await pumpFeature(tester, container, const StorefrontScreen(slug: 'burger-house'));
    await settle(tester);

    await tester.tap(find.byKey(StorefrontKeys.product(10)));
    await settle(tester);
    expect(find.byKey(ItemSheetKeys.group(1)), findsOneWidget);

    await tester.tap(find.byKey(ItemSheetKeys.option(5)));
    await tester.pump();
    await tester.ensureVisible(find.byKey(ItemSheetKeys.add));
    await tester.tap(find.byKey(ItemSheetKeys.add));
    await settle(tester);

    final cart = container.read(cartControllerProvider);
    expect(cart.lines, hasLength(1));
    expect(cart.lines.single.options.map((o) => o.id), [5]);
    expect(cart.subtotal, 3000);
    expect(find.byKey(StorefrontKeys.cartBar), findsOneWidget);
    // The cart bar sits at the foot of the screen and the menu stays in view
    // (the bar once grew to fill the screen and pushed the menu away).
    final bar = tester.getRect(find.byKey(StorefrontKeys.cartBar));
    expect(bar.bottom, closeTo(tester.view.physicalSize.height / tester.view.devicePixelRatio, 1));
    expect(bar.height, lessThan(160));
    expect(find.byKey(StorefrontKeys.header).hitTestable(), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('a reorder notice opens the cart drawer with what is missing', (tester) async {
    final container = featureContainer(api: FakeCustomerApi());
    await tester.runAsync(() => container.read(cartControllerProvider.notifier).ready);
    final store = storefront();
    final burger = store.menu.productById(10)!;
    await tester.runAsync(
      () => container
          .read(cartControllerProvider.notifier)
          .add(burger, 1, [burger.optionById(4)!], null, store: store),
    );
    container
        .read(reorderNoticeProvider.notifier)
        .post(
          const ReorderNotice(
            slug: 'burger-house',
            unavailable: [UnavailableItem(name: 'Garden Salad', reason: 'removed')],
          ),
        );

    await pumpFeature(tester, container, const StorefrontScreen(slug: 'burger-house'));
    await settle(tester, frames: 10);

    expect(find.byKey(CartDrawerKeys.panel), findsOneWidget);
    expect(find.byKey(CartDrawerKeys.unavailable), findsOneWidget);
    expect(find.textContaining('Garden Salad'), findsOneWidget);
    // 25.00 against a 30.00 minimum.
    expect(find.byKey(CartDrawerKeys.gap), findsOneWidget);
    // 25.00 plus the 9.00 delivery fee.
    expect(find.byKey(CartDrawerKeys.total), findsOneWidget);
    expect(find.text('Delivery fee'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('an unknown brand shows the not-found state', (tester) async {
    final container = featureContainer(api: FakeCustomerApi());
    await pumpFeature(tester, container, const StorefrontScreen(slug: 'nope'));
    await settle(tester);
    expect(find.byType(EmptyState), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('a one-tap dish lands in the cart and the floating bar counts it', (tester) async {
    final api = FakeCustomerApi()..storefronts = {'burger-house': _storeWithDrinks()};
    final container = featureContainer(api: api);
    await pumpFeature(tester, container, const StorefrontScreen(slug: 'burger-house'));
    // Past the page's 1.3 s opening.
    await settle(tester, frames: 16);

    await tester.tap(find.byKey(StorefrontKeys.quickAdd(21)));
    // The dish flies into the basket, then the total rolls to rest.
    await settle(tester, frames: 16);

    expect(container.read(cartControllerProvider).lines.map((l) => l.product.id), [21]);
    final bar = find.byKey(StorefrontKeys.cartBar);
    expect(find.descendant(of: bar, matching: find.byType(FloatingTotalBar)), findsOneWidget);
    expect(find.descendant(of: bar, matching: find.textContaining('View cart')), findsOneWidget);
    expect(find.descendant(of: bar, matching: find.text('1')), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('the cart takes a promo code and lets it go again', (tester) async {
    final container = featureContainer(api: FakeCustomerApi());
    await tester.runAsync(() => container.read(cartControllerProvider.notifier).ready);
    final store = storefront();
    final burger = store.menu.productById(10)!;
    await tester.runAsync(
      () => container
          .read(cartControllerProvider.notifier)
          .add(burger, 2, [burger.optionById(4)!], null, store: store),
    );
    await pumpFeature(tester, container, const StorefrontScreen(slug: 'burger-house'));
    // Let the 1.3 s opening finish, so the total bar has sprung up before it is tapped.
    await settle(tester, frames: 16);

    await tester.tap(find.byKey(StorefrontKeys.cartBar));
    await settle(tester);
    expect(find.byKey(CartDrawerKeys.panel), findsOneWidget);

    await tester.enterText(find.byKey(CartDrawerKeys.coupon), 'save10');
    await tester.pump();
    await tester.tap(find.byKey(CartDrawerKeys.couponApply));
    await settle(tester);
    expect(container.read(cartControllerProvider).couponCode, 'SAVE10');
    expect(find.text('SAVE10'), findsOneWidget);

    await tester.tap(find.byKey(CartDrawerKeys.couponRemove));
    await settle(tester);
    expect(container.read(cartControllerProvider).couponCode, isNull);
    expect(find.byKey(CartDrawerKeys.coupon), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('Menu and Info tabs switch pages; Info lists what the app knows', (tester) async {
    final container = featureContainer(api: FakeCustomerApi());
    await pumpFeature(tester, container, const StorefrontScreen(slug: 'burger-house'));
    await settle(tester);

    expect(find.byKey(StorefrontKeys.menuTab), findsOneWidget);
    expect(find.byKey(StorefrontKeys.infoTab), findsOneWidget);
    expect(find.byKey(StorefrontKeys.product(10)), findsOneWidget);
    expect(find.byKey(StorefrontKeys.info), findsNothing);

    await tester.tap(find.byKey(StorefrontKeys.infoTab));
    await settle(tester);
    final info = find.byKey(StorefrontKeys.info);
    expect(info, findsOneWidget);
    expect(find.byKey(StorefrontKeys.product(10)), findsNothing);
    Finder inInfo(String text) => find.descendant(of: info, matching: find.textContaining(text));
    expect(inInfo('Olaya'), findsOneWidget);
    expect(inInfo('2.4 km away'), findsOneWidget);
    expect(inInfo('Open now'), findsOneWidget);
    expect(inInfo('+966110000000'), findsOneWidget);
    expect(inInfo('28 min'), findsOneWidget);
    expect(inInfo('Minimum order'), findsOneWidget);
    expect(inInfo('Pickup in 15 min'), findsOneWidget);
    // Only facts the storefront carries: no reviews are made up.
    expect(find.textContaining('Reviews'), findsNothing);

    await tester.tap(find.byKey(StorefrontKeys.menuTab));
    await settle(tester);
    expect(find.byKey(StorefrontKeys.product(10)), findsOneWidget);
    expect(find.byKey(StorefrontKeys.info), findsNothing);
    expect(tester.takeException(), isNull);
  });

  testWidgets('out of range, the delivery notice is one compact line with Change', (tester) async {
    final json = storefrontJson();
    final api = FakeCustomerApi()
      ..storefronts = {
        'burger-house': Storefront.fromJson({
          ...json,
          'delivery': {'available': false, 'eta_min': null, 'delivery_fee': 0, 'min_order': 0},
        }),
      };
    final container = featureContainer(api: api);
    await tester.runAsync(() => placeCustomer(container));
    await pumpFeature(tester, container, const StorefrontScreen(slug: 'burger-house'));
    await settle(tester);

    final notice = find.byKey(StorefrontKeys.notice);
    expect(notice, findsOneWidget);
    expect(find.byKey(StorefrontKeys.fee), findsNothing);
    expect(find.descendant(of: notice, matching: find.text('No delivery to your location · pickup only')), findsOneWidget);
    expect(find.descendant(of: notice, matching: find.text('Change')), findsOneWidget);
    expect(tester.getSize(notice).height, lessThan(60));
    expect(tester.takeException(), isNull);
  });

  testWidgets('a closed branch says when orders open, not that pickup works', (tester) async {
    final json = storefrontJson();
    final opensAt = DateTime.utc(2027, 1, 1, 9);
    final api = FakeCustomerApi()
      ..storefronts = {
        'burger-house': Storefront.fromJson({
          ...json,
          'branch': {
            ...(json['branch']! as Map<String, Object?>),
            'status': 'closed',
            'opens_at': opensAt.toIso8601String(),
          },
          'delivery': {'available': false, 'eta_min': null, 'delivery_fee': 0, 'min_order': 0},
          'pickup': {'available': false, 'prep_min': 15},
        }),
      };
    final container = featureContainer(api: api);
    await tester.runAsync(() => placeCustomer(container));
    await pumpFeature(tester, container, const StorefrontScreen(slug: 'burger-house'));
    await settle(tester);

    final notice = find.byKey(StorefrontKeys.notice);
    expect(notice, findsOneWidget);
    expect(find.descendant(of: notice, matching: find.text('Closed now · orders open at ${clockTime(opensAt)}')), findsOneWidget);
    expect(find.descendant(of: notice, matching: find.textContaining('pickup only')), findsNothing);
    expect(find.descendant(of: notice, matching: find.text('Change')), findsNothing);
    expect(tester.takeException(), isNull);
  });

  testWidgets('the name has a verified seal, and the rating the food court had', (tester) async {
    final container = featureContainer(api: FakeCustomerApi());
    container.read(brandRatingsProvider.notifier).remember([
      FoodCourtEntry.fromJson(foodCourtEntryJson(rating: {'average': 4.8, 'count': 120})),
    ]);
    await pumpFeature(tester, container, const StorefrontScreen(slug: 'burger-house'));
    await settle(tester);

    expect(find.byKey(StorefrontKeys.verified), findsOneWidget);
    final line = find.byKey(StorefrontKeys.rating);
    expect(find.descendant(of: line, matching: find.textContaining('4.8 (120)')), findsOneWidget);
    expect(find.descendant(of: line, matching: find.textContaining('28 min')), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('without a rating the line shows time and distance', (tester) async {
    final container = featureContainer(api: FakeCustomerApi());
    await pumpFeature(tester, container, const StorefrontScreen(slug: 'burger-house'));
    await settle(tester);

    final line = find.byKey(StorefrontKeys.rating);
    expect(find.descendant(of: line, matching: find.textContaining('28 min  ·  2.4 km')), findsOneWidget);
    expect(find.descendant(of: line, matching: find.textContaining('(')), findsNothing);
    expect(tester.takeException(), isNull);
  });
}
