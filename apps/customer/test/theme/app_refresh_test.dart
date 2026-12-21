import 'dart:async';

import 'package:customer/src/data/models.dart';
import 'package:customer/src/shared/app_refresh.dart';
import 'package:customer/src/theme/store_theme_controller.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:ui_kit/ui_kit.dart';

/// Pumps a long list under [AppRefresh], with `GET /app-theme` answering
/// [theme] (null: it could not be loaded).
Future<void> _pump(
  WidgetTester tester, {
  required StoreTheme? theme,
  required RefreshCallback onRefresh,
}) async {
  await tester.pumpWidget(
    ProviderScope(
      overrides: [storeThemeProvider.overrideWith((ref) async => theme)],
      child: MaterialApp(
        home: Scaffold(
          body: AppRefresh(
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
  );
  // Let the theme future resolve.
  await tester.pump();
}

StoreTheme _theme({required bool branded}) => StoreTheme(
  key: 'default',
  primary: '#8A1538',
  accent: '#D4A24E',
  brandedRefresh: branded,
);

void main() {
  setUp(() => AppHaptics.enabled = false);

  test('reads the admin switch from /app-theme, on when it is missing', () {
    expect(StoreTheme.fromJson(const {'key': 'default', 'branded_refresh': false}).brandedRefresh, isFalse);
    expect(StoreTheme.fromJson(const {'key': 'default', 'branded_refresh': true}).brandedRefresh, isTrue);
    expect(StoreTheme.fromJson(const {'key': 'default'}).brandedRefresh, isTrue);
  });

  testWidgets('switched on: pulling shows the Sufra mark and refreshes', (tester) async {
    final done = Completer<void>();
    var calls = 0;
    await _pump(
      tester,
      theme: _theme(branded: true),
      onRefresh: () {
        calls++;
        return done.future;
      },
    );
    expect(find.byType(SufraRefreshIndicator), findsOneWidget);
    expect(find.byType(RefreshIndicator), findsNothing);

    await tester.fling(find.text('Row 1'), const Offset(0, 300), 1000);
    await tester.pump();
    expect(calls, 1);
    expect(
      find.descendant(of: find.byType(SufraRefreshIndicator), matching: find.byType(CustomPaint)),
      findsWidgets,
    );
    expect(find.byType(RefreshProgressIndicator), findsNothing);

    done.complete();
    await tester.pumpAndSettle();
  });

  testWidgets('switched off: the standard spinner, and the page still refreshes', (
    tester,
  ) async {
    final done = Completer<void>();
    var calls = 0;
    await _pump(
      tester,
      theme: _theme(branded: false),
      onRefresh: () {
        calls++;
        return done.future;
      },
    );
    expect(find.byType(RefreshIndicator), findsOneWidget);
    expect(find.byType(SufraRefreshIndicator), findsNothing);

    await tester.fling(find.text('Row 1'), const Offset(0, 300), 1000);
    await tester.pump();
    await tester.pump(const Duration(seconds: 1));
    expect(calls, 1);
    expect(find.byType(RefreshProgressIndicator), findsOneWidget);

    done.complete();
    await tester.pumpAndSettle();
  });

  testWidgets('on by default when the theme could not be loaded', (tester) async {
    await _pump(tester, theme: null, onRefresh: () async {});
    expect(find.byType(SufraRefreshIndicator), findsOneWidget);
    expect(find.byType(RefreshIndicator), findsNothing);
  });
}
