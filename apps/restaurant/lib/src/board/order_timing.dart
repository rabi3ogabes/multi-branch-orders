import 'package:ui_kit/ui_kit.dart' show OrderUrgency;

import '../data/models.dart';

/// Timer colours turn amber once this share of the predicted prep time is used.
const double kAtRiskRatio = 0.8;

/// How far the device clock is from the server's, for one order.
///
/// The server sends `elapsed.since_placed_sec` measured when it answered.
/// Anchoring on that (instead of comparing `placed_at` with the tablet's
/// clock) keeps timers right on tablets whose clock drifts. Add the result
/// to any server timestamp of the order to get device time.
Duration clockSkewOf(Order order, DateTime receivedAt) {
  final since = order.elapsed?.sincePlacedSec;
  if (since == null) return Duration.zero;
  final placedOnDevice = receivedAt.subtract(Duration(seconds: since));
  return placedOnDevice.difference(order.timing.placedAt);
}

/// Time since the order was placed, never negative.
Duration elapsedSincePlaced(Order order, DateTime now, {Duration skew = Duration.zero}) {
  final elapsed = now.difference(order.timing.placedAt.add(skew));
  return elapsed.isNegative ? Duration.zero : elapsed;
}

/// Statuses where the kitchen races the predicted ready time.
bool tracksPrepTime(OrderStatus status) =>
    status.awaitsAcceptance || status == OrderStatus.accepted || status == OrderStatus.preparing;

/// Green / amber / red for the card timer.
///
/// - Red when the order is past its predicted ready time (`elapsed.late_by_sec`
///   from the server, or now is after `timing.ready_at`).
/// - Amber at [kAtRiskRatio] of the predicted prep time.
/// - Ready and out-for-delivery orders are done for the kitchen: always on track.
/// - A drive-thru order held until its car sets off has no ready time yet:
///   always on track (its clock starts when the car sets off). So is one
///   waiting for its pickup time's kitchen start: nothing to cook yet.
OrderUrgency urgencyOf(Order order, DateTime now, {Duration skew = Duration.zero}) {
  if (!tracksPrepTime(order.status) || order.isOnHold) return OrderUrgency.onTrack;

  final readyAt = order.timing.readyAt?.add(skew);
  if (readyAt != null && now.isAfter(readyAt)) return OrderUrgency.late;
  if ((order.elapsed?.lateBySec ?? 0) > 0) return OrderUrgency.late;

  final prepMinutes = order.timing.predictedPrepMin;
  if (prepMinutes == null || prepMinutes <= 0) return OrderUrgency.onTrack;
  final prep = Duration(minutes: prepMinutes);

  // Time already used of the prep window.
  final Duration used;
  if (readyAt != null) {
    used = prep - readyAt.difference(now);
  } else {
    final start = (order.timing.acceptedAt ?? order.timing.placedAt).add(skew);
    used = now.difference(start);
    if (used >= prep) return OrderUrgency.late;
  }
  if (used.inMilliseconds >= prep.inMilliseconds * kAtRiskRatio) return OrderUrgency.atRisk;
  return OrderUrgency.onTrack;
}
