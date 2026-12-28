/// Fakes, fixtures and a pump helper shared by the feature tests
/// (food court, storefront, checkout, tracking, orders, wallet).
library;

import 'dart:async';

import 'package:core/core.dart';
import 'package:customer/src/cart/cart_controller.dart';
import 'package:customer/src/data/customer_api.dart';
import 'package:customer/src/data/data_providers.dart';
import 'package:customer/src/data/json.dart';
import 'package:customer/src/data/key_value_store.dart';
import 'package:customer/src/data/models.dart';
import 'package:customer/src/location/location_controller.dart';
import 'package:customer/src/orders/order_live.dart';
import 'package:customer/src/session/session_controller.dart';
import 'package:customer/src/shared/brand_theme.dart';
import 'package:customer/src/shared/map_tiles.dart';
import 'package:customer/src/tracking/tracking_controller.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:ui_kit/ui_kit.dart';

import '../support/fixtures.dart';
import '../support/fixtures.dart' as fx show storefront;
import '../support/translations.dart';

export '../support/fixtures.dart';

// -----------------------------------------------------------------------------
// Fixtures (contract §2 shapes).

Map<String, Object?> trackingJson({
  String code = 'A1B2C3',
  String status = 'on_the_way',
  bool isFinal = false,
  String type = 'delivery',
  bool withDriver = true,
}) => {
  'code': code,
  'status': status,
  'status_label': status,
  'is_final': isFinal,
  'type': type,
  'brand': brandJson(),
  'branch': {
    'name': 'Olaya',
    'phone': '+966110000000',
    'location': {'lat': 24.71, 'lng': 46.67},
  },
  'destination': type == 'delivery' ? {'lat': 24.72, 'lng': 46.69} : null,
  'eta': {'promised_at': '2026-12-17T12:30:00Z', 'minutes_left': 12},
  'driver': withDriver
      ? {
          'name': 'Sami',
          'phone': '+966500000000',
          'vehicle': 'motorbike',
          'rating': 4.8,
          'location': {'lat': 24.715, 'lng': 46.68, 'updated_at': '2026-12-17T12:10:00Z'},
        }
      : null,
  'delivery_code': '4821',
  'timeline': [
    {'status': 'placed', 'label': 'Placed', 'at': '2026-12-17T12:00:00Z'},
    {'status': 'accepted', 'label': 'Accepted', 'at': '2026-12-17T12:01:00Z'},
  ],
  'items_count': 3,
  'total': 5400,
  'currency': 'SAR',
  'realtime': {'channel': 'track.tok123'},
};

Tracking tracking({String status = 'on_the_way', bool isFinal = false, bool withDriver = true}) =>
    Tracking.fromJson(trackingJson(status: status, isFinal: isFinal, withDriver: withDriver));

Map<String, Object?> orderJson({
  String code = 'A1B2C3',
  String status = 'delivered',
  bool isFinal = true,
  bool canRate = false,
  bool canCancel = false,
}) => {
  'id': 41,
  'code': code,
  'status': status,
  'status_label': status,
  'is_final': isFinal,
  'can_cancel': canCancel,
  'can_rate': canRate,
  'type': 'delivery',
  'money': {
    'subtotal': 4500,
    'delivery_fee': 900,
    'discount': 0,
    'total': 5400,
    'currency': 'SAR',
  },
  'payment': {'method': 'cash'},
  'timing': {'placed_at': '2026-12-17T12:00:00Z', 'promised_at': '2026-12-17T12:30:00Z'},
  'brand': brandJson(),
  'branch': {'id': 3, 'name': 'Olaya'},
  'delivery': {
    'address': {
      'label': 'Villa',
      'zone': '66',
      'street': '820',
      'building': '12',
      'floor': null,
      'apartment': '4',
      'directions': 'Blue door',
    },
  },
  'tracking_url': 'https://app.test/t/$code?k=tok123',
  'items': [
    {
      'product_id': 10,
      'name': 'Classic Burger',
      'quantity': 2,
      'line_total': 4500,
      'options': ['Large'],
    },
  ],
  'timeline': [
    {'status': 'placed', 'label': 'Placed', 'at': '2026-12-17T12:00:00Z'},
  ],
};

