import 'package:customer/src/data/models.dart';
import 'package:customer/src/drive_thru/check_in_card.dart';
import 'package:customer/src/drive_thru/location_share.dart';
import 'package:customer/src/location/location_controller.dart';
import 'package:customer/src/shared/formatters.dart';
import 'package:customer/src/tracking/tracking_screen.dart';
import 'package:flutter_test/flutter_test.dart';

import '../storefront/feature_harness.dart';
import '../support/translations.dart';

const _arrivedAt = '2026-12-17T12:20:00Z';

/// Late tonight on the phone's clock (still "today" whenever the test runs).
DateTime _tonight() {
  final now = DateTime.now();
  return DateTime(now.year, now.month, now.day, 23, 45);
}

/// Tomorrow at lunch on the phone's clock.
DateTime _tomorrowLunch() {
  final now = DateTime.now();
  return DateTime(now.year, now.month, now.day + 1, 12, 30);
}

String _iso(DateTime time) => time.toUtc().toIso8601String();

/// The tracking page of an open drive-thru order, for its signed-in owner.
/// Returns the feed so the test can close the order at the end.
Future<FakeTrackingFeed> _pumpTracking(
  WidgetTester tester,
  FakeCustomerApi api, {
  PositionSource? positions,
}) async {
  final feed = FakeTrackingFeed();
  addTearDown(feed.dispose);
  api.trackingResult = Tracking.fromJson(
    trackingJson(status: 'preparing', type: 'drive_thru', withDriver: false),
  );
  final container = featureContainer(
    api: api,
    feed: feed,
    session: signedInSession(),
    positions: positions,
  );
  await pumpFeature(
    tester,
    container,
    const TrackingScreen(code: 'A1B2C3', token: 'tok123'),
    height: 2600,
  );
  await settle(tester);
  return feed;
}

/// A device position the test moves; closed at tear-down.
FakePositionSource _positions({LocationIssue? issue}) {
  final positions = FakePositionSource(issue: issue);
  addTearDown(positions.dispose);
  return positions;
}

