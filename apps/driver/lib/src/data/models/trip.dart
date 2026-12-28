import 'package:flutter/foundation.dart';

import '../json.dart';

/// A delivery's lifecycle. Wire values are snake_case (`at_branch`…).
enum TripStatus {
  pending('pending'),
  offering('offering'),
  assigned('assigned'),
  atBranch('at_branch'),
  pickedUp('picked_up'),
  completed('completed'),
  cancelled('cancelled');

  const TripStatus(this.wire);

  final String wire;

  /// Completed or cancelled: nothing left to do.
  bool get isFinal => this == TripStatus.completed || this == TripStatus.cancelled;

  static TripStatus fromJson(Object? value) {
    for (final status in values) {
      if (status.wire == value) return status;
    }
    return TripStatus.pending;
  }
}

/// The single context button on the trip screen. The server computes it.
enum NextAction {
  arriveBranch('arrive_branch'),
  waitReady('wait_ready'),
  pickup('pickup'),
  arriveCustomer('arrive_customer'),
  deliver('deliver'),
  done('done');

  const NextAction(this.wire);

  final String wire;

  /// Unknown values read as [waitReady]: a disabled button is the safe default.
  static NextAction fromJson(Object? value) {
    for (final action in values) {
      if (action.wire == value) return action;
    }
    return NextAction.waitReady;
  }
}

/// How a delivery is proven (D11).
enum ProofMethod {
  otp('otp'),
  photo('photo'),

  /// Handed over without a code: only where the admin turned the code off.
  handed('handed');

  const ProofMethod(this.wire);

  final String wire;

  static ProofMethod? fromJson(Object? value) {
    for (final method in values) {
      if (method.wire == value) return method;
    }
    return null;
  }
}

/// Why a delivery failed (D12).
enum FailReason {
  customerUnreachable('customer_unreachable'),
  wrongAddress('wrong_address'),
  refused('refused'),
  other('other');

  const FailReason(this.wire);

  final String wire;

  static FailReason fromJson(Object? value) {
    for (final reason in values) {
      if (reason.wire == value) return reason;
    }
    return FailReason.other;
  }
}

/// The pickup branch, on offers and trips. [phone] is only on trips.
@immutable
class TripBranch {
  const TripBranch({
    required this.id,
    required this.name,
    required this.brand,
    required this.lat,
    required this.lng,
    this.brandColor,
    this.address,
    this.phone,
  });

  factory TripBranch.fromJson(Map<String, Object?> json) => TripBranch(
    id: reqInt(json, 'id'),
    name: stringOr(json['name']),
    brand: stringOr(json['brand']),
    brandColor: optText(json['brand_color']),
    lat: doubleOr(json['lat']),
    lng: doubleOr(json['lng']),
    address: optText(json['address']),
    phone: optText(json['phone']),
  );

  final int id;
  final String name;
  final String brand;

  /// `#RRGGBB`, or null for the company colour.
  final String? brandColor;
  final double lat;
  final double lng;
  final String? address;
  final String? phone;
}

/// A drop-off address. Coordinates are always present.
@immutable
class StopAddress {
  const StopAddress({
    required this.lat,
    required this.lng,
    this.line,
    this.area,
    this.zone,
    this.building,
    this.floor,
    this.apartment,
    this.notes,
    this.carPlate,
  });

  factory StopAddress.fromJson(Map<String, Object?> json) => StopAddress(
    line: optText(json['line']),
    area: optText(json['area']),
    zone: optText(json['zone']),
    building: optText(json['building']),
    floor: optText(json['floor']),
    apartment: optText(json['apartment']),
    notes: optText(json['notes']),
    carPlate: optText(json['car_plate']),
    lat: doubleOr(json['lat']),
    lng: doubleOr(json['lng']),
  );

  /// The street, by number ("840") or by name.
  final String? line;

  /// The area's name, on older orders.
  final String? area;

  /// The zone's number ("66").
  final String? zone;
  final String? building;
  final String? floor;
  final String? apartment;

  /// Directions from the customer, e.g. "Gate 3".
  final String? notes;

  /// The car parked at the address, to spot the right door.
  final String? carPlate;
  final double lat;
  final double lng;
}

/// One order of a trip, in delivery order ([sequence]).
@immutable
class TripStop {
  const TripStop({
    required this.sequence,
    required this.orderCode,
    required this.status,
    required this.address,
    this.ready = false,
    this.customerName,
    this.customerPhone,
    this.paymentMethod = 'card',
    this.total = 0,
    this.cashToCollect = 0,
    this.requiresCode = true,
    this.itemsCount = 0,
    this.notes,
    this.arrivedAt,
    this.deliveredAt,
  });

  factory TripStop.fromJson(Map<String, Object?> json) {
    final customer = jsonObject(json['customer']);
    return TripStop(
      sequence: intOr(json['sequence'], 1),
      orderCode: reqString(json, 'order_code'),
      status: stringOr(json['status']),
      ready: boolOr(json['ready']),
      customerName: optText(customer['name']),
      customerPhone: optText(customer['phone']),
      address: StopAddress.fromJson(jsonObject(json['address'])),
      paymentMethod: stringOr(json['payment_method'], 'card'),
      total: intOr(json['total']),
      cashToCollect: intOr(json['cash_to_collect']),
      requiresCode: boolOr(json['requires_code'], true),
      itemsCount: intOr(json['items_count']),
      notes: optText(json['notes']),
      arrivedAt: optDateTime(json['arrived_at']),
      deliveredAt: optDateTime(json['delivered_at']),
    );
  }

