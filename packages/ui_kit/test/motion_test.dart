import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:ui_kit/ui_kit.dart';

import 'helpers.dart';

void main() {
  group('Motion', () {
    test('windows clamp and springs land on 1', () {
      expect(Motion.span(0, 1, 2), 0);
      expect(Motion.span(3, 1, 2), 1);
      expect(Motion.span(1.5, 1, 2, Curves.linear), 0.5);
      expect(Motion.springIn(0.5, 1, 2), 0);
      expect(Motion.springIn(2.5, 1, 2), 1);
      expect(Motion.spring(1), 1);
      // It overshoots on the way.
      expect(List.generate(20, (i) => Motion.spring(i / 20)).any((v) => v > 1), isTrue);
      expect(Motion.ring(-1), 0);
      expect(Motion.ring(0), 1);
      expect(Motion.ring(5).abs(), lessThan(0.001));
      expect(Motion.bezier(Offset.zero, const Offset(5, -10), const Offset(10, 0), 1), const Offset(10, 0));
    });

    testWidgets('mirrors horizontal paths in right-to-left text', (tester) async {
      late double ltr;
      late double rtl;
      await tester.pumpWidget(wrap(Builder(builder: (context) {
        ltr = Motion.dir(context);
        return const SizedBox();
      })));
      await tester.pumpWidget(wrap(
        Builder(builder: (context) {
          rtl = Motion.dir(context);
          return const SizedBox();
        }),
        direction: TextDirection.rtl,
      ));
      expect(ltr, 1);
      expect(rtl, -1);
    });
  });

  group('OdometerText', () {
    testWidgets('rolls to the new value and rests as one plain label', (tester) async {
      await tester.pumpWidget(wrap(const OdometerText('QAR 9.00')));
      expect(find.text('QAR 9.00'), findsOneWidget);

      await tester.pumpWidget(wrap(const OdometerText('QAR 12.50')));
      await tester.pump(const Duration(milliseconds: 100));
      // Mid-roll it still reads as the final value.
      expect(find.bySemanticsLabel('QAR 12.50'), findsOneWidget);
      await tester.pumpAndSettle();
      expect(find.text('QAR 12.50'), findsOneWidget);
      expect(find.text('QAR 9.00'), findsNothing);
      expect(tester.takeException(), isNull);
    });

    testWidgets('a changed label around the number rolls as a whole', (tester) async {
      await tester.pumpWidget(wrap(const OdometerText('12 min')));
      await tester.pumpWidget(wrap(const OdometerText('Arriving now')));
      await tester.pumpAndSettle();
      expect(find.text('Arriving now'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });

    testWidgets('reduced motion swaps the text at once', (tester) async {
      Widget still(String text) => wrap(
        Builder(
          builder: (context) => MediaQuery(
            data: MediaQuery.of(context).copyWith(disableAnimations: true),
            child: OdometerText(text),
          ),
        ),
      );
      await tester.pumpWidget(still('7 min'));
      await tester.pumpWidget(still('6 min'));
      expect(find.text('6 min'), findsOneWidget);
      expect(tester.hasRunningAnimations, isFalse);
    });
  });

  testWidgets('a resting sheen leaves its child alone', (tester) async {
    await tester.pumpWidget(wrap(const Sheen(progress: 0, child: Text('Faster'))));
    expect(find.byType(ShaderMask), findsNothing);
    await tester.pumpWidget(wrap(const Sheen(progress: 0.5, child: Text('Faster'))));
    expect(find.byType(ShaderMask), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('an arc flight lands and leaves the overlay', (tester) async {
    late BuildContext anchor;
    await tester.pumpWidget(wrap(Builder(builder: (context) {
      anchor = context;
      return const SizedBox(width: 10, height: 10);
    })));
    var landed = false;
    final flight = ArcFlight.fly(
      anchor,
      from: const Rect.fromLTWH(0, 0, 40, 40),
      to: const Rect.fromLTWH(200, 300, 16, 16),
      spins: 1,
      child: const ColoredBox(key: ValueKey('flying'), color: Colors.red),
    );
    unawaitedLanding(flight, () => landed = true);
    await tester.pump();
    expect(find.byKey(const ValueKey('flying')), findsOneWidget);
    await tester.pumpAndSettle();
    expect(find.byKey(const ValueKey('flying')), findsNothing);
    expect(landed, isTrue);
  });

  testWidgets('the total bar rests its total as one label after it changes', (tester) async {
    Widget bar(String total) => wrap(SizedBox(width: 340, child: FloatingTotalBar(label: 'Cart', total: total, count: 1, onTap: () {})));
    await tester.pumpWidget(bar('QAR 18.00'));
    await tester.pumpWidget(bar('QAR 31.00'));
    await tester.pumpAndSettle();
    expect(find.text('QAR 31.00'), findsOneWidget);
    expect(find.bySemanticsLabel('Cart QAR 31.00'), findsOneWidget);
  });
}

/// Marks [flight] as landed through [onLanded] without awaiting it inside
/// the fake clock.
void unawaitedLanding(Future<void> flight, VoidCallback onLanded) {
  flight.then((_) => onLanded()).ignore();
}
