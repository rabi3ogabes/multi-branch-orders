import 'package:driver/src/online/home_screen.dart';
import 'package:driver/src/online/online_toggle.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:ui_kit/ui_kit.dart';

import '../trip/trip_fixtures.dart';

Widget _app(FeatureHarness harness) => UncontrolledProviderScope(
  container: harness.container,
  child: MaterialApp.router(
    theme: AppTheme.dark(BrandColors.company, useGoogleFonts: false),
    routerConfig: GoRouter(
      initialLocation: '/home',
      routes: [
        GoRoute(path: '/home', builder: (context, state) => const HomeScreen()),
        GoRoute(path: '/trip', builder: (context, state) => const Text('trip')),
        GoRoute(path: '/earnings', builder: (context, state) => const Text('earnings')),
        GoRoute(path: '/offer/:id', builder: (context, state) => const Text('offer')),
      ],
    ),
  ),
);

void main() {
  setUp(() => AppHaptics.enabled = false);

  testWidgets('the toggle takes the driver online', (tester) async {
    tester.view
      ..physicalSize = const Size(1080, 2340)
      ..devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    final harness = FeatureHarness();
    harness.runner.doneProfile = makeProfile(status: 'available');

    await tester.pumpWidget(_app(harness));
    await tester.pump();
    await tester.pump();

    final toggle = find.byKey(HomeKeys.toggle);
    expect(toggle, findsOneWidget);
    expect(tester.widget<OnlineToggle>(toggle).online, isFalse);
    expect(OnlineToggle.height, greaterThanOrEqualTo(120));
    expect(find.byKey(HomeKeys.today), findsOneWidget);

    await tester.tap(toggle);
    await tester.pump();
    await tester.pump();

    expect(harness.runner.calls, ['status:true']);
    expect(tester.widget<OnlineToggle>(toggle).online, isTrue);

    await tester.pumpWidget(const SizedBox());
    await harness.dispose();
  });

  testWidgets('after the server set the driver offline, a notice takes them back online', (
    tester,
  ) async {
    tester.view
      ..physicalSize = const Size(1080, 2340)
      ..devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    final harness = FeatureHarness(profile: makeProfile(status: 'available'));

    await tester.pumpWidget(_app(harness));
    await tester.pump();
    await tester.pump();
    final toggle = find.byKey(HomeKeys.toggle);
    expect(tester.widget<OnlineToggle>(toggle).online, isTrue);
    expect(find.byKey(HomeKeys.offlineByServer), findsNothing);

    harness.profiles.replace(makeProfile());
    await tester.pump();
    await tester.pump();

    expect(tester.widget<OnlineToggle>(toggle).online, isFalse);
    final notice = find.byKey(HomeKeys.offlineByServer);
    expect(notice, findsOneWidget);

    harness.runner.doneProfile = makeProfile(status: 'available');
    await tester.tap(find.descendant(of: notice, matching: find.byType(TextButton)));
    await tester.pump();
    await tester.pump();

    expect(harness.runner.calls, ['status:true']);
    expect(tester.widget<OnlineToggle>(toggle).online, isTrue);
    expect(find.byKey(HomeKeys.offlineByServer), findsNothing);

    await tester.pumpWidget(const SizedBox());
    await harness.dispose();
  });

  for (final (serviceOn, page) in [(false, 'location'), (true, 'app')]) {
    testWidgets('a location problem opens the $page settings', (tester) async {
      tester.view
        ..physicalSize = const Size(1080, 2340)
        ..devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      final harness = FeatureHarness(
        profile: makeProfile(status: 'available'),
        locationError: 'no location',
      );
      harness.gate.serviceEnabled = serviceOn;

      await tester.pumpWidget(_app(harness));
      await tester.pump();
      await tester.pump();
      await tester.tap(find.text('driver.online.open_settings'));
      await tester.pump();

      expect(harness.gate.opened, [page]);

      await tester.pumpWidget(const SizedBox());
      await harness.dispose();
    });
  }

  testWidgets('a new offer opens full screen', (tester) async {
    final harness = FeatureHarness(profile: makeProfile(status: 'available'));
    harness.api.currentOfferResult = makeOffer(
      expiresAt: DateTime.now().add(const Duration(seconds: 30)),
    );

    await tester.pumpWidget(_app(harness));
    await tester.pump();
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 500));

    expect(find.text('offer'), findsOneWidget);

    await tester.pumpWidget(const SizedBox());
    await harness.dispose();
  });
}
