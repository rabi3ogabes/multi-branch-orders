import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:restaurant/src/alarm/alarm_overlay.dart';
import 'package:restaurant/src/alarm/alarm_providers.dart';
import 'package:restaurant/src/alarm/platform/alarm_sound.dart';
import 'package:restaurant/src/board/board_controller.dart';
import 'package:restaurant/src/data/models.dart';
import 'package:restaurant/src/offline/action_runner.dart';
import 'package:ui_kit/ui_kit.dart';

import '../board/fixtures.dart';

/// A board on weak Wi-Fi: the server's answers never come.
class _SlowBoard extends BoardController {
  final List<String> accepted = [];

  @override
  BoardState build() => const BoardState();

  @override
  Future<ActionOutcome<Order>> setStatus(
    Order order,
    OrderStatus status, {
    String? reason,
    int? prepMinutes,
  }) {
    if (status == OrderStatus.accepted) accepted.add(order.code);
    return Completer<ActionOutcome<Order>>().future;
  }
}

// Without the EasyLocalization widget `.tr()` shows the keys.
// The label fades in and out with the spinner: two of it for a moment.
final Finder _accept = find.text('restaurant.accept.confirm').first;

void main() {
  setUp(() => AppHaptics.enabled = false);
  tearDown(() => AppHaptics.enabled = true);

  testWidgets('a slow accept never holds up the next order, a double tap never takes it', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(1000, 1600);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);

    final board = _SlowBoard();
    final alarm = AlarmController(sound: SilentAlarmSound())
      ..sync([
        testOrder('AAA111', placedAt: t0),
        testOrder('BBB222', placedAt: t0.add(const Duration(minutes: 1))),
      ]);
    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          boardControllerProvider.overrideWith(() => board),
          alarmControllerProvider.overrideWithValue(alarm),
        ],
        child: MaterialApp(
          theme: AppTheme.light(BrandColors.company, useGoogleFonts: false),
          home: const Scaffold(body: AlarmOverlay(child: SizedBox.expand())),
        ),
      ),
    );
    await tester.pump(const Duration(milliseconds: 600));
    expect(find.text('AAA111'), findsOneWidget, reason: 'it waited longest');

    await tester.tap(_accept);
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 50));
    expect(board.accepted, ['AAA111']);
    expect(find.text('BBB222'), findsOneWidget);

    // The second tap of a double tap lands on the card that just came up.
    await tester.tap(_accept);
    await tester.pump(const Duration(milliseconds: 600));
    expect(board.accepted, ['AAA111']);

    // A real tap works, though the first answer is still on its way.
    await tester.tap(_accept);
    await tester.pump();
    expect(board.accepted, ['AAA111', 'BBB222']);
  });
}
