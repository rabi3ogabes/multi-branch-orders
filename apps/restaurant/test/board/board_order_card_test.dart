import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:restaurant/src/board/board_order_card.dart';
import 'package:restaurant/src/board/board_state.dart';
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
}
