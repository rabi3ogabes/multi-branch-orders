import 'package:customer/src/data/models.dart';
import 'package:customer/src/drive_thru/check_in_card.dart';
import 'package:customer/src/tracking/tracking_screen.dart';
import 'package:flutter_test/flutter_test.dart';

import '../storefront/feature_harness.dart';
import '../support/translations.dart';

const _arrivedAt = '2026-12-17T12:20:00Z';

/// The tracking page of an open drive-thru order, for its signed-in owner.
/// Returns the feed so the test can close the order at the end.
Future<FakeTrackingFeed> _pumpTracking(WidgetTester tester, FakeCustomerApi api) async {
  final feed = FakeTrackingFeed();
  addTearDown(feed.dispose);
  api.trackingResult = Tracking.fromJson(
    trackingJson(status: 'preparing', type: 'drive_thru', withDriver: false),
  );
  final container = featureContainer(api: api, feed: feed, session: signedInSession());
  await pumpFeature(
    tester,
    container,
    const TrackingScreen(code: 'A1B2C3', token: 'tok123'),
    height: 2600,
  );
  await settle(tester);
  return feed;
}

/// Ends the live updates, so no timer outlives the test.
Future<void> _close(WidgetTester tester, FakeTrackingFeed feed) async {
  feed.emit('track.tok123', 'tracking.updated', {'status': 'delivered', 'is_final': true});
  await settle(tester);
}

void main() {
  test('a ready drive-thru order says so in one line', () {
    loadEnglishStrings();
    expect(trackingHeadline('ready', OrderType.driveThru, 'Ready'), ('', 'Ready, drive up'));
    expect(trackingHeadline('delivered', OrderType.driveThru, 'Delivered'), (
      'Your order was',
      'collected',
    ));
  });

  group('drive-thru check-in', () {
    testWidgets('shows the car, "I\'m here" and "I\'m on my way", like pickup otherwise', (
      tester,
    ) async {
      final api = FakeCustomerApi()..history = [driveThruOrder()];
      final feed = await _pumpTracking(tester, api);

      expect(find.byKey(CheckInKeys.card), findsOneWidget);
      expect(find.text('123456'), findsOneWidget);
      expect(find.byKey(CheckInKeys.here), findsOneWidget);
      expect(find.byKey(CheckInKeys.onTheWay), findsOneWidget);
      expect(find.text('Drive up'), findsOneWidget);
      expect(find.text('Drive up to'), findsOneWidget);
      // No courier and no delivery code at the window.
      expect(find.byKey(TrackingKeys.code), findsNothing);
      expect(find.byKey(TrackingKeys.courier), findsNothing);
      expect(tester.takeException(), isNull);

      await _close(tester, feed);
      expect(find.byKey(CheckInKeys.card), findsNothing);
    });

    testWidgets('"I\'m on my way" tells the kitchen, then says so', (tester) async {
      final api = FakeCustomerApi()
        ..history = [driveThruOrder()]
        ..checkInResult = driveThruOrder(onTheWayAt: '2026-12-17T12:05:00Z');
      final feed = await _pumpTracking(tester, api);

      await tester.tap(find.byKey(CheckInKeys.onTheWay));
      await settle(tester);

      expect(api.calls, contains('onTheWay:A1B2C3'));
      expect(find.byKey(CheckInKeys.onTheWay), findsNothing);
      expect(find.byKey(CheckInKeys.onTheWayDone), findsOneWidget);
      expect(find.text("The kitchen knows you're coming"), findsOneWidget);
      expect(find.byKey(CheckInKeys.here), findsOneWidget);
      expect(tester.takeException(), isNull);
      await _close(tester, feed);
    });

    testWidgets('one lane: "I\'m here" checks in without asking', (tester) async {
      final api = FakeCustomerApi()
        ..history = [driveThruOrder()]
        ..checkInResult = driveThruOrder(lane: 1, arrivedAt: _arrivedAt);
      final feed = await _pumpTracking(tester, api);

      await tester.tap(find.byKey(CheckInKeys.here));
      await settle(tester);

      expect(find.byKey(CheckInKeys.lanes), findsNothing);
      expect(api.calls, contains('arrived:A1B2C3'));
      expect(api.lastLane, isNull);
      expect(find.byKey(CheckInKeys.hereDone), findsOneWidget);
      expect(find.text("We're bringing it out to your car"), findsOneWidget);
      expect(find.byKey(CheckInKeys.here), findsNothing);
      expect(find.text('123456'), findsOneWidget);
      expect(tester.takeException(), isNull);
      await _close(tester, feed);
    });

    testWidgets('two lanes: "I\'m here" asks which lane and sends it', (tester) async {
      const lanes = ['Lane 1', 'Lane 2'];
      final api = FakeCustomerApi()
        ..history = [driveThruOrder(lanes: lanes)]
        ..checkInResult = driveThruOrder(lanes: lanes, lane: 2, arrivedAt: _arrivedAt);
      final feed = await _pumpTracking(tester, api);

      await tester.tap(find.byKey(CheckInKeys.here));
      await settle(tester);
      expect(find.byKey(CheckInKeys.lanes), findsOneWidget);
      expect(find.text('Which lane are you in?'), findsOneWidget);
      expect(api.calls, isNot(contains('arrived:A1B2C3')));

      await tester.tap(find.byKey(CheckInKeys.lane(2)));
      await settle(tester);

      expect(find.byKey(CheckInKeys.lanes), findsNothing);
      expect(api.calls, contains('arrived:A1B2C3'));
      expect(api.lastLane, 2);
      expect(find.text("We're bringing it out to you in Lane 2"), findsOneWidget);
      expect(find.byKey(CheckInKeys.changeLane), findsOneWidget);
      expect(tester.takeException(), isNull);
      await _close(tester, feed);
    });

    testWidgets('an arrived order opens on the confirmation', (tester) async {
      final api = FakeCustomerApi()..history = [driveThruOrder(lane: 1, arrivedAt: _arrivedAt)];
      final feed = await _pumpTracking(tester, api);

      expect(find.byKey(CheckInKeys.hereDone), findsOneWidget);
      expect(find.byKey(CheckInKeys.here), findsNothing);
      expect(find.byKey(CheckInKeys.onTheWay), findsNothing);
      expect(tester.takeException(), isNull);
      await _close(tester, feed);
    });

    testWidgets('guests see no check-in', (tester) async {
      final feed = FakeTrackingFeed();
      addTearDown(feed.dispose);
      final api = FakeCustomerApi()
        ..history = [driveThruOrder()]
        ..trackingResult = Tracking.fromJson(
          trackingJson(status: 'preparing', type: 'drive_thru', withDriver: false),
        );
      final container = featureContainer(api: api, feed: feed);
      await pumpFeature(tester, container, const TrackingScreen(code: 'A1B2C3', token: 'tok123'));
      await settle(tester);

      expect(find.byKey(CheckInKeys.card), findsNothing);
      expect(api.calls, isNot(contains('order:A1B2C3')));
      expect(tester.takeException(), isNull);
      await _close(tester, feed);
    });
  });
}
