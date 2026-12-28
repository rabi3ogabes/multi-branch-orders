import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:restaurant/src/alarm/alarm_overlay.dart';
import 'package:restaurant/src/alarm/alarm_providers.dart';
import 'package:restaurant/src/alarm/platform/alarm_sound.dart';
import 'package:restaurant/src/board/board_controller.dart';
import 'package:ui_kit/ui_kit.dart';

import '../board/fixtures.dart';
import '../support/translations.dart';

class _Board extends BoardController {
  _Board(this.entry);

  final BoardEntry entry;

  @override
  BoardState build() => BoardState(entries: [entry]);
}

void main() {
  setUpAll(loadEnglishStrings);

  testWidgets('the ringing card counts the waiting time every second', (tester) async {
    tester.view.physicalSize = const Size(1000, 1600);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);

    // Placed 90 seconds ago, on a tablet whose clock is 5 minutes behind.
    var now = t0.add(const Duration(seconds: 90)).subtract(const Duration(minutes: 5));
    final order = testOrder('AAA111', placedAt: t0, sincePlacedSec: 90);
    final board = _Board(BoardEntry(order: order, receivedAt: now));
    final alarm = AlarmController(sound: SilentAlarmSound())..sync([order]);

    final semantics = tester.ensureSemantics();
    // The overlay as the shell uses it: the board's own clock is below it.
    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          boardControllerProvider.overrideWith(() => board),
          alarmControllerProvider.overrideWithValue(alarm),
        ],
        child: MaterialApp(
          theme: AppTheme.light(BrandColors.company, useGoogleFonts: false),
          home: Scaffold(body: AlarmOverlay(clock: () => now, child: const SizedBox.expand())),
        ),
      ),
    );
    expect(find.text('Waiting 01:30'), findsOneWidget);
    String readOut() => tester.getSemantics(find.text('AAA111')).label;
    final announced = readOut();
    expect(announced, contains('AAA111'));

    for (final expected in ['Waiting 01:31', 'Waiting 01:32']) {
      now = now.add(const Duration(seconds: 1));
      await tester.pump(const Duration(seconds: 1));
      expect(find.text(expected), findsOneWidget);
    }
    expect(readOut(), announced, reason: 'a tick never reads the whole order out again');
    semantics.dispose();
  });
}
