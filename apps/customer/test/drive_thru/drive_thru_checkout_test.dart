import 'dart:async';

import 'package:core/core.dart';
import 'package:customer/src/cart/cart_controller.dart';
import 'package:customer/src/checkout/checkout_controller.dart';
import 'package:customer/src/checkout/checkout_screen.dart';
import 'package:customer/src/data/customer_api.dart';
import 'package:customer/src/data/data_providers.dart';
import 'package:customer/src/data/models.dart';
import 'package:customer/src/drive_thru/car_parts.dart';
import 'package:customer/src/drive_thru/pickup_time_sheet.dart';
import 'package:customer/src/session/session_controller.dart';
import 'package:customer/src/shared/formatters.dart';
import 'package:customer/src/storefront/storefront_controller.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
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

/// Pickup times on the phone's clock: one late tonight and two tomorrow at
/// lunch, so they fall on "Today" and "Tomorrow" whatever the hour the test
/// runs. UTC, as the API sends them.
List<DateTime> _offered() {
  final now = DateTime.now();
  return [
    DateTime(now.year, now.month, now.day, 23, 45).toUtc(),
    DateTime(now.year, now.month, now.day + 1, 12, 30).toUtc(),
    DateTime(now.year, now.month, now.day + 1, 12, 45).toUtc(),
  ];
}

