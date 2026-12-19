import 'package:customer/src/storefront/feature_kit.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:ui_kit/ui_kit.dart';

import '../support/translations.dart';

Future<void> _pump(WidgetTester tester, Widget child, {bool still = false}) async {
  loadEnglishStrings();
  AppHaptics.enabled = false;
  await tester.pumpWidget(
    MaterialApp(
      theme: AppTheme.light(BrandColors.company, useGoogleFonts: false, fresh: true),
      home: MediaQuery(
        data: MediaQueryData(disableAnimations: still),
        child: Scaffold(body: Center(child: child)),
      ),
    ),
  );
}

double _opacity(WidgetTester tester) =>
    tester
        .widget<FadeTransition>(
          find.descendant(of: find.byType(StaggerIn), matching: find.byType(FadeTransition)).first,
        )
        .opacity
        .value;

void main() {
  testWidgets('StaggerIn fades in on first build', (tester) async {
    await _pump(tester, const StaggerIn(index: 2, child: Text('card')));
    expect(_opacity(tester), 0);
    await tester.pump(const Duration(milliseconds: 1000));
    expect(_opacity(tester), 1);
  });

  testWidgets('StaggerIn shows at once with reduced motion', (tester) async {
    await _pump(tester, const StaggerIn(index: 4, child: Text('card')), still: true);
    expect(_opacity(tester), 1);
    expect(find.text('card'), findsOneWidget);
  });

  testWidgets('QtyStepper steps within its bounds, and the minus turns into a bin at 1', (tester) async {
    final changes = <int>[];
    await _pump(tester, QtyStepper(value: 1, min: 0, max: 2, onChanged: changes.add));
    expect(find.byIcon(Icons.delete_outline_rounded), findsOneWidget);
    expect(find.byTooltip('Increase'), findsOneWidget);

    await tester.tap(find.byIcon(Icons.add_rounded));
    await tester.tap(find.byIcon(Icons.delete_outline_rounded));
    await tester.pump();
    expect(changes, [2, 0]);

    // At the maximum the plus does nothing.
    changes.clear();
    await _pump(tester, QtyStepper(value: 2, max: 2, onChanged: changes.add));
    expect(find.byIcon(Icons.remove_rounded), findsOneWidget);
    await tester.tap(find.byIcon(Icons.add_rounded));
    await tester.pump();
    expect(changes, isEmpty);
  });

  testWidgets('FreshPill is a 44 pt target that reports its selection', (tester) async {
    var taps = 0;
    await _pump(tester, FreshPill(selected: true, onTap: () => taps++, child: const Text('Burgers')));
    expect(tester.getSize(find.byType(FreshPill)).height, greaterThanOrEqualTo(44));
    await tester.tap(find.text('Burgers'));
    await tester.pump();
    expect(taps, 1);
  });
}
