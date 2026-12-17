import 'package:driver/src/data/models.dart';
import 'package:driver/src/earnings/cash_screen.dart';
import 'package:driver/src/earnings/earnings_providers.dart';
import 'package:driver/src/earnings/earnings_screen.dart';
import 'package:driver/src/earnings/shift_history_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:ui_kit/ui_kit.dart';

import '../trip/trip_fixtures.dart';

Widget _app(FeatureHarness harness, Widget home) => UncontrolledProviderScope(
  container: harness.container,
  child: MaterialApp(
    theme: AppTheme.dark(BrandColors.company, useGoogleFonts: false),
    home: home,
  ),
);

void _phone(WidgetTester tester) {
  tester.view
    ..physicalSize = const Size(1080, 2600)
    ..devicePixelRatio = 1;
  addTearDown(tester.view.reset);
}

void main() {
  setUp(() => AppHaptics.enabled = false);

  group('earnings providers', () {
    test('shift history pages until the last page', () async {
      final harness = FeatureHarness();
      addTearDown(harness.dispose);
      harness.container.listen(shiftHistoryProvider, (_, _) {});
      await harness.settle();

      final controller = harness.container.read(shiftHistoryProvider.notifier);
      expect(harness.container.read(shiftHistoryProvider).items, hasLength(1));
      expect(harness.container.read(shiftHistoryProvider).hasMore, isTrue);

      await controller.loadMore();
      await controller.loadMore();

      final state = harness.container.read(shiftHistoryProvider);
      expect(harness.api.shiftPages, [1, 2]);
      expect(state.items, hasLength(2));
      expect(state.hasMore, isFalse);
    });

    test('the period switch picks which earnings load', () async {
      final harness = FeatureHarness();
      addTearDown(harness.dispose);
      final container = harness.container;
      expect(container.read(earningsPeriodProvider), EarningsPeriod.today);

      container.read(earningsPeriodProvider.notifier).choose(EarningsPeriod.week);
      final week = await container.read(earningsProvider(EarningsPeriod.week).future);

      expect(container.read(earningsPeriodProvider), EarningsPeriod.week);
      expect(week.period, EarningsPeriod.week);
    });
  });

  group('earnings screens', () {
    testWidgets('EarningsScreen shows the total, breakdown and cash', (tester) async {
      _phone(tester);
      final harness = FeatureHarness();
      await tester.pumpWidget(_app(harness, const EarningsScreen()));
      await tester.pump();
      await tester.pump();

      expect(find.byKey(EarningsKeys.period), findsOneWidget);
      expect(find.byKey(EarningsKeys.total), findsOneWidget);
      expect(find.byKey(EarningsKeys.cash), findsOneWidget);
      expect(find.text('driver.earnings.type.peak_bonus'), findsOneWidget);
      expect(tester.takeException(), isNull);

      await tester.pumpWidget(const SizedBox());
      await harness.dispose();
    });

    testWidgets('CashScreen lists the ledger', (tester) async {
      _phone(tester);
      final harness = FeatureHarness();
      await tester.pumpWidget(_app(harness, const CashScreen()));
      await tester.pump();
      await tester.pump();

      expect(find.text('driver.cash.type.cod_collected'), findsOneWidget);
      expect(find.text('driver.cash.type.handed_in'), findsOneWidget);
      expect(tester.takeException(), isNull);

      await tester.pumpWidget(const SizedBox());
      await harness.dispose();
    });

    testWidgets('ShiftHistoryScreen shows the first page', (tester) async {
      _phone(tester);
      final harness = FeatureHarness();
      await tester.pumpWidget(_app(harness, const ShiftHistoryScreen()));
      await tester.pump();
      await tester.pump();

      expect(find.text('driver.shifts.reconciled'), findsOneWidget);
      expect(tester.takeException(), isNull);

      await tester.pumpWidget(const SizedBox());
      await harness.dispose();
    });
  });
}
