import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:restaurant/src/alarm/notification_access.dart';
import 'package:ui_kit/ui_kit.dart';

class _FakeAccess extends NotificationAccess {
  _FakeAccess();

  bool blocked = true;
  int opened = 0;

  @override
  Future<bool> isBlocked() async => blocked;

  @override
  Future<void> openSettings() async {
    opened++;
  }
}

// Without the EasyLocalization widget `.tr()` shows the keys.
final Finder _title = find.text('restaurant.alarm.blocked_title');

void main() {
  setUp(() => AppHaptics.enabled = false);
  tearDown(() => AppHaptics.enabled = true);

  testWidgets('a red bar while the phone blocks notifications, gone once allowed', (tester) async {
    final access = _FakeAccess();
    await tester.pumpWidget(
      ProviderScope(
        overrides: [notificationAccessProvider.overrideWithValue(access)],
        child: MaterialApp(
          theme: AppTheme.light(BrandColors.company, useGoogleFonts: false),
          home: const Scaffold(body: Column(children: [NotificationsBlockedBar()])),
        ),
      ),
    );
    await tester.pumpAndSettle();
    expect(_title, findsNothing, reason: 'the permission question is not answered yet');

    // "Don't allow".
    final container = ProviderScope.containerOf(
      tester.element(find.byType(NotificationsBlockedBar)),
    );
    unawaited(container.read(notificationsBlockedProvider.notifier).check());
    await tester.pumpAndSettle();
    expect(_title, findsOneWidget);

    await tester.tap(find.text('restaurant.alarm.blocked_action'));
    await tester.pumpAndSettle();
    expect(access.opened, 1);

    // Back from the phone's settings.
    access.blocked = false;
    tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.inactive);
    tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
    await tester.pumpAndSettle();
    expect(_title, findsNothing);
  });
}
