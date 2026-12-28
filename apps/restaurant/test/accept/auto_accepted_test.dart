import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:restaurant/src/accept/auto_accepted.dart';
import 'package:restaurant/src/alarm/platform/alarm_sound.dart';
import 'package:restaurant/src/board/board_controller.dart';
import 'package:restaurant/src/data/data_providers.dart';
import 'package:restaurant/src/data/key_value_store.dart';
import 'package:restaurant/src/data/models.dart';
import 'package:restaurant/src/drive_thru/arrival_alerts.dart';
import 'package:restaurant/src/printing/printing.dart';

import '../board/fixtures.dart';
import '../support/translations.dart';

class _FakeBoard extends BoardController {
  @override
  BoardState build() => const BoardState(loading: true);

  void show(List<Order> orders) => state = BoardState(
    entries: [for (final order in orders) BoardEntry(order: order, receivedAt: t0)],
    syncedAt: t0,
  );
}

/// The app on one device. Starting it again with the same [store] is a
/// restart.
class _App {
  _App(this.store) {
    container = ProviderContainer.test(
      overrides: [
        boardBranchIdProvider.overrideWith((ref) => 3),
        boardControllerProvider.overrideWith(_FakeBoard.new),
        boardClockProvider.overrideWithValue(() => now),
        keyValueStoreProvider.overrideWithValue(store),
        arrivalChimeProvider.overrideWithValue(chime),
        appInFrontProvider.overrideWithValue(() => inFront),
        autoAcceptPrintProvider.overrideWithValue((order) async {
          printed.add(order.code);
          return outcome;
        }),
      ],
    );
    container.listen<AutoAcceptNotice?>(autoAcceptAlertsProvider, (_, next) {
      if (next != null) notices.add(next);
    });
  }

  final InMemoryKeyValueStore store;
  final SilentChimeSound chime = SilentChimeSound();
  final List<String> printed = [];
  final List<AutoAcceptNotice> notices = [];
  DateTime now = t0;
  bool inFront = true;
  PrintOutcome outcome = const PrintDone(1);
  late final ProviderContainer container;

  Future<void> show(List<Order> orders) async {
    (container.read(boardControllerProvider.notifier) as _FakeBoard).show(orders);
    await Future<void>.delayed(Duration.zero);
    await Future<void>.delayed(Duration.zero);
  }
}

/// An order the branch accepted by itself [minutes] after t0.
Order _auto(String code, {int minutes = 0, OrderStatus status = OrderStatus.accepted}) {
  final at = t0.add(Duration(minutes: minutes));
  return testOrder(
    code,
    status: status,
    placedAt: at,
    acceptedAt: at,
    history: const [OrderStatus.placed, OrderStatus.accepted],
  );
}

void main() {
  late InMemoryKeyValueStore store;

  setUp(() => store = InMemoryKeyValueStore());

  test('a new device prints nothing that was already on the board', () async {
    final app = _App(store);
    await app.show([_auto('OLD1')]);

    expect(app.printed, isEmpty);
    expect(app.notices, isEmpty);
    expect(app.chime.plays, 0);
  });

  test('a new order chimes, shows and prints once', () async {
    final app = _App(store);
    await app.show([_auto('OLD1')]);
    await app.show([_auto('OLD1'), _auto('NEW1')]);

    expect(app.printed, ['NEW1']);
    expect(app.notices.single.codes, ['NEW1']);
    expect(app.chime.plays, 1);

    // The board reloads all day, and the order moves on.
    await app.show([_auto('OLD1'), _auto('NEW1', status: OrderStatus.preparing)]);
    expect(app.printed, ['NEW1']);
    expect(app.notices, hasLength(1));
    expect(app.chime.plays, 1);
  });

  test('several at once: one chime, one notice, a ticket each', () async {
    final app = _App(store);
    await app.show(const []);
    await app.show([_auto('NEW1'), _auto('NEW2')]);

    expect(app.printed, ['NEW1', 'NEW2']);
    expect(app.notices.single.codes, ['NEW1', 'NEW2']);
    expect(app.chime.plays, 1);
  });

  test('a restart prints what came meanwhile, never the same ticket twice', () async {
    final before = _App(store);
    await before.show(const []);
    await before.show([_auto('NEW1', minutes: 60)]);
    expect(before.printed, ['NEW1']);

    final after = _App(store)..now = t0.add(const Duration(minutes: 65));
    await after.show([
      _auto('LATE', minutes: 20),
      _auto('NEW1', minutes: 60),
      _auto('NEW2', minutes: 63),
      _auto('DONE', minutes: 63, status: OrderStatus.ready),
    ]);
    expect(after.printed, ['NEW2'], reason: 'too old or already cooked: the board shows it');
    expect(after.notices.single.codes, ['NEW2']);
    expect(after.chime.plays, 0, reason: 'its push chimed while the app was closed');
  });

  test('an order staff accepted with a tap is not one of these', () async {
    final app = _App(store);
    await app.show(const []);
    await app.show([
      testOrder(
        'TAP1',
        status: OrderStatus.accepted,
        history: const [
          OrderStatus.placed,
          OrderStatus.pendingAcceptance,
          OrderStatus.accepted,
        ],
      ),
      testOrder('WAIT', history: const [OrderStatus.placed, OrderStatus.pendingAcceptance]),
    ]);

    expect(app.printed, isEmpty);
    expect(app.notices, isEmpty);
  });

  test('another branch on the "All branches" board prints its own tickets', () async {
    final app = _App(store);
    await app.show(const []);
    await app.show([
      testOrder(
        'WEST',
        status: OrderStatus.accepted,
        branchId: 7,
        history: const [OrderStatus.placed, OrderStatus.accepted],
      ),
    ]);

    expect(app.printed, isEmpty);
    expect(app.notices, isEmpty);
  });

  test('behind another app it prints without a second chime: the push has one', () async {
    final app = _App(store)..inFront = false;
    await app.show(const []);
    await app.show([_auto('NEW1')]);

    expect(app.printed, ['NEW1']);
    expect(app.chime.plays, 0);
  });

  test('a ticket that did not print is said, with its order', () async {
    loadEnglishStrings();
    final app = _App(store)..outcome = const PrintFailed(PrintErrorKind.unreachable);
    await app.show(const []);
    await app.show([_auto('NEW1')]);

    expect(app.notices, hasLength(2));
    expect(autoAcceptText(app.notices.first), 'New order #NEW1 · accepted automatically');
    expect(autoAcceptText(app.notices.last), startsWith("#NEW1 · Can't reach the printer."));
  });

  test('says how many came in at once', () {
    loadEnglishStrings();
    expect(
      autoAcceptText(const AutoAcceptNotice(id: 1, codes: ['NEW1', 'NEW2'])),
      '2 new orders · accepted automatically',
    );
  });
}
