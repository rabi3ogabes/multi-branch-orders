import 'package:driver/src/realtime/driver_event.dart';
import 'package:driver/src/trip/trip_controller.dart';
import 'package:driver/src/trip/trip_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:ui_kit/ui_kit.dart';

import 'trip_fixtures.dart';

// Without the EasyLocalization widget `.tr()` shows the keys.
void main() {
  setUp(() => AppHaptics.enabled = false);

  Future<void> open(WidgetTester tester, FeatureHarness harness) async {
    tester.view
      ..physicalSize = const Size(1080, 2340)
      ..devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(
      UncontrolledProviderScope(
        container: harness.container,
        child: MaterialApp(
          theme: AppTheme.dark(BrandColors.company, useGoogleFonts: false),
          home: const TripScreen(),
        ),
      ),
    );
    await harness.settle();
    await tester.pump();
  }

  testWidgets('the customer card labels the zone, street, building and door', (tester) async {
    final harness = FeatureHarness(profile: makeProfile(status: 'on_trip'));
    harness.api.currentTripResult = makeTrip(
      status: 'picked_up',
      nextAction: 'arrive_customer',
      stops: [
        {
          ...stopJson(),
          'address': {
            'zone': '66',
            'line': '840',
            'building': '25',
            'floor': '3',
            'apartment': '12',
            'lat': 25.3,
            'lng': 51.5,
          },
        },
      ],
    );
    await open(tester, harness);

    expect(find.text('Sara'), findsOneWidget);
    expect(
      find.text('driver.trip.zone · driver.trip.street · driver.trip.building'),
      findsWidgets,
    );
    expect(find.text('driver.trip.floor · driver.trip.apartment'), findsOneWidget);

    await tester.pumpWidget(const SizedBox());
    await harness.dispose();
  });

  testWidgets('ready food chimes and puts no message over the swipe', (tester) async {
    final harness = FeatureHarness(profile: makeProfile(status: 'on_trip'));
    harness.api.currentTripResult = makeTrip(status: 'at_branch', nextAction: 'wait_ready');
    await open(tester, harness);

    harness.events.add(TripUpdated(makeTrip(status: 'at_branch', nextAction: 'pickup')));
    await harness.settle();
    await tester.pump();

    expect(harness.alert.chimes, 1);
    expect(find.byType(SnackBar), findsNothing);
    expect(harness.container.read(tripControllerProvider).notice, isNull);

    await tester.pumpWidget(const SizedBox());
    await harness.dispose();
  });
}