/// A real [CustomerApi] over a Dio that answers [reply] to every call and
/// keeps each request in [sent].
CustomerApi _wiredApi(List<RequestOptions> sent, Object? Function(RequestOptions options) reply) {
  final dio = Dio(BaseOptions(baseUrl: 'https://api.test/api/v1/'));
  dio.interceptors.add(
    InterceptorsWrapper(
      onRequest: (options, handler) {
        sent.add(options);
        handler.resolve(
          Response<Object?>(requestOptions: options, statusCode: 200, data: reply(options)),
        );
      },
    ),
  );
  return CustomerApi(ApiClient(dio));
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

    test('"At a time I choose" needs a pickup time, for drive-thru only', () {
      final issues = checkoutIssues(
        cart: _cart(),
        signedIn: true,
        hasDeliveryPoint: false,
        store: driveThruStorefront(),
        quote: _quote,
        hasCar: true,
        hasPickupTime: false,
      );
      expect(issues, [CheckoutIssue.pickupTimeMissing]);
      expect(
        checkoutIssues(
          cart: _cart(type: OrderType.pickup),
          signedIn: true,
          hasDeliveryPoint: false,
          store: driveThruStorefront(),
          quote: _quote,
          hasPickupTime: false,
        ),
        isEmpty,
      );
    });

    test('pickup times group by the local day, in order', () {
      final times = _offered();
      final days = pickupDays([times[2], times[0], times[1]]);
      expect(days, hasLength(2));
      expect(days.first.times, [times[0]]);
      expect(days.last.times, [times[1], times[2]]);
      expect(pickupDayOffset(times[0]), 0);
      expect(pickupDayOffset(times[1]), 1);
      expect(pickupDays(const []), isEmpty);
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
      expect(api.lastPlace?[#start], DriveThruStart.now);
      expect(api.lastPlace?[#pickupAt], isNull);
    });

    test('"When I set off" goes with the order and renews the attempt', () async {
      final container = await _ready(api);
      final sub = container.listen(checkoutControllerProvider, (_, _) {});
      addTearDown(sub.close);
      final controller = container.read(checkoutControllerProvider.notifier)..setCar(_patrol);
      expect(container.read(checkoutControllerProvider).start, DriveThruStart.now);
      final key = container.read(checkoutControllerProvider).idempotencyKey;

      controller.setStart(DriveThruStart.onTheWay);
      expect(container.read(checkoutControllerProvider).start, DriveThruStart.onTheWay);
      expect(container.read(checkoutControllerProvider).idempotencyKey, isNot(key));
      await Future<void>.delayed(quoteDebounce + const Duration(milliseconds: 50));

      expect(await controller.place(), isNotNull);
      expect(api.lastPlace?[#start], DriveThruStart.onTheWay);
      expect(api.lastPlace?[#pickupAt], isNull);
    });

    test('"At a time I choose" goes with its pickup time', () async {
      final container = await _ready(api);
      final sub = container.listen(checkoutControllerProvider, (_, _) {});
      addTearDown(sub.close);
      final controller = container.read(checkoutControllerProvider.notifier)..setCar(_patrol);
      final key = container.read(checkoutControllerProvider).idempotencyKey;
      final at = DateTime.utc(2026, 12, 20, 16, 30);

      controller.setPickupAt(at);
      final state = container.read(checkoutControllerProvider);
      expect(state.start, DriveThruStart.scheduled);
      expect(state.pickupAt, at);
      expect(state.pickupTimeMissing, isFalse);
      expect(state.idempotencyKey, isNot(key));
      await Future<void>.delayed(quoteDebounce + const Duration(milliseconds: 50));

      expect(controller.issues(), isEmpty);
      expect(await controller.place(), isNotNull);
      expect(api.lastPlace?[#start], DriveThruStart.scheduled);
      expect(api.lastPlace?[#pickupAt], at);
    });

    test('"At a time I choose" without a time is stopped before the API', () async {
      final container = await _ready(api);
      final sub = container.listen(checkoutControllerProvider, (_, _) {});
      addTearDown(sub.close);
      final controller = container.read(checkoutControllerProvider.notifier)
        ..setCar(_patrol)
        ..setStart(DriveThruStart.scheduled);
      await Future<void>.delayed(quoteDebounce + const Duration(milliseconds: 50));

      expect(container.read(checkoutControllerProvider).pickupTimeMissing, isTrue);
      expect(controller.issues(), [CheckoutIssue.pickupTimeMissing]);
      expect(await controller.place(), isNull);
      expect(api.calls, isNot(contains('placeOrder')));
      expect(container.read(checkoutControllerProvider).showErrors, isTrue);

      // Another start needs no time; the time sent is only ever the chosen one.
      controller.setStart(DriveThruStart.now);
      expect(controller.issues(), isEmpty);
      expect(await controller.place(), isNotNull);
      expect(api.lastPlace?[#start], DriveThruStart.now);
      expect(api.lastPlace?[#pickupAt], isNull);
    });

    test('"Start cooking" is never sent for a collected order', () async {
      final container = await _ready(api);
      final sub = container.listen(checkoutControllerProvider, (_, _) {});
      addTearDown(sub.close);
      final controller = container.read(checkoutControllerProvider.notifier)
        ..setPickupAt(DateTime.utc(2026, 12, 20, 16, 30))
        ..setType(OrderType.pickup);
      await Future<void>.delayed(quoteDebounce + const Duration(milliseconds: 50));

      expect(await controller.place(), isNotNull);
      expect(api.lastPlace?[#type], OrderType.pickup);
      expect(api.lastPlace?[#start], DriveThruStart.now);
      expect(api.lastPlace?[#pickupAt], isNull);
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

  group('drive-thru requests', () {
    final burger = driveThruStorefront().menu.productById(10)!;
    final lines = [
      CartLine(product: burger, quantity: 1, options: [burger.optionById(4)!]),
    ];

    Future<Map<String, Object?>> place(
      DriveThruStart start, {
      DateTime? pickupAt,
      OrderType type = OrderType.driveThru,
    }) async {
      final sent = <RequestOptions>[];
      final api = _wiredApi(sent, (_) => {'data': orderJson(isFinal: false)});
      await api.placeOrder(
        brandId: 1,
        type: type,
        branchId: 3,
        lines: lines,
        payment: PaymentMethod.cash,
        vehicleId: 5,
        start: start,
        pickupAt: pickupAt,
        idempotencyKey: 'key-12345678',
      );
      expect(sent.single.path, 'orders');
      return sent.single.data as Map<String, Object?>;
    }

    test('checkout sends "start" and, for a pickup time, "pickup_at" in UTC', () async {
      final scheduled = await place(
        DriveThruStart.scheduled,
        pickupAt: DateTime.utc(2026, 12, 20, 12, 30),
      );
      expect(scheduled['start'], 'scheduled');
      expect(scheduled['pickup_at'], '2026-12-20T12:30:00Z');
      expect(scheduled['vehicle_id'], 5);

      final now = await place(DriveThruStart.now, pickupAt: DateTime.utc(2026, 12, 20, 12, 30));
      expect(now['start'], 'now');
      expect(now.containsKey('pickup_at'), isFalse);

      final onWay = await place(DriveThruStart.onTheWay);
      expect(onWay['start'], 'on_the_way');
      expect(onWay.containsKey('pickup_at'), isFalse);

      final pickup = await place(
        DriveThruStart.scheduled,
        pickupAt: DateTime.utc(2026, 12, 20, 12, 30),
        type: OrderType.pickup,
      );
      expect(pickup.containsKey('start'), isFalse);
      expect(pickup.containsKey('pickup_at'), isFalse);
    });

    test('pickup times come from the branch, without signing in', () async {
      final sent = <RequestOptions>[];
      final api = _wiredApi(
        sent,
        (_) => {
          'data': {
            'timezone': 'Asia/Qatar',
            'step_minutes': 15,
            'times': ['2026-12-20T12:30:00Z', '2026-12-20T12:45:00Z'],
          },
        },
      );
      final times = await api.pickupTimes(3);
      expect(sent.single.path, 'branches/3/pickup-times');
      expect(sent.single.method, 'GET');
      expect(times.timezone, 'Asia/Qatar');
      expect(times.times, [
        DateTime.utc(2026, 12, 20, 12, 30),
        DateTime.utc(2026, 12, 20, 12, 45),
      ]);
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

    testWidgets('"Start cooking" offers right away (picked), when I set off and a time', (
      tester,
    ) async {
      final api = FakeCustomerApi();
      final container = await pumpCheckout(tester, api, vehicles: [_vehicle()]);

      expect(find.text('Start cooking'), findsOneWidget);
      expect(find.byKey(CheckoutKeys.startNow), findsOneWidget);
      expect(find.byKey(CheckoutKeys.startOnWay), findsOneWidget);
      expect(find.byKey(CheckoutKeys.startScheduled), findsOneWidget);
      expect(find.text('Right away'), findsOneWidget);
      expect(find.text('When I set off'), findsOneWidget);
      expect(find.text('At a time I choose'), findsOneWidget);
      expect(find.text('Pick a pickup time and it’s ready right then'), findsOneWidget);
      expect(find.byKey(CheckoutKeys.pickupTime), findsNothing);
      expect(container.read(checkoutControllerProvider).start, DriveThruStart.now);

      await tester.ensureVisible(find.byKey(CheckoutKeys.startOnWay));
      await tester.tap(find.byKey(CheckoutKeys.startOnWay));
      await settle(tester);
      expect(container.read(checkoutControllerProvider).start, DriveThruStart.onTheWay);
      expect(api.calls, isNot(contains('pickupTimes:3')));

      await tester.ensureVisible(find.byKey(CheckoutKeys.startNow));
      await tester.tap(find.byKey(CheckoutKeys.startNow));
      await settle(tester);
      expect(container.read(checkoutControllerProvider).start, DriveThruStart.now);
      expect(tester.takeException(), isNull);
    });

    testWidgets('"At a time I choose" lists the times by day and shows the one picked', (
      tester,
    ) async {
      final times = _offered();
      final gate = Completer<void>();
      final api = FakeCustomerApi()
        ..pickupTimesResult = PickupTimes(times: times, timezone: 'Asia/Qatar')
        ..pickupTimesGate = gate;
      final container = await pumpCheckout(tester, api, vehicles: [_vehicle()]);

      await tester.ensureVisible(find.byKey(CheckoutKeys.startScheduled));
      await tester.tap(find.byKey(CheckoutKeys.startScheduled));
      await settle(tester);

      expect(api.calls, contains('pickupTimes:3'));
      expect(find.byKey(PickupKeys.sheet), findsOneWidget);
      expect(find.text('Pickup time'), findsOneWidget);
      expect(find.byKey(PickupKeys.loading), findsOneWidget);
      expect(container.read(checkoutControllerProvider).start, DriveThruStart.scheduled);

      gate.complete();
      await settle(tester);
      final sheet = find.byKey(PickupKeys.sheet);
      Finder inSheet(String text) => find.descendant(of: sheet, matching: find.text(text));
      expect(find.byKey(PickupKeys.loading), findsNothing);
      expect(inSheet('Today'), findsOneWidget);
      expect(inSheet('Tomorrow'), findsOneWidget);
      for (final at in times) {
        expect(find.byKey(PickupKeys.time(at)), findsOneWidget);
        expect(inSheet(clockTime(at)), findsOneWidget);
      }
      // Today's time comes first, under "Today".
      expect(
        tester.getTopLeft(inSheet('Today')).dy,
        lessThan(tester.getTopLeft(find.byKey(PickupKeys.time(times[0]))).dy),
      );
      expect(
        tester.getTopLeft(find.byKey(PickupKeys.time(times[0]))).dy,
        lessThan(tester.getTopLeft(inSheet('Tomorrow')).dy),
      );

      await tester.tap(find.byKey(PickupKeys.time(times[1])));
      await settle(tester);

      expect(find.byKey(PickupKeys.sheet), findsNothing);
      final state = container.read(checkoutControllerProvider);
      expect(state.start, DriveThruStart.scheduled);
      expect(state.pickupAt, times[1]);
      expect(find.text('Pickup at Tomorrow · ${clockTime(times[1])}'), findsOneWidget);
      expect(
        find.descendant(of: find.byKey(CheckoutKeys.pickupTime), matching: find.text('Change')),
        findsOneWidget,
      );

      // "Change" reopens the times with the chosen one marked; another replaces it.
      await tester.ensureVisible(find.byKey(CheckoutKeys.pickupTime));
      await tester.tap(find.byKey(CheckoutKeys.pickupTime));
      await settle(tester);
      expect(find.byKey(PickupKeys.sheet), findsOneWidget);
      await tester.tap(find.byKey(PickupKeys.time(times[2])));
      await settle(tester);
      expect(container.read(checkoutControllerProvider).pickupAt, times[2]);
      expect(find.text('Pickup at Tomorrow · ${clockTime(times[2])}'), findsOneWidget);

      final placed = await container.read(checkoutControllerProvider.notifier).place();
      expect(placed, isNotNull);
      expect(api.lastPlace?[#start], DriveThruStart.scheduled);
      expect(api.lastPlace?[#pickupAt], times[2]);
      await settle(tester);
      expect(tester.takeException(), isNull);
    });

    testWidgets('no times left says so, and placing without a time asks for one', (
      tester,
    ) async {
      final api = FakeCustomerApi()
        ..pickupTimesResult = const PickupTimes(times: [], timezone: 'Asia/Qatar');
      final container = await pumpCheckout(tester, api, vehicles: [_vehicle()]);

      await tester.ensureVisible(find.byKey(CheckoutKeys.startScheduled));
      await tester.tap(find.byKey(CheckoutKeys.startScheduled));
      await settle(tester);
      expect(find.byKey(PickupKeys.empty), findsOneWidget);
      expect(find.text('No pickup times left today or tomorrow.'), findsOneWidget);

      Navigator.of(tester.element(find.byKey(PickupKeys.sheet))).pop();
      await settle(tester);
      expect(find.byKey(PickupKeys.sheet), findsNothing);
      expect(container.read(checkoutControllerProvider).start, DriveThruStart.scheduled);
      expect(
        find.descendant(
          of: find.byKey(CheckoutKeys.pickupTime),
          matching: find.text('Choose a time'),
        ),
        findsOneWidget,
      );
      expect(find.text('Choose a pickup time'), findsNothing);

      expect(await container.read(checkoutControllerProvider.notifier).place(), isNull);
      await settle(tester);
      expect(api.calls, isNot(contains('placeOrder')));
      // Under the option (and in the summary's list).
      expect(find.text('Choose a pickup time'), findsWidgets);
      expect(tester.takeException(), isNull);
    });

    testWidgets('a pickup time the branch no longer offers shows the server\'s word', (
      tester,
    ) async {
      final times = _offered();
      final api = FakeCustomerApi()
        ..placeError = const ValidationFailure(
          message: 'The given data was invalid.',
          fieldErrors: {
            'pickup_at': ['That pickup time is no longer available. Choose another.'],
          },
        );
      final container = await pumpCheckout(tester, api, vehicles: [_vehicle()]);
      container.read(checkoutControllerProvider.notifier).setPickupAt(times[1]);
      await settle(tester);

      expect(await container.read(checkoutControllerProvider.notifier).place(), isNull);
      await settle(tester);
      expect(api.calls, contains('placeOrder'));
      expect(
        find.text('That pickup time is no longer available. Choose another.'),
        findsOneWidget,
      );
      expect(find.byKey(CheckoutKeys.pickupTime), findsOneWidget);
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
