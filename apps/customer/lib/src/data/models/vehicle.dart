import 'package:flutter/foundation.dart';

import '../json.dart';

/// What the drive-thru window needs to spot a car: the plate, the colour
/// and, when the customer gave it, the make.
@immutable
class CarDetails {
  const CarDetails({required this.plate, required this.color, this.make});

  factory CarDetails.fromJson(Json json) => CarDetails(
    plate: stringOr(json['plate']),
    color: stringOr(json['color']),
    make: optText(json['make']),
  );

  /// In capitals, e.g. `123456`.
  final String plate;

  /// The English name, capitalised (`White`); the app shows it translated.
  final String color;

  /// E.g. `Land Cruiser`.
  final String? make;

  /// The body of a new car (`POST /me/vehicles`, checkout's `vehicle`).
  Json toJson() => {'plate': plate, 'color': color, 'make': ?make};

  @override
  bool operator ==(Object other) =>
      other is CarDetails && other.plate == plate && other.color == color && other.make == make;

  @override
  int get hashCode => Object.hash(plate, color, make);
}

/// A car the customer saved for drive-thru (`/me/vehicles`).
@immutable
class Vehicle {
  const Vehicle({required this.id, required this.car, this.isDefault = false});

  factory Vehicle.fromJson(Json json) => Vehicle(
    id: reqInt(json, 'id'),
    car: CarDetails.fromJson(json),
    isDefault: boolOr(json['is_default']),
  );

  final int id;
  final CarDetails car;

  /// Preselected at checkout. The server keeps exactly one default.
  final bool isDefault;
}

/// Drive-thru "Start cooking": when the kitchen starts the order.
enum DriveThruStart {
  /// Right away, as soon as the branch accepts it.
  now('now'),

  /// Held until the customer sets off ("I'm on my way", a first shared
  /// location or "I'm here").
  onTheWay('on_the_way'),

  /// In time for a pickup time the customer chose (checkout's `pickup_at`).
  scheduled('scheduled');

  const DriveThruStart(this.apiValue);

  /// Checkout's `start`.
  final String apiValue;
}

/// The drive-thru side of an order: the car it is collected in, the lane
/// the customer pulled into, their two check-ins and, while they share their
/// location, how far away they are.
@immutable
class DriveThruInfo {
  const DriveThruInfo({
    this.vehicle,
    this.lane,
    this.laneName,
    this.lanes = const [],
    this.onTheWayAt,
    this.arrivedAt,
    this.distanceM,
    this.locatedAt,
    this.approachM,
    this.arrivalM,
    this.startOnWay = false,
    this.held = false,
    this.pickupAt,
    this.kitchenStartAt,
    this.scheduled = false,
  });

  factory DriveThruInfo.fromJson(Json json) {
    final vehicle = jsonObjectOrNull(json['vehicle']);
    return DriveThruInfo(
      vehicle: vehicle == null ? null : CarDetails.fromJson(vehicle),
      lane: optInt(json['lane']),
      laneName: optText(json['lane_name']),
      lanes: [
        for (final lane in jsonValues(json['lanes']))
          if (optText(lane) case final String name) name,
      ],
      onTheWayAt: optDateTime(json['on_the_way_at']),
      arrivedAt: optDateTime(json['arrived_at']),
      distanceM: optInt(json['distance_m']),
      locatedAt: optDateTime(json['located_at']),
      approachM: optInt(json['approach_m']),
      arrivalM: optInt(json['arrival_m']),
      startOnWay: boolOr(json['start_on_way']),
      held: boolOr(json['held']),
      pickupAt: optDateTime(json['pickup_at']),
      kitchenStartAt: optDateTime(json['kitchen_start_at']),
      scheduled: boolOr(json['scheduled']),
    );
  }

  final CarDetails? vehicle;

  /// 1-based, once the customer said which lane they are in.
  final int? lane;

  /// The lane's name in the customer's language ("Lane 2").
  final String? laneName;

  /// The branch's lanes, in order. With more than one, "I'm here" asks
  /// which lane.
  final List<String> lanes;

  /// When the customer tapped "I'm on my way".
  final DateTime? onTheWayAt;

  /// When the customer tapped "I'm here", or the shared location checked
  /// them in.
  final DateTime? arrivedAt;

  /// Metres to the branch from the last shared location; null when none
  /// was shared in the last few minutes. Only the distance is kept.
  final int? distanceM;

  /// When the last location was shared.
  final DateTime? locatedAt;

  /// The branch's "close" distance in metres: inside it the kitchen hears
  /// the car is coming.
  final int? approachM;

  /// The branch's arrival distance in metres: inside it the car is checked
  /// in.
  final int? arrivalM;

  /// The customer chose "Start cooking: When I set off" at checkout.
  final bool startOnWay;

  /// The kitchen is still waiting for the customer to set off: "I'm on my
  /// way", a first shared location or "I'm here" releases it.
  final bool held;

  /// The pickup time the customer chose at checkout ("At a time I choose"),
  /// in UTC; null for the other two starts.
  final DateTime? pickupAt;

  /// When the kitchen starts a pickup-time order (the pickup time less its
  /// prep time), in UTC; null until the branch accepts it.
  final DateTime? kitchenStartAt;

  /// A pickup-time order the kitchen has not started yet: it starts at
  /// [kitchenStartAt], or at once when the customer taps "I'm here".
  final bool scheduled;

  /// The kitchen is waiting before it starts: [held] or [scheduled].
  bool get isWaiting => held || scheduled;

  bool get isOnTheWay => onTheWayAt != null;

  /// The shared location is inside the branch's approach distance.
  bool get isClose {
    final distance = distanceM;
    final approach = approachM;
    return distance != null && approach != null && distance <= approach;
  }

  bool get hasArrived => arrivedAt != null;

  /// "I'm here" must name a lane.
  bool get needsLane => lanes.length > 1;
}
