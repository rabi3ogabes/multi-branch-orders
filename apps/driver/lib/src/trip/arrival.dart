import 'dart:math' as math;

import '../data/models.dart';

/// Within this many metres of the next stop, the driver is "here": the step
/// button turns green and says so, ready to be swiped. Used where the server
/// doesn't check arrivals.
const double arrivalRadiusMeters = 150;

/// The "here" distance for [trip]: the server's arrival radius where it
/// checks one (so green means the swipe will go through), else
/// [arrivalRadiusMeters].
double hereRadius(Trip trip) => trip.arrivalRadiusM?.toDouble() ?? arrivalRadiusMeters;

/// Where the trip's next step happens, when it is a place to drive to: the
/// branch before "arrived at the branch", the customer before "arrived at the
/// customer". Null for every other step.
({double lat, double lng})? stepTarget(Trip trip) {
  final ({double lat, double lng}) target;
  switch (trip.nextAction) {
    case NextAction.arriveBranch:
      target = (lat: trip.branch.lat, lng: trip.branch.lng);
    case NextAction.arriveCustomer:
      final stop = trip.currentStop;
      if (stop == null) return null;
      target = (lat: stop.address.lat, lng: stop.address.lng);
    default:
      return null;
  }
  // 0,0 is a missing coordinate, not a place in the Gulf of Guinea.
  return target.lat == 0 && target.lng == 0 ? null : target;
}

/// Great-circle distance in metres.
double distanceMeters(double lat1, double lng1, double lat2, double lng2) {
  const earth = 6371000.0;
  double rad(double degrees) => degrees * math.pi / 180;
  final dLat = rad(lat2 - lat1);
  final dLng = rad(lng2 - lng1);
  final a =
      math.pow(math.sin(dLat / 2), 2) +
      math.cos(rad(lat1)) * math.cos(rad(lat2)) * math.pow(math.sin(dLng / 2), 2);
  return earth * 2 * math.atan2(math.sqrt(a), math.sqrt(1 - a));
}

/// How far the driver is from the next stop, or null when there is no place
/// to drive to or no fix yet.
double? metersToStep(Trip trip, LocationPoint? fix) {
  final target = stepTarget(trip);
  if (target == null || fix == null) return null;
  return distanceMeters(fix.lat, fix.lng, target.lat, target.lng);
}

/// The order codes to pick up without the tick-every-code sheet: a trip with
/// one order needs no checklist, the swipe already confirmed it. Null when
/// the sheet is needed (a batch).
List<String>? pickupWithoutSheet(Trip trip) =>
    trip.stops.length == 1 ? [trip.stops.single.orderCode] : null;
