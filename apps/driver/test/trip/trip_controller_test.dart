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
  });
}
