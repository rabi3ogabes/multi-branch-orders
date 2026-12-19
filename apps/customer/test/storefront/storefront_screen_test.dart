import 'package:customer/src/cart/cart_controller.dart';
import 'package:customer/src/data/models.dart';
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
    await settle(tester);

    await tester.tap(find.byKey(StorefrontKeys.quickAdd(21)));
    await settle(tester);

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
    await settle(tester);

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
}
