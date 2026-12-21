import 'dart:async';

import 'package:core/core.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:restaurant/src/board/board_columns.dart';
import 'package:restaurant/src/board/board_controller.dart';
import 'package:restaurant/src/data/models.dart';
import 'package:restaurant/src/offline/action_queue.dart';
import 'package:restaurant/src/offline/action_runner.dart';
import 'package:restaurant/src/offline/offline_providers.dart';
import 'package:restaurant/src/offline/pending_action.dart';
import 'package:restaurant/src/realtime/branch_event.dart';
import 'package:restaurant/src/realtime/branch_feed.dart';

import 'fixtures.dart';

/// Stands in for `RestaurantApi.boardOrders`.
class _FakeBoardApi {
  List<Order> orders = [];
  final List<Result<List<Order>>> scripted = [];
  int calls = 0;

  /// When set, the next fetch waits for it.
  Completer<Result<List<Order>>>? gate;

  int allCalls = 0;

  Future<Result<List<Order>>> fetchAll() async {
    allCalls++;
    return Success(List.of(orders));
  }

  Future<Result<List<Order>>> fetch(int branchId) async {
    calls++;
    final waitFor = gate;
    if (waitFor != null) {
      gate = null;
      return waitFor.future;
    }
    if (scripted.isNotEmpty) return scripted.removeAt(0);
    return Success(List.of(orders));
  }
}

/// Stands in for `ActionRunner.updateOrderStatus`.
class _FakeRunner {
  final List<(String, OrderStatus, int?, String?)> calls = [];
  Completer<ActionOutcome<Order>>? pending;

  Future<ActionOutcome<Order>> update(
    String code,
    OrderStatus status, {
    String? reason,
    int? prepMinutes,
  }) {
    calls.add((code, status, prepMinutes, reason));
    final completer = Completer<ActionOutcome<Order>>();
    pending = completer;
    return completer.future;
  }
}

class _Harness {
  _Harness({BoardScope scope = BoardScope.branch}) {
    container = ProviderContainer.test(
      overrides: [
        boardBranchIdProvider.overrideWith((ref) => 3),
        effectiveBoardScopeProvider.overrideWith((ref) => scope),
        boardFetchProvider.overrideWith((ref) => api.fetch),
        boardAllFetchProvider.overrideWith((ref) => api.fetchAll),
        boardStatusActionProvider.overrideWith((ref) => runner.update),
        boardEventsProvider.overrideWith((ref) => events.stream),
        actionQueueEventsProvider.overrideWith((ref) => queueEvents.stream),
        pendingActionsProvider.overrideWith((ref) => const []),
      ],
    );
    container.listen<BoardState>(boardControllerProvider, (_, _) {});
  }

  final api = _FakeBoardApi();
  final runner = _FakeRunner();
  final StreamController<BranchEvent> events = StreamController<BranchEvent>.broadcast();
  final StreamController<QueueEvent> queueEvents = StreamController<QueueEvent>.broadcast();
  late final ProviderContainer container;

  BoardState get state => container.read(boardControllerProvider);
  BoardController get controller => container.read(boardControllerProvider.notifier);

  List<String> codesIn(BoardColumn column) =>
      state.columns[column]!.map((entry) => entry.code).toList();

  Future<void> close() async {
    await events.close();
    await queueEvents.close();
  }
}

/// Lets microtasks and zero-length timers run.
Future<void> settle([Duration wait = Duration.zero]) => Future<void>.delayed(wait);

/// Longer than the board's event debounce.
const _afterDebounce = Duration(milliseconds: 400);

PendingAction _queued(String code, OrderStatus status) => PendingAction(
  id: 'a-$code',
  kind: ActionKinds.orderStatus,
  path: 'orders/$code/status',
  idempotencyKey: 'k-$code',
  createdAt: t0,
  meta: {'code': code, 'status': status.wire},
);

