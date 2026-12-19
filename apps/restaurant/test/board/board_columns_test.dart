import 'package:flutter_test/flutter_test.dart';
import 'package:restaurant/src/board/board_columns.dart';
import 'package:restaurant/src/board/order_summary.dart';
import 'package:restaurant/src/data/models.dart';

import 'fixtures.dart';

void main() {
  group('boardColumnOf', () {
    test('maps every open status to its column', () {
      const expected = {
        OrderStatus.placed: BoardColumn.incoming,
        OrderStatus.pendingAcceptance: BoardColumn.incoming,
        OrderStatus.accepted: BoardColumn.preparing,
        OrderStatus.preparing: BoardColumn.preparing,
        OrderStatus.ready: BoardColumn.ready,
        OrderStatus.driverAssigned: BoardColumn.out,
        OrderStatus.driverAtBranch: BoardColumn.out,
        OrderStatus.pickedUp: BoardColumn.out,
        OrderStatus.onTheWay: BoardColumn.out,
        OrderStatus.arrived: BoardColumn.out,
      };
      expected.forEach((status, column) {
        expect(boardColumnOf(status), column, reason: status.wire);
      });
    });

    test('finished and unknown orders leave the board', () {
      for (final status in [
        OrderStatus.delivered,
        OrderStatus.rejected,
        OrderStatus.cancelledByCustomer,
        OrderStatus.cancelledByBranch,
        OrderStatus.failedDelivery,
        OrderStatus.refunded,
        OrderStatus.unknown,
      ]) {
        expect(boardColumnOf(status), isNull, reason: status.wire);
      }
    });

    test('the New column is exactly the orders that ring', () {
      for (final status in OrderStatus.values) {
        expect(
          boardColumnOf(status) == BoardColumn.incoming,
          status.awaitsAcceptance,
          reason: status.wire,
        );
      }
    });
  });

  group('groupByColumn', () {
    test('sorts each column oldest first and keeps every column', () {
      final orders = [
        testOrder('C', placedAt: t0.add(const Duration(minutes: 2))),
        testOrder('A', placedAt: t0),
        testOrder('P', status: OrderStatus.preparing, placedAt: t0),
        testOrder('B', placedAt: t0.add(const Duration(minutes: 1))),
        testOrder('D', status: OrderStatus.delivered),
      ];
      final columns = groupByColumn<Order>(orders, (o) => o);

      expect(columns.keys, BoardColumn.values);
      expect(columns[BoardColumn.incoming]!.map((o) => o.code), ['A', 'B', 'C']);
      expect(columns[BoardColumn.preparing]!.map((o) => o.code), ['P']);
      expect(columns[BoardColumn.ready], isEmpty);
      expect(columns[BoardColumn.out], isEmpty);
    });

    test('ties on time sort by code, so refreshes never reshuffle cards', () {
      final orders = [testOrder('Z'), testOrder('M'), testOrder('B')];
      final columns = groupByColumn<Order>(orders, (o) => o);
      expect(columns[BoardColumn.incoming]!.map((o) => o.code), ['B', 'M', 'Z']);
    });

    test('cars at the window go first in Ready and Preparing, longest wait on top', () {
      Order car(String code, OrderStatus status, {required int placed, int? arrived}) =>
          testOrder(
            code,
            status: status,
            type: OrderType.driveThru,
            placedAt: t0.add(Duration(minutes: placed)),
            driveThru: testDriveThru(
              arrivedAt: arrived == null ? null : t0.add(Duration(minutes: arrived)),
              lane: arrived == null ? null : 2,
            ),
          );
      final orders = [
        testOrder('OLD', status: OrderStatus.ready),
        car('LATER', OrderStatus.ready, placed: 5, arrived: 30),
        car('NOTYET', OrderStatus.ready, placed: 1),
        car('FIRST', OrderStatus.ready, placed: 8, arrived: 20),
        testOrder('COOK', status: OrderStatus.preparing),
        car('HERE', OrderStatus.preparing, placed: 9, arrived: 25),
      ];
      final columns = groupByColumn<Order>(orders, (o) => o);

      expect(columns[BoardColumn.ready]!.map((o) => o.code), ['FIRST', 'LATER', 'OLD', 'NOTYET']);
      expect(columns[BoardColumn.preparing]!.map((o) => o.code), ['HERE', 'COOK']);
    });

    test('after the cars at the window come close cars, nearest first; then the rest', () {
      Order car(String code, {required int placed, int? arrived, int? distance}) => testOrder(
        code,
        status: OrderStatus.preparing,
        type: OrderType.driveThru,
        placedAt: t0.add(Duration(minutes: placed)),
        driveThru: testDriveThru(
          onTheWayAt: t0.add(Duration(minutes: placed + 1)),
          arrivedAt: arrived == null ? null : t0.add(Duration(minutes: arrived)),
          lane: arrived == null ? null : 1,
          distanceM: distance,
        ),
      );
      final orders = [
        testOrder('OLD', status: OrderStatus.preparing),
        car('FAR', placed: 2, distance: 4200),
        car('NEAR', placed: 9, distance: 300),
        car('HERE', placed: 8, arrived: 20),
        car('MID', placed: 4, distance: 1200),
        car('ROAD', placed: 1),
      ];
      final columns = groupByColumn<Order>(orders, (o) => o);

      // FAR is still outside the approach distance: it keeps its place in
      // the queue, like a car that shares no location.
      expect(columns[BoardColumn.preparing]!.map((o) => o.code), [
        'HERE',
        'NEAR',
        'MID',
        'OLD',
        'ROAD',
        'FAR',
      ]);
    });

    test('close cars at the same distance keep the queue order', () {
      Order car(String code, int placed) => testOrder(
        code,
        status: OrderStatus.ready,
        type: OrderType.driveThru,
        placedAt: t0.add(Duration(minutes: placed)),
        driveThru: testDriveThru(onTheWayAt: t0, distanceM: 800),
      );
      expect(compareInColumn(BoardColumn.ready, car('A', 1), car('B', 2)), lessThan(0));
      expect(compareInColumn(BoardColumn.ready, car('B', 2), car('A', 1)), greaterThan(0));
    });

    test('a close car never jumps the New column', () {
      final waiting = testOrder('WAIT', placedAt: t0);
      final close = testOrder(
        'CAR',
        type: OrderType.driveThru,
        placedAt: t0.add(const Duration(minutes: 3)),
        driveThru: testDriveThru(onTheWayAt: t0, distanceM: 500),
      );
      expect(compareInColumn(BoardColumn.incoming, close, waiting), greaterThan(0));
      expect(compareInColumn(BoardColumn.preparing, close, waiting), lessThan(0));
    });

    test('an arrival never jumps the New column', () {
      final waiting = testOrder('WAIT', placedAt: t0);
      final arrived = testOrder(
        'CAR',
        type: OrderType.driveThru,
        placedAt: t0.add(const Duration(minutes: 3)),
        driveThru: testDriveThru(arrivedAt: t0.add(const Duration(minutes: 4))),
      );
      expect(compareInColumn(BoardColumn.incoming, arrived, waiting), greaterThan(0));
      expect(compareInColumn(BoardColumn.ready, arrived, waiting), lessThan(0));
    });
  });

  group('held drive-thru orders ("start when I set off")', () {
    Order heldCar(String code, {required int placed, OrderStatus status = OrderStatus.accepted}) =>
        testOrder(
          code,
          status: status,
          type: OrderType.driveThru,
          placedAt: t0.add(Duration(minutes: placed)),
          driveThru: testDriveThru(startOnWay: true, held: true),
        );

    test('go below everything else in Preparing, oldest first among them', () {
      final orders = [
        heldCar('HELD2', placed: 2),
        testOrder(
          'COOK',
          status: OrderStatus.preparing,
          placedAt: t0.add(const Duration(minutes: 5)),
        ),
        heldCar('HELD1', placed: 1),
        testOrder(
          'CAR',
          status: OrderStatus.preparing,
          type: OrderType.driveThru,
          placedAt: t0.add(const Duration(minutes: 9)),
          driveThru: testDriveThru(onTheWayAt: t0, distanceM: 600),
        ),
        testOrder(
          'NEW',
          status: OrderStatus.accepted,
          placedAt: t0.add(const Duration(minutes: 7)),
        ),
      ];
      final columns = groupByColumn<Order>(orders, (o) => o);

      expect(columns[BoardColumn.preparing]!.map((o) => o.code), [
        'CAR',
        'COOK',
        'NEW',
        'HELD1',
        'HELD2',
      ]);
    });

    test('a released order takes its place in the queue again', () {
      final released = testOrder(
        'GO',
        status: OrderStatus.accepted,
        type: OrderType.driveThru,
        placedAt: t0.add(const Duration(minutes: 1)),
        driveThru: testDriveThru(onTheWayAt: t0, startOnWay: true),
      );
      final later = testOrder(
        'LATER',
        status: OrderStatus.preparing,
        placedAt: t0.add(const Duration(minutes: 3)),
      );
      expect(compareInColumn(BoardColumn.preparing, released, later), lessThan(0));
    });

    test('a held order never moves in the New column: it still needs accepting', () {
      final waiting = testOrder('WAIT', placedAt: t0.add(const Duration(minutes: 3)));
      final held = heldCar('HELD', placed: 0, status: OrderStatus.pendingAcceptance);
      expect(compareInColumn(BoardColumn.incoming, held, waiting), lessThan(0));
    });
  });

  group('drive-thru orders for a pickup time ("at a time I choose")', () {
    Order heldCar(String code, {required int placed}) => testOrder(
      code,
      status: OrderStatus.accepted,
      type: OrderType.driveThru,
      placedAt: t0.add(Duration(minutes: placed)),
      driveThru: testDriveThru(startOnWay: true, held: true),
    );

    test('wait with the held orders, last in Preparing, earliest kitchen start first', () {
      final orders = [
        heldCar('CAR', placed: 0),
        testPickupTimeOrder(
          'LATE',
          placedAt: t0.add(const Duration(minutes: 1)),
          pickupAt: t0.add(const Duration(hours: 3)),
        ),
        testOrder(
          'COOK',
          status: OrderStatus.preparing,
          placedAt: t0.add(const Duration(minutes: 8)),
        ),
        testPickupTimeOrder(
          'SOON',
          placedAt: t0.add(const Duration(minutes: 5)),
          pickupAt: t0.add(const Duration(minutes: 45)),
        ),
        testOrder(
          'NEW',
          status: OrderStatus.accepted,
          placedAt: t0.add(const Duration(minutes: 9)),
        ),
      ];
      final columns = groupByColumn<Order>(orders, (o) => o);

      expect(columns[BoardColumn.preparing]!.map((o) => o.code), [
        'COOK',
        'NEW',
        'SOON',
        'LATE',
        'CAR',
      ]);
    });

    test('the same kitchen start: oldest first, so the order is stable', () {
      final start = t0.add(const Duration(minutes: 40));
      final first = testPickupTimeOrder('B', placedAt: t0, kitchenStartAt: start);
      final second = testPickupTimeOrder(
        'A',
        placedAt: t0.add(const Duration(minutes: 2)),
        kitchenStartAt: start,
      );
      expect(compareInColumn(BoardColumn.preparing, first, second), lessThan(0));
    });

    test('once its kitchen start came, it takes its place in the queue again', () {
      final started = testPickupTimeOrder('GO', placedAt: t0, scheduled: false);
      final later = testOrder(
        'LATER',
        status: OrderStatus.preparing,
        placedAt: t0.add(const Duration(minutes: 3)),
      );
      expect(compareInColumn(BoardColumn.preparing, started, later), lessThan(0));
    });

    test('never moves in the New column: it still needs accepting', () {
      final waiting = testOrder('WAIT', placedAt: t0.add(const Duration(minutes: 3)));
      final pending = testPickupTimeOrder(
        'PICK',
        status: OrderStatus.pendingAcceptance,
        placedAt: t0,
        planned: false,
      );
      expect(pending.isWaitingForPickupTime, isTrue);
      expect(compareInColumn(BoardColumn.incoming, pending, waiting), lessThan(0));
    });
  });

  group('nextKitchenStatus', () {
    test('accepted → preparing → ready', () {
      final accepted = testOrder('A', status: OrderStatus.accepted);
      final preparing = testOrder('A', status: OrderStatus.preparing);
      expect(nextKitchenStatus(accepted), OrderStatus.preparing);
      expect(nextKitchenStatus(preparing), OrderStatus.ready);
    });

    test('a ready pickup is handed over; a ready delivery waits for the driver', () {
      expect(
        nextKitchenStatus(testOrder('A', status: OrderStatus.ready)),
        OrderStatus.delivered,
      );
      expect(
        nextKitchenStatus(
          testOrder('A', status: OrderStatus.ready, type: OrderType.delivery),
        ),
        isNull,
      );
    });

    test('a ready drive-thru is handed to the car', () {
      final order = testOrder(
        'A',
        status: OrderStatus.ready,
        type: OrderType.driveThru,
        driveThru: testDriveThru(arrivedAt: t0, lane: 2),
      );
      expect(order.isCollected, isTrue);
      expect(nextKitchenStatus(order), OrderStatus.delivered);
      expect(
        nextKitchenStatus(testOrder('B', status: OrderStatus.ready, type: OrderType.driveThru)),
        OrderStatus.delivered,
        reason: 'the car does not have to be at the window yet',
      );
    });

    test('new and out orders have no one-tap action', () {
      expect(nextKitchenStatus(testOrder('A')), isNull);
      expect(nextKitchenStatus(testOrder('A', status: OrderStatus.onTheWay)), isNull);
    });
  });

  group('itemsSummary', () {
    test('quantities, names and compact options', () {
      expect(itemsSummary(testOrder('A').items), '2× Classic (Cheese) · 1× Fries');
    });

    test('first name only', () {
      expect(customerFirstName(testOrder('A', customerName: '  Sara   Ahmed ')), 'Sara');
      expect(customerFirstName(testOrder('A', customerName: null)), isNull);
    });
  });
}
