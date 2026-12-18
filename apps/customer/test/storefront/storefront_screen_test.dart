import 'package:customer/src/cart/cart_controller.dart';
import 'package:customer/src/data/models.dart';
import 'package:customer/src/storefront/cart_drawer.dart';
import 'package:customer/src/storefront/item_sheet.dart';
import 'package:customer/src/storefront/storefront_controller.dart';
import 'package:customer/src/storefront/storefront_screen.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:ui_kit/ui_kit.dart';

import 'feature_harness.dart';

void main() {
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
      // Delivery time, fee and minimum sit side by side under the name.
      expect(find.text('Fee'), findsOneWidget);
      expect(find.text('Minimum'), findsOneWidget);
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
}
