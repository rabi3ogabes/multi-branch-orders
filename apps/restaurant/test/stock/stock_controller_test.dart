import 'dart:async';

import 'package:core/core.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:restaurant/src/data/models.dart';
import 'package:restaurant/src/offline/action_queue.dart';
import 'package:restaurant/src/offline/action_runner.dart';
import 'package:restaurant/src/offline/offline_providers.dart';
import 'package:restaurant/src/offline/pending_action.dart';
import 'package:restaurant/src/realtime/branch_event.dart';
import 'package:restaurant/src/realtime/branch_feed.dart';
import 'package:restaurant/src/session/session_controller.dart';
import 'package:restaurant/src/stock/stock_controller.dart';
import 'package:restaurant/src/stock/stock_search.dart';

import 'stock_fixtures.dart';

const StockKey burger = (type: StockItemType.product, id: 10);
const StockKey cheese = (type: StockItemType.option, id: 51);

Future<void> _settle() async {
  for (var i = 0; i < 5; i++) {
    await Future<void>.delayed(Duration.zero);
  }
}

PendingAction _queuedToggle() => PendingAction(
  id: 'local-1',
  kind: ActionKinds.stockToggle,
  path: 'branches/3/stock',
  idempotencyKey: 'key-1',
  createdAt: DateTime.utc(2026, 12, 16, 12),
  body: const {'type': 'product', 'id': 10, 'available': false},
  meta: const {'type': 'product', 'id': 10, 'available': false},
);

void main() {
  late StreamController<BranchEvent> events;
  late FakeStockGateway gateway;

  setUp(() {
    events = StreamController<BranchEvent>.broadcast();
    gateway = FakeStockGateway(arabicMenu());
  });

  tearDown(() async {
    for (final reply in gateway.replies) {
      if (!reply.isCompleted) {
        reply.complete(const ActionFailed<StockToggleResult>(CancelledFailure()));
      }
    }
    await events.close();
  });

  Future<ProviderContainer> start() async {
    final container = ProviderContainer.test(
      overrides: [
        currentBranchProvider.overrideWithValue(fixtureBranch),
        stockGatewayProvider.overrideWithValue(gateway),
        branchEventsProvider.overrideWith((ref) => events.stream),
        actionQueueEventsProvider.overrideWith((ref) => const Stream<QueueEvent>.empty()),
      ],
    );
    // Keeps the auto-dispose controller alive for the whole test.
    container.listen(stockControllerProvider, (_, _) {});
    await _settle();
    return container;
  }

  StockMenu menuOf(ProviderContainer container) => container.read(stockControllerProvider).menu!;

  test('loads the menu for the current branch', () async {
    final container = await start();
    final state = container.read(stockControllerProvider);
    expect(gateway.loads, 1);
    expect(state.isLoading, isFalse);
    expect(productIn(menuOf(container), 10).isAvailable, isTrue);
  });

  test('switching off shows at once and keeps the server answer', () async {
    final container = await start();
    final controller = container.read(stockControllerProvider.notifier);

    final pending = controller.setAvailability(
      burger,
      available: false,
      until: StockUntil.tomorrow,
    );
    // Optimistic: off before the server answers.
    expect(productIn(menuOf(container), 10).isAvailable, isFalse);
    expect(container.read(stockControllerProvider).inFlight, contains(burger));
    expect(gateway.calls.single.until, StockUntil.tomorrow);

    gateway.replies.single.complete(
      ActionDone<StockToggleResult>(
        StockToggleResult(
          type: StockItemType.product,
          id: 10,
          isAvailable: false,
          outOfStockUntil: fixtureTomorrow,
        ),
      ),
    );
    expect(await pending, isNull);

    final state = container.read(stockControllerProvider);
    expect(state.inFlight, isEmpty);
    expect(productIn(state.menu!, 10).outOfStockUntil, fixtureTomorrow);
    expect(state.untilChoices[burger], StockUntil.tomorrow);
  });

  test('a refused toggle rolls back and returns the failure', () async {
    final container = await start();
    final controller = container.read(stockControllerProvider.notifier);

    final pending = controller.setAvailability(cheese, available: false);
    expect(optionIn(menuOf(container), 51).isAvailable, isFalse);

    gateway.replies.single.complete(
      const ActionFailed<StockToggleResult>(ValidationFailure(message: 'Unknown item')),
    );
    final failure = await pending;

    expect(failure, isA<ValidationFailure>());
    final state = container.read(stockControllerProvider);
    expect(optionIn(state.menu!, 51).isAvailable, isTrue);
    expect(state.inFlight, isEmpty);
    expect(state.untilChoices, isEmpty);
  });

  test('switching back on is immediate and rolls back to the old end time', () async {
    final container = await start();
    final controller = container.read(stockControllerProvider.notifier);
    const chicken = (type: StockItemType.product, id: 11);

    final pending = controller.setAvailability(chicken, available: true);
    expect(gateway.calls.single.available, isTrue);
    expect(productIn(menuOf(container), 11).isAvailable, isTrue);

    gateway.replies.single.complete(const ActionFailed<StockToggleResult>(ForbiddenFailure()));
    await pending;
    final restored = productIn(menuOf(container), 11);
    expect(restored.isAvailable, isFalse);
    expect(restored.outOfStockUntil, fixtureTomorrow);
  });

  test('a queued toggle stays applied', () async {
    final container = await start();
    final controller = container.read(stockControllerProvider.notifier);

    final pending = controller.setAvailability(burger, available: false);
    gateway.replies.single.complete(ActionQueued<StockToggleResult>(_queuedToggle()));
    expect(await pending, isNull);

    final state = container.read(stockControllerProvider);
    expect(productIn(state.menu!, 10).isAvailable, isFalse);
    expect(state.inFlight, isEmpty);
    expect(state.untilChoices[burger], StockUntil.manual);
  });

  test('ignores a second tap while the first is on its way', () async {
    final container = await start();
    final controller = container.read(stockControllerProvider.notifier);

    unawaited(controller.setAvailability(burger, available: false));
    expect(await controller.setAvailability(burger, available: true), isNull);
    expect(gateway.calls, hasLength(1));
  });

  test('applies changes made on other tablets', () async {
    final container = await start();

    events.add(
      MenuStockChanged(
        type: StockItemType.option,
        id: 51,
        available: false,
        outOfStockUntil: fixtureTomorrow,
      ),
    );
    await _settle();

    final cheeseNow = optionIn(menuOf(container), 51);
    expect(cheeseNow.isAvailable, isFalse);
    expect(cheeseNow.outOfStockUntil, fixtureTomorrow);
  });

  test('reloads after the live feed reconnects', () async {
    await start();
    expect(gateway.loads, 1);

    events.add(const FeedConnected(isReconnect: false));
    await _settle();
    expect(gateway.loads, 1);

    events.add(const FeedConnected(isReconnect: true));
    await _settle();
    expect(gateway.loads, 2);
  });

  test('a failed refresh keeps the menu on screen', () async {
    final container = await start();
    gateway.nextLoad = const Failure<StockMenu>(NetworkFailure());

    final failure = await container.read(stockControllerProvider.notifier).load();

    expect(failure, isA<NetworkFailure>());
    final state = container.read(stockControllerProvider);
    expect(state.menu, isNotNull);
    expect(state.failure, isA<NetworkFailure>());
  });

  test('queuedStockKeys reads the offline queue', () {
    expect(queuedStockKeys([_queuedToggle()]), {burger});
  });
}
