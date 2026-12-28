import 'dart:math' as math;

import 'package:core/core.dart';
import 'package:customer/src/cart/cart_controller.dart';
import 'package:customer/src/checkout/checkout_controller.dart';
import 'package:customer/src/checkout/checkout_screen.dart';
import 'package:customer/src/data/data_providers.dart';
import 'package:customer/src/data/models.dart';
import 'package:customer/src/foodcourt/store_intro.dart';
import 'package:customer/src/session/session_controller.dart';
import 'package:customer/src/storefront/storefront_controller.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart' show Icons;
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:ui_kit/ui_kit.dart';

import '../storefront/feature_harness.dart';

CartState _cart({int quantity = 2, OrderType type = OrderType.delivery, List<int> optionIds = const [4]}) {
  final store = storefront();
  final burger = store.menu.productById(10)!;
  return CartState(
    brandId: 1,
    brandSlug: 'burger-house',
    branchId: 3,
    type: type,
    lines: [
      CartLine(
        product: burger,
        quantity: quantity,
        options: [for (final id in optionIds) burger.optionById(id)!],
      ),
    ],
  );
}

final _quote = Quote.fromJson(quoteJson());

void main() {
  group('checkout validation', () {
    test('an empty cart is the only issue', () {
      expect(
        checkoutIssues(cart: const CartState(), signedIn: false, hasDeliveryPoint: false),
        [CheckoutIssue.emptyCart],
      );
    });

    test('a complete delivery order has no issues', () {
      expect(
        checkoutIssues(
          cart: _cart(),
          signedIn: true,
          hasDeliveryPoint: true,
          store: storefront(),
          quote: _quote,
        ),
        isEmpty,
      );
    });

    test('a closed branch says so once, instead of each way being unavailable', () {
      final closed = Storefront.fromJson({
        ...storefrontJson(),
        'branch': {
          ...(storefrontJson()['branch']! as Map<String, Object?>),
          'status': 'closed',
          'opens_at': '2026-12-20T09:00:00Z',
        },
        'delivery': {'available': false, 'eta_min': null, 'delivery_fee': 0, 'min_order': 3000},
        'pickup': {'available': false, 'prep_min': null},
      });
      for (final type in [OrderType.delivery, OrderType.pickup, OrderType.driveThru]) {
        final issues = checkoutIssues(
          cart: _cart(type: type),
          signedIn: true,
          hasDeliveryPoint: true,
          store: closed,
          quote: _quote,
          hasCar: true,
        );
        expect(issues.first, CheckoutIssue.branchClosed, reason: '$type');
        expect(
          issues,
          isNot(anyOf(
            contains(CheckoutIssue.deliveryUnavailable),
            contains(CheckoutIssue.pickupUnavailable),
            contains(CheckoutIssue.driveThruUnavailable),
          )),
          reason: '$type',
        );
      }
    });

    test('guests must sign in and delivery needs a point', () {
      final issues = checkoutIssues(
        cart: _cart(),
        signedIn: false,
        hasDeliveryPoint: false,
        store: storefront(),
        quote: _quote,
      );
      expect(issues, containsAllInOrder([CheckoutIssue.signIn, CheckoutIssue.needsLocation]));
    });

    test('the minimum order applies to delivery only', () {
      // One burger is 25.00 against a 30.00 minimum.
      final delivery = checkoutIssues(
        cart: _cart(quantity: 1),
        signedIn: true,
        hasDeliveryPoint: true,
        store: storefront(),
        quote: _quote,
      );
      expect(delivery, [CheckoutIssue.belowMinimum]);
      expect(minimumGap(_cart(quantity: 1)), 500);

      final pickup = checkoutIssues(
        cart: _cart(quantity: 1, type: OrderType.pickup),
        signedIn: true,
        hasDeliveryPoint: false,
        store: storefront(),
        quote: _quote,
      );
      expect(pickup, isEmpty);
    });

    test('a quote for the chosen address outranks the page the customer browsed', () {
      // The store page is at a pin nobody delivers to; the order goes to a
      // saved address the server has just priced.
      final store = Storefront.fromJson({
        ...storefrontJson(),
        'delivery': {'available': false, 'eta_min': null, 'delivery_fee': 0, 'min_order': 0},
      });
      expect(
        checkoutIssues(cart: _cart(), signedIn: true, hasDeliveryPoint: true, store: store),
        contains(CheckoutIssue.deliveryUnavailable),
      );
      expect(
        checkoutIssues(cart: _cart(), signedIn: true, hasDeliveryPoint: true, store: store, quote: _quote),
        isEmpty,
      );
    });

    test('a line missing its required group blocks the order', () {
      final cart = _cart(optionIds: const []);
      expect(invalidCartLines(cart.lines, storefront().menu), hasLength(1));
      expect(
        checkoutIssues(
          cart: cart,
          signedIn: true,
          hasDeliveryPoint: true,
          store: storefront(),
          quote: _quote,
        ),
        contains(CheckoutIssue.unavailableItems),
      );
    });

    test('sold-out products and options are flagged', () {
      final store = storefront();
      final fries = store.menu.productById(12)!;
      final burger = store.menu.productById(10)!;
      final lines = [
        CartLine(product: fries, quantity: 1),
        CartLine(product: burger, quantity: 1, options: [burger.optionById(4)!, burger.optionById(8)!]),
        CartLine(product: burger, quantity: 1, options: [burger.optionById(5)!]),
      ];
      expect(invalidCartLines(lines, store.menu).map((l) => l.key), [lines[0].key, lines[1].key]);
      expect(invalidCartLines(lines, null), isEmpty);
    });

    test('no quote yet blocks placing', () {
      expect(
        checkoutIssues(cart: _cart(), signedIn: true, hasDeliveryPoint: true, store: storefront()),
        [CheckoutIssue.noQuote],
      );
    });

    test('idempotency keys are 32 URL-safe characters and differ', () {
      final a = newIdempotencyKey(math.Random(1));
      final b = newIdempotencyKey(math.Random(2));
      expect(a, hasLength(32));
      expect(RegExp(r'^[A-Za-z0-9_-]{32}$').hasMatch(a), isTrue);
      expect(a, isNot(b));
    });
  });

  group('CheckoutController', () {
    late FakeCustomerApi api;

    Future<ProviderContainer> ready({bool signedIn = true, int ordersCount = 0}) async {
      api = FakeCustomerApi()..meResult = Me.fromJson(meJson(ordersCount: ordersCount));
      final container = featureContainer(
        api: api,
        session: signedIn ? signedInSession(ordersCount: ordersCount) : const SessionState.signedOut(),
      );
      await container.read(cartControllerProvider.notifier).ready;
      await placeCustomer(container);
      final store = storefront();
      final burger = store.menu.productById(10)!;
      await container
          .read(cartControllerProvider.notifier)
          .add(burger, 2, [burger.optionById(4)!], null, store: store);
      // Keep the storefront loaded, as the screen does.
      container.listen(storefrontProvider('burger-house'), (_, _) {});
      await container.read(storefrontProvider('burger-house').future);
      return container;
    }

    test('quotes after the debounce and only once for a burst of edits', () async {
      final container = await ready();
      final sub = container.listen(checkoutControllerProvider, (_, _) {});
      addTearDown(sub.close);
      final controller = container.read(checkoutControllerProvider.notifier);
      await Future<void>.delayed(const Duration(milliseconds: 20));
      final first = api.calls.where((c) => c == 'quote').length;
      expect(first, 1);

      controller
        ..setCoupon('A')
        ..setCoupon('AB')
        ..setCoupon('ABC');
      await Future<void>.delayed(quoteDebounce + const Duration(milliseconds: 50));
      expect(api.calls.where((c) => c == 'quote').length, first + 1);
      expect(container.read(checkoutControllerProvider).quote, isNotNull);
    });

    test('changing the order renews the idempotency key; a retry keeps it', () async {
      final container = await ready();
      final sub = container.listen(checkoutControllerProvider, (_, _) {});
      addTearDown(sub.close);
      final controller = container.read(checkoutControllerProvider.notifier);
      final key = container.read(checkoutControllerProvider).idempotencyKey;
      controller.setNotes('Ring the bell');
      final renewed = container.read(checkoutControllerProvider).idempotencyKey;
      expect(renewed, isNot(key));
      controller.refreshQuote();
      expect(container.read(checkoutControllerProvider).idempotencyKey, renewed);
    });

    test('places the order with the referral on a first order, then clears the cart', () async {
      final container = await ready();
      final sub = container.listen(checkoutControllerProvider, (_, _) {});
      addTearDown(sub.close);
      await container.read(referralCodeProvider.notifier).set('FRIEND1');
      final controller = container.read(checkoutControllerProvider.notifier)
        ..setReferral('FRIEND1');
      await Future<void>.delayed(quoteDebounce + const Duration(milliseconds: 50));

      final placed = await controller.place();
      expect(placed, isNotNull);
      expect(api.lastPlace?[#referralCode], 'FRIEND1');
      expect(api.lastPlace?[#idempotencyKey], hasLength(32));
      expect(api.lastPlace?[#lat], 24.72);
      expect(container.read(cartControllerProvider).isEmpty, isTrue);
    });

    test('nothing is placed while the price is being worked out again', () async {
      final container = await ready();
      final sub = container.listen(checkoutControllerProvider, (_, _) {});
      addTearDown(sub.close);
      final controller = container.read(checkoutControllerProvider.notifier);
      await Future<void>.delayed(quoteDebounce + const Duration(milliseconds: 50));

      controller.setCoupon('SAVE10');
      expect(await controller.place(), isNull);
      expect(api.calls, isNot(contains('placeOrder')));

      await Future<void>.delayed(quoteDebounce + const Duration(milliseconds: 50));
      expect(await controller.place(), isNotNull);
    });

    test('a card is offered only while the server takes one', () async {
      final container = await ready();
      final sub = container.listen(checkoutControllerProvider, (_, _) {});
      addTearDown(sub.close);
      final controller = container.read(checkoutControllerProvider.notifier);
      expect(container.read(checkoutControllerProvider).cardAccepted, isFalse);
      await Future<void>.delayed(quoteDebounce + const Duration(milliseconds: 50));
      expect(container.read(checkoutControllerProvider).cardAccepted, isTrue);
      controller.setPayment(PaymentMethod.card);

      api.quoteResult = Quote.fromJson(quoteJson(paymentMethods: const ['cash']));
      controller.refreshQuote();
      await Future<void>.delayed(const Duration(milliseconds: 20));

      expect(container.read(checkoutControllerProvider).cardAccepted, isFalse);
      expect(container.read(checkoutControllerProvider).payment, PaymentMethod.cash);
    });

    test('guests are stopped before the API is called', () async {
      final container = await ready(signedIn: false);
      final sub = container.listen(checkoutControllerProvider, (_, _) {});
      addTearDown(sub.close);
      await Future<void>.delayed(quoteDebounce + const Duration(milliseconds: 50));
      final placed = await container.read(checkoutControllerProvider.notifier).place();
      expect(placed, isNull);
      expect(api.calls, isNot(contains('placeOrder')));
      expect(container.read(checkoutControllerProvider).showErrors, isTrue);
    });
  });

  group('CheckoutScreen', () {
    for (final width in [360.0, 1280.0]) {
      testWidgets('renders the cart and summary at $width', (tester) async {
        final api = FakeCustomerApi();
        final container = featureContainer(api: api, session: signedInSession());
        await tester.runAsync(() async {
          await container.read(cartControllerProvider.notifier).ready;
          await placeCustomer(container);
          final store = storefront();
          final burger = store.menu.productById(10)!;
          await container
              .read(cartControllerProvider.notifier)
              .add(burger, 2, [burger.optionById(4)!], null, store: store);
        });
        // Layout errors are collected with their full details (which widget,
        // which file), so a failure here says exactly what overflowed.
        final errors = <FlutterErrorDetails>[];
        final previous = FlutterError.onError;
        FlutterError.onError = errors.add;
        try {
          await pumpFeature(tester, container, const CheckoutScreen(), width: width);
          await settle(tester);
          await tester.pump(quoteDebounce);
          await settle(tester);
        } finally {
          FlutterError.onError = previous;
        }
        expect(errors, isEmpty, reason: errors.map((e) => e.toString()).join('\n'));

        expect(find.byKey(CheckoutKeys.summary), findsOneWidget);
        expect(find.byKey(CheckoutKeys.place), findsOneWidget);
        // On phones the place button is pinned to the foot of the screen.
        if (width < 600) {
          final place = tester.getRect(find.byKey(CheckoutKeys.place));
          final screen = tester.view.physicalSize.height / tester.view.devicePixelRatio;
          expect(screen - place.bottom, lessThan(40));
        }
        expect(find.byKey(CheckoutKeys.delivery), findsOneWidget);
        expect(find.textContaining('Classic Burger'), findsWidgets);
        expect(tester.takeException(), isNull);
      });
    }

    testWidgets('an address nobody delivers to: no stale price, one message, pickup or another address', (tester) async {
      final api = FakeCustomerApi();
      final container = featureContainer(api: api, session: signedInSession());
      await tester.runAsync(() async {
        await container.read(cartControllerProvider.notifier).ready;
        await placeCustomer(container);
        final store = storefront();
        final burger = store.menu.productById(10)!;
        await container.read(cartControllerProvider.notifier).add(burger, 1, [burger.optionById(4)!], null, store: store);
      });
      await pumpFeature(tester, container, const CheckoutScreen(), width: 390);
      await settle(tester);
      await tester.pump(quoteDebounce);
      await settle(tester);
      expect(container.read(checkoutControllerProvider).quote, isNotNull);

      // The server now refuses the address: the earlier price goes with it.
      const refusal = 'We don’t deliver to this address yet.';
      api.quoteError = const ValidationFailure(message: refusal, reason: 'outside_zone');
      container.read(checkoutControllerProvider.notifier).refreshQuote();
      await tester.pump();
      await settle(tester);

      final state = container.read(checkoutControllerProvider);
      expect(state.quote, isNull);
      expect(state.outsideZone, isTrue);
      expect(find.byKey(CheckoutKeys.quoteProblem), findsOneWidget);
      expect(find.text(refusal), findsOneWidget);
      expect(find.text('Try again'), findsNothing);
      expect(find.text('Delivery fee'), findsNothing);
      expect(tester.widget<AppButton>(find.byKey(CheckoutKeys.place)).onPressed, isNull);

      // Pickup is one tap away, and prices again.
      api.quoteError = null;
      await tester.ensureVisible(find.byKey(CheckoutKeys.switchToPickup));
      await tester.tap(find.byKey(CheckoutKeys.switchToPickup));
      await tester.pump(quoteDebounce);
      await settle(tester);
      expect(container.read(cartControllerProvider).type, OrderType.pickup);
      expect(container.read(checkoutControllerProvider).quote, isNotNull);
      expect(find.byKey(CheckoutKeys.quoteProblem), findsNothing);
      expect(tester.widget<AppButton>(find.byKey(CheckoutKeys.place)).onPressed, isNotNull);
      expect(tester.takeException(), isNull);
    });

    testWidgets('signed in, the saved address is chosen for them and shows its blue plate', (tester) async {
      final api = FakeCustomerApi()
        ..addressesResult = const [
          Address(id: 7, label: 'Work', lat: 25.32, lng: 51.44),
          Address(id: 8, label: 'Villa', lat: 24.72, lng: 46.69, zone: '66', street: '820', building: '12'),
        ];
      final container = featureContainer(api: api, session: signedInSession());
      await tester.runAsync(() async {
        await container.read(cartControllerProvider.notifier).ready;
        await placeCustomer(container);
        final store = storefront();
        final burger = store.menu.productById(10)!;
        await container.read(cartControllerProvider.notifier).add(burger, 1, [burger.optionById(4)!], null, store: store);
      });
      await pumpFeature(tester, container, const CheckoutScreen(), width: 390);
      await settle(tester);

      // The pin sits on the villa, so the villa is chosen.
      expect(container.read(cartControllerProvider).addressId, 8);
      expect(find.text('820'), findsOneWidget);
      expect(find.text('رقم المبنى'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });

    testWidgets('a pin away from the saved addresses stays the address, and only cash is shown without a card gateway',
        (tester) async {
      final api = FakeCustomerApi()
        ..quoteResult = Quote.fromJson(quoteJson(paymentMethods: const ['cash']))
        ..addressesResult = const [Address(id: 7, label: 'Work', lat: 25.32, lng: 51.44, isDefault: true)];
      final container = featureContainer(api: api, session: signedInSession());
      await tester.runAsync(() async {
        await container.read(cartControllerProvider.notifier).ready;
        await placeCustomer(container);
        final store = storefront();
        final burger = store.menu.productById(10)!;
        await container.read(cartControllerProvider.notifier).add(burger, 2, [burger.optionById(4)!], null, store: store);
        // An address they have deleted since.
        container.read(cartControllerProvider.notifier).setAddressId(99);
      });
      await pumpFeature(tester, container, const CheckoutScreen(), width: 390);
      await settle(tester);
      await tester.pump(quoteDebounce);
      await settle(tester);

      expect(container.read(cartControllerProvider).addressId, isNull);
      expect(find.byKey(CheckoutKeys.payment(PaymentMethod.cash)), findsOneWidget);
      expect(find.byKey(CheckoutKeys.payment(PaymentMethod.card)), findsNothing);
      expect(tester.takeException(), isNull);
    });

    testWidgets('pickup names the branch the order goes to', (tester) async {
      final api = FakeCustomerApi()
        ..quoteResult = Quote.fromJson({
          ...quoteJson(),
          'branch': {'id': 9, 'name': 'Lusail', 'status': 'open'},
          'prep_minutes': 17,
        });
      final container = featureContainer(api: api, session: signedInSession());
      await tester.runAsync(() async {
        await container.read(cartControllerProvider.notifier).ready;
        await placeCustomer(container);
        final store = storefront();
        final burger = store.menu.productById(10)!;
        final cart = container.read(cartControllerProvider.notifier);
        await cart.add(burger, 2, [burger.optionById(4)!], null, store: store);
        cart.setType(OrderType.pickup);
      });
      await pumpFeature(tester, container, const CheckoutScreen(), width: 390);
      await settle(tester);
      await tester.pump(quoteDebounce);
      await settle(tester);

      expect(find.text('Lusail'), findsOneWidget);
      expect(find.text('Olaya'), findsNothing);
      expect(tester.takeException(), isNull);
    });

    testWidgets('the offers that work here wait at checkout, and a tap applies one', (tester) async {
      final api = FakeCustomerApi()
        ..offerList = [
          StoreOffer.fromJson({'code': 'WELCOME20', 'headline': '20% off your first order', 'type': 'percent', 'value': 20}),
          StoreOffer.fromJson({
            'code': 'ROMA10',
            'headline': '10% off at Pizza Roma',
            'type': 'percent',
            'value': 10,
            'brand': {'slug': 'pizza-roma', 'name': 'Pizza Roma'},
          }),
        ];
      final container = featureContainer(api: api, session: signedInSession());
      await tester.runAsync(() async {
        await container.read(cartControllerProvider.notifier).ready;
        await placeCustomer(container);
        final store = storefront();
        final burger = store.menu.productById(10)!;
        await container
            .read(cartControllerProvider.notifier)
            .add(burger, 1, [burger.optionById(4)!], null, store: store);
      });
      await pumpFeature(tester, container, const CheckoutScreen(), width: 360);
      await settle(tester);

      // Only offers for this brand or for every brand.
      final card = find.byKey(StoreIntroKeys.offer('WELCOME20'));
      expect(card, findsOneWidget);
      expect(find.byKey(StoreIntroKeys.offer('ROMA10')), findsNothing);

      await tester.ensureVisible(card);
      await tester.tap(find.descendant(of: card, matching: find.text('WELCOME20')));
      await settle(tester);
      expect(container.read(cartControllerProvider).couponCode, 'WELCOME20');
      expect(tester.takeException(), isNull);
    });

    testWidgets('an offer card says applied only once the server takes the code', (tester) async {
      final api = FakeCustomerApi()
        ..offerList = [
          StoreOffer.fromJson({'code': 'WELCOME20', 'headline': '20% off your first order', 'type': 'percent', 'value': 20}),
        ]
        // The account already ordered: the server refuses a first-order code.
        ..quoteResult = Quote.fromJson(quoteJson()).withCouponError('This code is for your first order only.');
      final container = featureContainer(api: api, session: signedInSession());
      await tester.runAsync(() async {
        await container.read(cartControllerProvider.notifier).ready;
        await placeCustomer(container);
        final store = storefront();
        final burger = store.menu.productById(10)!;
        await container
            .read(cartControllerProvider.notifier)
            .add(burger, 1, [burger.optionById(4)!], null, store: store);
      });
      await pumpFeature(tester, container, const CheckoutScreen(), width: 360);
      await settle(tester);

      final card = find.byKey(StoreIntroKeys.offer('WELCOME20'));
      await tester.ensureVisible(card);
      await tester.tap(find.descendant(of: card, matching: find.text('WELCOME20')));
      await settle(tester);
      expect(container.read(cartControllerProvider).couponCode, 'WELCOME20');
      expect(find.descendant(of: card, matching: find.byIcon(Icons.check_rounded)), findsNothing);
      expect(find.descendant(of: card, matching: find.byIcon(Icons.add_rounded)), findsOneWidget);

      // Accepted: the card turns to "Applied".
      api.quoteResult = Quote.fromJson({...quoteJson(), 'coupon': 'WELCOME20'});
      container.read(checkoutControllerProvider.notifier).refreshQuote();
      await settle(tester);
      expect(find.descendant(of: card, matching: find.byIcon(Icons.check_rounded)), findsOneWidget);
      expect(tester.takeException(), isNull);
    });

    testWidgets('an empty cart shows the empty state', (tester) async {
      final container = featureContainer(api: FakeCustomerApi());
      await pumpFeature(tester, container, const CheckoutScreen());
      await settle(tester);
      expect(find.byKey(CheckoutKeys.place), findsNothing);
      expect(tester.takeException(), isNull);
    });
  });
}

/// The delivery minimum gap of [cart] against the fixture store.
int minimumGap(CartState cart) => cart.shortfall(storefront().delivery.minOrder);
