import 'package:core/core.dart';
import 'package:customer/src/data/models.dart';
import 'package:customer/src/tracking/tracking_controller.dart';
import 'package:customer/src/tracking/tracking_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:ui_kit/ui_kit.dart';

import '../storefront/feature_harness.dart';
import '../support/translations.dart';

RealtimeEvent _event(String name, Map<String, Object?> data) =>
    RealtimeEvent(channel: 'track.tok123', name: name, data: data);

const TrackingKey _key = (code: 'A1B2C3', token: 'tok123');

void main() {
  group('applyTrackingEvent', () {
    final now = DateTime.utc(2026, 12, 17, 12, 20);

    test('tracking.updated moves the status and appends to the timeline', () {
      final before = tracking(status: 'preparing');
      final after = applyTrackingEvent(
        before,
        _event('tracking.updated', {
          'status': 'on_the_way',
          'status_label': 'On the way',
          'is_final': false,
          'eta': {'promised_at': '2026-12-17T12:40:00Z', 'minutes_left': 9},
        }),
        now: now,
      );
      expect(after.status, 'on_the_way');
      expect(after.statusLabel, 'On the way');
      expect(after.promisedAt, DateTime.utc(2026, 12, 17, 12, 40));
      expect(after.timeline.last.status, 'on_the_way');
      expect(after.timeline.last.at, now);
      expect(after.timeline, hasLength(before.timeline.length + 1));
    });

    test('the Laravel leading dot is accepted', () {
      final after = applyTrackingEvent(
        tracking(),
        _event('.tracking.updated', {'status': 'arrived'}),
        now: now,
      );
      expect(after.status, 'arrived');
    });

    test('delivered is final and drops the delivery code', () {
      final before = tracking();
      expect(before.deliveryCode, '4821');
      final after = applyTrackingEvent(
        before,
        _event('tracking.updated', {'status': 'delivered', 'is_final': true}),
        now: now,
      );
      expect(after.isFinal, isTrue);
      expect(after.isDelivered, isTrue);
      expect(after.deliveryCode, isNull);
    });

    test('tracking.driver moves the marker and keeps the rest', () {
      final before = tracking();
      final after = applyTrackingEvent(
        before,
        _event('tracking.driver', {'lat': 24.718, 'lng': 46.685, 'updated_at': '2026-12-17T12:15:00Z'}),
      );
      expect(after.driver?.lat, 24.718);
      expect(after.driver?.lng, 46.685);
      expect(after.driver?.name, 'Sami');
      expect(after.status, before.status);
    });

    test('a driver event without coordinates and unknown events change nothing', () {
      final before = tracking();
      expect(identical(applyTrackingEvent(before, _event('tracking.driver', {'lat': 1})), before), isTrue);
      expect(identical(applyTrackingEvent(before, _event('order.other', {'status': 'x'})), before), isTrue);
    });

    test('milestones follow the order type', () {
      expect(trackingStepIndex('driver_assigned', OrderType.delivery), 2);
      expect(trackingStepIndex('ready', OrderType.pickup), 3);
      expect(trackingStepIndex('on_the_way', OrderType.delivery), 3);
      expect(trackingStepIndex('delivered', OrderType.pickup), 4);
      expect(trackingStepIndex('rejected', OrderType.delivery), -1);
      expect(trackingSteps(OrderType.pickup), contains(TrackingStep.ready));
      expect(trackingSteps(OrderType.delivery), contains(TrackingStep.onTheWay));
    });
  });

  group('TrackingController', () {
    testWidgets('folds live events in and stops when delivered', (tester) async {
      final api = FakeCustomerApi();
      final feed = FakeTrackingFeed();
      addTearDown(feed.dispose);
      final container = featureContainer(api: api, feed: feed);
      final sub = container.listen(trackingControllerProvider(_key), (_, _) {});
      addTearDown(sub.close);

      await tester.pump();
      expect(container.read(trackingControllerProvider(_key)).value?.status, 'on_the_way');
      expect(feed.isOpen('track.tok123'), isTrue);
      expect(container.read(trackingControllerProvider(_key).notifier).isFollowing, isTrue);

      feed.emit('track.tok123', 'tracking.driver', {'lat': 24.716, 'lng': 46.681});
      await tester.pump();
      expect(container.read(trackingControllerProvider(_key)).value?.driver?.lat, 24.716);

      feed.emit('track.tok123', 'tracking.updated', {'status': 'delivered', 'is_final': true});
      await tester.pump();
      expect(container.read(trackingControllerProvider(_key)).value?.isDelivered, isTrue);
      expect(container.read(trackingControllerProvider(_key).notifier).isFollowing, isFalse);
      expect(feed.closed, ['track.tok123']);
    });

    testWidgets('polls every 20 s without live events and stops at a final status', (tester) async {
      final api = FakeCustomerApi();
      final feed = FakeTrackingFeed();
      addTearDown(feed.dispose);
      final container = featureContainer(api: api, feed: feed);
      final sub = container.listen(trackingControllerProvider(_key), (_, _) {});
      addTearDown(sub.close);
      await tester.pump();
      expect(api.calls.where((c) => c.startsWith('track:')), hasLength(1));

      api.trackingQueue.add(tracking(status: 'arrived'));
      await tester.pump(trackingPollInterval);
      expect(api.calls.where((c) => c.startsWith('track:')), hasLength(2));
      expect(container.read(trackingControllerProvider(_key)).value?.status, 'arrived');

      api.trackingQueue.add(tracking(status: 'delivered', isFinal: true));
      await tester.pump(trackingPollInterval);
      expect(container.read(trackingControllerProvider(_key)).value?.isFinal, isTrue);
      expect(container.read(trackingControllerProvider(_key).notifier).isFollowing, isFalse);

      await tester.pump(trackingPollInterval * 2);
      expect(api.calls.where((c) => c.startsWith('track:')), hasLength(3));
    });

    testWidgets('a final order never opens the channel', (tester) async {
      final api = FakeCustomerApi()..trackingResult = tracking(status: 'delivered', isFinal: true);
      final feed = FakeTrackingFeed();
      addTearDown(feed.dispose);
      final container = featureContainer(api: api, feed: feed);
      final sub = container.listen(trackingControllerProvider(_key), (_, _) {});
      addTearDown(sub.close);
      await tester.pump();
      expect(feed.isOpen('track.tok123'), isFalse);
      expect(container.read(trackingControllerProvider(_key).notifier).isFollowing, isFalse);
    });
  });

  group('TrackingScreen', () {
    for (final width in [360.0, 1280.0]) {
      testWidgets('shows status, code, driver and timeline at $width', (tester) async {
        final feed = FakeTrackingFeed();
        addTearDown(feed.dispose);
        final container = featureContainer(api: FakeCustomerApi(), feed: feed);
        await pumpFeature(
          tester,
          container,
          const TrackingScreen(code: 'A1B2C3', token: 'tok123'),
          width: width,
          height: width < 600 ? 2600 : 1400,
        );
        // Past the page's 1.4 s opening, the ETA's count-down included.
        await settle(tester, frames: 16);

        expect(find.byKey(TrackingKeys.map), findsOneWidget);
        expect(find.byKey(TrackingKeys.code), findsOneWidget);
        expect(find.text('4'), findsOneWidget);
        expect(find.text('8'), findsOneWidget);
        expect(find.byKey(TrackingKeys.callDriver), findsOneWidget);
        expect(find.byKey(TrackingKeys.timeline), findsOneWidget);
        expect(find.byKey(TrackingKeys.rate), findsNothing);
        expect(tester.takeException(), isNull);

        // Final: stop the live updates before the test ends.
        feed.emit('track.tok123', 'tracking.updated', {'status': 'delivered', 'is_final': true});
        await settle(tester);
        expect(find.byKey(TrackingKeys.code), findsNothing);
      });
    }

    testWidgets('a delivered order offers rating to a signed-in customer', (tester) async {
      final api = FakeCustomerApi()
        ..trackingResult = tracking(status: 'delivered', isFinal: true)
        ..history = [order(canRate: true)];
      final container = featureContainer(api: api, session: signedInSession(ordersCount: 1));
      await pumpFeature(tester, container, const TrackingScreen(code: 'A1B2C3', token: 'tok123'));
      await settle(tester);
      expect(find.byKey(TrackingKeys.rate), findsOneWidget);
      expect(tester.takeException(), isNull);
    });

    testWidgets('an unknown link shows the not-found state', (tester) async {
      final api = FakeCustomerApi()..trackingError = const NotFoundFailure();
      final container = featureContainer(api: api);
      await pumpFeature(tester, container, const TrackingScreen(code: 'NOPE', token: 'x'));
      await settle(tester);
      expect(find.byKey(TrackingKeys.timeline), findsNothing);
      expect(find.byType(EmptyState), findsOneWidget);
      expect(tester.takeException(), isNull);
    });
  });

  group('three-step progress', () {
    test('statuses map onto preparing, on the way and delivered', () {
      expect(trackingStage('placed', OrderType.delivery), 0);
      expect(trackingStage('preparing', OrderType.delivery), 0);
      expect(trackingStage('driver_assigned', OrderType.delivery), 0);
      expect(trackingStage('on_the_way', OrderType.delivery), 1);
      expect(trackingStage('arrived', OrderType.delivery), 1);
      expect(trackingStage('delivered', OrderType.delivery), 2);
      expect(trackingStage('ready', OrderType.pickup), 1);
      expect(trackingStage('delivered', OrderType.pickup), 2);
      expect(trackingStage('cancelled_by_branch', OrderType.delivery), -1);
    });

    test('a packed delivery waiting for its driver is past preparing', () {
      expect(trackingHandover('ready', OrderType.delivery), isTrue);
      expect(trackingHandover('driver_assigned', OrderType.delivery), isTrue);
      expect(trackingHandover('driver_at_branch', OrderType.delivery), isTrue);
      expect(trackingHandover('preparing', OrderType.delivery), isFalse);
      expect(trackingHandover('on_the_way', OrderType.delivery), isFalse);
      // Pickup has its own "Ready" step.
      expect(trackingHandover('ready', OrderType.pickup), isFalse);
    });

    test('the headline follows the real status', () {
      loadEnglishStrings();
      expect(trackingHeadline('on_the_way', OrderType.delivery, 'On the way'), (
        'Your order is',
        'on the way',
      ));
      expect(trackingHeadline('ready', OrderType.pickup, 'Ready'), (
        'Your order is',
        'ready to collect',
      ));
      expect(trackingHeadline('delivered', OrderType.delivery, 'Delivered'), (
        'Your order was',
        'delivered',
      ));
      expect(trackingHeadline('mystery', OrderType.delivery, 'Somewhere'), (
        'Your order is',
        'Somewhere',
      ));
    });

    Future<void> pumpProgress(
      WidgetTester tester,
      int stage, {
      bool still = false,
      bool handover = false,
    }) async {
      await tester.pumpWidget(
        MaterialApp(
          theme: AppTheme.light(BrandColors.company, useGoogleFonts: false, fresh: true),
          home: Builder(
            builder: (context) => MediaQuery(
              data: MediaQuery.of(context).copyWith(disableAnimations: still),
              child: Scaffold(
                body: TrackingProgress(
                  stage: stage,
                  handover: handover,
                  labels: const ['Preparing', 'On the way', 'Delivered'],
                ),
              ),
            ),
          ),
        ),
      );
      await settle(tester);
    }

    testWidgets('reached steps carry a check; the current one does not', (tester) async {
      await pumpProgress(tester, 1);
      expect(find.byKey(TrackingKeys.stageDone(0)), findsOneWidget);
      expect(find.byKey(TrackingKeys.stageDone(1)), findsNothing);
      expect(find.byKey(TrackingKeys.stageDone(2)), findsNothing);
      for (var i = 0; i < 3; i++) {
        expect(find.byKey(TrackingKeys.stage(i)), findsOneWidget);
      }
      expect(find.text('On the way'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });

    testWidgets('packed and waiting for the driver: preparing is ticked off', (tester) async {
      await pumpProgress(tester, 0, handover: true);
      expect(find.byKey(TrackingKeys.stageDone(0)), findsOneWidget);
      expect(find.byKey(TrackingKeys.stageDone(1)), findsNothing);
      expect(find.byKey(TrackingKeys.stageDone(2)), findsNothing);
      expect(find.bySemanticsLabel(RegExp('^Preparing: ')), findsOneWidget);
      expect(tester.takeException(), isNull);
    });

    testWidgets('while preparing, nothing is ticked off yet', (tester) async {
      await pumpProgress(tester, 0);
      for (var i = 0; i < 3; i++) {
        expect(find.byKey(TrackingKeys.stageDone(i)), findsNothing);
      }
      expect(tester.takeException(), isNull);
    });

    testWidgets('delivered checks every step, still with reduced motion', (tester) async {
      await pumpProgress(tester, 2, still: true);
      for (var i = 0; i < 3; i++) {
        expect(find.byKey(TrackingKeys.stageDone(i)), findsOneWidget);
      }
      expect(tester.takeException(), isNull);
    });
  });

  testWidgets('the tracking page shows the headline, the courier and the progress', (tester) async {
    final feed = FakeTrackingFeed();
    addTearDown(feed.dispose);
    final container = featureContainer(api: FakeCustomerApi(), feed: feed);
    await pumpFeature(tester, container, const TrackingScreen(code: 'A1B2C3', token: 'tok123'));
    await settle(tester, frames: 16);

    expect(find.byKey(TrackingKeys.headline), findsOneWidget);
    expect(find.text('on the way'), findsOneWidget);
    expect(find.byKey(TrackingKeys.courier), findsOneWidget);
    expect(find.text('Sami'), findsOneWidget);
    expect(find.byKey(TrackingKeys.progress), findsOneWidget);
    expect(find.byKey(TrackingKeys.stageDone(0)), findsOneWidget);
    expect(find.byKey(TrackingKeys.enjoy), findsNothing);

    feed.emit('track.tok123', 'tracking.updated', {
      'status': 'delivered',
      'status_label': 'Delivered',
      'is_final': true,
    });
    await settle(tester);
    expect(find.text('delivered'), findsOneWidget);
    expect(find.byKey(TrackingKeys.enjoy), findsOneWidget);
    expect(find.byKey(TrackingKeys.courier), findsNothing);
    expect(tester.takeException(), isNull);
  });
}
