import 'package:driver/src/data/models.dart';
import 'package:driver/src/realtime/driver_event.dart';
import 'package:driver/src/shell/home_shell.dart';
import 'package:driver/src/trip/trip_controller.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:ui_kit/ui_kit.dart';

import '../trip/trip_fixtures.dart';

// Without the EasyLocalization widget `.tr()` shows the keys.
void main() {
  setUp(() => AppHaptics.enabled = false);

  Future<FeatureHarness> open(WidgetTester tester, {Trip? trip}) async {
    final harness = FeatureHarness(profile: makeProfile(status: 'available'));
    harness.api.currentTripResult = trip;
    await tester.pumpWidget(
      UncontrolledProviderScope(
        container: harness.container,
        child: MaterialApp(
          theme: AppTheme.dark(BrandColors.company, useGoogleFonts: false),
          home: const HomeShell(location: '/home', child: SizedBox()),
        ),
      ),
    );
    await harness.settle();
    await tester.pump();
    return harness;
  }

  Future<void> close(WidgetTester tester, FeatureHarness harness) async {
    await tester.pumpWidget(const SizedBox());
    await harness.dispose();
  }

  void leave(WidgetTester tester) {
    for (final state in [
      AppLifecycleState.inactive,
      AppLifecycleState.hidden,
      AppLifecycleState.paused,
    ]) {
      tester.binding.handleAppLifecycleStateChanged(state);
    }
  }

  void comeBack(WidgetTester tester) {
    for (final state in [
      AppLifecycleState.hidden,
      AppLifecycleState.inactive,
      AppLifecycleState.resumed,
    ]) {
      tester.binding.handleAppLifecycleStateChanged(state);
    }
  }

  testWidgets('a trip the branch gives the driver chimes and says so', (tester) async {
    final harness = await open(tester);

    harness.events.add(TripUpdated(makeTrip()));
    await harness.settle();
    await tester.pump();

    expect(harness.alert.chimes, 1);
    expect(find.text('driver.trip.notice.assigned'), findsOneWidget);

    await close(tester, harness);
  });

  testWidgets('with the app away only the system notification rings', (tester) async {
    final harness = await open(tester);

    leave(tester);
    harness.api.currentTripResult = makeTrip();
    harness.events.add(TripUpdated(makeTrip()));
    await harness.settle();
    expect(harness.container.read(tripControllerProvider).notice, TripNotice.assigned);

    comeBack(tester);
    await harness.settle();
    await tester.pump();

    expect(harness.alert.chimes, 0);
    expect(find.text('driver.trip.notice.assigned'), findsOneWidget);

    await close(tester, harness);
  });

  testWidgets('back in front, the trip is read again and failed sharing restarts', (tester) async {
    final harness = await open(tester);
    final before = harness.api.currentTripCalls;

    leave(tester);
    comeBack(tester);
    await harness.settle();

    expect(harness.api.currentTripCalls, before + 1);
    expect(harness.uploader.calls, contains('restart'));

    await close(tester, harness);
  });

  testWidgets('a trip that is taken away is explained on Home', (tester) async {
    final harness = await open(tester, trip: makeTrip());

    harness.events.add(const TripWithdrawn(tripId: 55, reason: 'cancelled'));
    await harness.settle();
    await tester.pump();

    expect(find.text('driver.trip.withdrawn.cancelled'), findsOneWidget);
    expect(harness.container.read(tripControllerProvider).withdrawnReason, isNull);

    await close(tester, harness);
  });
}
