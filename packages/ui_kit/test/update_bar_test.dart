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
              UpdateBar(
                visible: visible,
                title: 'New version 1.0.95',
                message: 'Update when things are quiet.',
                updateLabel: 'Update',
                laterLabel: 'Later',
                onUpdate: () => taps.add('update'),
                onLater: () => taps.add('later'),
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

  testWidgets('offers the update and a way to put it off', (tester) async {
    final taps = await pumpBar(tester, width: 1024);
    expect(find.text('New version 1.0.95'), findsOneWidget);
    expect(find.text('Update when things are quiet.'), findsOneWidget);

    await tester.tap(find.text('Update'));
    await tester.tap(find.byIcon(Icons.close_rounded));
    expect(taps, ['update', 'later']);
  });

  testWidgets('takes no room while there is nothing to offer', (tester) async {
    await pumpBar(tester, width: 1024, visible: false);
    expect(find.text('Update'), findsNothing);
    expect(tester.getSize(find.byType(UpdateBar)).height, 0);
  });

  for (final direction in TextDirection.values) {
    testWidgets('fits a small phone with very large text, ${direction.name}', (tester) async {
      final taps = await pumpBar(tester, width: 320, direction: direction, textScale: 2);
      expect(tester.takeException(), isNull);
      expect(find.text('Update when things are quiet.'), findsNothing);

      await tester.tap(find.text('Update'));
      expect(taps, ['update']);
      final close = tester.getSize(
        find.ancestor(of: find.byIcon(Icons.close_rounded), matching: find.byType(IconButton)),
      );
      expect(close.shortestSide, greaterThanOrEqualTo(48));
    });
  }
}
