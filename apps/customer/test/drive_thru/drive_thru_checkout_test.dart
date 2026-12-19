import 'package:customer/src/cart/cart_controller.dart';
import 'package:customer/src/checkout/checkout_controller.dart';
import 'package:customer/src/checkout/checkout_screen.dart';
import 'package:customer/src/data/data_providers.dart';
import 'package:customer/src/data/models.dart';
import 'package:customer/src/drive_thru/car_parts.dart';
import 'package:customer/src/session/session_controller.dart';
import 'package:customer/src/storefront/storefront_controller.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import '../storefront/feature_harness.dart';

CartState _cart({OrderType type = OrderType.driveThru}) {
  final store = driveThruStorefront();
  final burger = store.menu.productById(10)!;
  return CartState(
    brandId: 1,
    brandSlug: 'burger-house',
    branchId: 3,
    type: type,
    lines: [
      CartLine(product: burger, quantity: 2, options: [burger.optionById(4)!]),
    ],
  );
}

final _quote = Quote.fromJson(quoteJson());

const _patrol = CarDetails(plate: 'AB 123', color: 'Red', make: 'Patrol');

Vehicle _vehicle({int id = 5, String plate = '123456', bool isDefault = true}) =>
    Vehicle.fromJson(vehicleJson(id: id, plate: plate, isDefault: isDefault));

/// A drive-thru cart for the fixture burger, with the storefront and the
/// saved cars loaded (the screen keeps both alive).
Future<ProviderContainer> _ready(
  FakeCustomerApi api, {
  bool signedIn = true,
  List<Vehicle> vehicles = const [],
}) async {
  api
    ..storefronts = {'burger-house': driveThruStorefront()}
    ..vehicleList = vehicles;
  final container = featureContainer(
    api: api,
    session: signedIn ? signedInSession() : const SessionState.signedOut(),
  );
  final cart = container.read(cartControllerProvider.notifier);
  await cart.ready;
  final store = driveThruStorefront();
  final burger = store.menu.productById(10)!;
  await cart.add(burger, 2, [burger.optionById(4)!], null, store: store);
  cart.setType(OrderType.driveThru);
  container
    ..listen(storefrontProvider('burger-house'), (_, _) {})
    ..listen(vehiclesProvider, (_, _) {});
  await container.read(storefrontProvider('burger-house').future);
  await container.read(vehiclesProvider.future);
  return container;
}

