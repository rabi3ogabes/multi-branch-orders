import 'dart:async';

import 'package:core/core.dart';
import 'package:driver/src/data/data_providers.dart';
import 'package:driver/src/data/driver_api.dart';
import 'package:driver/src/data/models.dart';
import 'package:driver/src/location/location_providers.dart';
import 'package:driver/src/location/location_uploader.dart';
import 'package:driver/src/offer/offer_alert.dart';
import 'package:driver/src/offer/offer_controller.dart';
import 'package:driver/src/offer/offer_map.dart';
import 'package:driver/src/offline/action_queue.dart';
import 'package:driver/src/offline/action_runner.dart';
import 'package:driver/src/offline/offline_providers.dart';
import 'package:driver/src/offline/pending_action.dart';
import 'package:driver/src/online/online_controller.dart';
import 'package:driver/src/realtime/driver_event.dart';
import 'package:driver/src/realtime/driver_feed.dart';
import 'package:driver/src/session/session_controller.dart';
import 'package:driver/src/shell/connection_status.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

/// Shared fixtures and fakes for the driver feature tests (§3 payloads).

Map<String, Object?> branchJson() => {
  'id': 3,
  'name': 'Olaya',
  'brand': 'Burger House',
  'brand_color': '#C8102E',
  'lat': 24.7,
  'lng': 46.6,
  'address': 'King Fahd Rd',
  'phone': '+966110000000',
};

Map<String, Object?> stopJson({
  int sequence = 1,
  String code = 'BH7K2Q',
  String status = 'ready',
  bool ready = true,
  String payment = 'cash',
  int cash = 6400,
}) => {
  'sequence': sequence,
  'order_code': code,
  'status': status,
  'ready': ready,
  'customer': {'name': 'Sara', 'phone': '+966500000001'},
  'address': {
    'line': 'Anas Bin Malik Rd',
    'area': 'Al Malqa',
    'building': '12',
    'floor': '2',
    'lat': 24.72,
    'lng': 46.68,
  },
  'payment_method': payment,
  'total': 6400,
  'cash_to_collect': payment == 'cash' ? cash : 0,
  'items_count': 3,
};

Trip makeTrip({
  int id = 55,
  String status = 'assigned',
  String nextAction = 'arrive_branch',
  List<Map<String, Object?>>? stops,
  int? arrivalRadiusM,
}) => Trip.fromJson({
  'id': id,
  'status': status,
  'assigned_at': '2026-12-18T10:00:00Z',
  'earnings': 1150,
  'currency': 'SAR',
  'distance_km': 5.9,
  'branch': branchJson(),
  'next_action': nextAction,
  'arrival_radius_m': arrivalRadiusM,
  'stops': stops ?? [stopJson()],
});

Offer makeOffer({int id = 901, required DateTime expiresAt, int timeoutS = 30}) => Offer.fromJson({
  'id': id,
  'trip_id': 55,
  'expires_at': expiresAt.toUtc().toIso8601String(),
  'timeout_s': timeoutS,
  'earnings': 1150,
  'currency': 'SAR',
  'eta_to_branch_min': 6,
  'pickup_to_drop_km': 4.2,
  'total_km': 5.9,
  'orders_count': 1,
  'cash_to_collect': 6400,
  'branch': branchJson(),
  'stops': [
    {'sequence': 1, 'lat': 24.72, 'lng': 46.68, 'area': 'Al Malqa'},
  ],
});

DriverProfile makeProfile({String status = 'offline'}) => DriverProfile.fromJson({
  'id': 7,
  'user_id': 70,
  'name': 'Khalid Al-Harbi',
  'phone': '+966500000009',
  'status': status,
  'vehicle': 'motorbike',
  'rating': 4.9,
  'cash_in_hand': 12800,
  'cash_limit': 50000,
  'currency': 'SAR',
  'location_interval': {'on_trip_s': 5, 'idle_s': 20},
});

Earnings makeEarnings({EarningsPeriod period = EarningsPeriod.today}) => Earnings.fromJson({
  'period': period.wire,
  'from': '2026-12-18T00:00:00Z',
  'to': '2026-12-18T23:59:59Z',
  'currency': 'SAR',
  'total': 5400,
  'trips_count': 4,
  'orders_count': 5,
  'distance_km': 21.3,
  'online_minutes': 312,
  'by_type': {'base': 2000, 'distance': 2100, 'per_order': 300, 'peak_bonus': 1000},
  'trips': [
    {
      'trip_id': 55,
      'completed_at': '2026-12-18T11:00:00Z',
      'branch': 'Olaya',
      'orders_count': 2,
      'distance_km': 5.9,
      'earnings': 1150,
    },
  ],
});

CashSummary makeCash() => CashSummary.fromJson({
  'cash_in_hand': 8500,
  'cash_limit': 50000,
  'currency': 'SAR',
  'ledger': [
    {
      'id': 1,
      'type': 'cod_collected',
      'amount': 6400,
      'balance_after': 8500,
      'order_code': 'BH7K2Q',
      'created_at': '2026-12-18T11:00:00Z',
    },
    {
      'id': 2,
      'type': 'handed_in',
      'amount': -2100,
      'balance_after': 2100,
      'created_at': '2026-12-17T16:00:00Z',
    },
  ],
});