CustomerOrder order({String code = 'A1B2C3', bool isFinal = true, bool canRate = false}) =>
    CustomerOrder.fromJson(orderJson(code: code, isFinal: isFinal, canRate: canRate));

/// A drive-thru order's `drive_thru` block. [distanceM] is the distance
/// from the last shared location; the branch is "close" within 1.5 km and
/// checks the car in within 120 m. [held]: a "When I set off" order the
/// kitchen is still waiting on. [scheduled]: an "At a time I choose" order
/// for [pickupAt] the kitchen has not started yet (it starts at
/// [kitchenStartAt], set once accepted).
Map<String, Object?> driveThruJson({
  List<String> lanes = const ['Lane 1'],
  int? lane,
  String? onTheWayAt,
  String? arrivedAt,
  int? distanceM,
  bool startOnWay = false,
  bool held = false,
  String? pickupAt,
  String? kitchenStartAt,
  bool scheduled = false,
}) => {
  'vehicle': {'plate': '123456', 'color': 'White', 'make': 'Land Cruiser'},
  'start_on_way': startOnWay || held,
  'held': held,
  'pickup_at': pickupAt,
  'kitchen_start_at': kitchenStartAt,
  'scheduled': scheduled,
  'lane': lane,
  'lane_name': lane == null ? null : lanes[lane - 1],
  'lanes': lanes,
  'on_the_way_at': onTheWayAt,
  'arrived_at': arrivedAt,
  'distance_m': distanceM,
  'located_at': distanceM == null ? null : '2026-12-17T12:10:00Z',
  'approach_m': 1500,
  'arrival_m': 120,
};

/// An open drive-thru order as its owner sees it.
CustomerOrder driveThruOrder({
  String code = 'A1B2C3',
  String status = 'preparing',
  List<String> lanes = const ['Lane 1'],
  int? lane,
  String? onTheWayAt,
  String? arrivedAt,
  int? distanceM,
  bool startOnWay = false,
  bool held = false,
  String? pickupAt,
  String? kitchenStartAt,
  bool scheduled = false,
}) => CustomerOrder.fromJson({
  ...orderJson(code: code, status: status, isFinal: false),
  'type': 'drive_thru',
  'delivery': null,
  'drive_thru': driveThruJson(
    lanes: lanes,
    lane: lane,
    onTheWayAt: onTheWayAt,
    arrivedAt: arrivedAt,
    distanceM: distanceM,
    startOnWay: startOnWay,
    held: held,
    pickupAt: pickupAt,
    kitchenStartAt: kitchenStartAt,
    scheduled: scheduled,
  ),
});

/// A storefront whose branch serves a drive-thru.
Storefront driveThruStorefront({List<String> lanes = const ['Lane 1']}) => Storefront.fromJson({
  ...storefrontJson(),
  'drive_thru': {'available': true, 'prep_min': 8, 'lanes': lanes},
});

Map<String, Object?> vehicleJson({
  int id = 5,
  String plate = '123456',
  String color = 'White',
  String? make = 'Land Cruiser',
  bool isDefault = true,
}) => {'id': id, 'plate': plate, 'color': color, 'make': make, 'is_default': isDefault};

Map<String, Object?> quoteJson({
  int subtotal = 5500,
  int fee = 900,
  int balance = 0,
  List<String> paymentMethods = const ['cash', 'card'],
}) => {
  'money': {
    'subtotal': subtotal,
    'delivery_fee': fee,
    'discount': 0,
    'total': subtotal + fee,
    'currency': 'SAR',
  },
  'eta_minutes': 28,
  'branch': {'id': 3, 'name': 'Olaya', 'status': 'open'},
  'payment_methods': paymentMethods,
  'loyalty': {
    'enabled': true,
    'balance': balance,
    'point_value': 5,
    'max_points': balance,
    'applied_points': 0,
    'discount': 0,
  },
};

Map<String, Object?> foodCourtEntryJson({
  String slug = 'burger-house',
  String name = 'Burger House',
  bool open = true,
  int eta = 28,
  int fee = 900,
  double distance = 2.4,
  Map<String, Object?>? rating,
}) => {
  'brand': brandJson(slug: slug, name: name),
  'branch': {'id': 3, 'name': 'Olaya', 'distance_km': distance},
  'eta_min': eta,
  'delivery_fee': fee,
  'rating': rating,
  'min_order': 3000,
  'currency': 'SAR',
  'open': open,
  'opens_at': open ? null : '2026-12-18T09:00:00Z',
};

