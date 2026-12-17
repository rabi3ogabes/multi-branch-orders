import 'dart:async';

import 'package:core/core.dart';
import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:restaurant/src/data/key_value_store.dart';
import 'package:restaurant/src/data/models.dart';
import 'package:restaurant/src/offline/action_queue.dart';
import 'package:restaurant/src/offline/action_runner.dart';
import 'package:restaurant/src/offline/connectivity_service.dart';
import 'package:restaurant/src/offline/pending_action.dart';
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

  Future<PendingAction> enqueueStatus(ActionQueue queue, String code, OrderStatus status) {
    return queue.enqueue(
      kind: ActionKinds.orderStatus,
      path: 'orders/$code/status',
      body: {'status': status.wire},
      meta: {'code': code, 'status': status.wire},
    );
  }

  String? statusOf(PendingAction action) => action.body?['status'] as String?;

  setUp(() {
    store = InMemoryKeyValueStore();
    transport = _FakeTransport();
    network = _FakeNetwork(online: true);
    timers = [];
    now = DateTime.utc(2026, 12, 16, 12);
  });

  tearDown(() async {
    for (final queue in queues) {
      await queue.dispose();
    }
    queues.clear();
    await network.close();
  });

  test('queues while offline, persists, and replays in order when back online', () async {
    network = _FakeNetwork(online: false);
    final queue = build();
    await queue.load();
    final events = <QueueEvent>[];
    final sub = queue.events.listen(events.add);

    final accept = await enqueueStatus(queue, 'K7Q4MZ', OrderStatus.accepted);
    await enqueueStatus(queue, 'K7Q4MZ', OrderStatus.preparing);

    expect(transport.sent, isEmpty);
    expect(queue.actions, hasLength(2));
    expect(store.values[StoreKeys.actionQueue], contains('K7Q4MZ'));

    network.set(online: true);
    await queue.replay();
    await _flush();

    expect(transport.sent.map(statusOf).toList(), ['accepted', 'preparing']);
    expect(transport.sent.first.idempotencyKey, accept.idempotencyKey);
    expect(queue.actions, isEmpty);
    expect(store.values[StoreKeys.actionQueue], '[]');
    expect(events.whereType<ActionSynced>(), hasLength(2));
    await sub.cancel();
  });

  test('a network failure keeps the action and retries after the backoff, same key', () async {
    final queue = build();
    await queue.load();
    transport.responses.add(const Failure<Object?>(NetworkFailure()));

    await enqueueStatus(queue, 'A1', OrderStatus.ready);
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

  test('coming back online retries immediately, ignoring the backoff', () async {
    final queue = build();
    await queue.load();
    transport.responses.add(const Failure<Object?>(TimeoutFailure()));
    await enqueueStatus(queue, 'A1', OrderStatus.ready);
    await queue.replay();
    expect(queue.actions.single.attempts, 1);

    network.set(online: false);
    network.set(online: true);
    await _flush();
    await queue.replay();

    expect(transport.sent, hasLength(2));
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
    await enqueueStatus(queue, 'A1', OrderStatus.accepted);
    await enqueueStatus(queue, 'B2', OrderStatus.ready);
    transport.responses.add(
      const Failure<Object?>(ValidationFailure(message: 'This order was cancelled.')),
    );

    network.set(online: true);
    await queue.replay();
    await _flush();

    expect(transport.sent, hasLength(2));
    expect(queue.actions, isEmpty);
    final dropped = events.whereType<ActionDropped>().single;
    expect(dropped.action.meta['code'], 'A1');
    expect(dropped.failure.serverMessage, 'This order was cancelled.');
    expect(events.whereType<ActionSynced>().single.action.meta['code'], 'B2');
    await sub.cancel();
  });

  test('a 409 conflict is dropped and asks for a refresh', () async {
    final queue = build();
    await queue.load();
    final events = <QueueEvent>[];
    final sub = queue.events.listen(events.add);
    transport.responses.add(const Failure<Object?>(ConflictFailure('Already accepted')));

    await enqueueStatus(queue, 'A1', OrderStatus.accepted);
    await queue.replay();
    await _flush();

    expect(queue.actions, isEmpty);
    expect(events.single, isA<ActionConflicted>());
    await sub.cancel();
  });

  test('429 waits at least Retry-After; server errors give up after maxServerAttempts', () async {
    final queue = build(maxServerAttempts: 2);
    await queue.load();
    final events = <QueueEvent>[];
    final sub = queue.events.listen(events.add);
    transport.responses.addAll([
      const Failure<Object?>(RateLimitedFailure(retryAfter: Duration(seconds: 30))),
      const Failure<Object?>(ServerFailure(500)),
    ]);

    await enqueueStatus(queue, 'A1', OrderStatus.ready);
    await queue.replay();
    expect(queue.actions.single.attempts, 1);
    expect(timers.last.delay, const Duration(seconds: 30));

    now = now.add(const Duration(seconds: 30));
    await queue.replay();
    await _flush();

    expect(transport.sent, hasLength(2));
    expect(queue.actions, isEmpty);
    expect(events.single, isA<ActionDropped>());
    await sub.cancel();
  });

  test('failure classification follows the drop rules', () {
    expect(classifyActionFailure(const NetworkFailure()), FailureHandling.retryWhenOnline);
    expect(classifyActionFailure(const TimeoutFailure()), FailureHandling.retryWhenOnline);
    expect(classifyActionFailure(const RateLimitedFailure()), FailureHandling.retryWithBackoff);
    expect(classifyActionFailure(const ServerFailure(503)), FailureHandling.retryWithBackoff);
    expect(
      classifyActionFailure(const UnknownFailure('Unexpected HTTP 408: ')),
      FailureHandling.retryWithBackoff,
    );
    expect(classifyActionFailure(const ConflictFailure()), FailureHandling.conflict);
    expect(classifyActionFailure(const ValidationFailure()), FailureHandling.drop);
    expect(classifyActionFailure(const ForbiddenFailure()), FailureHandling.drop);
    expect(classifyActionFailure(const NotFoundFailure()), FailureHandling.drop);
    expect(classifyActionFailure(const UnknownFailure('Unexpected HTTP 400: ')), FailureHandling.drop);
  });

  test('the queue survives a restart with its keys and attempts', () async {
    network = _FakeNetwork(online: false);
    final first = build();
    await first.load();
    final action = await enqueueStatus(first, 'A1', OrderStatus.accepted);
    await first.dispose();

    final second = build();
    await second.load();
    expect(second.actions.single.idempotencyKey, action.idempotencyKey);
    expect(second.actions.single.meta['code'], 'A1');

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
    // Never reached in these tests: every path below queues without HTTP.
    final client = ApiClient(Dio(BaseOptions(baseUrl: 'http://127.0.0.1:9/')));

    test('queues when offline', () async {
      network = _FakeNetwork(online: false);
      final queue = build();
      final runner = ActionRunner(client: client, queue: queue, network: network);

      final outcome = await runner.updateOrderStatus('A1', OrderStatus.accepted, prepMinutes: 15);

      expect(outcome, isA<ActionQueued<Order>>());
      final queued = queue.actions.single;
      expect(queued.path, 'orders/A1/status');
      expect(queued.body, {'status': 'accepted', 'prep_minutes': 15});
      expect(queued.meta['code'], 'A1');
    });

    test('queues behind earlier actions to keep their order', () async {
      network = _FakeNetwork(online: false);
      final queue = build();
      final runner = ActionRunner(client: client, queue: queue, network: network);
      await runner.updateOrderStatus('A1', OrderStatus.accepted);

      // Online again, but the first action hasn't been replayed yet.
      network._online = true;
      final outcome = await runner.updateOrderStatus('A1', OrderStatus.preparing);

      expect(outcome, isA<ActionQueued<Order>>());
    });
  });

  test('shared_preferences store round-trips (mocked platform)', () async {
    SharedPreferences.setMockInitialValues({});
    final prefs = SharedPrefsKeyValueStore();
    await prefs.write('restaurant.test', 'value');
    expect(await prefs.read('restaurant.test'), 'value');
    await prefs.delete('restaurant.test');
    expect(await prefs.read('restaurant.test'), isNull);
  });
}
