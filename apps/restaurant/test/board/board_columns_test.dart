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