ShiftPage makeShiftPage({int page = 1, int lastPage = 2}) => ShiftPage.fromJson({
  'data': [
    {
      'id': 30 + page,
      'started_at': '2026-12-17T08:00:00Z',
      'ended_at': '2026-12-17T16:00:00Z',
      'orders_count': 9,
      'distance_km': 41.0,
      'earnings': 11200,
      'cash_collected': 23000,
      'cash_handed_in': 23000,
      'reconciled': true,
    },
  ],
  'meta': {'current_page': page, 'last_page': lastPage, 'total': lastPage},
});

/// A [DriverApi] that answers from fields; anything else is unexpected.
class FakeDriverApi implements DriverApi {
  Trip? currentTripResult;
  Offer? currentOfferResult;
  Trip? acceptResult;
  AppFailure? acceptFailure;
  final List<int> declined = [];
  int currentTripCalls = 0;

  /// Answers still on their way, used before [currentTripResult].
  final List<Future<Trip?>> slowTrips = [];

  @override
  Future<Trip?> currentTrip() async {
    currentTripCalls++;
    if (slowTrips.isNotEmpty) return slowTrips.removeAt(0);
    return currentTripResult;
  }

  @override
  Future<Offer?> currentOffer() async => currentOfferResult;

  @override
  Future<Trip> acceptOffer(int offerId, {String? idempotencyKey}) async {
    final failure = acceptFailure;
    if (failure != null) throw failure;
    return acceptResult ?? makeTrip();
  }

  @override
  Future<void> declineOffer(int offerId, {String? reason, String? idempotencyKey}) async {
    declined.add(offerId);
  }

  final List<int> shiftPages = [];

  @override
  Future<Earnings> earnings(EarningsPeriod period) async => makeEarnings(period: period);

  @override
  Future<CashSummary> cash() async => makeCash();

  @override
  Future<ShiftPage> shifts({int page = 1}) async {
    shiftPages.add(page);
    return makeShiftPage(page: page);
  }

  @override
  Object? noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

/// How the fake runner answers a step.
enum RunnerMode { done, queued, failed }

/// An [ActionRunner] that records calls and answers per [mode].
class FakeActionRunner implements ActionRunner {
  RunnerMode mode = RunnerMode.done;
  AppFailure failure = const NetworkFailure();

  /// The server's copy for [RunnerMode.done].
  Trip? doneTrip;
  DriverProfile? doneProfile;
  final List<String> calls = [];

  ActionOutcome<T> _answer<T>(PendingAction action, T? done) => switch (mode) {
    RunnerMode.done => ActionDone<T>(done as T),
    RunnerMode.queued => ActionQueued<T>(action),
    RunnerMode.failed => ActionFailed<T>(failure),
  };

  @override
  Future<ActionOutcome<Trip>> arrivedAtBranch(int tripId, {LocationPoint? at}) async {
    calls.add('arrived_branch:$tripId${_at(at)}');
    return _answer(PendingAction.arrivedAtBranch(tripId, at: at), doneTrip);
  }

  /// "@lat,lng" when the step carried the phone's position.
  String _at(LocationPoint? at) => at == null ? '' : '@${at.lat},${at.lng}';

  @override
  Future<ActionOutcome<Trip>> pickup(int tripId, List<String> orderCodes) async {
    calls.add('pickup:${orderCodes.join(',')}');
    return _answer(PendingAction.pickup(tripId, orderCodes), doneTrip);
  }

  @override
  Future<ActionOutcome<Trip>> arrivedAtCustomer(String orderCode, {LocationPoint? at}) async {
    calls.add('arrived_customer:$orderCode${_at(at)}');
    return _answer(PendingAction.arrivedAtCustomer(orderCode, at: at), doneTrip);
  }

  @override
  Future<ActionOutcome<DriverProfile>> setStatus({required bool online}) async {
    calls.add('status:$online');
    return _answer(PendingAction.setStatus(online: online), doneProfile);
  }

  @override
  Object? noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

/// A profile controller with a fixed starting profile and no I/O.
class FakeProfileController extends DriverProfileController {
  FakeProfileController(this.initial);

  /// What a load answers.
  DriverProfile initial;
  int refreshes = 0;

  @override
  Future<DriverProfile> build() async => initial;

  @override
  Future<void> refresh() async {
    refreshes++;
  }

  @override
  void replace(DriverProfile profile) {
    state = AsyncData(profile);
  }
}

/// Records what the online controller asks of the uploader.
class FakeUploader implements LocationUploader {
  final List<String> calls = [];
  bool _running = false;
  final ValueNotifier<int> _refusals = ValueNotifier<int>(0);

  @override
  final ValueNotifier<LocationPoint?> lastFix = ValueNotifier<LocationPoint?>(null);