Map<String, Object?> meJson({int ordersCount = 0, String? birthday, int deliveredOrders = 0}) => {
  'id': 7,
  'name': 'Noura',
  'phone': '+966500000001',
  'locale': 'en',
  'push_opt_in': false,
  'orders_count': ordersCount,
  'birthday': birthday,
  'delivered_orders': deliveredOrders,
};

Map<String, Object?> loyaltyJson() => {
  'balance': 600,
  'value': 3000,
  'currency': 'SAR',
  'point_value': 5,
  'points_per_unit': 1,
  'referral': {
    'code': 'NOURA7',
    'url': 'https://app.test/?ref=NOURA7',
    'referees': 2,
    'earned_points': 400,
    'referrer_points': 200,
    'referee_points': 100,
  },
  'ledger': [
    {
      'id': 1,
      'type': 'earn',
      'points': 54,
      'balance_after': 600,
      'order_code': 'A1B2C3',
      'created_at': '2026-12-17T12:40:00Z',
    },
    {
      'id': 2,
      'type': 'redeem',
      'points': -100,
      'balance_after': 546,
      'order_code': 'Z9Y8X7',
      'created_at': '2026-12-10T19:00:00Z',
    },
  ],
};

// -----------------------------------------------------------------------------
// Fakes.

// The fake below has an `order` method, which hides the top-level fixture inside it.
CustomerOrder _seedOrder({bool isFinal = true}) => order(isFinal: isFinal);

/// A [CustomerApi] answering from canned values. Calls are recorded in
/// [calls]; anything not answered here fails loudly.
class FakeCustomerApi implements CustomerApi {
  final calls = <String>[];

  List<FoodCourtEntry> foodCourtEntries = [FoodCourtEntry.fromJson(foodCourtEntryJson())];
  Map<String, Storefront> storefronts = {'burger-house': fx.storefront()};
  Quote quoteResult = Quote.fromJson(quoteJson());
  Object? quoteError;
  CustomerOrder placed = _seedOrder(isFinal: false);
  List<CustomerOrder> history = [_seedOrder()];
  ReorderDraft? draft;
  Tracking trackingResult = tracking();
  final trackingQueue = <Tracking>[];
  Object? trackingError;
  Me meResult = Me.fromJson(meJson());
  Loyalty loyaltyResult = Loyalty.fromJson(loyaltyJson());

  /// The rewards wallet (C8b); empty by default, so the section stays hidden.
  RewardsWallet rewardsResult = RewardsWallet.fromJson(const {'balance': 0, 'rewards': [], 'codes': []});

  /// What a claim answers.
  RewardCode claimResult = RewardCode.fromJson(const {
    'id': 1,
    'code': 'REWARD-7KQ2MX',
    'name': 'QAR 10 off',
    'kind': 'amount',
    'points': 400,
    'status': 'available',
    'expires_at': '2027-01-18T20:59:59Z',
  });

  /// What `rate` answers (C7), e.g. with a review link or an apology coupon.
  OrderRating rateResult = const OrderRating(foodStars: 5);

  /// The last body sent to `placeOrder` (named arguments).
  Map<Symbol, Object?>? lastPlace;

  /// What `placeOrder` throws instead of answering, e.g. a 422.
  Object? placeError;

  /// The drive-thru pickup times a branch offers.
  PickupTimes pickupTimesResult = const PickupTimes(times: []);

  /// When set, `pickupTimes` waits for it (to show the loading state).
  Completer<void>? pickupTimesGate;

  /// The customer's saved cars (`/me/vehicles`).
  List<Vehicle> vehicleList = const [];

  /// What the drive-thru check-ins answer; the order in [history] when null.
  CustomerOrder? checkInResult;

  /// The lane the last "I'm here" named.
  int? lastLane;

  /// What a shared location answers, in turn; the last one stays. The
  /// order in [history] when empty.
  final shareResults = <CustomerOrder>[];

  /// Every position shared, in order.
  final sharedPositions = <GeoPoint>[];

  StoreTheme themeResult = const StoreTheme(key: 'default', primary: '#8A1538', accent: '#D4A24E');

  @override
  Future<StoreTheme> appTheme() async {
    calls.add('appTheme');
    return themeResult;
  }

