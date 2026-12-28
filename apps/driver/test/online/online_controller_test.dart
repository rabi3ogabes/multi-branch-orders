import 'package:core/core.dart';
import 'package:driver/src/data/data_providers.dart';
import 'package:driver/src/data/models.dart';
import 'package:driver/src/online/online_controller.dart';
import 'package:flutter_test/flutter_test.dart';

import '../trip/trip_fixtures.dart';

void main() {
  group('OnlineController', () {
    late FeatureHarness harness;

    Future<OnlineController> start({String status = 'offline'}) async {
      harness = FeatureHarness(profile: makeProfile(status: status));
      harness.container.listen(isOnlineProvider, (_, _) {});
      await harness.settle();
      return harness.container.read(onlineControllerProvider.notifier);
    }

    tearDown(() => harness.dispose());

    bool isOnline() => harness.container.read(isOnlineProvider);

    test('starts from the profile status', () async {
      await start(status: 'available');
      expect(isOnline(), isTrue);
      expect(harness.uploader.calls, contains('start:20'));
    });

    test('going online confirmed by the server', () async {
      final controller = await start();
      harness.runner.doneProfile = makeProfile(status: 'available');

      final failure = await controller.setOnline(true);
      await harness.settle();

      expect(failure, isNull);
      expect(harness.runner.calls, ['status:true']);
      expect(isOnline(), isTrue);
      expect(harness.container.read(onlineControllerProvider).isQueued, isFalse);
      expect(harness.container.read(driverProfileProvider).value?.status, DriverStatus.available);
      expect(harness.uploader.calls.last, 'start:20');
    });

    test('going online offline is queued and shown at once', () async {
      final controller = await start();
      harness.runner.mode = RunnerMode.queued;

      final failure = await controller.setOnline(true);

      expect(failure, isNull);
      expect(isOnline(), isTrue);
      expect(harness.container.read(onlineControllerProvider).isQueued, isTrue);
      expect(harness.uploader.isRunning, isTrue);
    });

    test('a refused change returns the failure and keeps the old status', () async {
      final controller = await start(status: 'available');
      harness.runner
        ..mode = RunnerMode.failed
        ..failure = const ConflictFailure('On a trip');

      final failure = await controller.setOnline(false);

      expect(failure, isA<ConflictFailure>());
      expect(isOnline(), isTrue);
      expect(harness.profiles.refreshes, greaterThanOrEqualTo(1));
    });

    test('going offline stops location sharing', () async {
      final controller = await start(status: 'available');
      harness.runner.doneProfile = makeProfile();

      await controller.setOnline(false);
      await harness.settle();

      expect(isOnline(), isFalse);
      expect(harness.uploader.calls.last, 'stop');
      expect(harness.uploader.isRunning, isFalse);
      expect(harness.container.read(onlineControllerProvider).offlineByServer, isFalse);
    });

    test('the server setting the driver offline is noticed and stops sharing', () async {
      final controller = await start(status: 'available');
      expect(harness.uploader.isRunning, isTrue);

      // The phone went quiet: the server's profile now says offline.
      harness.profiles.replace(makeProfile());
      await harness.settle();

      expect(isOnline(), isFalse);
      expect(harness.container.read(onlineControllerProvider).offlineByServer, isTrue);
      expect(harness.uploader.isRunning, isFalse);

      // Going online again clears it.
      harness.runner.doneProfile = makeProfile(status: 'available');
      await controller.setOnline(true);
      await harness.settle();

      expect(isOnline(), isTrue);
      expect(harness.container.read(onlineControllerProvider).offlineByServer, isFalse);
    });

    test('signing out stops location sharing, whatever the profile still says', () async {
      await start(status: 'available');
      expect(harness.uploader.isRunning, isTrue);

      await harness.signIn(null);
      expect(harness.uploader.isRunning, isFalse);

      harness.profiles.replace(makeProfile(status: 'on_trip'));
      await harness.settle();
      expect(harness.uploader.isRunning, isFalse);
    });

    test('the next driver starts from their own profile', () async {
      await start(status: 'available');
      await harness.signIn(null);

      harness.profiles.initial = makeProfile();
      harness.container.invalidate(driverProfileProvider);
      await harness.signIn(makeUser(id: 71));

      expect(isOnline(), isFalse);
      expect(harness.uploader.isRunning, isFalse);
      expect(harness.container.read(onlineControllerProvider).offlineByServer, isFalse);
    });

    test('an upload refused as offline reads the profile again', () async {
      await start(status: 'available');
      final before = harness.profiles.refreshes;

      harness.uploader.refuse();
      // The bridged provider rebuilds on the next event-loop turn.
      await Future<void>.delayed(Duration.zero);
      await harness.settle();

      expect(harness.profiles.refreshes, before + 1);
    });
  });
}
