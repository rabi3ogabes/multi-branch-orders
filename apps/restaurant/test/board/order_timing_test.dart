import 'package:flutter_test/flutter_test.dart';
import 'package:restaurant/src/board/order_timing.dart';
import 'package:restaurant/src/data/models.dart';
import 'package:ui_kit/ui_kit.dart' show OrderUrgency;

import 'fixtures.dart';

void main() {
  Duration min(int m) => Duration(minutes: m);

  group('urgencyOf', () {
    // Accepted at t0 with a 10 min prediction: ready at t0 + 10.
    final cooking = testOrder(
      'A',
      status: OrderStatus.preparing,
      acceptedAt: t0,
      readyAt: t0.add(min(10)),
      predictedPrepMin: 10,
    );

    test('on track before 80% of the predicted prep', () {
      expect(urgencyOf(cooking, t0.add(min(7))), OrderUrgency.onTrack);
    });

    test('amber from 80% of the predicted prep', () {
      expect(urgencyOf(cooking, t0.add(min(8))), OrderUrgency.atRisk);
      expect(urgencyOf(cooking, t0.add(min(10))), OrderUrgency.atRisk);
    });

    test('red once past the predicted ready time', () {
      final justAfter = t0.add(min(10)).add(const Duration(seconds: 1));
      expect(urgencyOf(cooking, justAfter), OrderUrgency.late);
    });

    test('red when the server says it is late, whatever the local clock', () {
      final overdue = testOrder(
        'B',
        status: OrderStatus.preparing,
        readyAt: t0.add(min(30)),
        sincePlacedSec: 60,
        lateBySec: 45,
      );
      expect(urgencyOf(overdue, t0), OrderUrgency.late);
    });

    test('without ready_at, counts from acceptance (or placement)', () {
      final waiting = testOrder('C', predictedPrepMin: 10);
      expect(urgencyOf(waiting, t0.add(min(5))), OrderUrgency.onTrack);
      expect(urgencyOf(waiting, t0.add(min(9))), OrderUrgency.atRisk);
      expect(urgencyOf(waiting, t0.add(min(11))), OrderUrgency.late);
    });

    test('no prediction and no ready time stays on track', () {
      final unknown = testOrder('D', predictedPrepMin: null);
      expect(urgencyOf(unknown, t0.add(min(90))), OrderUrgency.onTrack);
    });

    test('ready and out orders are done for the kitchen', () {
      for (final status in [OrderStatus.ready, OrderStatus.onTheWay]) {
        final done = testOrder(
          'E',
          status: status,
          readyAt: t0,
          sincePlacedSec: 3600,
          lateBySec: 600,
        );
        expect(urgencyOf(done, t0.add(min(60))), OrderUrgency.onTrack, reason: status.wire);
      }
    });

    test('a tablet clock that runs 7 minutes fast does not turn cards red', () {
      // The server answered at t0 + 2 min (its clock): placed 2 min ago.
      final order = testOrder(
        'F',
        status: OrderStatus.preparing,
        readyAt: t0.add(min(10)),
        predictedPrepMin: 10,
        sincePlacedSec: 120,
      );
      final receivedOnDevice = t0.add(min(9)); // device is 7 min ahead
      final skew = clockSkewOf(order, receivedOnDevice);
      expect(skew, min(7));
      expect(elapsedSincePlaced(order, receivedOnDevice, skew: skew), min(2));
      expect(urgencyOf(order, receivedOnDevice, skew: skew), OrderUrgency.onTrack);
      expect(urgencyOf(order, receivedOnDevice), OrderUrgency.atRisk);
    });
  });

  group('a drive-thru order held until its car sets off', () {
    // Accepted at t0 with a 10 min prediction, but no ready time: the
    // clock starts when the car sets off.
    Order held({bool stillHeld = true, OrderStatus status = OrderStatus.accepted}) => testOrder(
      'DT42KQ',
      status: status,
      type: OrderType.driveThru,
      acceptedAt: t0,
      predictedPrepMin: 10,
      driveThru: testDriveThru(startOnWay: true, held: stillHeld),
    );

    test('never turns amber or red while it waits for the car', () {
      expect(urgencyOf(held(), t0.add(min(9))), OrderUrgency.onTrack);
      expect(urgencyOf(held(), t0.add(min(45))), OrderUrgency.onTrack);
      expect(
        urgencyOf(held(status: OrderStatus.pendingAcceptance), t0.add(min(45))),
        OrderUrgency.onTrack,
      );
    });

    test('once released, it races the clock like any order', () {
      expect(urgencyOf(held(stillHeld: false), t0.add(min(45))), OrderUrgency.late);
    });
  });

  group('a drive-thru order waiting for its pickup time', () {
    test('never turns amber or red while it waits for its kitchen start', () {
      // Placed at t0 for a pickup at t0 + 30 with a 15 min prediction: past
      // its pickup time it would be red, but the kitchen hasn't started it.
      final waiting = testPickupTimeOrder('DT46KQ', pickupAt: t0.add(min(30)));
      expect(urgencyOf(waiting, t0.add(min(14))), OrderUrgency.onTrack);
      expect(urgencyOf(waiting, t0.add(min(45))), OrderUrgency.onTrack);
      final pending = testPickupTimeOrder(
        'DT47KQ',
        status: OrderStatus.pendingAcceptance,
        planned: false,
      );
      expect(urgencyOf(pending, t0.add(min(45))), OrderUrgency.onTrack);
    });

    test('once its kitchen start came, it races the clock like any order', () {
      final started = testPickupTimeOrder(
        'DT46KQ',
        pickupAt: t0.add(min(30)),
        scheduled: false,
      );
      expect(urgencyOf(started, t0.add(min(27))), OrderUrgency.atRisk);
      expect(urgencyOf(started, t0.add(min(45))), OrderUrgency.late);
    });
  });

  test('elapsed is never negative', () {
    expect(elapsedSincePlaced(testOrder('A'), t0.subtract(min(1))), Duration.zero);
  });
}