  List<StoreOffer> offerList = const [];
  List<BrandSummary> brandList = const [];

  @override
  Future<List<BrandSummary>> brands() async {
    calls.add('brands');
    return brandList;
  }

  @override
  Future<List<StoreOffer>> offers() async {
    calls.add('offers');
    return offerList;
  }

  @override
  Future<List<FoodCourtEntry>> foodCourt({required double lat, required double lng}) async {
    calls.add('foodCourt');
    return foodCourtEntries;
  }

  @override
  Future<Storefront> storefront(String slug, {double? lat, double? lng, int? branchId}) async {
    calls.add(branchId == null ? 'storefront:$slug' : 'storefront:$slug@$branchId');
    final store = storefronts[slug];
    if (store == null) throw const NotFoundFailure();
    return store;
  }

  @override
  Future<Quote> quote({
    required int brandId,
    required OrderType type,
    int? branchId,
    bool branchChosen = false,
    int? addressId,
    double? lat,
    double? lng,
    required List<CartLine> lines,
    String? couponCode,
    int points = 0,
  }) async {
    calls.add('quote');
    final error = quoteError;
    if (error != null) throw error;
    return quoteResult;
  }

  @override
  Future<CustomerOrder> placeOrder({
    required int brandId,
    required OrderType type,
    int? branchId,
    bool branchChosen = false,
    int? addressId,
    double? lat,
    double? lng,
    Map<String, String?>? addressDetails,
    required List<CartLine> lines,
    required PaymentMethod payment,
    String? couponCode,
    int points = 0,
    String? referralCode,
    String? notes,
    int? vehicleId,
    CarDetails? vehicle,
    bool saveVehicle = false,
    DriveThruStart start = DriveThruStart.now,
    DateTime? pickupAt,
    required String idempotencyKey,
  }) async {
    calls.add('placeOrder');
    lastPlace = {
      #brandId: brandId,
      #type: type,
      #branchId: branchId,
      #branchChosen: branchChosen,
      #lat: lat,
      #lng: lng,
      #referralCode: referralCode,
      #idempotencyKey: idempotencyKey,
      #points: points,
      #vehicleId: vehicleId,
      #vehicle: vehicle,
      #saveVehicle: saveVehicle,
      #start: start,
      #pickupAt: pickupAt,
    };
    final error = placeError;
    if (error != null) throw error;
    return placed;
  }

  @override
  Future<PickupTimes> pickupTimes(int branchId) async {
    calls.add('pickupTimes:$branchId');
    await pickupTimesGate?.future;
    return pickupTimesResult;
  }

  @override
  Future<List<CustomerOrder>> orders({int page = 1}) async {
    calls.add('orders:$page');
    return page == 1 ? history : const [];
  }

  @override
  Future<CustomerOrder> order(String code) async {
    calls.add('order:$code');
    return history.firstWhere((o) => o.code == code, orElse: () => throw const NotFoundFailure());
  }

  @override
  Future<CustomerOrder> onTheWay(String code) async {
    calls.add('onTheWay:$code');
    return checkInResult ?? await order(code);
  }

  @override
  Future<CustomerOrder> arrived(String code, {int? lane}) async {
    calls.add('arrived:$code');
    lastLane = lane;
    return checkInResult ?? await order(code);
  }

  @override
  Future<CustomerOrder> shareLocation(
    String code, {
    required double lat,
    required double lng,
  }) async {
    calls.add('shareLocation:$code');
    sharedPositions.add((lat: lat, lng: lng));
    if (shareResults.isEmpty) return order(code);
    return shareResults.length > 1 ? shareResults.removeAt(0) : shareResults.first;
  }

  @override
  Future<List<Vehicle>> vehicles() async {
    calls.add('vehicles');
    return vehicleList;
  }

  @override
  Future<Vehicle> addVehicle(CarDetails car, {bool makeDefault = false}) async {
    calls.add('addVehicle:${car.plate}:${car.color}');
    final vehicle = Vehicle(
      id: 90 + vehicleList.length,
      car: car,
      isDefault: vehicleList.isEmpty,
    );
    vehicleList = [...vehicleList, vehicle];
    return vehicle;
  }

