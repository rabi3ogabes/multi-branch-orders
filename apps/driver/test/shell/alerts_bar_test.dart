import 'package:driver/src/online/online_controller.dart';
import 'package:driver/src/session/alerts_permission.dart';
import 'package:driver/src/shell/alerts_bar.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:ui_kit/ui_kit.dart';

import '../trip/trip_fixtures.dart';

// Without the EasyLocalization widget `.tr()` shows the keys.
void main() {
  setUp(() => AppHaptics.enabled = false);

  testWidgets('blocked notifications show until the driver allows them', (tester) async {
    var allowed = false;
    final gate = FakePermissionGate();
    final container = ProviderContainer(
      overrides: [
        alertsAllowedProvider.overrideWithValue(() async => allowed),
        locationPermissionGateProvider.overrideWithValue(gate),
      ],
    );
    addTearDown(container.dispose);
    await tester.pumpWidget(
      UncontrolledProviderScope(
        container: container,
        child: MaterialApp(
          theme: AppTheme.light(BrandColors.company, useGoogleFonts: false),
          home: const Scaffold(body: Column(children: [AlertsBar()])),
        ),
      ),
    );
    final title = find.text('driver.alerts.blocked_title');

    // The phone is still asking its own question.
    tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
    await tester.pumpAndSettle();
    expect(title, findsNothing);

    await container.read(alertsBlockedProvider.notifier).start();
    await tester.pumpAndSettle();
    expect(title, findsOneWidget);

    await tester.tap(find.text('driver.online.open_settings'));
    await tester.pumpAndSettle();
    expect(gate.opened, ['app']);

    allowed = true;
    tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.inactive);
    tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
    await tester.pumpAndSettle();
    expect(title, findsNothing);
  });
}
