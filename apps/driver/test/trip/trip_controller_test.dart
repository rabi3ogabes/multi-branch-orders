import 'dart:async';

import 'package:core/core.dart';
import 'package:driver/src/data/models.dart';
import 'package:driver/src/offline/pending_action.dart';
import 'package:driver/src/realtime/driver_event.dart';
import 'package:driver/src/trip/trip_controller.dart';
import 'package:flutter_test/flutter_test.dart';

import 'trip_fixtures.dart';

Trip _batch({String nextAction = 'arrive_branch', bool secondReady = true}) => makeTrip(
  nextAction: nextAction,
  stops: [
    stopJson(sequence: 1, code: 'AAA111'),
    stopJson(sequence: 2, code: 'BBB222', ready: secondReady, payment: 'card'),
  ],
);

void main() {
  final now = DateTime.utc(2026, 12, 18, 10, 5);

  group('advanceTrip', () {
    test('arriving at the branch waits while any order is still cooking', () {
      final waiting = advanceTrip(_batch(secondReady: false), TripStepKind.arrivedBranch, now: now);
      expect(waiting.status, TripStatus.atBranch);
      expect(waiting.nextAction, NextAction.waitReady);
      expect(waiting.arrivedBranchAt, now);

      final ready = advanceTrip(_batch(), TripStepKind.arrivedBranch, now: now);
      expect(ready.nextAction, NextAction.pickup);
    });

    test('pickup puts every order on the way', () {
      final trip = advanceTrip(_batch(nextAction: 'pickup'), TripStepKind.pickup, now: now);
      expect(trip.status, TripStatus.pickedUp);
      expect(trip.pickedUpAt, now);
      expect(trip.stops.map((stop) => stop.status), ['on_the_way', 'on_the_way']);
      expect(trip.nextAction, NextAction.arriveCustomer);
    });

    test('walks a batch stop by stop to done', () {
      var trip = advanceTrip(_batch(nextAction: 'pickup'), TripStepKind.pickup, now: now);
      expect(trip.currentStop?.orderCode, 'AAA111');

      trip = advanceTrip(trip, TripStepKind.arrivedCustomer, now: now);
      expect(trip.nextAction, NextAction.deliver);
      expect(trip.stops.first.status, 'arrived');
      expect(trip.stops.first.arrivedAt, now);

      trip = advanceTrip(trip, TripStepKind.delivered, now: now);
      expect(trip.stops.first.isDelivered, isTrue);
      expect(trip.nextAction, NextAction.arriveCustomer);
      expect(trip.currentStop?.orderCode, 'BBB222');

      trip = advanceTrip(trip, TripStepKind.arrivedCustomer, now: now);
      trip = advanceTrip(trip, TripStepKind.failed, orderCode: 'BBB222', now: now);
      expect(trip.stops.last.status, 'failed_delivery');
      expect(trip.nextAction, NextAction.done);
      expect(trip.status, TripStatus.completed);
    });

    test('progress only moves forward along the flow', () {
      var trip = _batch();
      var last = tripProgress(trip);
      for (final step in [
        TripStepKind.arrivedBranch,
        TripStepKind.pickup,
        TripStepKind.arrivedCustomer,
        TripStepKind.delivered,
        TripStepKind.arrivedCustomer,
        TripStepKind.delivered,
      ]) {
        trip = advanceTrip(trip, step, now: now);
        final progress = tripProgress(trip);
        expect(progress, greaterThan(last), reason: '$step');
        last = progress;
      }
      expect(trip.nextAction, NextAction.done);
    });
  });

  group('TripController', () {
    late FeatureHarness harness;

    setUp(() {
      harness = FeatureHarness(profile: makeProfile(status: 'on_trip'));
      harness.api.currentTripResult = _batch();
    });

    tearDown(() => harness.dispose());

    Future<TripController> start() async {
      final container = harness.container;
      container.listen(tripControllerProvider, (_, _) {});
      await harness.settle();
      return container.read(tripControllerProvider.notifier);
    }

    TripState read() => harness.container.read(tripControllerProvider);

    test('loads the current trip', () async {
      await start();
      expect(read().isLoading, isFalse);
      expect(read().trip?.id, 55);
      expect(harness.api.currentTripCalls, greaterThanOrEqualTo(1));
    });

    test('a queued step advances the trip at once (optimistic)', () async {
      final controller = await start();
      harness.runner.mode = RunnerMode.queued;

      final result = await controller.arriveBranch();

      expect(result, isA<StepQueued>());
      expect(harness.runner.calls, ['arrived_branch:55']);
      expect(read().trip?.status, TripStatus.atBranch);
      expect(read().trip?.nextAction, NextAction.pickup);
      expect(read().isBusy, isFalse);
    });

    test('arriving sends where the phone is, for the server to check', () async {
      final controller = await start();
      harness
        ..arrivalFix = LocationPoint(lat: 24.7, lng: 46.7, accuracy: 12, recordedAt: DateTime.now())
        ..runner.mode = RunnerMode.queued;

      await controller.arriveBranch();

      expect(harness.runner.calls, ['arrived_branch:55@24.7,46.7']);
      final action = PendingAction.arrivedAtBranch(55, at: harness.arrivalFix);
      expect(action.body, {'lat': 24.7, 'lng': 46.7, 'accuracy': 12.0});
    });

    test('a confirmed step adopts the server copy', () async {
      final controller = await start();
      harness.runner
        ..mode = RunnerMode.done
        ..doneTrip = _batch(nextAction: 'wait_ready');

      final result = await controller.arriveBranch();

      expect(result, isA<StepDone>());
      expect(read().trip?.nextAction, NextAction.waitReady);
    });

    test('a failed step keeps the trip where it was', () async {
      final controller = await start();
      harness.runner
        ..mode = RunnerMode.failed
        ..failure = const ValidationFailure(message: 'Not at the branch');

      final result = await controller.arriveBranch();

      expect(result, isA<StepFailed>());
      expect((result as StepFailed).failure, isA<ValidationFailure>());
      expect(read().trip?.nextAction, NextAction.arriveBranch);
    });

    test('pickup sends the ticked order codes', () async {
      harness.api.currentTripResult = _batch(nextAction: 'pickup');
      final controller = await start();
      harness.runner.mode = RunnerMode.queued;

      await controller.pickup(['AAA111', 'BBB222']);

      expect(harness.runner.calls, ['pickup:AAA111,BBB222']);
      expect(read().trip?.nextAction, NextAction.arriveCustomer);
    });

    test('photo proof needs a connection', () async {
      harness = FeatureHarness(profile: makeProfile(status: 'on_trip'), connected: false);
      harness.api.currentTripResult = _batch(nextAction: 'deliver');
      final controller = await start();

      final result = await controller.deliverWithPhoto('AAA111', photoPath: 'proof.jpg');

      expect(result, isA<StepFailed>());
      expect((result as StepFailed).failure, isA<NetworkFailure>());
    });

    test('a withdrawn trip leaves the screen with the reason', () async {
      await start();

      harness.events.add(const TripWithdrawn(tripId: 55, reason: 'driver_stalled'));
      await harness.settle();

      expect(read().trip, isNull);
      expect(read().withdrawnReason, 'driver_stalled');
    });

    test('a pushed update replaces the trip', () async {
      await start();

      harness.events.add(TripUpdated(_batch(nextAction: 'pickup')));
      await harness.settle();

      expect(read().trip?.nextAction, NextAction.pickup);
    });

    test('every reconnect of the live feed reads the trip again', () async {
      await start();
      final before = harness.api.currentTripCalls;

      harness.connections.add(0);
      await harness.settle();
      expect(harness.api.currentTripCalls, before, reason: 'the first connection missed nothing');

      harness.connections.add(1);
      await harness.settle();
      harness.connections.add(2);
      await harness.settle();
      expect(harness.api.currentTripCalls, before + 2);
    });

    test('a refused pickup reads the trip again: its orders may have changed', () async {
      harness.api.currentTripResult = _batch(nextAction: 'pickup');
      final controller = await start();
      harness.runner
        ..mode = RunnerMode.failed
        ..failure = const ValidationFailure(message: 'The order codes do not match');
      harness.api.currentTripResult = makeTrip(
        nextAction: 'pickup',
        stops: [stopJson(code: 'AAA111')],
      );

      final result = await controller.pickup(['AAA111', 'BBB222']);
      await harness.settle();

      expect(result, isA<StepFailed>());
      expect(read().trip?.orderCodes, ['AAA111']);
    });

    test('an answer older than the trip on screen is asked for again', () async {
      harness.api.currentTripResult = null;
      final controller = await start();
      final late = Completer<Trip?>();
      harness.api.slowTrips.add(late.future);
      unawaited(controller.refresh());

      // The driver accepts an offer while the old question is on its way.
      controller.show(_batch());
      harness.api.currentTripResult = _batch();
      late.complete(null);
      await harness.settle();

      expect(read().trip?.id, 55);
      expect(read().isLoading, isFalse);
    });

    group('notices', () {
      test('a trip the branch gives the driver is news, once', () async {
        harness.api.currentTripResult = null;
        final controller = await start();

        harness.events.add(TripUpdated(_batch()));
        await harness.settle();
        expect(read().notice, TripNotice.assigned);

        controller.acknowledgeNotice();
        harness.events.add(TripUpdated(_batch(secondReady: false)));
        await harness.settle();
        expect(read().notice, isNull);
      });

      test('the trip already under way when the app opens is not', () async {
        await start();
        expect(read().trip, isNotNull);
        expect(read().notice, isNull);
      });

      test('ready food is news to a driver who waits at the branch', () async {
        harness.api.currentTripResult = _batch(nextAction: 'wait_ready');
        await start();

        harness.events.add(TripUpdated(_batch(nextAction: 'pickup')));
        await harness.settle();

        expect(read().notice, TripNotice.foodReady);
      });

      test('a trip taken away takes its news with it', () async {
        harness.api.currentTripResult = null;
        await start();
        harness.events
          ..add(TripUpdated(_batch()))
          ..add(const TripWithdrawn(tripId: 55, reason: 'manual'));
        await harness.settle();

        expect(read().notice, isNull);
        expect(read().withdrawnReason, 'manual');
      });
    });

    group('session', () {
      test('signing out clears the trip and the next driver loads their own', () async {
        await start();
        final before = harness.api.currentTripCalls;

        await harness.signIn(null);
        expect(read().trip, isNull);
        expect(read().isLoading, isFalse);
        expect(harness.api.currentTripCalls, before);

        harness.api.currentTripResult = makeTrip(id: 99);
        await harness.signIn(makeUser(id: 71));
        expect(read().trip?.id, 99);
        expect(read().notice, isNull);
      });

      test('an answer for the driver who left is dropped', () async {
        harness.api.currentTripResult = null;
        final controller = await start();
        final late = Completer<Trip?>();
        harness.api.slowTrips.add(late.future);
        unawaited(controller.refresh());

        await harness.signIn(null);
        late.complete(_batch());
        await harness.settle();

        expect(read().trip, isNull);
      });
    });
  });

  // testWidgets runs on a fake clock, so pump drives the timer.
  testWidgets('the trip is read now and then while the kitchen prepares it', (tester) async {
    final harness = FeatureHarness(profile: makeProfile(status: 'on_trip'));
    harness.api.currentTripResult = _batch(nextAction: 'wait_ready');
    harness.container.listen(tripControllerProvider, (_, _) {});
    await harness.settle();
    final before = harness.api.currentTripCalls;

    await tester.pump(kitchenPollInterval);
    await harness.settle();
    expect(harness.api.currentTripCalls, before + 1);

    harness.api.currentTripResult = _batch(nextAction: 'pickup');
    await tester.pump(kitchenPollInterval);
    await harness.settle();
    expect(harness.container.read(tripControllerProvider).trip?.nextAction, NextAction.pickup);
    expect(harness.container.read(tripControllerProvider).notice, TripNotice.foodReady);

    // Nothing left to wait for: no more questions.
    await tester.pump(kitchenPollInterval * 3);
    await harness.settle();
    expect(harness.api.currentTripCalls, before + 2);

    await harness.dispose();
  });
}
