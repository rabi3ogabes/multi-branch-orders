import 'package:core/core.dart';
import 'package:driver/src/offer/offer_controller.dart';
import 'package:driver/src/realtime/driver_event.dart';
import 'package:driver/src/trip/trip_controller.dart';
import 'package:flutter_test/flutter_test.dart';

import '../trip/trip_fixtures.dart';

void main() {
  group('OfferController', () {
    // testWidgets runs on a fake clock, so the expiry timer is driven by pump.
    testWidgets('closes the offer when the countdown runs out', (tester) async {
      var now = DateTime.utc(2026, 12, 18, 10);
      final harness = FeatureHarness(clock: () => now);
      final container = harness.container;
      container.listen(offerControllerProvider, (_, _) {});
      await harness.settle();

      container
          .read(offerControllerProvider.notifier)
          .present(makeOffer(expiresAt: now.add(const Duration(seconds: 30))));
      expect(container.read(offerControllerProvider).offer?.id, 901);

      now = now.add(const Duration(seconds: 29));
      await tester.pump(const Duration(seconds: 29));
      expect(container.read(offerControllerProvider).isShowing, isTrue);

      now = now.add(const Duration(seconds: 2));
      await tester.pump(const Duration(seconds: 2));

      final state = container.read(offerControllerProvider);
      expect(state.offer, isNull);
      expect(state.closedId, 901);
      expect(state.closure, OfferClosure.expired);
      expect(state.closure?.toastKey, 'driver.offer.closed.expired');

      // A late push for the same offer must not reopen it.
      container.read(offerControllerProvider.notifier).present(
        makeOffer(expiresAt: now.add(const Duration(seconds: 30))),
      );
      expect(container.read(offerControllerProvider).offer, isNull);

      await harness.dispose();
    });

    test('ignores an offer that has already expired', () async {
      final now = DateTime.utc(2026, 12, 18, 10);
      final harness = FeatureHarness(clock: () => now);
      addTearDown(harness.dispose);
      harness.container.listen(offerControllerProvider, (_, _) {});
      await harness.settle();

      harness.container
          .read(offerControllerProvider.notifier)
          .present(makeOffer(expiresAt: now.subtract(const Duration(seconds: 1))));

      expect(harness.container.read(offerControllerProvider).offer, isNull);
    });

    test('accepting hands the trip to the trip screen', () async {
      final now = DateTime.utc(2026, 12, 18, 10);
      final harness = FeatureHarness(clock: () => now);
      addTearDown(harness.dispose);
      final container = harness.container;
      container
        ..listen(offerControllerProvider, (_, _) {})
        ..listen(tripControllerProvider, (_, _) {});
      await harness.settle();
      final controller = container.read(offerControllerProvider.notifier)
        ..present(makeOffer(expiresAt: now.add(const Duration(seconds: 30))));

      final result = await controller.accept();

      expect(result, isA<OfferAccepted>());
      expect(container.read(offerControllerProvider).closure, OfferClosure.accepted);
      expect(container.read(tripControllerProvider).trip?.id, 55);
      expect(harness.profiles.refreshes, greaterThanOrEqualTo(1));
    });

    test('the trip of an offer the driver accepted is no news to them', () async {
      final now = DateTime.utc(2026, 12, 18, 10);
      final harness = FeatureHarness(clock: () => now);
      addTearDown(harness.dispose);
      final container = harness.container;
      container
        ..listen(offerControllerProvider, (_, _) {})
        ..listen(tripControllerProvider, (_, _) {});
      await harness.settle();
      final controller = container.read(offerControllerProvider.notifier)
        ..present(makeOffer(expiresAt: now.add(const Duration(seconds: 30))));

      // The live feed can be quicker than the answer to the tap.
      final accepting = controller.accept();
      harness.events.add(TripUpdated(makeTrip()));
      await accepting;
      harness.events.add(TripUpdated(makeTrip()));
      await harness.settle();

      expect(container.read(tripControllerProvider).trip?.id, 55);
      expect(container.read(tripControllerProvider).notice, isNull);
    });

    test('signing out closes the offer', () async {
      final now = DateTime.utc(2026, 12, 18, 10);
      final harness = FeatureHarness(clock: () => now);
      addTearDown(harness.dispose);
      harness.container.listen(offerControllerProvider, (_, _) {});
      await harness.settle();
      harness.container
          .read(offerControllerProvider.notifier)
          .present(makeOffer(expiresAt: now.add(const Duration(seconds: 30))));

      await harness.signIn(null);

      expect(harness.container.read(offerControllerProvider).isShowing, isFalse);
    });

    test('an offer taken by someone else closes as taken', () async {
      final now = DateTime.utc(2026, 12, 18, 10);
      final harness = FeatureHarness(clock: () => now);
      addTearDown(harness.dispose);
      harness.api.acceptFailure = const ConflictFailure();
      harness.container.listen(offerControllerProvider, (_, _) {});
      await harness.settle();
      final controller = harness.container.read(offerControllerProvider.notifier)
        ..present(makeOffer(expiresAt: now.add(const Duration(seconds: 30))));

      final result = await controller.accept();

      expect(result, isA<OfferAcceptFailed>());
      expect(harness.container.read(offerControllerProvider).closure, OfferClosure.taken);
    });

    test('declining closes at once and tells the server', () async {
      final now = DateTime.utc(2026, 12, 18, 10);
      final harness = FeatureHarness(clock: () => now);
      addTearDown(harness.dispose);
      harness.container.listen(offerControllerProvider, (_, _) {});
      await harness.settle();
      final controller = harness.container.read(offerControllerProvider.notifier)
        ..present(makeOffer(expiresAt: now.add(const Duration(seconds: 30))));

      await controller.decline();

      expect(harness.api.declined, [901]);
      expect(harness.container.read(offerControllerProvider).closure, OfferClosure.declined);
    });

    test('a withdrawn push closes the offer with its reason', () async {
      final now = DateTime.utc(2026, 12, 18, 10);
      final harness = FeatureHarness(clock: () => now);
      addTearDown(harness.dispose);
      harness.container.listen(offerControllerProvider, (_, _) {});
      await harness.settle();
      harness.container
          .read(offerControllerProvider.notifier)
          .present(makeOffer(expiresAt: now.add(const Duration(seconds: 30))));

      harness.events.add(const OfferWithdrawn(offerId: 901, reason: 'taken'));
      await harness.settle();

      expect(harness.container.read(offerControllerProvider).closure, OfferClosure.taken);
    });
  });
}
