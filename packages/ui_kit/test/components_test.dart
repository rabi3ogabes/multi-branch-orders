import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:ui_kit/ui_kit.dart';

import 'helpers.dart';

void main() {
  setUp(() => AppHaptics.enabled = false);

  group('AppButton', () {
    testWidgets('calls onPressed when tapped', (tester) async {
      var taps = 0;
      await tester.pumpWidget(wrap(AppButton(label: 'Accept', onPressed: () => taps++)));
      await tester.tap(find.text('Accept'));
      expect(taps, 1);
    });

    testWidgets('shows a spinner and ignores taps while loading', (tester) async {
      var taps = 0;
      await tester.pumpWidget(
        wrap(AppButton(label: 'Accept', isLoading: true, onPressed: () => taps++)),
      );
      expect(find.byType(CircularProgressIndicator), findsOneWidget);
      await tester.tap(find.byType(AppButton), warnIfMissed: false);
      expect(taps, 0);
    });
  });

  group('SwipeToConfirm', () {
    Widget swipe({required VoidCallback onDone, TextDirection dir = TextDirection.ltr}) {
      return wrap(
        SizedBox(
          width: 320,
          child: SwipeToConfirm(
            label: 'Picked up',
            onConfirmed: () async => onDone(),
          ),
        ),
        direction: dir,
      );
    }

    testWidgets('confirms after a full swipe', (tester) async {
      var confirmed = false;
      await tester.pumpWidget(swipe(onDone: () => confirmed = true));
      await tester.drag(find.byType(SwipeToConfirm), const Offset(400, 0));
      await tester.pumpAndSettle();
      expect(confirmed, isTrue);
      expect(find.byIcon(Icons.check_rounded), findsOneWidget);
    });

    testWidgets('springs back after a short swipe', (tester) async {
      var confirmed = false;
      await tester.pumpWidget(swipe(onDone: () => confirmed = true));
      await tester.drag(find.byType(SwipeToConfirm), const Offset(60, 0));
      await tester.pumpAndSettle();
      expect(confirmed, isFalse);
    });

    testWidgets('swipes the other way in RTL', (tester) async {
      var confirmed = false;
      await tester.pumpWidget(swipe(onDone: () => confirmed = true, dir: TextDirection.rtl));
      await tester.drag(find.byType(SwipeToConfirm), const Offset(-400, 0));
      await tester.pumpAndSettle();
      expect(confirmed, isTrue);
    });
  });

  group('OrderCard', () {
    testWidgets('always shows customer notes', (tester) async {
      await tester.pumpWidget(
        wrap(
          const OrderCard(
            code: 'A-1042',
            itemsSummary: '2× Classic Burger',
            elapsed: Duration(minutes: 3),
            note: 'No onions please',
          ),
        ),
      );
      expect(find.text('No onions please'), findsOneWidget);
      expect(find.text('03:00'), findsOneWidget);
    });
  });

  group('CountdownRing', () {
    testWidgets('completes immediately when the window already passed', (tester) async {
      var completed = false;
      final now = DateTime.utc(2026, 1, 1, 12);
      await tester.pumpWidget(
        wrap(
          CountdownRing(
            total: const Duration(seconds: 30),
            startedAt: now.subtract(const Duration(seconds: 45)),
            clock: () => now,
            onCompleted: () => completed = true,
          ),
        ),
      );
      await tester.pump(); // onCompleted runs after the first frame.
      expect(completed, isTrue);
      expect(find.text('0'), findsOneWidget);
    });
  });

  group('States', () {
    testWidgets('ErrorState retry is wired', (tester) async {
      var retried = false;
      await tester.pumpWidget(
        wrap(
          ErrorState(
            title: 'No connection',
            retryLabel: 'Try again',
            onRetry: () => retried = true,
          ),
        ),
      );
      await tester.tap(find.text('Try again'));
      expect(retried, isTrue);
    });
  });
}
