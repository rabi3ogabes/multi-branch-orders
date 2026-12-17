import 'package:driver/src/data/models.dart';
import 'package:driver/src/trip/context_action.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'trip_fixtures.dart';

void main() {
  group('TripStepAction.of', () {
    test('maps every next_action to one big button', () {
      final expected = {
        NextAction.arriveBranch: ('driver.trip.action.arrive_branch', ContextHandler.arriveBranch),
        NextAction.waitReady: ('driver.trip.action.wait_ready', ContextHandler.waitReady),
        NextAction.pickup: ('driver.trip.action.pickup', ContextHandler.pickupSheet),
        NextAction.arriveCustomer: (
          'driver.trip.action.arrive_customer',
          ContextHandler.arriveCustomer,
        ),
        NextAction.deliver: ('driver.trip.action.deliver', ContextHandler.deliverSheet),
        NextAction.done: ('driver.trip.action.done', ContextHandler.finish),
      };
      for (final next in NextAction.values) {
        final action = TripStepAction.of(next);
        expect(action.next, next);
        expect((action.labelKey, action.handler), expected[next], reason: '$next');
      }
    });

    test('only waiting for the kitchen is disabled', () {
      for (final next in NextAction.values) {
        expect(TripStepAction.of(next).enabled, next != NextAction.waitReady, reason: '$next');
      }
    });

    test('pickup and deliver open a sheet; the rest act directly', () {
      expect(TripStepAction.of(NextAction.pickup).opensSheet, isTrue);
      expect(TripStepAction.of(NextAction.deliver).opensSheet, isTrue);
      expect(TripStepAction.of(NextAction.arriveBranch).opensSheet, isFalse);
      expect(TripStepAction.of(NextAction.arriveCustomer).opensSheet, isFalse);
      expect(TripStepAction.of(NextAction.done).opensSheet, isFalse);
    });

    test('a cash stop asks the driver to collect before delivering', () {
      final cash = makeTrip(nextAction: 'deliver').stops.single;
      final card = makeTrip(
        nextAction: 'deliver',
        stops: [stopJson(payment: 'card')],
      ).stops.single;

      final forCash = TripStepAction.of(NextAction.deliver, stop: cash);
      final forCard = TripStepAction.of(NextAction.deliver, stop: card);
      expect(forCash.labelKey, 'driver.trip.action.deliver_cash');
      expect(forCard.labelKey, 'driver.trip.action.deliver');
      expect(forCash.handler, ContextHandler.deliverSheet);
    });

    test('every action has an icon', () {
      for (final next in NextAction.values) {
        expect(TripStepAction.of(next).icon, isA<IconData>());
      }
    });
  });
}
