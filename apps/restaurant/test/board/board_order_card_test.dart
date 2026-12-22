import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:restaurant/src/board/board_order_card.dart';
import 'package:restaurant/src/board/board_state.dart';
import 'package:restaurant/src/board/drive_thru_line.dart';
import 'package:restaurant/src/data/models.dart';
import 'package:ui_kit/ui_kit.dart';

import 'fixtures.dart';

Widget _host(Widget child, {required TextDirection direction}) {
  return MaterialApp(
    theme: AppTheme.dark(BrandColors.company, useGoogleFonts: false),
    home: Directionality(
      textDirection: direction,
      child: Scaffold(
        body: SingleChildScrollView(
          padding: const EdgeInsets.all(16),
          child: SizedBox(width: 360, child: child),
        ),
      ),
    ),
  );
}

void main() {
  setUp(() => AppHaptics.enabled = false);

  // Preparing, predicted ready at t0 + 10 min, looked at 12 min after placing.
  final lateOrder = testOrder(
    'K7Q4MZ',
    status: OrderStatus.preparing,
    acceptedAt: t0,
    readyAt: t0.add(const Duration(minutes: 10)),
    predictedPrepMin: 10,
    notes: 'No onions, please',
  );
  final lateEntry = BoardEntry(order: lateOrder, receivedAt: t0);
  final now = t0.add(const Duration(minutes: 12));

  testWidgets('on All branches the card names its branch; on one branch it does not', (
    tester,
  ) async {
    await tester.pumpWidget(
      _host(
        BoardOrderCard(entry: lateEntry, now: now, branchName: 'West Bay Lagoon'),
        direction: TextDirection.ltr,
      ),
    );
    expect(find.byKey(BoardCardKeys.branch), findsOneWidget);
    expect(find.text('West Bay Lagoon'), findsOneWidget);
    expect(tester.takeException(), isNull);

    await tester.pumpWidget(
      _host(BoardOrderCard(entry: lateEntry, now: now), direction: TextDirection.ltr),
    );
    expect(find.byKey(BoardCardKeys.branch), findsNothing);
  });

  for (final direction in [TextDirection.ltr, TextDirection.rtl]) {
    testWidgets('card shows code, notes and a red timer when late (${direction.name})', (
      tester,
    ) async {
      await tester.pumpWidget(
        _host(BoardOrderCard(entry: lateEntry, now: now), direction: direction),
      );

      expect(find.text('K7Q4MZ'), findsOneWidget);
      expect(find.byKey(BoardCardKeys.note), findsOneWidget);
      expect(find.text('No onions, please'), findsOneWidget);
      expect(find.text('12:00'), findsOneWidget);

      final timer = tester.widget<Text>(find.byKey(BoardCardKeys.timer));
      final tokens = AppTokens.of(tester.element(find.byKey(BoardCardKeys.timer)));
      expect(timer.style?.color, tokens.danger);

      // The code sits at the start edge, the timer at the end edge.
      final codeX = tester.getCenter(find.byKey(BoardCardKeys.code)).dx;
      final timerX = tester.getCenter(find.byKey(BoardCardKeys.timer)).dx;
      if (direction == TextDirection.rtl) {
        expect(codeX, greaterThan(timerX));
      } else {
        expect(codeX, lessThan(timerX));
      }
    });
  }

  testWidgets('timer is amber at 80% of the predicted prep and muted before', (tester) async {
    final order = testOrder(
      'A1B2C3',
      status: OrderStatus.preparing,
      acceptedAt: t0,
      readyAt: t0.add(const Duration(minutes: 10)),
      predictedPrepMin: 10,
    );
    final entry = BoardEntry(order: order, receivedAt: t0);

    await tester.pumpWidget(
      _host(
        BoardOrderCard(entry: entry, now: t0.add(const Duration(minutes: 9))),
        direction: TextDirection.ltr,
      ),
    );
    final tokens = AppTokens.of(tester.element(find.byKey(BoardCardKeys.timer)));
    expect(tester.widget<Text>(find.byKey(BoardCardKeys.timer)).style?.color, tokens.warning);

    await tester.pumpWidget(
      _host(
        BoardOrderCard(entry: entry, now: t0.add(const Duration(minutes: 2))),
        direction: TextDirection.ltr,
      ),
    );
    expect(tester.widget<Text>(find.byKey(BoardCardKeys.timer)).style?.color, tokens.textMuted);
    expect(find.byKey(BoardCardKeys.note), findsNothing);
  });

  testWidgets('a new order offers accept and reject', (tester) async {
    var accepted = 0;
    var rejected = 0;
    final entry = BoardEntry(order: testOrder('NEW001'), receivedAt: t0);

    await tester.pumpWidget(
      _host(
        BoardOrderCard(
          entry: entry,
          now: t0,
          onAccept: () => accepted++,
          onReject: () => rejected++,
        ),
        direction: TextDirection.ltr,
      ),
    );
    await tester.tap(find.byIcon(Icons.check_rounded));
    await tester.tap(find.byIcon(Icons.close_rounded));
    expect(accepted, 1);
    expect(rejected, 1);
  });

  testWidgets('a ready delivery shows its driver and ETA', (tester) async {
    final order = testOrder(
      'DRV001',
      status: OrderStatus.ready,
      type: OrderType.delivery,
      driver: const OrderDriver(id: 7, name: 'Omar', etaToBranchMin: 4),
    );
    await tester.pumpWidget(
      _host(
        BoardOrderCard(entry: BoardEntry(order: order, receivedAt: t0), now: t0),
        direction: TextDirection.ltr,
      ),
    );
    expect(find.text('Omar'), findsOneWidget);
    expect(find.byIcon(Icons.two_wheeler_rounded), findsOneWidget);
  });

  testWidgets('a ready delivery waiting for a driver offers to assign one', (tester) async {
    var opened = 0;
    final waiting = testOrder('DRV002', status: OrderStatus.ready, type: OrderType.delivery);
    await tester.pumpWidget(
      _host(
        BoardOrderCard(
          entry: BoardEntry(order: waiting, receivedAt: t0),
          now: t0,
          onAssignDriver: () => opened++,
        ),
        direction: TextDirection.rtl,
      ),
    );
    await tester.tap(find.byKey(BoardCardKeys.assignDriver));
    expect(opened, 1);
    expect(tester.takeException(), isNull);

    final taken = testOrder(
      'DRV003',
      status: OrderStatus.driverAssigned,
      type: OrderType.delivery,
      driver: const OrderDriver(id: 7, name: 'Omar'),
    );
    await tester.pumpWidget(
      _host(
        BoardOrderCard(
          entry: BoardEntry(order: taken, receivedAt: t0),
          now: t0,
          onAssignDriver: () => opened++,
        ),
        direction: TextDirection.ltr,
      ),
    );
    expect(find.byKey(BoardCardKeys.assignDriver), findsNothing);
    expect(find.text('Omar'), findsOneWidget);
  });

  group('drive-thru', () {
    // Translations aren't loaded in widget tests, so localised strings show
    // as their keys.
    Order driveThruOrder({
      DateTime? onTheWayAt,
      DateTime? arrivedAt,
      int? lane,
      int? distanceM,
    }) => testOrder(
      'DT42KQ',
      status: OrderStatus.ready,
      type: OrderType.driveThru,
      driveThru: testDriveThru(
        onTheWayAt: onTheWayAt,
        arrivedAt: arrivedAt,
        lane: lane,
        distanceM: distanceM,
      ),
    );

    BoxDecoration cardDecoration(WidgetTester tester) =>
        tester.widget<AnimatedContainer>(find.byType(AnimatedContainer).first).decoration!
            as BoxDecoration;

    for (final direction in [TextDirection.ltr, TextDirection.rtl]) {
      testWidgets('a car at the window shows the plate, the lane pill and a gold border '
          '(${direction.name})', (tester) async {
        final advancedTo = <OrderStatus>[];
        final order = driveThruOrder(
          onTheWayAt: t0.add(const Duration(minutes: 5)),
          arrivedAt: t0.add(const Duration(minutes: 9)),
          lane: 2,
        );
        await tester.pumpWidget(
          _host(
            BoardOrderCard(
              entry: BoardEntry(order: order, receivedAt: t0),
              now: t0.add(const Duration(minutes: 10)),
              onAdvance: advancedTo.add,
            ),
            direction: direction,
          ),
        );

        expect(find.text('White Land Cruiser'), findsOneWidget);
        expect(find.byKey(DriveThruKeys.plate), findsOneWidget);
        expect(tester.widget<Text>(find.byKey(DriveThruKeys.plate)).data, '123456');
        expect(
          find.descendant(
            of: find.byKey(DriveThruKeys.arrived),
            matching: find.text('restaurant.drive_thru.arrived_lane'),
          ),
          findsOneWidget,
        );
        expect(find.byKey(DriveThruKeys.onTheWay), findsNothing);
        // The type tag and the car line, no driver or pickup line.
        expect(find.byIcon(Icons.directions_car_rounded), findsNWidgets(2));
        expect(find.byIcon(Icons.two_wheeler_rounded), findsNothing);

        final scheme = Theme.of(tester.element(find.byType(BoardOrderCard))).colorScheme;
        final border = cardDecoration(tester).border! as Border;
        expect(border.top.color, scheme.secondary);

        // Ready → "Hand to car" hands it over.
        expect(find.text('restaurant.drive_thru.hand_to_car'), findsOneWidget);
        await tester.tap(find.byIcon(Icons.drive_eta_rounded));
        expect(advancedTo, [OrderStatus.delivered]);
      });
    }

    testWidgets('on the way: a quiet pill and the usual border', (tester) async {
      await tester.pumpWidget(
        _host(
          BoardOrderCard(
            entry: BoardEntry(
              order: driveThruOrder(onTheWayAt: t0.add(const Duration(minutes: 5))),
              receivedAt: t0,
            ),
            now: t0.add(const Duration(minutes: 6)),
          ),
          direction: TextDirection.ltr,
        ),
      );

      expect(find.byKey(DriveThruKeys.onTheWay), findsOneWidget);
      expect(find.byKey(DriveThruKeys.arrived), findsNothing);
      final tokens = AppTokens.of(tester.element(find.byType(BoardOrderCard)));
      expect((cardDecoration(tester).border! as Border).top.color, tokens.border);
    });

    for (final direction in [TextDirection.ltr, TextDirection.rtl]) {
      testWidgets('on the way with a shared location: the distance beside the pill '
          '(${direction.name})', (tester) async {
        await tester.pumpWidget(
          _host(
            BoardOrderCard(
              entry: BoardEntry(
                order: driveThruOrder(
                  onTheWayAt: t0.add(const Duration(minutes: 5)),
                  distanceM: 2380,
                ),
                receivedAt: t0,
              ),
              now: t0.add(const Duration(minutes: 6)),
            ),
            direction: direction,
          ),
        );

        expect(find.byKey(DriveThruKeys.onTheWay), findsOneWidget);
        expect(
          find.descendant(
            of: find.byKey(DriveThruKeys.distance),
            matching: find.text('restaurant.drive_thru.away'),
          ),
          findsOneWidget,
        );
        expect(
          find.descendant(
            of: find.byKey(DriveThruKeys.distance),
            matching: find.byIcon(Icons.near_me_rounded),
          ),
          findsOneWidget,
        );
        expect(find.byKey(DriveThruKeys.close), findsNothing);
        expect(find.byKey(DriveThruKeys.arrived), findsNothing);
        expect(tester.takeException(), isNull);
      });

      testWidgets('close by: the warm pill with the distance, no "On the way" '
          '(${direction.name})', (tester) async {
        await tester.pumpWidget(
          _host(
            BoardOrderCard(
              entry: BoardEntry(
                order: driveThruOrder(
                  onTheWayAt: t0.add(const Duration(minutes: 5)),
                  distanceM: 640,
                ),
                receivedAt: t0,
              ),
              now: t0.add(const Duration(minutes: 9)),
            ),
            direction: direction,
          ),
        );

        final pill = find.byKey(DriveThruKeys.close);
        expect(pill, findsOneWidget);
        expect(
          find.descendant(of: pill, matching: find.text('restaurant.drive_thru.close')),
          findsOneWidget,
        );
        expect(
          find.descendant(of: pill, matching: find.text('restaurant.drive_thru.m')),
          findsOneWidget,
        );
        expect(find.byKey(DriveThruKeys.onTheWay), findsNothing);
        expect(find.byKey(DriveThruKeys.distance), findsNothing, reason: 'the pill has it');
        expect(find.byKey(DriveThruKeys.arrived), findsNothing);

        // Lighter than "At the window": a tint of the accent, not the solid accent.
        final scheme = Theme.of(tester.element(pill)).colorScheme;
        final container = find.descendant(of: pill, matching: find.byType(Container)).first;
        final decoration = tester.widget<Container>(container).decoration! as BoxDecoration;
        expect(decoration.color, isNot(scheme.secondary));
        expect(decoration.color!.a, lessThan(0.5));
        expect(tester.takeException(), isNull);
      });
    }

    // "Start when I set off": accepted, but the kitchen waits for the car.
    Order heldOrder({bool held = true, DateTime? onTheWayAt, DateTime? readyAt}) => testOrder(
      'DT42KQ',
      status: OrderStatus.accepted,
      type: OrderType.driveThru,
      acceptedAt: t0,
      readyAt: readyAt,
      predictedPrepMin: 10,
      driveThru: testDriveThru(onTheWayAt: onTheWayAt, startOnWay: true, held: held),
    );

    for (final direction in [TextDirection.ltr, TextDirection.rtl]) {
      testWidgets('a held order: a gold outline pill, and its timer never turns red '
          '(${direction.name})', (tester) async {
        await tester.pumpWidget(
          _host(
            BoardOrderCard(
              entry: BoardEntry(order: heldOrder(), receivedAt: t0),
              now: t0.add(const Duration(minutes: 40)),
            ),
            direction: direction,
          ),
        );

        final pill = find.byKey(DriveThruKeys.held);
        expect(pill, findsOneWidget);
        expect(
          find.descendant(of: pill, matching: find.text('restaurant.drive_thru.held')),
          findsOneWidget,
        );
        expect(find.byKey(DriveThruKeys.startNow), findsNothing);

        // An outline of the accent, no fill: nothing to cook yet.
        final scheme = Theme.of(tester.element(pill)).colorScheme;
        final container = find.descendant(of: pill, matching: find.byType(Container)).first;
        final decoration = tester.widget<Container>(container).decoration! as BoxDecoration;
        expect(decoration.color, isNull);
        expect((decoration.border! as Border).top.color.r, scheme.secondary.r);

        // Waiting for the car is not late.
        final tokens = AppTokens.of(tester.element(find.byType(BoardOrderCard)));
        final timer = tester.widget<Text>(find.byKey(BoardCardKeys.timer));
        expect(timer.style?.color, tokens.textMuted);
        expect((cardDecoration(tester).border! as Border).top.color, tokens.border);
        expect(tester.takeException(), isNull);
      });

      testWidgets('released by the car setting off: a solid "Start now" and a brand border '
          '(${direction.name})', (tester) async {
        await tester.pumpWidget(
          _host(
            BoardOrderCard(
              entry: BoardEntry(
                order: heldOrder(
                  held: false,
                  onTheWayAt: t0.add(const Duration(minutes: 20)),
                  readyAt: t0.add(const Duration(minutes: 30)),
                ),
                receivedAt: t0,
              ),
              now: t0.add(const Duration(minutes: 21)),
            ),
            direction: direction,
          ),
        );

        final pill = find.byKey(DriveThruKeys.startNow);
        expect(pill, findsOneWidget);
        expect(
          find.descendant(of: pill, matching: find.text('restaurant.drive_thru.start_now')),
          findsOneWidget,
        );
        expect(find.byKey(DriveThruKeys.held), findsNothing);
        expect(find.byKey(DriveThruKeys.onTheWay), findsOneWidget);

        final scheme = Theme.of(tester.element(pill)).colorScheme;
        final container = find.descendant(of: pill, matching: find.byType(Container)).first;
        final decoration = tester.widget<Container>(container).decoration! as BoxDecoration;
        expect(decoration.color, scheme.primary);
        expect((cardDecoration(tester).border! as Border).top.color, scheme.primary);
        expect(tester.takeException(), isNull);
      });
    }

    testWidgets('once the kitchen starts it, the "Start now" pill goes', (tester) async {
      final started = heldOrder(
        held: false,
        onTheWayAt: t0.add(const Duration(minutes: 20)),
        readyAt: t0.add(const Duration(minutes: 30)),
      ).withStatus(OrderStatus.preparing);
      await tester.pumpWidget(
        _host(
          BoardOrderCard(
            entry: BoardEntry(order: started, receivedAt: t0),
            now: t0.add(const Duration(minutes: 22)),
          ),
          direction: TextDirection.ltr,
        ),
      );

      expect(find.byKey(DriveThruKeys.startNow), findsNothing);
      expect(find.byKey(DriveThruKeys.held), findsNothing);
    });

    testWidgets('the screen reader hears that the order waits for the car', (tester) async {
      final handle = tester.ensureSemantics();
      await tester.pumpWidget(
        _host(
          DriveThruLine(
            driveThru: testDriveThru(startOnWay: true, held: true),
            hold: DriveThruHold.held,
          ),
          direction: TextDirection.ltr,
        ),
      );

      final label = tester.getSemantics(find.byKey(DriveThruKeys.line)).label;
      expect(label, contains('restaurant.drive_thru.held'));
      handle.dispose();
    });

    test('the hold follows the order: held, start now, then nothing', () {
      expect(DriveThruHold.of(heldOrder()), DriveThruHold.held);
      final released = heldOrder(held: false, onTheWayAt: t0);
      expect(DriveThruHold.of(released), DriveThruHold.startNow);
      expect(DriveThruHold.of(released.withStatus(OrderStatus.preparing)), DriveThruHold.none);
      expect(
        DriveThruHold.of(testOrder('P', status: OrderStatus.accepted, type: OrderType.driveThru)),
        DriveThruHold.none,
      );
      expect(DriveThruHold.of(testOrder('Q', status: OrderStatus.accepted)), DriveThruHold.none);
    });

    // "At a time I choose": pickup at t0 + 60, the kitchen starts at t0 + 45.
    for (final direction in [TextDirection.ltr, TextDirection.rtl]) {
      testWidgets('a pickup-time order: a gold outline "Pickup · start" pill, and its timer '
          'never turns red (${direction.name})', (tester) async {
        await tester.pumpWidget(
          _host(
            BoardOrderCard(
              entry: BoardEntry(order: testPickupTimeOrder('DT46KQ'), receivedAt: t0),
              now: t0.add(const Duration(minutes: 90)),
            ),
            direction: direction,
          ),
        );

        final pill = find.byKey(DriveThruKeys.scheduled);
        expect(pill, findsOneWidget);
        expect(
          find.descendant(of: pill, matching: find.text('restaurant.drive_thru.scheduled')),
          findsOneWidget,
        );
        expect(find.byKey(DriveThruKeys.held), findsNothing);
        expect(find.byKey(DriveThruKeys.startNow), findsNothing);

        // The held pill's gold outline, no fill: nothing to cook yet.
        final scheme = Theme.of(tester.element(pill)).colorScheme;
        final container = find.descendant(of: pill, matching: find.byType(Container)).first;
        final decoration = tester.widget<Container>(container).decoration! as BoxDecoration;
        expect(decoration.color, isNull);
        expect((decoration.border! as Border).top.color.r, scheme.secondary.r);

        // Waiting for its kitchen start is not late, even past the pickup time.
        final tokens = AppTokens.of(tester.element(find.byType(BoardOrderCard)));
        final timer = tester.widget<Text>(find.byKey(BoardCardKeys.timer));
        expect(timer.style?.color, tokens.textMuted);
        expect((cardDecoration(tester).border! as Border).top.color, tokens.border);
        expect(tester.takeException(), isNull);
      });

      testWidgets('its kitchen start came: the pill turns solid, with a brand border '
          '(${direction.name})', (tester) async {
        await tester.pumpWidget(
          _host(
            BoardOrderCard(
              entry: BoardEntry(
                order: testPickupTimeOrder('DT46KQ', scheduled: false),
                receivedAt: t0,
              ),
              now: t0.add(const Duration(minutes: 46)),
            ),
            direction: direction,
          ),
        );

        final pill = find.byKey(DriveThruKeys.startNow);
        expect(pill, findsOneWidget);
        expect(
          find.descendant(of: pill, matching: find.text('restaurant.drive_thru.scheduled')),
          findsOneWidget,
          reason: 'the pickup time, never "car on its way"',
        );
        expect(find.text('restaurant.drive_thru.start_now'), findsNothing);
        expect(find.byKey(DriveThruKeys.scheduled), findsNothing);
        expect(find.byKey(DriveThruKeys.onTheWay), findsNothing);

        final scheme = Theme.of(tester.element(pill)).colorScheme;
        final container = find.descendant(of: pill, matching: find.byType(Container)).first;
        final decoration = tester.widget<Container>(container).decoration! as BoxDecoration;
        expect(decoration.color, scheme.primary);
        expect((cardDecoration(tester).border! as Border).top.color, scheme.primary);
        expect(tester.takeException(), isNull);
      });
    }

    testWidgets('before accepting, the pill shows only the pickup time', (tester) async {
      await tester.pumpWidget(
        _host(
          BoardOrderCard(
            entry: BoardEntry(
              order: testPickupTimeOrder(
                'DT46KQ',
                status: OrderStatus.pendingAcceptance,
                planned: false,
              ),
              receivedAt: t0,
            ),
            now: t0.add(const Duration(minutes: 2)),
          ),
          direction: TextDirection.ltr,
        ),
      );

      final pill = find.byKey(DriveThruKeys.scheduled);
      expect(pill, findsOneWidget);
      expect(
        find.descendant(of: pill, matching: find.text('restaurant.drive_thru.scheduled_short')),
        findsOneWidget,
      );
    });

    testWidgets('the screen reader hears the pickup time', (tester) async {
      final handle = tester.ensureSemantics();
      await tester.pumpWidget(
        _host(
          DriveThruLine(
            driveThru: testPickupTimeOrder('DT46KQ').driveThru!,
            hold: DriveThruHold.scheduled,
          ),
          direction: TextDirection.ltr,
        ),
      );

      final label = tester.getSemantics(find.byKey(DriveThruKeys.line)).label;
      expect(label, contains('restaurant.drive_thru.scheduled'));
      handle.dispose();
    });

    test('a pickup-time hold follows the order: scheduled, start now, then nothing', () {
      final waiting = testPickupTimeOrder('DT46KQ');
      expect(DriveThruHold.of(waiting), DriveThruHold.scheduled);
      expect(
        DriveThruHold.of(testPickupTimeOrder('DT46KQ', status: OrderStatus.pendingAcceptance)),
        DriveThruHold.scheduled,
      );
      final started = testPickupTimeOrder('DT46KQ', scheduled: false);
      expect(DriveThruHold.of(started), DriveThruHold.startNow);
      expect(DriveThruHold.of(started.withStatus(OrderStatus.preparing)), DriveThruHold.none);
      expect(DriveThruHold.of(waiting.withStatus(OrderStatus.preparing)), DriveThruHold.none);
    });

    test('the pickup pill says the pickup time and the kitchen start, in local time', () {
      // Built in local time, so the expected clock reads the same in any zone.
      final pickupAt = DateTime(2026, 12, 16, 19, 30).toUtc();
      final startAt = DateTime(2026, 12, 16, 19, 15).toUtc();

      final full = driveThruPickupText(
        testDriveThru(pickupAt: pickupAt, kitchenStartAt: startAt, scheduled: true),
      )!;
      expect(full.key, 'restaurant.drive_thru.scheduled');
      expect(full.args, ['19:30', '19:15']);

      final short = driveThruPickupText(testDriveThru(pickupAt: pickupAt, scheduled: true))!;
      expect(short.key, 'restaurant.drive_thru.scheduled_short');
      expect(short.args, ['19:30']);

      expect(driveThruPickupText(testDriveThru()), isNull);
    });

    test('the hold label: held, pickup time, or start now for a car that set off', () {
      final car = testDriveThru(startOnWay: true);
      expect(driveThruHoldLabel(DriveThruHold.held, car), 'restaurant.drive_thru.held');
      expect(driveThruHoldLabel(DriveThruHold.startNow, car), 'restaurant.drive_thru.start_now');
      expect(driveThruHoldLabel(DriveThruHold.none, car), isNull);
      expect(driveThruHoldLabel(DriveThruHold.scheduled, car), isNull, reason: 'no pickup time');

      final pickup = testPickupTimeOrder('DT46KQ').driveThru!;
      const pickupLabel = 'restaurant.drive_thru.scheduled';
      expect(driveThruHoldLabel(DriveThruHold.scheduled, pickup), pickupLabel);
      expect(driveThruHoldLabel(DriveThruHold.startNow, pickup), pickupLabel);
    });

    testWidgets('the screen reader hears how far the car is', (tester) async {
      final handle = tester.ensureSemantics();
      await tester.pumpWidget(
        _host(
          DriveThruLine(
            driveThru: testDriveThru(
              onTheWayAt: t0.add(const Duration(minutes: 5)),
              distanceM: 2380,
            ),
          ),
          direction: TextDirection.ltr,
        ),
      );

      final label = tester.getSemantics(find.byKey(DriveThruKeys.line)).label;
      expect(label, contains('restaurant.drive_thru.on_way'));
      expect(label, contains('restaurant.drive_thru.away'));
      handle.dispose();
    });

    testWidgets('a car checked in with no lane yet is "At the window"', (tester) async {
      await tester.pumpWidget(
        _host(
          BoardOrderCard(
            entry: BoardEntry(
              order: driveThruOrder(
                onTheWayAt: t0.add(const Duration(minutes: 5)),
                arrivedAt: t0.add(const Duration(minutes: 9)),
                distanceM: 90,
              ),
              receivedAt: t0,
            ),
            now: t0.add(const Duration(minutes: 10)),
          ),
          direction: TextDirection.ltr,
        ),
      );

      expect(
        find.descendant(
          of: find.byKey(DriveThruKeys.arrived),
          matching: find.text('restaurant.drive_thru.arrived'),
        ),
        findsOneWidget,
      );
      expect(find.byKey(DriveThruKeys.close), findsNothing);
      expect(find.byKey(DriveThruKeys.distance), findsNothing);
    });

    test('distances read as metres to the nearest 10, then kilometres', () {
      expect(driveThruDistanceParts(0), (value: '0', km: false));
      expect(driveThruDistanceParts(84), (value: '80', km: false));
      expect(driveThruDistanceParts(646), (value: '650', km: false));
      expect(driveThruDistanceParts(994), (value: '990', km: false));
      expect(driveThruDistanceParts(996), (value: '1.0', km: true));
      expect(driveThruDistanceParts(2380), (value: '2.4', km: true));
      expect(driveThruDistanceParts(9940), (value: '9.9', km: true));
      expect(driveThruDistanceParts(9960), (value: '10', km: true));
      expect(driveThruDistanceParts(23600), (value: '24', km: true));
      expect(driveThruDistanceParts(-5), (value: '0', km: false));
    });

    test('the stage: at the window beats close, close beats on the way', () {
      expect(
        DriveThruStage.of(testDriveThru(onTheWayAt: t0, arrivedAt: t0, distanceM: 50)),
        DriveThruStage.arrived,
      );
      expect(
        DriveThruStage.of(testDriveThru(onTheWayAt: t0, distanceM: 1500)),
        DriveThruStage.close,
      );
      expect(
        DriveThruStage.of(testDriveThru(onTheWayAt: t0, distanceM: 1501)),
        DriveThruStage.onTheWay,
      );
      expect(DriveThruStage.of(testDriveThru()), DriveThruStage.waiting);
    });

    testWidgets('before any check-in: just the car', (tester) async {
      await tester.pumpWidget(
        _host(
          BoardOrderCard(entry: BoardEntry(order: driveThruOrder(), receivedAt: t0), now: t0),
          direction: TextDirection.ltr,
        ),
      );

      expect(find.byKey(DriveThruKeys.line), findsOneWidget);
      expect(find.text('123456'), findsOneWidget);
      expect(find.byKey(DriveThruKeys.onTheWay), findsNothing);
      expect(find.byKey(DriveThruKeys.arrived), findsNothing);
    });
  });
}