  /// Order statuses after which the stop needs nothing more from the driver.
  static const finalStatuses = {
    'delivered',
    'failed_delivery',
    'rejected',
    'cancelled_by_customer',
    'cancelled_by_branch',
    'refunded',
  };

  final int sequence;
  final String orderCode;

  /// The order status wire value, e.g. `preparing`, `on_the_way`, `delivered`.
  final String status;

  /// The kitchen has marked it ready for pickup.
  final bool ready;
  final String? customerName;

  /// Only while the trip is active.
  final String? customerPhone;
  final StopAddress address;

  /// `cash` or `card`.
  final String paymentMethod;

  /// Order total (minor units).
  final int total;

  /// Cash to collect on delivery (minor units); 0 for card orders.
  final int cashToCollect;

  /// The customer's 4-digit code is asked for at the door. False where the
  /// admin turned it off: the driver just confirms the handover.
  final bool requiresCode;
  final int itemsCount;
  final String? notes;
  final DateTime? arrivedAt;
  final DateTime? deliveredAt;

  bool get isCash => paymentMethod == 'cash';

  /// Delivered, failed or cancelled.
  bool get isFinal => finalStatuses.contains(status);

  bool get isDelivered => status == 'delivered';

  TripStop copyWith({
    String? status,
    bool? ready,
    DateTime? arrivedAt,
    DateTime? deliveredAt,
  }) => TripStop(
    sequence: sequence,
    orderCode: orderCode,
    status: status ?? this.status,
    ready: ready ?? this.ready,
    customerName: customerName,
    customerPhone: customerPhone,
    address: address,
    paymentMethod: paymentMethod,
    total: total,
    cashToCollect: cashToCollect,
    requiresCode: requiresCode,
    itemsCount: itemsCount,
    notes: notes,
    arrivedAt: arrivedAt ?? this.arrivedAt,
    deliveredAt: deliveredAt ?? this.deliveredAt,
  );
}

/// A delivery (one order, or a batch of several), as D5 and D7–D12 return it.
@immutable
class Trip {
  const Trip({
    required this.id,
    required this.status,
    required this.branch,
    required this.nextAction,
    this.assignedAt,
    this.arrivedBranchAt,
    this.pickedUpAt,
    this.earnings = 0,
    this.currency = 'SAR',
    this.distanceKm,
    this.arrivalRadiusM,
    this.stops = const [],
  });

  factory Trip.fromJson(Map<String, Object?> json) {
    final stops = [for (final stop in jsonList(json['stops'])) TripStop.fromJson(stop)]
      ..sort((a, b) => a.sequence.compareTo(b.sequence));
    return Trip(
      id: reqInt(json, 'id'),
      status: TripStatus.fromJson(json['status']),
      assignedAt: optDateTime(json['assigned_at']),
      arrivedBranchAt: optDateTime(json['arrived_branch_at']),
      pickedUpAt: optDateTime(json['picked_up_at']),
      earnings: intOr(json['earnings']),
      currency: stringOr(json['currency'], 'SAR'),
      distanceKm: optDouble(json['distance_km']),
      arrivalRadiusM: optInt(json['arrival_radius_m']),
      branch: TripBranch.fromJson(jsonObject(json['branch'])),
      nextAction: NextAction.fromJson(json['next_action']),
      stops: List<TripStop>.unmodifiable(stops),
    );
  }

  final int id;
  final TripStatus status;
  final DateTime? assignedAt;
  final DateTime? arrivedBranchAt;
  final DateTime? pickedUpAt;

  /// What the driver earns for the whole trip (minor units).
  final int earnings;
  final String currency;

  /// Planned distance, branch → every stop.
  final double? distanceKm;

  /// "Arrived" only counts within this many metres of the restaurant or the
  /// customer; the server checks it. Null where the admin turned it off.
  final int? arrivalRadiusM;
  final TripBranch branch;
  final NextAction nextAction;

  /// Ordered by [TripStop.sequence].
  final List<TripStop> stops;

  /// The first stop that isn't delivered, failed or cancelled; null when
  /// every stop is final.
  TripStop? get currentStop {
    for (final stop in stops) {
      if (!stop.isFinal) return stop;
    }
    return null;
  }

  /// Cash still to collect across the stops that aren't final.
  int get cashToCollect => stops
      .where((stop) => !stop.isFinal)
      .fold<int>(0, (sum, stop) => sum + stop.cashToCollect);

  bool get isBatch => stops.length > 1;

  bool get isActive => !status.isFinal;

  /// Every order code, for the pickup check (D9).
  List<String> get orderCodes => [for (final stop in stops) stop.orderCode];

  Trip copyWith({
    TripStatus? status,
    NextAction? nextAction,
    DateTime? arrivedBranchAt,
    DateTime? pickedUpAt,
    List<TripStop>? stops,
  }) => Trip(
    id: id,
    status: status ?? this.status,
    assignedAt: assignedAt,
    arrivedBranchAt: arrivedBranchAt ?? this.arrivedBranchAt,
    pickedUpAt: pickedUpAt ?? this.pickedUpAt,
    earnings: earnings,
    currency: currency,
    distanceKm: distanceKm,
    arrivalRadiusM: arrivalRadiusM,
    branch: branch,
    nextAction: nextAction ?? this.nextAction,
    stops: stops ?? this.stops,
  );
}