  @override
  bool get isRunning => _running;

  @override
  ValueListenable<int> get refusals => _refusals;

  /// The server refused an upload because it has the driver offline (409).
  void refuse() => _refusals.value++;

  @override
  Future<void> start({required Duration interval}) async {
    calls.add('start:${interval.inSeconds}');
    _running = true;
  }

  @override
  void setInterval(Duration interval) {
    calls.add('interval:${interval.inSeconds}');
  }

  @override
  Future<void> restartIfFailed() async {
    calls.add('restart');
  }

  @override
  Future<void> stop({bool flush = true}) async {
    calls.add('stop');
    _running = false;
  }

  @override
  Object? noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

/// Grants location without asking.
class FakePermissionGate implements LocationPermissionGate {
  LocationAccess access = LocationAccess.granted;
  bool serviceEnabled = true;

  /// The settings pages opened: `app` or `location`.
  final List<String> opened = [];

  @override
  Future<bool> isServiceEnabled() async => serviceEnabled;

  @override
  Future<LocationAccess> requestForeground() async => access;

  @override
  Future<bool> shouldAskBackground() async => false;

  @override
  Future<bool> requestBackground() async => true;

  @override
  Future<void> openAppSettings() async => opened.add('app');

  @override
  Future<void> openLocationSettings() async => opened.add('location');
}

SessionUser makeUser({int id = 70}) =>
    SessionUser.fromJson({'id': id, 'name': 'Driver $id', 'phone': '+9665000000$id'});

/// Who is signed in, for [FeatureHarness.signIn].
class _FakeSession extends Notifier<SessionUser?> {
  @override
  SessionUser? build() => makeUser();

  void become(SessionUser? user) => state = user;
}

final _sessionProvider = NotifierProvider<_FakeSession, SessionUser?>(_FakeSession.new);

/// Everything a feature test needs, wired with fakes.
class FeatureHarness {
  FeatureHarness({
    DriverProfile? profile,
    this.connected = true,
    this.locationError,
    DateTime Function()? clock,
  }) : profile = profile ?? makeProfile(),
       clock = clock ?? DateTime.now;

  final DriverProfile profile;
  final bool connected;

  /// What the GPS complains about while online.
  final Object? locationError;
  final DateTime Function() clock;

  final FakeDriverApi api = FakeDriverApi();
  final FakeActionRunner runner = FakeActionRunner();
  final FakeUploader uploader = FakeUploader();
  final FakePermissionGate gate = FakePermissionGate();
  final StreamController<DriverEvent> events = StreamController<DriverEvent>.broadcast();

  /// Socket connections: 0 for the first, then 1, 2… for each reconnect.
  final StreamController<int> connections = StreamController<int>.broadcast();
  final SilentOfferAlert alert = SilentOfferAlert();
  late final FakeProfileController profiles = FakeProfileController(profile);

  /// What the phone reports for an arrival step; null = location off.
  LocationPoint? arrivalFix;

  late final ProviderContainer container = ProviderContainer(
    overrides: [
      driverApiProvider.overrideWithValue(api),
      actionRunnerProvider.overrideWithValue(runner),
      currentUserProvider.overrideWith((ref) => ref.watch(_sessionProvider)),
      driverProfileProvider.overrideWith(() => profiles),
      driverFeedProvider.overrideWithValue(null),
      driverEventsProvider.overrideWith((ref) => events.stream),
      feedConnectionsProvider.overrideWith((ref) => connections.stream),
      connectionStatusProvider.overrideWithValue(ConnectionStatus.online),
      appUpdateSupportedProvider.overrideWithValue(false),
      actionQueueEventsProvider.overrideWith((ref) => const Stream<QueueEvent>.empty()),
      connectivityProvider.overrideWithValue(connected),
      pendingActionsProvider.overrideWithValue(const <PendingAction>[]),
      locationUploaderProvider.overrideWithValue(uploader),
      locationErrorProvider.overrideWithValue(locationError),
      arrivalFixProvider.overrideWithValue(() async => arrivalFix),
      locationPermissionGateProvider.overrideWithValue(gate),
      offerClockProvider.overrideWithValue(clock),
      offerAlertProvider.overrideWithValue(alert),
      offerMapEnabledProvider.overrideWithValue(false),
    ],
  );

  /// Waits for the profile and the microtasks controllers schedule in build.
  Future<void> settle() async {
    await container.read(driverProfileProvider.future);
    // Microtasks only, so this also works inside testWidgets' fake clock.
    for (var i = 0; i < 20; i++) {
      await Future<void>.microtask(() {});
    }
  }

  /// Signs in as [user], or out with null. Not inside testWidgets: providers
  /// rebuild on the next event-loop turn.
  Future<void> signIn(SessionUser? user) async {
    container.read(_sessionProvider.notifier).become(user);
    await Future<void>.delayed(Duration.zero);
    await settle();
  }

  Future<void> dispose() async {
    container.dispose();
    await events.close();
    await connections.close();
  }
}
