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
