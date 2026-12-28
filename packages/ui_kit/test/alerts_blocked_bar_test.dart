import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:ui_kit/ui_kit.dart';

void main() {
  setUp(() => AppHaptics.enabled = false);

  Future<List<String>> pumpBar(
    WidgetTester tester, {
    required double width,
    bool visible = true,
    TextDirection direction = TextDirection.ltr,
    double textScale = 1,
  }) async {
    final taps = <String>[];
    tester.view.devicePixelRatio = 1;
    tester.view.physicalSize = Size(width, 800);
    addTearDown(tester.view.reset);
    await tester.pumpWidget(
      MaterialApp(
        theme: AppTheme.light(BrandColors.company, useGoogleFonts: false),
        builder: (context, child) => MediaQuery(
          data: MediaQuery.of(context).copyWith(textScaler: TextScaler.linear(textScale)),
          child: Directionality(textDirection: direction, child: child!),
        ),
        home: Scaffold(
          body: Column(
            children: [
              AlertsBlockedBar(
                visible: visible,
                title: 'Notifications are blocked',
                message: 'New orders will not ring.',
                actionLabel: 'Settings',
                onAction: () => taps.add('settings'),
              ),
              const Expanded(child: Text('Board')),
            ],
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();
    return taps;
  }

  testWidgets('says what is blocked and opens the settings', (tester) async {
    final taps = await pumpBar(tester, width: 1024);
    expect(find.text('Notifications are blocked'), findsOneWidget);
    expect(find.text('New orders will not ring.'), findsOneWidget);

    await tester.tap(find.text('Settings'));
    expect(taps, ['settings']);
  });

  testWidgets('takes no room while notifications are allowed', (tester) async {
    await pumpBar(tester, width: 1024, visible: false);
    expect(find.text('Settings'), findsNothing);
    expect(tester.getSize(find.byType(AlertsBlockedBar)).height, 0);
  });

  for (final direction in TextDirection.values) {
    testWidgets('fits a small phone with very large text, ${direction.name}', (tester) async {
      final taps = await pumpBar(tester, width: 320, direction: direction, textScale: 2);
      expect(tester.takeException(), isNull);
      expect(find.text('New orders will not ring.'), findsNothing);

      await tester.tap(find.text('Settings'));
      expect(taps, ['settings']);
    });
  }
}
