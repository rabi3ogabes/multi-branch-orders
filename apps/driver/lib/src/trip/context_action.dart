import 'package:flutter/material.dart';

import '../data/models.dart';

/// What swiping the trip's single context button does.
enum ContextHandler {
  /// Calls `arrivedAtBranch` straight away.
  arriveBranch,

  /// Nothing yet: the kitchen is still preparing. The button is disabled.
  waitReady,

  /// Opens the pickup sheet to tick every order code.
  pickupSheet,

  /// Calls `arrivedAtCustomer` for the current stop.
  arriveCustomer,

  /// Opens the deliver sheet (OTP or photo, plus cash for COD).
  deliverSheet,

  /// The trip is complete: back to the home screen.
  finish,
}

/// The single context button of the trip screen, derived only from the
/// server's `next_action`. Pure, so it is unit tested without widgets.
@immutable
class TripStepAction {
  const TripStepAction({
    required this.next,
    required this.labelKey,
    required this.icon,
    required this.handler,
    required this.enabled,
  });

  /// Maps [next] to its button. [stop] is the current stop; a cash stop gets
  /// the "collect and deliver" label, so the driver never forgets the money.
  factory TripStepAction.of(NextAction next, {TripStop? stop}) => switch (next) {
    NextAction.arriveBranch => const TripStepAction(
      next: NextAction.arriveBranch,
      labelKey: 'driver.trip.action.arrive_branch',
      icon: Icons.storefront_rounded,
      handler: ContextHandler.arriveBranch,
      enabled: true,
    ),
    NextAction.waitReady => const TripStepAction(
      next: NextAction.waitReady,
      labelKey: 'driver.trip.action.wait_ready',
      icon: Icons.hourglass_top_rounded,
      handler: ContextHandler.waitReady,
      enabled: false,
    ),
    NextAction.pickup => const TripStepAction(
      next: NextAction.pickup,
      labelKey: 'driver.trip.action.pickup',
      icon: Icons.shopping_bag_rounded,
      handler: ContextHandler.pickupSheet,
      enabled: true,
    ),
    NextAction.arriveCustomer => const TripStepAction(
      next: NextAction.arriveCustomer,
      labelKey: 'driver.trip.action.arrive_customer',
      icon: Icons.location_on_rounded,
      handler: ContextHandler.arriveCustomer,
      enabled: true,
    ),
    NextAction.deliver => TripStepAction(
      next: NextAction.deliver,
      labelKey: stop != null && stop.isCash
          ? 'driver.trip.action.deliver_cash'
          : 'driver.trip.action.deliver',
      icon: Icons.check_circle_rounded,
      handler: ContextHandler.deliverSheet,
      enabled: true,
    ),
    NextAction.done => const TripStepAction(
      next: NextAction.done,
      labelKey: 'driver.trip.action.done',
      icon: Icons.home_rounded,
      handler: ContextHandler.finish,
      enabled: true,
    ),
  };

  final NextAction next;

  /// Translation key of the button label.
  final String labelKey;
  final IconData icon;
  final ContextHandler handler;

  /// False while waiting for food: the swipe is shown but locked.
  final bool enabled;

  /// True when swiping opens a sheet instead of calling the API directly.
  bool get opensSheet =>
      handler == ContextHandler.pickupSheet || handler == ContextHandler.deliverSheet;
}
