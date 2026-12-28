import 'dart:async';

import 'package:core/core.dart';
import 'package:dio/dio.dart';
import 'package:driver/src/data/driver_api.dart';
import 'package:driver/src/data/key_value_store.dart';
import 'package:driver/src/data/models.dart';
import 'package:driver/src/offline/action_queue.dart';
import 'package:driver/src/offline/action_runner.dart';
import 'package:driver/src/offline/connectivity_service.dart';
import 'package:driver/src/offline/pending_action.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

class _FakeNetwork implements NetworkStatusSource {
  _FakeNetwork({required bool online}) : _online = online;

  bool _online;
  final StreamController<bool> _changes = StreamController<bool>.broadcast();

  @override
  bool get isOnline => _online;

  @override
  Stream<bool> get changes => _changes.stream;

  void set({required bool online}) {
    _online = online;
    _changes.add(online);
  }

  Future<void> close() => _changes.close();
}

class _FakeTransport implements ActionTransport {
  final List<PendingAction> sent = [];

  /// Answers in order; once empty every send succeeds.
  final List<Result<Object?>> responses = [];

  @override
  Future<Result<Object?>> send(PendingAction action) async {
    sent.add(action);
    if (responses.isEmpty) return const Success<Object?>({'data': <String, Object?>{}});
    return responses.removeAt(0);
  }
}

class _FakeTimer implements Timer {
  _FakeTimer(this.delay, this.callback);

  final Duration delay;
  final void Function() callback;
  bool cancelled = false;

  @override
  void cancel() {
    cancelled = true;
  }

  @override
  bool get isActive => !cancelled;

  @override
  int get tick => 0;
}

