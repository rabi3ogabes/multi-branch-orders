import 'package:driver/src/offer/offer_controller.dart';
import 'package:driver/src/offer/offer_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:ui_kit/ui_kit.dart';

import '../trip/trip_fixtures.dart';

Widget _app(FeatureHarness harness) {
  final router = GoRouter(
    initialLocation: '/offer/901',
    routes: [
      GoRoute(path: '/home', builder: (context, state) => const Text('home')),
      GoRoute(path: '/trip', builder: (context, state) => const Text('trip')),
      GoRoute(
        path: '/offer/:id',
        builder: (context, state) =>
            OfferScreen(offerId: int.parse(state.pathParameters['id'] ?? '0')),
      ),
    ],
  );
  return UncontrolledProviderScope(
    container: harness.container,
    child: MaterialApp.router(
      theme: AppTheme.dark(BrandColors.company, useGoogleFonts: false),
      routerConfig: router,
    ),
  );
}

void main() {
  setUp(() => AppHaptics.enabled = false);

  group('OfferScreen', () {
    late DateTime now;
    late FeatureHarness harness;

    setUp(() {
      now = DateTime.utc(2026, 12, 18, 10);
      harness = FeatureHarness(clock: () => now);
    });

    Future<void> open(WidgetTester tester) async {
      tester.view
        ..physicalSize = const Size(1080, 2340)
        ..devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      harness.container.listen(offerControllerProvider, (_, _) {});
      harness.container
          .read(offerControllerProvider.notifier)
          .present(makeOffer(expiresAt: now.add(const Duration(seconds: 30))));
      await tester.pumpWidget(_app(harness));
      await tester.pump();
      await tester.pump();
    }

    Future<void> close(WidgetTester tester) async {
      await tester.pumpWidget(const SizedBox());
      await harness.dispose();
    }

    testWidgets('shows the offer and rings', (tester) async {
      await open(tester);

      expect(find.byKey(OfferKeys.accept), findsOneWidget);
      expect(find.byKey(OfferKeys.decline), findsOneWidget);
      expect(find.byKey(OfferKeys.earnings), findsOneWidget);
      expect(find.byKey(OfferKeys.cash), findsOneWidget);
      expect(harness.alert.isActive, isTrue);

      await close(tester);
    });

    testWidgets('accepting opens the trip and silences the alert', (tester) async {
      await open(tester);

      await tester.tap(find.byKey(OfferKeys.accept));
      await tester.pump();
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 500));

      expect(find.text('trip'), findsOneWidget);
      expect(harness.alert.isActive, isFalse);

      await close(tester);
    });

    testWidgets('leaves when the countdown runs out', (tester) async {
      await open(tester);

      now = now.add(const Duration(seconds: 31));
      await tester.pump(const Duration(seconds: 31));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 500));

      expect(find.byKey(OfferKeys.accept), findsNothing);
      expect(find.text('home'), findsOneWidget);
      expect(harness.alert.isActive, isFalse);

      await close(tester);
    });
  });
}