void main() {
  late _Harness h;

  setUp(() {
    h = _Harness();
    h.api.orders = [
      testOrder('NEW2', placedAt: t0.add(const Duration(minutes: 1))),
      testOrder('NEW1', placedAt: t0),
      testOrder('COOK', status: OrderStatus.preparing),
      testOrder('DONE', status: OrderStatus.ready),
    ];
  });

  tearDown(() => h.close());

  test('loads the board once and sorts every column oldest first', () async {
    expect(h.state.loading, isTrue);
    await settle();

    expect(h.state.hasData, isTrue);
    expect(h.api.calls, 1);
    expect(h.codesIn(BoardColumn.incoming), ['NEW1', 'NEW2']);
    expect(h.codesIn(BoardColumn.preparing), ['COOK']);
    expect(h.codesIn(BoardColumn.ready), ['DONE']);
    expect(h.state.awaiting.map((o) => o.code), ['NEW1', 'NEW2']);
  });

  test('on All branches it loads every branch and refetches on any branch event', () async {
    await h.close();
    h = _Harness(scope: BoardScope.all);
    h.api.orders = [
      testOrder('WBAY'),
      testOrder('LAGN', status: OrderStatus.preparing, placedAt: t0.add(const Duration(minutes: 1))),
    ];
    await settle();

    expect(h.api.allCalls, 1);
    expect(h.api.calls, 0, reason: 'one call for every branch, not one per branch');
    expect(h.codesIn(BoardColumn.incoming), ['WBAY']);
    expect(h.codesIn(BoardColumn.preparing), ['LAGN']);

    h.events.add(const OrderStatusChanged(code: 'LAGN', status: OrderStatus.ready));
    await settle(_afterDebounce);
    expect(h.api.allCalls, 2);
  });

  test('a burst of order events costs one debounced refetch', () async {
    await settle();
    final newest = testOrder('NEW3', placedAt: t0.add(const Duration(minutes: 5)));
    h.api.orders = [...h.api.orders, newest];

    h.events
      ..add(const OrderStatusChanged(code: 'NEW3', status: OrderStatus.pendingAcceptance))
      ..add(const OrderEscalated(code: 'NEW1', level: 1))
      ..add(const OrderStatusChanged(code: 'COOK', status: OrderStatus.preparing));
    await settle();
    expect(h.api.calls, 1, reason: 'debounced');

    await settle(_afterDebounce);
    expect(h.api.calls, 2);
    expect(h.codesIn(BoardColumn.incoming), ['NEW1', 'NEW2', 'NEW3']);
  });

  test('a drive-thru check-in refetches, and the car at the window goes first', () async {
    await settle();
    final car = testOrder(
      'CAR',
      status: OrderStatus.ready,
      type: OrderType.driveThru,
      placedAt: t0.add(const Duration(minutes: 3)),
      driveThru: testDriveThru(arrivedAt: t0.add(const Duration(minutes: 20)), lane: 2),
    );
    h.api.orders = [...h.api.orders, car];

    h.events.add(
      const CustomerCheckedIn(code: 'CAR', kind: CheckInKind.arrived, branchId: 3, lane: 2),
    );
    await settle(_afterDebounce);

    expect(h.api.calls, 2);
    expect(h.codesIn(BoardColumn.ready), ['CAR', 'DONE']);
  });

  test('resyncs on reconnect, not on the first connection', () async {
    await settle();
    h.events.add(const FeedConnected(isReconnect: false));
    await settle(_afterDebounce);
    expect(h.api.calls, 1);

    h.events.add(const FeedConnected(isReconnect: true));
    await settle(_afterDebounce);
    expect(h.api.calls, 2);
  });

  test('resyncs when a queued action conflicts', () async {
    await settle();
    h.queueEvents.add(
      ActionConflicted(_queued('NEW1', OrderStatus.accepted), const ConflictFailure()),
    );
    await settle(_afterDebounce);
    expect(h.api.calls, 2);
  });

  test('moves the card at once and keeps the server answer', () async {
    await settle();
    final order = h.state.entryFor('NEW1')!.order;

    final result = h.controller.setStatus(order, OrderStatus.accepted, prepMinutes: 20);
    await settle();
    // Same placed time as COOK: ties sort by code.
    expect(h.codesIn(BoardColumn.preparing), ['COOK', 'NEW1']);
    expect(h.codesIn(BoardColumn.incoming), ['NEW2']);
    expect(h.runner.calls.single, ('NEW1', OrderStatus.accepted, 20, null));

    h.runner.pending!.complete(ActionDone<Order>(order.withStatus(OrderStatus.accepted)));
    expect(await result, isA<ActionDone<Order>>());
    expect(h.codesIn(BoardColumn.preparing), ['COOK', 'NEW1']);
    expect(h.state.entryFor('NEW1')!.pendingSync, isFalse);
  });

  test('a stale refetch does not undo a confirmed action', () async {
    await settle();
    final order = h.state.entryFor('NEW1')!.order;
    final staleList = List.of(h.api.orders); // NEW1 still waiting here

    final gate = Completer<Result<List<Order>>>();
    h.api.gate = gate;
    final refetch = h.controller.refresh();
    await settle();

    final result = h.controller.setStatus(order, OrderStatus.accepted);
    h.runner.pending!.complete(ActionDone<Order>(order.withStatus(OrderStatus.accepted)));
    await result;

    gate.complete(Success(staleList));
    await refetch;
    expect(h.state.entryFor('NEW1')!.order.status, OrderStatus.accepted);
  });

  test('rolls back when the server refuses', () async {
    await settle();
    final order = h.state.entryFor('NEW1')!.order;

    final result = h.controller.setStatus(order, OrderStatus.accepted);
    await settle();
    expect(h.codesIn(BoardColumn.incoming), ['NEW2']);

    h.runner.pending!.complete(const ActionFailed<Order>(ConflictFailure('Already accepted')));
    final outcome = await result;
    expect(outcome, isA<ActionFailed<Order>>());
    expect(h.codesIn(BoardColumn.incoming), ['NEW1', 'NEW2']);

    // …and refetches to learn what really happened.
    await settle(_afterDebounce);
    expect(h.api.calls, 2);
  });

  test('queued actions stay moved and marked until the queue answers', () async {
    await settle();
    final order = h.state.entryFor('COOK')!.order;

    final result = h.controller.setStatus(order, OrderStatus.ready);
    h.runner.pending!.complete(ActionQueued<Order>(_queued('COOK', OrderStatus.ready)));
    expect(await result, isA<ActionQueued<Order>>());

    expect(h.codesIn(BoardColumn.ready), ['COOK', 'DONE']);
    expect(h.state.entryFor('COOK')!.pendingSync, isTrue);

    // A refetch while offline still shows the local move.
    await h.controller.refresh();
    expect(h.state.entryFor('COOK')!.order.status, OrderStatus.ready);
    expect(h.state.entryFor('COOK')!.pendingSync, isTrue);

    // The server dropped it: back to Preparing, no longer pending.
    h.queueEvents.add(
      ActionDropped(_queued('COOK', OrderStatus.ready), const ValidationFailure(message: 'Nope')),
    );
    await settle();
    expect(h.state.entryFor('COOK')!.order.status, OrderStatus.preparing);
    expect(h.state.entryFor('COOK')!.pendingSync, isFalse);
  });

  test('finished orders leave the board', () async {
    await settle();
    final order = h.state.entryFor('DONE')!.order;

    final result = h.controller.setStatus(order, OrderStatus.delivered);
    await settle();
    expect(h.state.entryFor('DONE'), isNull);

    h.runner.pending!.complete(ActionDone<Order>(order.withStatus(OrderStatus.delivered)));
    await result;
    expect(h.state.entryFor('DONE'), isNull);
  });

  test('a failed first load shows the failure; retry recovers', () async {
    // Rebuild the harness so the scripted failure is the first answer.
    final fresh = _Harness()..api.scripted.add(const Failure(NetworkFailure()));
    addTearDown(fresh.close);
    await settle();
    expect(fresh.state.hasData, isFalse);
    expect(fresh.state.failure, isA<NetworkFailure>());

    fresh.api.orders = [testOrder('NEW1')];
    await fresh.controller.refresh();
    expect(fresh.state.hasData, isTrue);
    expect(fresh.state.failure, isNull);
    expect(fresh.codesIn(BoardColumn.incoming), ['NEW1']);
  });

  test('a failed refresh keeps the last orders on screen', () async {
    await settle();
    h.api.scripted.add(const Failure(TimeoutFailure()));
    await h.controller.refresh();
    expect(h.state.failure, isA<TimeoutFailure>());
    expect(h.codesIn(BoardColumn.incoming), ['NEW1', 'NEW2']);
  });
}