Future<void> _flush() => Future<void>.delayed(Duration.zero);

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  late InMemoryKeyValueStore store;
  late _FakeTransport transport;
  late _FakeNetwork network;
  late List<_FakeTimer> timers;
  late DateTime now;
  final queues = <ActionQueue>[];

  ActionQueue build({int maxServerAttempts = 6}) {
    final queue = ActionQueue(
      store: store,
      transport: transport,
      network: network,
      clock: () => now,
      timer: (delay, callback) {
        final timer = _FakeTimer(delay, callback);
        timers.add(timer);
        return timer;
      },
      maxServerAttempts: maxServerAttempts,
    );
    queues.add(queue);
    return queue;
  }

  setUp(() {
    store = InMemoryKeyValueStore();
    transport = _FakeTransport();
    network = _FakeNetwork(online: true);
    timers = [];
    now = DateTime.utc(2026, 12, 18, 12);
  });

  tearDown(() async {
    for (final queue in queues) {
      await queue.dispose();
    }
    queues.clear();
    await network.close();
  });

  group('PendingAction', () {
    test('trip steps carry the contract paths, bodies and meta', () {
      final arrived = PendingAction.arrivedAtBranch(55);
      expect(arrived.kind, ActionKinds.tripArrivedBranch);
      expect(arrived.path, 'driver/trips/55/arrived-branch');
      expect(arrived.tripId, 55);
      expect(arrived.isTripStep, isTrue);

      final pickup = PendingAction.pickup(55, ['BH7K2Q', 'BH9X1A']);
      expect(pickup.path, 'driver/trips/55/pickup');
      expect(pickup.body, {
        'order_codes': ['BH7K2Q', 'BH9X1A'],
      });

      final atCustomer = PendingAction.arrivedAtCustomer('BH7K2Q');
      expect(atCustomer.path, 'driver/orders/BH7K2Q/arrived');
      expect(atCustomer.orderCode, 'BH7K2Q');

      final delivered = PendingAction.deliverWithOtp('BH7K2Q', otp: '4821', cashCollected: 6400);
      expect(delivered.path, 'driver/orders/BH7K2Q/deliver');
      expect(delivered.body, {'method': 'otp', 'otp': '4821', 'cash_collected': 6400});

      final failed = PendingAction.fail(
        'BH7K2Q',
        reason: FailReason.wrongAddress,
        note: 'No such building',
      );
      expect(failed.path, 'driver/orders/BH7K2Q/fail');
      expect(failed.body?['reason'], 'wrong_address');

      final status = PendingAction.setStatus(online: false);
      expect(status.path, 'driver/status');
      expect(status.body, {'status': 'offline'});
      expect(status.isTripStep, isFalse);

      expect(arrived.idempotencyKey, isNot(pickup.idempotencyKey));
    });

    test('round-trips through JSON with its key and backoff', () {
      final action = PendingAction.pickup(55, ['BH7K2Q']).retryLater(
        attempts: 2,
        nextAttemptAt: DateTime.utc(2026, 12, 18, 12, 0, 8),
      );
      final copy = PendingAction.fromJson(action.toJson());
      expect(copy.idempotencyKey, action.idempotencyKey);
      expect(copy.path, action.path);
      expect(copy.body, action.body);
      expect(copy.tripId, 55);
      expect(copy.attempts, 2);
      expect(copy.nextAttemptAt, DateTime.utc(2026, 12, 18, 12, 0, 8));
    });
  });

  test('queues while offline, persists, and replays in order when back online', () async {
    network = _FakeNetwork(online: false);
    final queue = build();
    await queue.load();
    final events = <QueueEvent>[];
    final sub = queue.events.listen(events.add);

    final arrived = await queue.add(PendingAction.arrivedAtBranch(55));
    await queue.add(PendingAction.pickup(55, ['BH7K2Q']));

    expect(transport.sent, isEmpty);
    expect(queue.actions, hasLength(2));
    expect(store.values[StoreKeys.actionQueue], contains('arrived-branch'));

    network.set(online: true);
    await queue.replay();
    await _flush();

    expect(transport.sent.map((a) => a.kind).toList(), [
      ActionKinds.tripArrivedBranch,
      ActionKinds.tripPickup,
    ]);
    expect(transport.sent.first.idempotencyKey, arrived.idempotencyKey);
    expect(queue.actions, isEmpty);
    expect(store.values[StoreKeys.actionQueue], '[]');
    expect(events.whereType<ActionSynced>(), hasLength(2));
    await sub.cancel();
  });

  test('a network failure keeps the action and retries after the backoff, same key', () async {
    final queue = build();
    await queue.load();
    transport.responses.add(const Failure<Object?>(NetworkFailure()));

    await queue.add(PendingAction.arrivedAtCustomer('BH7K2Q'));
    await queue.replay();

    expect(transport.sent, hasLength(1));
    expect(queue.actions.single.attempts, 1);
    expect(timers.last.delay, const Duration(seconds: 2));

    // Not due yet: nothing is sent.
    await queue.replay();
    expect(transport.sent, hasLength(1));

    now = now.add(const Duration(seconds: 2));
    timers.last.callback();
    await queue.replay();

    expect(transport.sent, hasLength(2));
    expect(transport.sent[0].idempotencyKey, transport.sent[1].idempotencyKey);
    expect(queue.actions, isEmpty);
  });

  test('backoff doubles from 2 s and is capped at 2 min', () {
    final queue = build();
    expect(queue.backoffFor(1), const Duration(seconds: 2));
    expect(queue.backoffFor(2), const Duration(seconds: 4));
    expect(queue.backoffFor(3), const Duration(seconds: 8));
    expect(queue.backoffFor(7), const Duration(minutes: 2));
    expect(queue.backoffFor(5000), const Duration(minutes: 2));
  });

  test('a 4xx is dropped and surfaced, and the next action still goes', () async {
    network = _FakeNetwork(online: false);
    final queue = build();
    await queue.load();
    final events = <QueueEvent>[];
    final sub = queue.events.listen(events.add);
    await queue.add(PendingAction.deliverWithOtp('BH7K2Q', otp: '0000'));
    await queue.add(PendingAction.arrivedAtCustomer('BH9X1A'));
    transport.responses.add(
      const Failure<Object?>(ValidationFailure(message: 'The code is not correct.')),
    );

    network.set(online: true);
    await queue.replay();
    await _flush();

    expect(transport.sent, hasLength(2));
    expect(queue.actions, isEmpty);
    final dropped = events.whereType<ActionDropped>().single;
    expect(dropped.action.orderCode, 'BH7K2Q');
    expect(dropped.failure.serverMessage, 'The code is not correct.');
    expect(events.whereType<ActionSynced>().single.action.orderCode, 'BH9X1A');
    await sub.cancel();
  });

  test('a trip step outlasts any number of server errors, a status change does not', () async {
    final queue = build(maxServerAttempts: 3);
    await queue.load();
    final events = <QueueEvent>[];
    final sub = queue.events.listen(events.add);
    const errors = <AppFailure>[
      ServerFailure(503),
      RateLimitedFailure(),
      NetworkFailure(),
      UnknownFailure('Unexpected HTTP 408'),
    ];
    for (var i = 0; i < 12; i++) {
      transport.responses.add(Failure<Object?>(errors[i % errors.length]));
    }

    final step = await queue.add(PendingAction.deliverWithOtp('BH7K2Q', otp: '4821'));
    await queue.replay();
    while (transport.responses.isNotEmpty) {
      now = now.add(queue.maxDelay);
      await queue.replay();
    }
    expect(queue.actions.single.idempotencyKey, step.idempotencyKey);
    expect(timers.last.delay, queue.maxDelay);
    expect(events, isEmpty);

    now = now.add(queue.maxDelay);
    await queue.replay();
    await _flush();
    expect(queue.actions, isEmpty);
    expect(events.single, isA<ActionSynced>());

    transport.responses.addAll([
      for (var i = 0; i < 3; i++) const Failure<Object?>(ServerFailure(500)),
    ]);
    await queue.add(PendingAction.setStatus(online: true));
    await queue.replay();
    for (var i = 0; i < 2; i++) {
      now = now.add(queue.maxDelay);
      await queue.replay();
    }
    await _flush();
    expect(queue.actions, isEmpty);
    expect(events.last, isA<ActionDropped>());
    await sub.cancel();
  });

  test('a 409 conflict is dropped and asks for a refresh', () async {
    final queue = build();
    await queue.load();
    final events = <QueueEvent>[];
    final sub = queue.events.listen(events.add);
    transport.responses.add(const Failure<Object?>(ConflictFailure('Trip was reassigned')));

    await queue.add(PendingAction.pickup(55, ['BH7K2Q']));
    await queue.replay();
    await _flush();

    expect(queue.actions, isEmpty);
    expect(events.single, isA<ActionConflicted>());
    await sub.cancel();
  });

  test('the queue survives a restart with its keys', () async {
    network = _FakeNetwork(online: false);
    final first = build();
    await first.load();
    final action = await first.add(PendingAction.fail('BH7K2Q', reason: FailReason.refused));
    await first.dispose();

    final second = build();
    await second.load();
    expect(second.actions.single.idempotencyKey, action.idempotencyKey);
    expect(second.actions.single.orderCode, 'BH7K2Q');

    network.set(online: true);
    await second.replay();
    expect(transport.sent.single.idempotencyKey, action.idempotencyKey);
  });

  test('a corrupt stored queue is ignored, not fatal', () async {
    store = InMemoryKeyValueStore({StoreKeys.actionQueue: '{not json'});
    final queue = build();
    await queue.load();
    expect(queue.actions, isEmpty);
  });

  group('ActionRunner', () {
    // Never reached in the offline paths below: they queue without HTTP.
    final api = DriverApi(ApiClient(Dio(BaseOptions(baseUrl: 'http://127.0.0.1:9/'))));

    test('runs the call when online and the queue is empty', () async {
      final queue = build();
      final runner = ActionRunner(queue: queue, network: network, api: api);

      final outcome = await runner.run(PendingAction.arrivedAtBranch(55), () async => 42);

      expect(outcome, isA<ActionDone<int>>().having((o) => o.value, 'value', 42));
      expect(queue.actions, isEmpty);
    });

    test('queues when offline, without calling', () async {
      network = _FakeNetwork(online: false);
      final queue = build();
      final runner = ActionRunner(queue: queue, network: network, api: api);
      var called = false;

      final outcome = await runner.run(PendingAction.pickup(55, ['BH7K2Q']), () async {
        called = true;
        return 1;
      });

      expect(called, isFalse);
      expect(outcome, isA<ActionQueued<int>>());
      expect(queue.actions.single.path, 'driver/trips/55/pickup');
    });

    test('queues behind earlier actions to keep their order', () async {
      network = _FakeNetwork(online: false);
      final queue = build();
      final runner = ActionRunner(queue: queue, network: network, api: api);
      await runner.arrivedAtBranch(55);

      // Online again, but the first action hasn't been replayed yet.
      network._online = true;
      final outcome = await runner.pickup(55, ['BH7K2Q']);

      expect(outcome, isA<ActionQueued<Trip>>());
      expect(queue.actions.map((a) => a.kind), [
        ActionKinds.tripArrivedBranch,
        ActionKinds.tripPickup,
      ]);
    });

    test('a network failure queues; a refusal is returned', () async {
      final queue = build();
      final runner = ActionRunner(queue: queue, network: network, api: api);

      final lost = await runner.run<int>(
        PendingAction.arrivedAtCustomer('BH7K2Q'),
        () => Future<int>.error(const TimeoutFailure()),
      );
      expect(lost, isA<ActionQueued<int>>());
      await queue.clear();

      final refused = await runner.run<int>(
        PendingAction.arrivedAtCustomer('BH7K2Q'),
        () => Future<int>.error(const ForbiddenFailure()),
      );
      expect(refused, isA<ActionFailed<int>>());
    });
  });

  test('shared_preferences store round-trips (mocked platform)', () async {
    SharedPreferences.setMockInitialValues({});
    final prefs = SharedPrefsKeyValueStore();
    await prefs.write('driver.test', 'value');
    expect(await prefs.read('driver.test'), 'value');
    await prefs.delete('driver.test');
    expect(await prefs.read('driver.test'), isNull);
  });
}
