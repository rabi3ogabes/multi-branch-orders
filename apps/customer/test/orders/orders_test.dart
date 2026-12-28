import 'package:customer/src/cart/cart_controller.dart';
import 'package:customer/src/data/models.dart';
import 'package:customer/src/orders/order_detail_screen.dart';
import 'package:customer/src/orders/orders_providers.dart';
import 'package:customer/src/orders/orders_screen.dart';
import 'package:customer/src/storefront/storefront_controller.dart';
import 'package:flutter_test/flutter_test.dart';

import '../storefront/feature_harness.dart';

ReorderDraft _draft() => ReorderDraft.fromJson({
  'brand': {'id': 1, 'slug': 'burger-house'},
  'branch_id': 3,
  'type': 'delivery',
  'items': [
    {
      'product_id': 10,
      'quantity': 2,
      'option_ids': [5, 7],
    },
    {'product_id': 12, 'quantity': 1},
    {'product_id': 99, 'quantity': 1},
    {
      'product_id': 10,
      'quantity': 1,
      'option_ids': [8],
    },
  ],
  'unavailable': [
    {'name': 'Garden Salad', 'reason': 'removed'},
  ],
});

void main() {
  group('reorder', () {
    test('maps the draft onto today\'s menu and leaves a notice for the storefront', () async {
      final api = FakeCustomerApi()..draft = _draft();
      final container = featureContainer(api: api);
      final cart = container.read(cartControllerProvider.notifier);
      await cart.ready;

      final result = await reorderInto(
        api: api,
        cart: cart,
        notices: container.read(reorderNoticeProvider.notifier),
        code: 'A1B2C3',
      );

      expect(result?.slug, 'burger-house');
      expect(api.calls, containsAllInOrder(['reorder:A1B2C3', 'storefront:burger-house']));

      final state = container.read(cartControllerProvider);
      expect(state.brandId, 1);
      expect(state.lines, hasLength(1));
      final line = state.lines.single;
      expect(line.product.id, 10);
      expect(line.quantity, 2);
      expect(line.options.map((o) => o.id), [5, 7]);

      final reasons = {for (final item in result!.unavailable) item.name: item.reason};
      expect(reasons['Garden Salad'], 'removed');
      expect(reasons['Truffle Fries'], 'sold_out');
      expect(reasons['#99'], 'removed');
      // The size group is required; bacon alone (sold out) can't satisfy it.
      expect(reasons['Classic Burger'], 'option_removed');

      final notice = container.read(reorderNoticeProvider.notifier).take('burger-house');
      expect(notice?.unavailable, hasLength(4));
      expect(container.read(reorderNoticeProvider.notifier).take('burger-house'), isNull);
    });

    test('declining to replace the cart leaves it as it was', () async {
      final api = FakeCustomerApi()..draft = _draft();
      final container = featureContainer(api: api);
      final cart = container.read(cartControllerProvider.notifier);
      await cart.ready;
      final store = storefront();
      final burger = store.menu.productById(10)!;
      await cart.add(burger, 3, [burger.optionById(4)!], null, store: store);

      final result = await reorderInto(
        api: api,
        cart: cart,
        notices: container.read(reorderNoticeProvider.notifier),
        code: 'A1B2C3',
        confirmReplace: () async => false,
      );

      expect(result, isNull);
      expect(api.calls, isNot(contains('reorder:A1B2C3')));
      expect(container.read(cartControllerProvider).lines.single.quantity, 3);
    });

    test('orders split into in-progress and past', () {
      final page = OrdersPage(orders: [order(code: 'A', isFinal: false), order(code: 'B')]);
      expect(page.active.map((o) => o.code), ['A']);
      expect(page.past.map((o) => o.code), ['B']);
    });
  });

  group('OrdersScreen', () {
    for (final width in [360.0, 1280.0]) {
      testWidgets('lists orders with reorder at $width', (tester) async {
        final api = FakeCustomerApi()
          ..history = [order(code: 'LIVE1', isFinal: false), order()];
        final container = featureContainer(api: api, session: signedInSession(ordersCount: 2));
        await pumpFeature(tester, container, const OrdersScreen(), width: width);
        await settle(tester);

        expect(find.byKey(OrdersKeys.order('LIVE1')), findsOneWidget);
        expect(find.byKey(OrdersKeys.order('A1B2C3')), findsOneWidget);
        expect(find.byKey(OrdersKeys.reorder('A1B2C3')), findsOneWidget);
        expect(find.byKey(OrdersKeys.reorder('LIVE1')), findsNothing);
        expect(tester.takeException(), isNull);
      });
    }

    testWidgets('one-tap reorder opens the storefront', (tester) async {
      final api = FakeCustomerApi()
        ..history = [order()]
        ..draft = _draft();
      final container = featureContainer(api: api, session: signedInSession(ordersCount: 1));
      final router = await pumpFeature(tester, container, const OrdersScreen());
      await settle(tester);

      await tester.tap(find.byKey(OrdersKeys.reorder('A1B2C3')));
      await settle(tester);

      expect(locationOf(router), '/b/burger-house');
      expect(container.read(cartControllerProvider).lines, hasLength(1));
      expect(tester.takeException(), isNull);
    });

    testWidgets('guests are asked to sign in', (tester) async {
      final container = featureContainer(api: FakeCustomerApi());
      await pumpFeature(tester, container, const OrdersScreen());
      await settle(tester);
      expect(find.byKey(OrdersKeys.signIn), findsOneWidget);
      expect(tester.takeException(), isNull);
    });
  });

  testWidgets('OrderDetailScreen shows the address, not the restaurant branch', (tester) async {
    final api = FakeCustomerApi();
    final container = featureContainer(api: api, session: signedInSession());
    await pumpFeature(tester, container, const OrderDetailScreen(code: 'A1B2C3'));
    await settle(tester);

    expect(find.text('Villa'), findsOneWidget);
    expect(find.text('820'), findsOneWidget);
    expect(find.text('Apartment 4'), findsOneWidget);
    expect(find.text('Blue door'), findsOneWidget);
    expect(find.text('Olaya'), findsNothing);
  });

  test('an order address is read from fields or a line of text', () {
    expect(OrderAddress.parse('Olaya St')?.label, 'Olaya St');
    expect(OrderAddress.parse(const <String, Object?>{'zone': '66', 'street': null})?.zone, '66');
    expect(OrderAddress.parse(const <String, Object?>{'zone': null, 'street': ''}), isNull);
    expect(OrderAddress.parse(null), isNull);
  });

  testWidgets('OrderDetailScreen offers rating when allowed', (tester) async {
    final api = FakeCustomerApi()..history = [order(canRate: true)];
    final container = featureContainer(api: api, session: signedInSession(ordersCount: 1));
    await pumpFeature(tester, container, const OrderDetailScreen(code: 'A1B2C3'), width: 1280);
    await settle(tester);
    expect(find.byKey(OrderDetailKeys.rate), findsOneWidget);
    expect(find.byKey(OrderDetailKeys.reorder), findsOneWidget);
    expect(find.byKey(OrderDetailKeys.cancel), findsNothing);
    expect(tester.takeException(), isNull);
  });
}
