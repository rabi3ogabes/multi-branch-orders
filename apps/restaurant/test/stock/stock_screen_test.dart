import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:restaurant/src/data/models.dart';
import 'package:restaurant/src/offline/action_queue.dart';
import 'package:restaurant/src/offline/offline_providers.dart';
import 'package:restaurant/src/offline/pending_action.dart';
import 'package:restaurant/src/realtime/branch_event.dart';
import 'package:restaurant/src/realtime/branch_feed.dart';
import 'package:restaurant/src/session/session_controller.dart';
import 'package:restaurant/src/stock/stock_controller.dart';
import 'package:restaurant/src/stock/stock_screen.dart';
import 'package:ui_kit/ui_kit.dart';

import 'stock_fixtures.dart';

void main() {
  late StreamController<BranchEvent> events;

  setUp(() {
    AppHaptics.enabled = false;
    events = StreamController<BranchEvent>.broadcast();
  });

  tearDown(() async {
    AppHaptics.enabled = true;
    await events.close();
  });

  Future<FakeStockGateway> pumpStock(WidgetTester tester) async {
    final gateway = FakeStockGateway(arabicMenu(), autoRespond: true);
    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          currentBranchProvider.overrideWithValue(fixtureBranch),
          stockGatewayProvider.overrideWithValue(gateway),
          branchEventsProvider.overrideWith((ref) => events.stream),
          actionQueueEventsProvider.overrideWith((ref) => const Stream<QueueEvent>.empty()),
          pendingActionsProvider.overrideWithValue(const <PendingAction>[]),
        ],
        child: MaterialApp(
          theme: AppTheme.dark(BrandColors.company, arabic: true, useGoogleFonts: false),
          home: const Directionality(
            textDirection: TextDirection.rtl,
            child: Scaffold(body: StockScreen()),
          ),
        ),
      ),
    );
    // Let the first load land, then finish any entrance animation.
    await tester.pump();
    await tester.pump();
    await tester.pumpAndSettle();
    return gateway;
  }

  Finder switchFor(StockItemType type, int id) => find.byKey(ValueKey('stock-switch-${type.wire}-$id'));

  testWidgets('lists the Arabic menu right to left', (tester) async {
    await pumpStock(tester);

    final burgerName = find.text('برجر كلاسيك');
    expect(burgerName, findsOneWidget);
    expect(find.text('دجاج مقرمش'), findsOneWidget);
    expect(Directionality.of(tester.element(burgerName)), TextDirection.rtl);

    // RTL: the switch sits at the start of the reading order, on the left.
    final burgerSwitch = switchFor(StockItemType.product, 10);
    expect(tester.getCenter(burgerSwitch).dx, lessThan(tester.getCenter(burgerName).dx));
    expect(tester.widget<Switch>(burgerSwitch).value, isTrue);
    expect(tester.widget<Switch>(switchFor(StockItemType.product, 11)).value, isFalse);

    // Options stay folded until asked for.
    expect(find.text('جُبْنَة'), findsNothing);
  });

  testWidgets('search ignores tashkeel and reveals matching options', (tester) async {
    await pumpStock(tester);

    await tester.enterText(find.byKey(const ValueKey('stock-search')), 'جبنه');
    await tester.pumpAndSettle();

    expect(find.text('جُبْنَة'), findsOneWidget);
    expect(find.text('دجاج مقرمش'), findsNothing);
    expect(find.text('Iced Latte'), findsNothing);

    await tester.enterText(find.byKey(const ValueKey('stock-search')), '');
    await tester.pumpAndSettle();
    expect(find.text('Iced Latte'), findsOneWidget);
  });

  testWidgets('sold out only narrows the list', (tester) async {
    await pumpStock(tester);

    await tester.tap(find.byKey(const ValueKey('stock-sold-out-only')));
    await tester.pumpAndSettle();

    expect(find.text('Iced Latte'), findsNothing);
    expect(find.text('دجاج مقرمش'), findsOneWidget);
    // The burger is listed for its sold-out option, shown without a tap.
    expect(find.text('بصل مقرمش'), findsOneWidget);
  });

  testWidgets('switching off asks until when, then turns the item off', (tester) async {
    final gateway = await pumpStock(tester);

    await tester.tap(switchFor(StockItemType.product, 10));
    await tester.pumpAndSettle();
    expect(find.byKey(const ValueKey('stock-until-tomorrow')), findsOneWidget);

    await tester.tap(find.byKey(const ValueKey('stock-until-tomorrow')));
    await tester.pumpAndSettle();

    expect(gateway.calls.single.available, isFalse);
    expect(gateway.calls.single.until, StockUntil.tomorrow);
    expect(tester.widget<Switch>(switchFor(StockItemType.product, 10)).value, isFalse);
  });

  testWidgets('dismissing the choice keeps the item on', (tester) async {
    final gateway = await pumpStock(tester);

    await tester.tap(switchFor(StockItemType.product, 10));
    await tester.pumpAndSettle();
    await tester.tapAt(const Offset(10, 10));
    await tester.pumpAndSettle();

    expect(gateway.calls, isEmpty);
    expect(tester.widget<Switch>(switchFor(StockItemType.product, 10)).value, isTrue);
  });

  testWidgets('switching on is immediate', (tester) async {
    final gateway = await pumpStock(tester);

    await tester.tap(switchFor(StockItemType.product, 11));
    await tester.pumpAndSettle();

    expect(find.byKey(const ValueKey('stock-until-tomorrow')), findsNothing);
    expect(gateway.calls.single.available, isTrue);
    expect(tester.widget<Switch>(switchFor(StockItemType.product, 11)).value, isTrue);
  });
}
