import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:restaurant/src/accept/accept_row.dart';
import 'package:restaurant/src/accept/cancel_sheet.dart';
import 'package:restaurant/src/board/order_next_step.dart';
import 'package:restaurant/src/data/models.dart';
import 'package:ui_kit/ui_kit.dart';

import 'fixtures.dart';

Widget _host(Widget child, {TextDirection direction = TextDirection.ltr}) {
  return MaterialApp(
    theme: AppTheme.dark(BrandColors.company, useGoogleFonts: false),
    home: Directionality(
      textDirection: direction,
      child: Scaffold(
        body: SingleChildScrollView(
          padding: const EdgeInsets.all(16),
          child: SizedBox(width: 420, child: child),
        ),
      ),
    ),
  );
}

/// What the panel asked for, in order.
class _Calls {
  final List<String> log = [];

  OrderNextStep panel(Order order, {bool busy = false, bool withTime = false}) => OrderNextStep(
    order: order,
    busy: busy,
    onAccept: () => log.add('accept'),
    onAcceptWithTime: withTime ? () => log.add('time') : null,
    onReject: () => log.add('reject'),
    onAdvance: (next) => log.add('advance:${next.wire}'),
    onCancel: () => log.add('cancel'),
  );
}

void main() {
  setUp(() => AppHaptics.enabled = false);

  testWidgets('a new order offers accept and reject, not cancel', (tester) async {
    final calls = _Calls();
    await tester.pumpWidget(_host(calls.panel(testOrder('NEW001'))));

    expect(find.byKey(OrderNextStep.acceptKey), findsOneWidget);
    expect(find.byKey(OrderNextStep.rejectKey), findsOneWidget);
    expect(find.byKey(OrderNextStep.advanceKey), findsNothing);
    expect(find.byKey(OrderNextStep.cancelKey), findsNothing);

    await tester.tap(find.byKey(OrderNextStep.acceptKey));
    await tester.tap(find.byKey(OrderNextStep.rejectKey));
    expect(calls.log, ['accept', 'reject']);
  });

  testWidgets('accept is one tap; the prep time beside it opens the picker', (tester) async {
    final calls = _Calls();
    await tester.pumpWidget(_host(calls.panel(testOrder('NEW002'), withTime: true)));

    expect(find.byKey(AcceptRow.timeKey), findsOneWidget);
    await tester.tap(find.byKey(AcceptRow.timeKey));
    await tester.tap(find.byKey(OrderNextStep.acceptKey));
    expect(calls.log, ['time', 'accept']);
    expect(tester.takeException(), isNull);
  });

  testWidgets('each kitchen status offers its one step on, and cancel', (tester) async {
    final steps = <(OrderStatus, OrderType, String)>[
      (OrderStatus.accepted, OrderType.pickup, 'advance:preparing'),
      (OrderStatus.preparing, OrderType.delivery, 'advance:ready'),
      (OrderStatus.ready, OrderType.pickup, 'advance:delivered'),
      (OrderStatus.ready, OrderType.driveThru, 'advance:delivered'),
    ];
    for (final (status, type, expected) in steps) {
      final calls = _Calls();
      await tester.pumpWidget(
        _host(calls.panel(testOrder('STEP01', status: status, type: type))),
      );

      expect(find.byKey(OrderNextStep.acceptKey), findsNothing, reason: status.wire);
      await tester.tap(find.byKey(OrderNextStep.advanceKey));
      await tester.tap(find.byKey(OrderNextStep.cancelKey));
      expect(calls.log, [expected, 'cancel'], reason: '${status.wire} ${type.wire}');
    }
  });

  testWidgets('a drive-thru order is handed to the car, a pickup over the counter', (
    tester,
  ) async {
    final calls = _Calls();
    final car = testOrder('CAR001', status: OrderStatus.ready, type: OrderType.driveThru);
    await tester.pumpWidget(_host(calls.panel(car)));
    expect(find.text('restaurant.drive_thru.hand_to_car'), findsOneWidget);

    final counter = testOrder('CNT001', status: OrderStatus.ready);
    await tester.pumpWidget(_host(calls.panel(counter)));
    expect(find.text('restaurant.board.actions.handed_over'), findsOneWidget);
  });

  testWidgets('a ready delivery order waits for its driver: cancel only', (tester) async {
    final calls = _Calls();
    final order = testOrder('DLV001', status: OrderStatus.ready, type: OrderType.delivery);
    await tester.pumpWidget(_host(calls.panel(order)));

    expect(find.byKey(OrderNextStep.advanceKey), findsNothing);
    expect(find.byKey(OrderNextStep.cancelKey), findsOneWidget);
  });

  testWidgets('nothing to press once a driver has it or the order is over', (tester) async {
    for (final status in [
      OrderStatus.driverAssigned,
      OrderStatus.onTheWay,
      OrderStatus.delivered,
      OrderStatus.cancelledByBranch,
    ]) {
      final order = testOrder('DONE01', status: status, type: OrderType.delivery);
      expect(OrderNextStep.hasStep(order), isFalse, reason: status.wire);
      await tester.pumpWidget(_host(_Calls().panel(order)));
      expect(find.text('restaurant.board.next_step'), findsNothing, reason: status.wire);
    }
  });

  testWidgets('buttons wait while a move is on its way', (tester) async {
    final calls = _Calls();
    final order = testOrder('BUSY01', status: OrderStatus.preparing);
    await tester.pumpWidget(_host(calls.panel(order, busy: true)));

    await tester.tap(find.byKey(OrderNextStep.advanceKey), warnIfMissed: false);
    await tester.tap(find.byKey(OrderNextStep.cancelKey), warnIfMissed: false);
    expect(calls.log, isEmpty);
  });

  testWidgets('reads right to left', (tester) async {
    final calls = _Calls();
    await tester.pumpWidget(
      _host(calls.panel(testOrder('RTL001')), direction: TextDirection.rtl),
    );
    final acceptX = tester.getCenter(find.byKey(OrderNextStep.acceptKey)).dx;
    final rejectX = tester.getCenter(find.byKey(OrderNextStep.rejectKey)).dx;
    // Reject comes first in reading order: on the right in Arabic.
    expect(rejectX, greaterThan(acceptX));
  });

  testWidgets('cancelling needs a reason, and returns it', (tester) async {
    CancelReason? picked;
    var closed = false;
    await tester.pumpWidget(
      _host(
        Builder(
          builder: (context) => TextButton(
            onPressed: () async {
              final order = testOrder('CXL001', status: OrderStatus.accepted);
              picked = await showCancelSheet(context, order);
              closed = true;
            },
            child: const Text('open'),
          ),
        ),
      ),
    );
    await tester.tap(find.text('open'));
    await tester.pumpAndSettle();

    // No reason yet: the confirm does nothing.
    await tester.tap(find.byKey(CancelSheet.confirmKey), warnIfMissed: false);
    await tester.pumpAndSettle();
    expect(closed, isFalse);

    await tester.tap(find.text('restaurant.cancel_reasons.too_busy'));
    await tester.pump();
    await tester.tap(find.byKey(CancelSheet.confirmKey));
    await tester.pumpAndSettle();
    expect(closed, isTrue);
    expect(picked, CancelReason.tooBusy);
  });

  test('cancel reasons match what the server accepts', () {
    expect(
      CancelReason.values.map((r) => r.wire),
      ['out_of_stock', 'too_busy', 'closed', 'customer_unreachable', 'other'],
    );
  });
}