  @override
  Future<void> deleteVehicle(int id) async {
    calls.add('deleteVehicle:$id');
    vehicleList = [for (final vehicle in vehicleList) if (vehicle.id != id) vehicle];
  }

  @override
  Future<ReorderDraft> reorder(String code) async {
    calls.add('reorder:$code');
    final value = draft;
    if (value == null) throw const NotFoundFailure();
    return value;
  }

  @override
  Future<OrderRating> rate(
    String code, {
    required int foodStars,
    int? deliveryStars,
    List<String> tags = const [],
    String? comment,
  }) async {
    calls.add('rate:$code:$foodStars');
    return rateResult;
  }

  /// The road the tracking map draws; null draws the straight line.
  TrackingRoute? routeResult;

  @override
  Future<TrackingRoute?> trackRoute(String code, String token) async => routeResult;

  @override
  Future<Tracking> track(String code, String token) async {
    calls.add('track:$code');
    final error = trackingError;
    if (error != null) throw error;
    if (trackingQueue.isNotEmpty) return trackingQueue.removeAt(0);
    return trackingResult;
  }

  @override
  Future<Me> me() async {
    calls.add('me');
    return meResult;
  }

  /// What `addresses` answers: the signed-in customer's saved places.
  List<Address> addressesResult = const [];

  @override
  Future<List<Address>> addresses() async => addressesResult;

  @override
  Future<Loyalty> loyalty() async {
    calls.add('loyalty');
    return loyaltyResult;
  }

  @override
  Future<RewardsWallet> rewards() async {
    calls.add('rewards');
    return rewardsResult;
  }

  /// Stamp cards; empty by default, so the section stays hidden.
  BadgeBoard badgesResult = BadgeBoard.fromJson(const {'badges': [], 'earned': 0});

  @override
  Future<BadgeBoard> badges() async {
    calls.add('badges');
    return badgesResult;
  }

  StampWallet stampsResult = StampWallet.fromJson(const {'cards': [], 'codes': []});

  @override
  Future<StampWallet> stamps() async {
    calls.add('stamps');
    return stampsResult;
  }

  @override
  Future<RewardCode> claimReward(int id) async {
    calls.add('claimReward:$id');
    return claimResult;
  }

  /// The customer's own vouchers (`/me/coupons`); none by default.
  List<PersonalCoupon> couponsResult = const [];

  @override
  Future<List<PersonalCoupon>> myCoupons() async {
    calls.add('myCoupons');
    return couponsResult;
  }

  /// The last profile change sent (`PATCH /me`).
  ({String? name, DateTime? birthday})? lastProfile;

  @override
  Future<Me> updateMe({String? name, String? locale, bool? pushOptIn, DateTime? birthday}) async {
    calls.add('updateMe');
    lastProfile = (name: name, birthday: birthday);
    meResult = Me.fromJson({
      ...meResult.toJson(),
      'name': ?name,
      if (birthday != null) 'birthday': formatApiDate(birthday),
    });
    return meResult;
  }

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

/// A [TrackingFeed] the test pushes events into.
class FakeTrackingFeed implements TrackingFeed {
  final _controllers = <String, StreamController<RealtimeEvent>>{};
  final closed = <String>[];

  bool isOpen(String channel) => _controllers.containsKey(channel);

  void emit(String channel, String name, Map<String, Object?> data) {
    _controllers[channel]?.add(RealtimeEvent(channel: channel, name: name, data: data));
  }

  @override
  Stream<RealtimeEvent> open(String channel) =>
      _controllers.putIfAbsent(channel, StreamController<RealtimeEvent>.broadcast).stream;

  @override
  Future<void> close(String channel) async {
    closed.add(channel);
    await _controllers.remove(channel)?.close();
  }

  Future<void> dispose() async {
    for (final controller in _controllers.values) {
      await controller.close();
    }
    _controllers.clear();
  }
}

/// A session that starts in a fixed state and never touches storage.
class FakeSession extends SessionController {
  FakeSession(this.initial);

  final SessionState initial;

  @override
  SessionState build() => initial;
}

SessionState signedInSession({int ordersCount = 0}) => SessionState(
  status: SessionStatus.signedIn,
  user: Me.fromJson(meJson(ordersCount: ordersCount)),
);

// -----------------------------------------------------------------------------
// Container and pump helpers.

/// The device position, moved by the test. [issue] makes `current` throw
/// and `watch` fail with it, as when location is refused or off.
class FakePositionSource implements PositionSource {
  FakePositionSource({this.issue});

