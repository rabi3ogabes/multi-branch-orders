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
    });
  });
}
