import 'package:core/core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:restaurant/src/startup/startup_status.dart';
import 'package:ui_kit/ui_kit.dart';

void main() {
  group('launchStatusOf', () {
    test('is checking while loading', () {
      expect(launchStatusOf(const AsyncLoading()), LaunchStatus.checking);
    });

    test('is ok only when the server reports ok', () {
      const healthy = HealthStatus(ok: true, version: '1', checks: {'database': true});
      const degraded = HealthStatus(ok: false, version: '1', checks: {'database': false});
      expect(launchStatusOf(const AsyncData(Success(healthy))), LaunchStatus.ok);
      expect(launchStatusOf(const AsyncData(Success(degraded))), LaunchStatus.down);
    });

    test('is down on any failure', () {
      expect(launchStatusOf(const AsyncData(Failure(NetworkFailure()))), LaunchStatus.down);
      expect(launchStatusOf(AsyncError(Exception('x'), StackTrace.empty)), LaunchStatus.down);
    });
  });

  testWidgets('launch view offers retry when the server is down', (tester) async {
    AppHaptics.enabled = false;
    var retried = false;
    await tester.pumpWidget(
      MaterialApp(
        theme: AppTheme.light(BrandColors.company, useGoogleFonts: false),
        home: BrandLaunchView(
          appName: 'restaurant',
          tagline: 'tagline',
          icon: Icons.restaurant_menu_rounded,
          status: LaunchStatus.down,
          statusLabel: 'Server down',
          retryLabel: 'Try again',
          onRetry: () => retried = true,
          languageLabel: 'العربية',
          onToggleLanguage: () {},
        ),
      ),
    );
    await tester.pumpAndSettle();
    await tester.tap(find.text('Try again'));
    expect(retried, isTrue);
  });
}