  LocationIssue? issue;

  /// What `current` answers.
  GeoPoint here = (lat: 24.72, lng: 46.69);

  final _moves = StreamController<GeoPoint>.broadcast();

  /// How many times `watch` was called.
  int watchCount = 0;

  /// Someone follows the position right now.
  bool get watched => _moves.hasListener;

  @override
  Future<GeoPoint> current() async {
    final issue = this.issue;
    if (issue != null) throw issue;
    return here;
  }

  @override
  Stream<GeoPoint> watch() {
    watchCount++;
    final issue = this.issue;
    if (issue != null) return Stream<GeoPoint>.error(issue);
    return _moves.stream;
  }

  /// The device moved to ([lat], [lng]).
  void move(double lat, double lng) {
    here = (lat: lat, lng: lng);
    _moves.add(here);
  }

  Future<void> dispose() => _moves.close();
}

/// A container with the fakes wired in. Disposed at tear-down. Without
/// [positions] the real position source stays (and finds no plugin).
ProviderContainer featureContainer({
  required FakeCustomerApi api,
  FakeTrackingFeed? feed,
  SessionState session = const SessionState.signedOut(),
  KeyValueStore? store,
  PositionSource? positions,
}) {
  final container = ProviderContainer(
    overrides: [
      customerApiProvider.overrideWithValue(api),
      keyValueStoreProvider.overrideWithValue(store ?? InMemoryKeyValueStore()),
      sessionControllerProvider.overrideWith(() => FakeSession(session)),
      trackingFeedProvider.overrideWithValue(feed ?? FakeTrackingFeed()),
      mapTilesEnabledProvider.overrideWithValue(false),
      orderLivePollProvider.overrideWithValue(null),
      cartSwitchPromptProvider.overrideWithValue((current, next) async => true),
      if (positions != null) positionSourceProvider.overrideWithValue(positions),
    ],
  );
  addTearDown(container.dispose);
  return container;
}

/// Puts the container's location at a fixed point.
Future<void> placeCustomer(ProviderContainer container) async {
  final location = container.read(locationControllerProvider.notifier);
  await location.ready;
  await location.set(const PickedLocation(lat: 24.72, lng: 46.69, label: 'Home'));
}

/// Pumps [screen] at [width] inside a router whose other routes are stubs.
/// The real English strings are loaded; the surface is tall and the pixel
/// ratio 1.
Future<GoRouter> pumpFeature(
  WidgetTester tester,
  ProviderContainer container,
  Widget screen, {
  double width = 360,
  double height = 2400,
}) async {
  loadEnglishStrings();
  brandThemeUsesGoogleFonts = false;
  AppHaptics.enabled = false;
  tester.view
    ..devicePixelRatio = 1
    ..physicalSize = Size(width, height);
  addTearDown(tester.view.reset);

  Widget stub(BuildContext context, GoRouterState state) =>
      Scaffold(body: Text('route:${state.uri}'));

  final router = GoRouter(
    initialLocation: '/screen',
    routes: [
      GoRoute(path: '/screen', builder: (context, state) => screen),
      GoRoute(path: '/', builder: stub),
      GoRoute(path: '/b/:slug', builder: stub),
      GoRoute(path: '/checkout', builder: stub),
      GoRoute(path: '/t/:code', builder: stub),
      GoRoute(path: '/orders', builder: stub),
      GoRoute(path: '/orders/:code', builder: stub),
    ],
  );
  addTearDown(router.dispose);

  await tester.pumpWidget(
    UncontrolledProviderScope(
      container: container,
      child: MaterialApp.router(
        theme: AppTheme.light(BrandColors.company, useGoogleFonts: false, fresh: true),
        routerConfig: router,
      ),
    ),
  );
  return router;
}

/// Lets futures and a few frames run without waiting for endless
/// animations (skeleton shimmer, live chips) to settle.
Future<void> settle(WidgetTester tester, {int frames = 6}) async {
  for (var i = 0; i < frames; i++) {
    await tester.pump(const Duration(milliseconds: 100));
  }
}

/// The current URI of [router].
String locationOf(GoRouter router) => router.routerDelegate.currentConfiguration.uri.toString();
