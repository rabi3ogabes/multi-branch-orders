import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:ui_kit/ui_kit.dart';

Widget _page({
  required RefreshCallback onRefresh,
  TextDirection direction = TextDirection.ltr,
  bool reducedMotion = false,
  Brightness brightness = Brightness.light,
}) {
  return MaterialApp(
    theme: brightness == Brightness.light
        ? AppTheme.light(BrandColors.company, useGoogleFonts: false)
        : AppTheme.dark(BrandColors.company, useGoogleFonts: false),
    home: Builder(
      builder: (context) => MediaQuery(
        data: MediaQuery.of(context).copyWith(disableAnimations: reducedMotion),
        child: Directionality(
          textDirection: direction,
          child: Scaffold(
            body: SufraRefreshIndicator(
              onRefresh: onRefresh,
              child: ListView(
                children: [
                  for (var i = 0; i < 30; i++) SizedBox(height: 60, child: Text('Row $i')),
                ],
              ),
            ),
          ),
        ),
      ),
    ),
  );
}

/// The disc only exists while the mark is on screen.
Finder _disc() =>
    find.descendant(of: find.byType(SufraRefreshIndicator), matching: find.byType(Positioned));

void main() {
  setUp(() => AppHaptics.enabled = false);

  testWidgets('a long pull draws the mark in, loops while refreshing, then leaves', (
    tester,
  ) async {
    final done = Completer<void>();
    var calls = 0;
    await tester.pumpWidget(
      _page(
        onRefresh: () {
          calls++;
          return done.future;
        },
      ),
    );
    expect(_disc(), findsNothing);

    await tester.fling(find.text('Row 1'), const Offset(0, 300), 1000);
    await tester.pump();
    expect(calls, 1);
    expect(_disc(), findsOneWidget);

    // Still looping while the page loads.
    await tester.pump(const Duration(seconds: 2));
    expect(_disc(), findsOneWidget);

    done.complete();
    await tester.pumpAndSettle();
    expect(_disc(), findsNothing);
    expect(calls, 1);
  });

  testWidgets('a short pull springs back without refreshing', (tester) async {
    var calls = 0;
    await tester.pumpWidget(_page(onRefresh: () async {
      calls++;
    }));

    await tester.drag(find.text('Row 1'), const Offset(0, 60));
    await tester.pumpAndSettle();
    expect(calls, 0);
    expect(_disc(), findsNothing);
  });

  testWidgets('works in Arabic, in dark mode and under reduced motion', (tester) async {
    final done = Completer<void>();
    var calls = 0;
    await tester.pumpWidget(
      _page(
        direction: TextDirection.rtl,
        reducedMotion: true,
        brightness: Brightness.dark,
        onRefresh: () {
          calls++;
          return done.future;
        },
      ),
    );

    await tester.fling(find.text('Row 1'), const Offset(0, 300), 1000);
    await tester.pump();
    expect(calls, 1);
    expect(_disc(), findsOneWidget);
    expect(tester.takeException(), isNull);

    done.complete();
    await tester.pumpAndSettle();
    expect(_disc(), findsNothing);
  });

  testWidgets('a failed refresh still lets the mark go', (tester) async {
    await tester.pumpWidget(_page(onRefresh: () => Future<void>.error(StateError('offline'))));

    await tester.fling(find.text('Row 1'), const Offset(0, 300), 1000);
    await tester.pumpAndSettle();
    expect(_disc(), findsNothing);
    expect(tester.takeException(), isNull);
  });
}
