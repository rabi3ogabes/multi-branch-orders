import 'package:flutter_test/flutter_test.dart';
import 'package:restaurant/src/accept/prep_time.dart';
import 'package:restaurant/src/accept/ticket_from_order.dart';
import 'package:restaurant/src/data/models.dart';
import 'package:restaurant/src/printing/ticket.dart';

import '../board/fixtures.dart';
import '../support/translations.dart';

void main() {
  group('prep time', () {
    test('prefills the AI prediction, else 15 min', () {
      expect(initialPrepMinutes(testOrder('A', predictedPrepMin: 22)), 22);
      expect(initialPrepMinutes(testOrder('A', predictedPrepMin: null)), kDefaultPrepMinutes);
    });

    test('a prediction outside 1–120 is clamped', () {
      expect(initialPrepMinutes(testOrder('A', predictedPrepMin: 0)), 1);
      expect(initialPrepMinutes(testOrder('A', predictedPrepMin: 300)), 120);
    });

    test('chips are −10 −5 +5 +10', () {
      expect(kPrepChipDeltas, [-10, -5, 5, 10]);
      expect(kPrepChipDeltas.map(prepDeltaLabel), ['−10', '−5', '+5', '+10']);
    });

    test('chips add and subtract, clamped to 1–120', () {
      expect(applyPrepDelta(15, 5), 20);
      expect(applyPrepDelta(15, -10), 5);
      expect(applyPrepDelta(4, -5), 1);
      expect(applyPrepDelta(8, -10), 1);
      expect(applyPrepDelta(118, 5), 120);
      expect(applyPrepDelta(115, 10), 120);
    });

    test('chips that would do nothing are disabled', () {
      expect(canApplyPrepDelta(1, -5), isFalse);
      expect(canApplyPrepDelta(1, 5), isTrue);
      expect(canApplyPrepDelta(120, 10), isFalse);
      expect(canApplyPrepDelta(120, -10), isTrue);
      expect(canApplyPrepDelta(3, -5), isTrue, reason: 'still moves to 1');
    });

    test('clampPrepMinutes', () {
      expect(clampPrepMinutes(-4), 1);
      expect(clampPrepMinutes(60), 60);
      expect(clampPrepMinutes(121), 120);
    });
  });

  group('ticketFromOrder', () {
    test('carries everything the kitchen ticket prints', () {
      final order = testOrder('K7Q4MZ', notes: 'No onions', type: OrderType.pickup);
      final ticket = ticketFromOrder(order, brandName: 'Burger House', branchName: 'Olaya');

      expect(ticket.code, 'K7Q4MZ');
      expect(ticket.type, TicketOrderType.pickup);
      expect(ticket.brandName, 'Burger House');
      expect(ticket.branchName, 'Olaya');
      expect(ticket.notes, 'No onions');
      expect(ticket.customerName, 'Sara Ahmed');
      expect(ticket.customerPhoneLast4, '4821');
      expect(ticket.total, 6200);
      expect(ticket.currency, 'SAR');
      expect(ticket.paymentMethod, 'cash');
      expect(ticket.itemCount, 3);
      expect(ticket.lines.first.name, 'Classic');
      expect(ticket.lines.first.options, ['Cheese']);
      expect(ticket.deliveryAddress, isNull);
      expect(ticket.car, isNull);
    });

    test('a delivery ticket says what each number of the address is', () {
      loadEnglishStrings();
      final ticket = ticketFromOrder(
        testOrder(
          'QA66PL',
          type: OrderType.delivery,
          delivery: const OrderDelivery(
            address: DeliveryAddress(
              zone: '66',
              street: '840',
              building: '25',
              floor: '3',
              apartment: '12',
              directions: 'Green door',
            ),
          ),
        ),
      );
      expect(
        ticket.deliveryAddress,
        'Zone 66 · Street 840 · Building 25 · Floor 3 · Apartment 12 · Green door',
      );
    });

    test('a drive-thru ticket carries the car, its colour in the ticket language', () {
      final order = testOrder(
        'DT42KQ',
        type: OrderType.driveThru,
        driveThru: testDriveThru(lane: 2),
      );
      final ticket = ticketFromOrder(
        order,
        colorName: (color) => color == 'White' ? 'أبيض' : color,
      );

      expect(ticket.type, TicketOrderType.driveThru);
      expect(ticket.car!.color, 'أبيض');
      expect(ticket.car!.make, 'Land Cruiser');
      expect(ticket.car!.plate, '123456');
      expect(ticket.car!.lane, 'Lane 2');
      expect(ticket.carLine, 'أبيض Land Cruiser · 123456 · Lane 2');
      expect(ticket.deliveryAddress, isNull);
    });
  });
}