/// How many positions reached the server.
int _shares(FakeCustomerApi api) => api.calls.where((c) => c == 'shareLocation:A1B2C3').length;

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

  test('the distance reads in metres, then kilometres', () {
    loadEnglishStrings();
    expect(driveThruDistance(846), '850 m away');
    expect(driveThruDistance(60), '60 m away');
    expect(driveThruDistance(996), '1.0 km away');
    expect(driveThruDistance(2430), '2.4 km away');
    expect(driveThruDistance(9960), '10 km away');
    expect(driveThruDistance(12400), '12 km away');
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

    testWidgets('a held order waits for "I\'m on my way", then says the kitchen started', (
      tester,
    ) async {
      final api = FakeCustomerApi()
        ..history = [driveThruOrder(held: true)]
        ..checkInResult = driveThruOrder(startOnWay: true, onTheWayAt: '2026-12-17T12:05:00Z');
      final feed = await _pumpTracking(tester, api);

      expect(find.byKey(CheckInKeys.held), findsOneWidget);
      expect(find.text('Waiting for you to set off'), findsOneWidget);
      expect(find.byKey(CheckInKeys.onTheWay), findsOneWidget);
      expect(find.byKey(CheckInKeys.here), findsOneWidget);
      expect(find.text('The kitchen has started your order'), findsNothing);

      await tester.tap(find.byKey(CheckInKeys.onTheWay));
      await settle(tester);

      expect(api.calls, contains('onTheWay:A1B2C3'));
      expect(find.byKey(CheckInKeys.held), findsNothing);
      expect(find.byKey(CheckInKeys.onTheWayDone), findsOneWidget);
      expect(find.text('The kitchen has started your order'), findsOneWidget);
      expect(tester.takeException(), isNull);
      await _close(tester, feed);
    });

    testWidgets('a "When I set off" order already started shows no hold and no toast', (
      tester,
    ) async {
      final api = FakeCustomerApi()
        ..history = [driveThruOrder(startOnWay: true, onTheWayAt: '2026-12-17T12:05:00Z')];
      final feed = await _pumpTracking(tester, api);

      expect(find.byKey(CheckInKeys.held), findsNothing);
      expect(find.text('The kitchen has started your order'), findsNothing);
      expect(tester.takeException(), isNull);
      await _close(tester, feed);
    });

    testWidgets('a pickup-time order says when; "I\'m here" early starts it at once', (
      tester,
    ) async {
      final pickupAt = _tonight();
      final api = FakeCustomerApi()
        ..history = [driveThruOrder(status: 'placed', scheduled: true, pickupAt: _iso(pickupAt))]
        ..checkInResult = driveThruOrder(lane: 1, arrivedAt: _arrivedAt, pickupAt: _iso(pickupAt));
      final feed = await _pumpTracking(tester, api);

      expect(find.byKey(CheckInKeys.scheduled), findsOneWidget);
      expect(find.byKey(CheckInKeys.held), findsNothing);
      expect(find.text('Pickup at ${clockTime(pickupAt)}'), findsOneWidget);
      // Not accepted yet: no kitchen start to name.
      expect(find.text('The kitchen starts in time for your pickup.'), findsOneWidget);
      expect(find.byKey(CheckInKeys.here), findsOneWidget);
      expect(find.byKey(CheckInKeys.onTheWay), findsOneWidget);
      expect(find.text('The kitchen has started your order'), findsNothing);

      await tester.tap(find.byKey(CheckInKeys.here));
      await settle(tester);

      expect(api.calls, contains('arrived:A1B2C3'));
      expect(find.byKey(CheckInKeys.scheduled), findsNothing);
      expect(find.byKey(CheckInKeys.hereDone), findsOneWidget);
      expect(find.text('The kitchen has started your order'), findsOneWidget);
      expect(tester.takeException(), isNull);
      await _close(tester, feed);
    });

    testWidgets('the kitchen start of a pickup time shows live, said once', (tester) async {
      final pickupAt = _tonight();
      // Due already: the server starts it, and the page hears of it.
      final startAt = DateTime.now().subtract(const Duration(minutes: 1));
      final api = FakeCustomerApi()
        ..history = [
          driveThruOrder(
            status: 'accepted',
            scheduled: true,
            pickupAt: _iso(pickupAt),
            kitchenStartAt: _iso(startAt),
          ),
        ];
      final feed = await _pumpTracking(tester, api);

      expect(find.byKey(CheckInKeys.scheduled), findsOneWidget);
      expect(
        find.text('The kitchen starts at ${clockTime(startAt)} so it’s fresh when you pull up.'),
        findsOneWidget,
      );
      expect(find.text('The kitchen has started your order'), findsNothing);

      api.history = [
        driveThruOrder(pickupAt: _iso(pickupAt), kitchenStartAt: _iso(startAt)),
      ];
      feed.emit('track.tok123', 'tracking.updated', {'status': 'preparing'});
      await settle(tester);

      expect(find.byKey(CheckInKeys.scheduled), findsNothing);
      expect(find.text('The kitchen has started your order'), findsOneWidget);
      expect(find.byKey(CheckInKeys.here), findsOneWidget);
      expect(tester.takeException(), isNull);
      await _close(tester, feed);
    });

    testWidgets('a pickup time tomorrow names the day; nothing is re-read before its start', (
      tester,
    ) async {
      final pickupAt = _tomorrowLunch();
      final startAt = pickupAt.subtract(const Duration(minutes: 15));
      final api = FakeCustomerApi()
        ..history = [
          driveThruOrder(
            status: 'accepted',
            scheduled: true,
            pickupAt: _iso(pickupAt),
            kitchenStartAt: _iso(startAt),
          ),
        ];
      final feed = await _pumpTracking(tester, api);

      expect(find.text('Pickup at Tomorrow · ${clockTime(pickupAt)}'), findsOneWidget);
      expect(
        find.text('The kitchen starts at ${clockTime(startAt)} so it’s fresh when you pull up.'),
        findsOneWidget,
      );
      int reads() => api.calls.where((c) => c == 'order:A1B2C3').length;
      final before = reads();

      feed.emit('track.tok123', 'tracking.updated', {'status': 'preparing'});
      await settle(tester);

      expect(reads(), before);
      expect(find.byKey(CheckInKeys.scheduled), findsOneWidget);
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

  group('drive-thru shared location', () {
    testWidgets('one tap shares the location and shows how far away the car is', (tester) async {
      final positions = _positions();
      final api = FakeCustomerApi()
        ..history = [driveThruOrder()]
        ..shareResults.add(driveThruOrder(distanceM: 2430));
      final feed = await _pumpTracking(tester, api, positions: positions);

      expect(find.byKey(CheckInKeys.share), findsOneWidget);
      expect(find.text('Share my location'), findsOneWidget);
      expect(positions.watched, isFalse);

      await tester.tap(find.byKey(CheckInKeys.share));
      await settle(tester);
      expect(positions.watched, isTrue);
      expect(find.byKey(CheckInKeys.sharing), findsOneWidget);
      expect(find.text('Sharing your location'), findsOneWidget);
      expect(find.byKey(CheckInKeys.distance), findsNothing);
      expect(_shares(api), 0);

      positions.move(25.29, 51.53);
      await settle(tester);

      expect(_shares(api), 1);
      expect(api.sharedPositions, [(lat: 25.29, lng: 51.53)]);
      expect(find.byKey(CheckInKeys.distance), findsOneWidget);
      expect(find.text('2.4 km away'), findsOneWidget);
      // "I'm here" stays as the fallback.
      expect(find.byKey(CheckInKeys.here), findsOneWidget);
      expect(tester.takeException(), isNull);

      // Leaving the page stops following the device.
      await _close(tester, feed);
      expect(find.byKey(CheckInKeys.card), findsNothing);
      expect(positions.watched, isFalse);
    });

    testWidgets('sends at most one position every 20 s, the newest', (tester) async {
      final positions = _positions();
      final api = FakeCustomerApi()
        ..history = [driveThruOrder()]
        ..shareResults.add(driveThruOrder(distanceM: 5200));
      final feed = await _pumpTracking(tester, api, positions: positions);
      await tester.tap(find.byKey(CheckInKeys.share));
      await settle(tester);

      positions.move(25.20, 51.40);
      await settle(tester);
      positions.move(25.21, 51.41);
      await settle(tester);
      expect(_shares(api), 1);

      positions.move(25.22, 51.42);
      await tester.pump(LocationShare.interval);
      await settle(tester);

      expect(_shares(api), 2);
      expect(api.sharedPositions, [(lat: 25.20, lng: 51.40), (lat: 25.22, lng: 51.42)]);
      expect(tester.takeException(), isNull);
      await _close(tester, feed);
    });

    testWidgets('inside the approach distance the kitchen is on it', (tester) async {
      final positions = _positions();
      final api = FakeCustomerApi()
        ..history = [driveThruOrder()]
        ..shareResults.add(driveThruOrder(distanceM: 900, onTheWayAt: '2026-12-17T12:10:00Z'));
      final feed = await _pumpTracking(tester, api, positions: positions);
      expect(find.byKey(CheckInKeys.onTheWay), findsOneWidget);

      await tester.tap(find.byKey(CheckInKeys.share));
      await settle(tester);
      positions.move(25.28, 51.52);
      await settle(tester);

      expect(find.byKey(CheckInKeys.closeDone), findsOneWidget);
      expect(find.text("You're close, the kitchen is on it"), findsOneWidget);
      expect(find.text('900 m away'), findsOneWidget);
      expect(find.byKey(CheckInKeys.onTheWay), findsNothing);
      expect(find.byKey(CheckInKeys.onTheWayDone), findsNothing);
      expect(find.byKey(CheckInKeys.here), findsOneWidget);
      expect(tester.takeException(), isNull);
      await _close(tester, feed);
    });

    testWidgets('checked in by the server with two lanes: asks the lane on the card', (
      tester,
    ) async {
      const lanes = ['Lane 1', 'Lane 2'];
      final positions = _positions();
      final api = FakeCustomerApi()
        ..history = [driveThruOrder(lanes: lanes)]
        ..shareResults.add(driveThruOrder(lanes: lanes, arrivedAt: _arrivedAt, distanceM: 60))
        ..checkInResult = driveThruOrder(lanes: lanes, lane: 2, arrivedAt: _arrivedAt);
      final feed = await _pumpTracking(tester, api, positions: positions);

      await tester.tap(find.byKey(CheckInKeys.share));
      await settle(tester);
      positions.move(25.2854, 51.5310);
      await settle(tester);

      expect(find.byKey(CheckInKeys.pickLane), findsOneWidget);
      expect(find.text("You're here. Which lane are you in?"), findsOneWidget);
      expect(find.byKey(CheckInKeys.lane(1)), findsOneWidget);
      expect(find.byKey(CheckInKeys.lane(2)), findsOneWidget);
      // Right on the card, not in a sheet; and nothing left to share.
      expect(find.byKey(CheckInKeys.lanes), findsNothing);
      expect(find.byKey(CheckInKeys.here), findsNothing);
      expect(positions.watched, isFalse);
      expect(api.calls, isNot(contains('arrived:A1B2C3')));

      await tester.tap(find.byKey(CheckInKeys.lane(2)));
      await settle(tester);

      expect(api.calls, contains('arrived:A1B2C3'));
      expect(api.lastLane, 2);
      expect(find.byKey(CheckInKeys.pickLane), findsNothing);
      expect(find.text("We're bringing it out to you in Lane 2"), findsOneWidget);
      expect(tester.takeException(), isNull);
      await _close(tester, feed);
    });

    testWidgets('a first shared location releases a held order, said once', (tester) async {
      final positions = _positions();
      final api = FakeCustomerApi()
        ..history = [driveThruOrder(held: true)]
        ..shareResults.add(driveThruOrder(startOnWay: true, distanceM: 4200));
      final feed = await _pumpTracking(tester, api, positions: positions);
      expect(find.byKey(CheckInKeys.held), findsOneWidget);

      await tester.tap(find.byKey(CheckInKeys.share));
      await settle(tester);
      expect(find.byKey(CheckInKeys.held), findsOneWidget);

      positions.move(25.20, 51.40);
      await settle(tester);

      expect(_shares(api), 1);
      expect(find.byKey(CheckInKeys.held), findsNothing);
      expect(find.text('The kitchen has started your order'), findsOneWidget);
      expect(find.text('4.2 km away'), findsOneWidget);
      expect(tester.takeException(), isNull);
      await _close(tester, feed);
    });

    testWidgets('refused location says so and sends nothing', (tester) async {
      final positions = _positions(issue: LocationIssue.denied);
      final api = FakeCustomerApi()..history = [driveThruOrder()];
      final feed = await _pumpTracking(tester, api, positions: positions);

      await tester.tap(find.byKey(CheckInKeys.share));
      await settle(tester);

      expect(positions.watchCount, 1);
      expect(find.byKey(CheckInKeys.locationOff), findsOneWidget);
      expect(find.text("Location is off. Tap “I'm here” when you pull in."), findsOneWidget);
      expect(find.byKey(CheckInKeys.sharing), findsNothing);
      expect(find.byKey(CheckInKeys.share), findsOneWidget);
      expect(find.byKey(CheckInKeys.here), findsOneWidget);
      expect(_shares(api), 0);
      expect(tester.takeException(), isNull);
      await _close(tester, feed);
    });

    testWidgets('"Stop" stops sending', (tester) async {
      final positions = _positions();
      final api = FakeCustomerApi()
        ..history = [driveThruOrder()]
        ..shareResults.add(driveThruOrder(distanceM: 3100));
      final feed = await _pumpTracking(tester, api, positions: positions);
      await tester.tap(find.byKey(CheckInKeys.share));
      await settle(tester);
      positions.move(25.20, 51.40);
      await settle(tester);
      expect(_shares(api), 1);

      await tester.tap(find.byKey(CheckInKeys.stopSharing));
      await settle(tester);

      expect(find.byKey(CheckInKeys.sharing), findsNothing);
      expect(find.byKey(CheckInKeys.share), findsOneWidget);
      expect(positions.watched, isFalse);

      positions.move(25.25, 51.45);
      await tester.pump(LocationShare.interval);
      await settle(tester);
      expect(_shares(api), 1);
      expect(tester.takeException(), isNull);
      await _close(tester, feed);
    });
  });
}
