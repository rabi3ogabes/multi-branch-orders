import 'package:core/core.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:restaurant/src/realtime/branch_event.dart';

RealtimeEvent _event(String name, Map<String, Object?> data) =>
    RealtimeEvent(channel: 'private-branch.3', name: name, data: data);

void main() {
  group('order.customer_checked_in', () {
    test('an arrival carries the code, lane and time', () {
      final event = BranchEvent.parse(
        _event('order.customer_checked_in', const {
          'id': 41,
          'code': 'DT42KQ',
          'branch_id': 3,
          'kind': 'arrived',
          'lane': 2,
          'at': '2026-12-16T15:14:00+03:00',
        }),
      );

      expect(event, isA<CustomerCheckedIn>());
      final checkIn = event as CustomerCheckedIn;
      expect(checkIn.orderId, 41);
      expect(checkIn.code, 'DT42KQ');
      expect(checkIn.branchId, 3);
      expect(checkIn.kind, CheckInKind.arrived);
      expect(checkIn.isArrival, isTrue);
      expect(checkIn.lane, 2);
      expect(checkIn.at, DateTime.utc(2026, 12, 16, 12, 14));
    });

    test('"on the way" is not an arrival; Echo-style dotted names work too', () {
      final event = BranchEvent.parse(
        _event('.order.customer_checked_in', const {
          'id': 41,
          'code': 'DT42KQ',
          'branch_id': 3,
          'kind': 'on_the_way',
          'lane': null,
          'at': '2026-12-16T12:05:00Z',
        }),
      );

      final checkIn = event as CustomerCheckedIn;
      expect(checkIn.kind, CheckInKind.onTheWay);
      expect(checkIn.isArrival, isFalse);
      expect(checkIn.lane, isNull);
      expect(checkIn.distanceM, isNull, reason: 'no shared location');
    });

    test('a car coming close carries its distance; it is not an arrival', () {
      final event = BranchEvent.parse(
        _event('order.customer_checked_in', const {
          'id': 41,
          'code': 'DT42KQ',
          'branch_id': 3,
          'kind': 'close',
          'lane': null,
          'distance_m': 1380,
          'at': '2026-12-16T12:09:00Z',
        }),
      );

      final checkIn = event as CustomerCheckedIn;
      expect(checkIn.kind, CheckInKind.close);
      expect(checkIn.isClose, isTrue);
      expect(checkIn.isArrival, isFalse);
      expect(checkIn.distanceM, 1380);
      expect(checkIn.at, DateTime.utc(2026, 12, 16, 12, 9));
    });

    test('a location update is neither close nor an arrival', () {
      final event = BranchEvent.parse(
        _event('order.customer_checked_in', const {
          'code': 'DT42KQ',
          'kind': 'located',
          'distance_m': 3150,
        }),
      );

      final checkIn = event as CustomerCheckedIn;
      expect(checkIn.kind, CheckInKind.located);
      expect(checkIn.isClose, isFalse);
      expect(checkIn.isArrival, isFalse);
      expect(checkIn.distanceM, 3150);
    });

    test('an automatic check-in at a branch with several lanes has no lane yet', () {
      final event = BranchEvent.parse(
        _event('order.customer_checked_in', const {
          'code': 'DT42KQ',
          'kind': 'arrived',
          'lane': null,
          'distance_m': 90,
        }),
      );

      final checkIn = event as CustomerCheckedIn;
      expect(checkIn.isArrival, isTrue);
      expect(checkIn.lane, isNull);
      expect(checkIn.distanceM, 90);
    });

    test('a check-in that released a held order says so', () {
      final event = BranchEvent.parse(
        _event('order.customer_checked_in', const {
          'code': 'DT42KQ',
          'kind': 'on_the_way',
          'lane': null,
          'distance_m': null,
          'released': true,
          'at': '2026-12-16T12:05:00Z',
        }),
      );

      final checkIn = event as CustomerCheckedIn;
      expect(checkIn.kind, CheckInKind.onTheWay);
      expect(checkIn.released, isTrue);
      expect(checkIn.isArrival, isFalse);
    });

    test('a pickup-time order\'s kitchen start: released, and never a car signal', () {
      final event = BranchEvent.parse(
        _event('order.customer_checked_in', const {
          'code': 'DT46KQ',
          'kind': 'start',
          'lane': null,
          'distance_m': null,
          'released': true,
          'at': '2026-12-16T16:15:00Z',
        }),
      );

      final checkIn = event as CustomerCheckedIn;
      expect(checkIn.kind, CheckInKind.start);
      expect(checkIn.released, isTrue);
      expect(checkIn.isKitchenStart, isTrue);
      expect(checkIn.isArrival, isFalse);
      expect(checkIn.isClose, isFalse);
      expect(checkIn.lane, isNull);
      expect(checkIn.distanceM, isNull);
      expect(checkIn.at, DateTime.utc(2026, 12, 16, 16, 15));
      expect(CheckInKind.fromJson('start'), CheckInKind.start);
    });

    test('"released" is false when absent (older backends) or false', () {
      final absent = BranchEvent.parse(
        _event('order.customer_checked_in', const {'code': 'DT42KQ', 'kind': 'on_the_way'}),
      );
      final notReleased = BranchEvent.parse(
        _event('order.customer_checked_in', const {
          'code': 'DT42KQ',
          'kind': 'close',
          'distance_m': 1380,
          'released': false,
        }),
      );
      expect((absent as CustomerCheckedIn).released, isFalse);
      expect((notReleased as CustomerCheckedIn).released, isFalse);
    });

    test('an unknown kind is kept but never treated as an arrival', () {
      final event = BranchEvent.parse(
        _event('order.customer_checked_in', const {'code': 'DT42KQ', 'kind': 'parked'}),
      );
      expect((event as CustomerCheckedIn).kind, CheckInKind.unknown);
      expect(event.isArrival, isFalse);
    });

    test('a payload without a code is ignored safely', () {
      final event = BranchEvent.parse(
        _event('order.customer_checked_in', const {'kind': 'arrived'}),
      );
      expect(event, isA<UnknownBranchEvent>());
    });
  });
}