void main() {
  group('drive-thru checkout rules', () {
    test('a drive-thru order needs a car', () {
      final issues = checkoutIssues(
        cart: _cart(),
        signedIn: true,
        hasDeliveryPoint: false,
        store: driveThruStorefront(),
        quote: _quote,
      );
      expect(issues, [CheckoutIssue.carMissing]);
      expect(
        checkoutIssues(
          cart: _cart(),
          signedIn: true,
          hasDeliveryPoint: false,
          store: driveThruStorefront(),
          quote: _quote,
          hasCar: true,
        ),
        isEmpty,
      );
    });

    test('a branch without a drive-thru blocks it, and only it', () {
      final issues = checkoutIssues(
        cart: _cart(),
        signedIn: true,
        hasDeliveryPoint: false,
        store: storefront(),
        quote: _quote,
        hasCar: true,
      );
      expect(issues, [CheckoutIssue.driveThruUnavailable]);
      expect(
        checkoutIssues(
          cart: _cart(type: OrderType.pickup),
          signedIn: true,
          hasDeliveryPoint: false,
          store: driveThruStorefront(),
          quote: _quote,
        ),
        isEmpty,
      );
    });

    test('the picked car wins, then the typed one, then the default', () {
      final first = _vehicle(id: 5, isDefault: false);
      final preferred = _vehicle(id: 6, plate: '777', isDefault: true);
      final saved = [first, preferred];
      expect(chosenCar(saved: saved)?.saved?.id, 6);
      expect(chosenCar(saved: [first])?.saved?.id, 5);
      expect(chosenCar(saved: saved, vehicleId: 5)?.saved?.id, 5);
      expect(chosenCar(saved: saved, typed: _patrol)?.typed, _patrol);
      expect(chosenCar(saved: saved, vehicleId: 5, typed: _patrol)?.saved?.id, 5);
      // A car removed since it was picked falls back.
      expect(chosenCar(saved: saved, vehicleId: 99)?.saved?.id, 6);
      expect(chosenCar(saved: const []), isNull);
    });

    test('colours go out in English, plates in capitals', () {
      expect(CarColor.white.apiValue, 'White');
      expect(CarColor.parse('gray'), CarColor.grey);
      expect(CarColor.parse(' RED '), CarColor.red);
      expect(CarColor.parse('Teal'), isNull);
      expect(normalizePlate('  ab   123 '), 'AB 123');
      const typed = CarInput(plate: 'ab 123', color: CarColor.red, make: ' Patrol ');
      expect(typed.details, _patrol);
      expect(const CarInput(plate: 'ab 123').details, isNull);
      expect(const CarInput(color: CarColor.red).details, isNull);
    });
  });

  test('a drive-thru cart at a branch without one collects at the counter', () async {
    final container = featureContainer(api: FakeCustomerApi());
    final cart = container.read(cartControllerProvider.notifier);
    await cart.ready;
    cart.setType(OrderType.driveThru);
    final store = storefront();
    final burger = store.menu.productById(10)!;
    await cart.add(burger, 1, [burger.optionById(4)!], null, store: store);
    expect(container.read(cartControllerProvider).type, OrderType.pickup);
  });

  group('drive-thru CheckoutController', () {
    late FakeCustomerApi api;

    setUp(() => api = FakeCustomerApi());

    test('places with the type, the branch and the car typed here', () async {
      final container = await _ready(api);
      final sub = container.listen(checkoutControllerProvider, (_, _) {});
      addTearDown(sub.close);
      final controller = container.read(checkoutControllerProvider.notifier)..setCar(_patrol);
      await Future<void>.delayed(quoteDebounce + const Duration(milliseconds: 50));

      final placed = await controller.place();
      expect(placed, isNotNull);
      expect(api.lastPlace?[#type], OrderType.driveThru);
      expect(api.lastPlace?[#branchId], 3);
      expect(api.lastPlace?[#vehicle], _patrol);
      expect(api.lastPlace?[#vehicleId], isNull);
      expect(api.lastPlace?[#saveVehicle], isTrue);
      expect(api.lastPlace?[#lat], isNull);
      // "Start cooking" defaults to right away.
      expect(api.lastPlace?[#startOnWay], isFalse);
    });

    test('"When I set off" goes with the order and renews the attempt', () async {
      final container = await _ready(api);
      final sub = container.listen(checkoutControllerProvider, (_, _) {});
      addTearDown(sub.close);
      final controller = container.read(checkoutControllerProvider.notifier)..setCar(_patrol);
      expect(container.read(checkoutControllerProvider).startOnWay, isFalse);
      final key = container.read(checkoutControllerProvider).idempotencyKey;

      controller.setStartOnWay(true);
      expect(container.read(checkoutControllerProvider).startOnWay, isTrue);
      expect(container.read(checkoutControllerProvider).idempotencyKey, isNot(key));
      await Future<void>.delayed(quoteDebounce + const Duration(milliseconds: 50));

      expect(await controller.place(), isNotNull);
      expect(api.lastPlace?[#startOnWay], isTrue);
    });

    test('"When I set off" is never sent for a collected order', () async {
      final container = await _ready(api);
      final sub = container.listen(checkoutControllerProvider, (_, _) {});
      addTearDown(sub.close);
      final controller = container.read(checkoutControllerProvider.notifier)
        ..setStartOnWay(true)
        ..setType(OrderType.pickup);
      await Future<void>.delayed(quoteDebounce + const Duration(milliseconds: 50));

      expect(await controller.place(), isNotNull);
      expect(api.lastPlace?[#type], OrderType.pickup);
      expect(api.lastPlace?[#startOnWay], isFalse);
    });

    test('a saved car goes as its id; the default one without a tap', () async {
      final container = await _ready(
        api,
        vehicles: [_vehicle(), _vehicle(id: 6, plate: '777', isDefault: false)],
      );
      final sub = container.listen(checkoutControllerProvider, (_, _) {});
      addTearDown(sub.close);
      final controller = container.read(checkoutControllerProvider.notifier);
      await Future<void>.delayed(quoteDebounce + const Duration(milliseconds: 50));

      expect(controller.car()?.saved?.id, 5);
      controller.selectVehicle(6);
      final placed = await controller.place();
      expect(placed, isNotNull);
      expect(api.lastPlace?[#vehicleId], 6);
      expect(api.lastPlace?[#vehicle], isNull);
      expect(api.lastPlace?[#saveVehicle], isFalse);
    });

    test('"Save this car" off keeps the typed car to this order', () async {
      final container = await _ready(api);
      final sub = container.listen(checkoutControllerProvider, (_, _) {});
      addTearDown(sub.close);
      final controller = container.read(checkoutControllerProvider.notifier)
        ..setCar(_patrol)
        ..setSaveCar(false);
      await Future<void>.delayed(quoteDebounce + const Duration(milliseconds: 50));

      await controller.place();
      expect(api.lastPlace?[#vehicle], _patrol);
      expect(api.lastPlace?[#saveVehicle], isFalse);
    });

    test('without a car the order is stopped before the API', () async {
      final container = await _ready(api);
      final sub = container.listen(checkoutControllerProvider, (_, _) {});
      addTearDown(sub.close);
      final controller = container.read(checkoutControllerProvider.notifier);
      await Future<void>.delayed(quoteDebounce + const Duration(milliseconds: 50));

      expect(controller.issues(), contains(CheckoutIssue.carMissing));
      expect(await controller.place(), isNull);
      expect(api.calls, isNot(contains('placeOrder')));
      expect(container.read(checkoutControllerProvider).showErrors, isTrue);
    });
  });

  group('drive-thru CheckoutScreen', () {
    Future<ProviderContainer> pumpCheckout(
      WidgetTester tester,
      FakeCustomerApi api, {
      List<Vehicle> vehicles = const [],
      double width = 360,
    }) async {
      late ProviderContainer container;
      await tester.runAsync(() async => container = await _ready(api, vehicles: vehicles));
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
      return container;
    }

    for (final width in [360.0, 1280.0]) {
      testWidgets('offers drive-thru and the saved cars at $width', (tester) async {
        final api = FakeCustomerApi();
        await pumpCheckout(tester, api, vehicles: [_vehicle()], width: width);

        expect(find.byKey(CheckoutKeys.driveThru), findsOneWidget);
        expect(find.text('Drive up to'), findsOneWidget);
        expect(find.byKey(CheckoutKeys.vehicle(5)), findsOneWidget);
        expect(find.text('123456'), findsOneWidget);
        expect(find.text('Default'), findsOneWidget);
        expect(find.text('At the window'), findsWidgets);
        // Collected at the window: no delivery fee line.
        expect(find.text('Delivery fee'), findsNothing);
        expect(tester.takeException(), isNull);
      });
    }

    testWidgets('"Start cooking" offers right away (picked) and when I set off', (tester) async {
      final api = FakeCustomerApi();
      final container = await pumpCheckout(tester, api, vehicles: [_vehicle()]);

      expect(find.text('Start cooking'), findsOneWidget);
      expect(find.byKey(CheckoutKeys.startNow), findsOneWidget);
      expect(find.byKey(CheckoutKeys.startOnWay), findsOneWidget);
      expect(find.text('Right away'), findsOneWidget);
      expect(find.text('When I set off'), findsOneWidget);
      expect(container.read(checkoutControllerProvider).startOnWay, isFalse);

      await tester.ensureVisible(find.byKey(CheckoutKeys.startOnWay));
      await tester.tap(find.byKey(CheckoutKeys.startOnWay));
      await settle(tester);
      expect(container.read(checkoutControllerProvider).startOnWay, isTrue);

      await tester.ensureVisible(find.byKey(CheckoutKeys.startNow));
      await tester.tap(find.byKey(CheckoutKeys.startNow));
      await settle(tester);
      expect(container.read(checkoutControllerProvider).startOnWay, isFalse);
      expect(tester.takeException(), isNull);
    });

    testWidgets('a branch without a drive-thru does not offer it', (tester) async {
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
      await pumpFeature(tester, container, const CheckoutScreen());
      await settle(tester);
      expect(find.byKey(CheckoutKeys.pickup), findsOneWidget);
      expect(find.byKey(CheckoutKeys.driveThru), findsNothing);
      expect(tester.takeException(), isNull);
    });

    testWidgets('"Add a car" fills the sheet, picks the new car and places with it', (
      tester,
    ) async {
      final api = FakeCustomerApi();
      final container = await pumpCheckout(tester, api, vehicles: [_vehicle()]);

      await tester.tap(find.byKey(CheckoutKeys.addCar));
      await settle(tester);
      expect(find.byKey(CarKeys.sheet), findsOneWidget);
      expect(find.text('New car'), findsWidgets);

      await tester.enterText(find.byKey(CarKeys.plate), 'ab 123');
      await tester.tap(find.byKey(CarKeys.color(CarColor.red)));
      await tester.enterText(find.byKey(CarKeys.make), 'Patrol');
      await settle(tester);
      await tester.tap(find.byKey(CarKeys.submit));
      await settle(tester);

      expect(find.byKey(CarKeys.sheet), findsNothing);
      expect(find.byKey(CheckoutKeys.newCar), findsOneWidget);
      expect(find.text('AB 123'), findsOneWidget);
      final controller = container.read(checkoutControllerProvider.notifier);
      expect(controller.car()?.typed, _patrol);

      final placed = await controller.place();
      expect(placed, isNotNull);
      expect(api.lastPlace?[#type], OrderType.driveThru);
      expect(api.lastPlace?[#branchId], 3);
      expect(api.lastPlace?[#vehicle], _patrol);
      expect(api.lastPlace?[#saveVehicle], isTrue);
      await settle(tester);
      expect(tester.takeException(), isNull);
    });

    testWidgets('with no saved car the form is inline and a missing car is named', (
      tester,
    ) async {
      final api = FakeCustomerApi();
      final container = await pumpCheckout(tester, api);

      expect(find.byKey(CarKeys.plate), findsOneWidget);
      expect(find.byKey(CarKeys.save), findsOneWidget);
      expect(find.byKey(CheckoutKeys.addCar), findsNothing);

      expect(await container.read(checkoutControllerProvider.notifier).place(), isNull);
      await settle(tester);
      expect(find.text('Add your car to order drive-thru.'), findsWidgets);

      await tester.enterText(find.byKey(CarKeys.plate), '123456');
      await tester.tap(find.byKey(CarKeys.color(CarColor.white)));
      await settle(tester);
      expect(
        container.read(checkoutControllerProvider).newCar,
        const CarDetails(plate: '123456', color: 'White'),
      );
      expect(tester.takeException(), isNull);
    });
  });
}
