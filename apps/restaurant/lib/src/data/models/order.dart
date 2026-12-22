import 'package:flutter/foundation.dart';

import '../json.dart';
import 'enums.dart';

/// One order as the branch sees it (`OrderResource` plus the Phase 3
/// `customer`, `driver` and `elapsed` fields). Immutable.
@immutable
class Order {
  const Order({
    required this.id,
    required this.code,
    required this.brandId,
    required this.branchId,
    required this.type,
    required this.channel,
    required this.status,
    required this.statusLabel,
    required this.isFinal,
    required this.money,
    required this.payment,
    required this.timing,
    this.branch,
    this.canCancel = false,
    this.delivery,
    this.driveThru,
    this.notes,
    this.cancelReason,
    this.items = const [],
    this.timeline = const [],
    this.customer,
    this.driver,
    this.elapsed,
  });

  factory Order.fromJson(Json json) {
    final status = OrderStatus.fromJson(json['status']);
    return Order(
      id: reqInt(json, 'id'),
      code: reqString(json, 'code'),
      brandId: intOr(json['brand_id']),
      branchId: intOr(json['branch_id']),
      branch: switch (jsonObjectOrNull(json['branch'])) {
        final Json b => OrderBranchRef.fromJson(b),
        null => null,
      },
      type: OrderType.fromJson(json['type']),
      channel: OrderChannel.fromJson(json['channel']),
      status: status,
      statusLabel: stringOr(json['status_label'], status.wire),
      isFinal: boolOr(json['is_final'], status.isFinal),
      canCancel: boolOr(json['can_cancel']),
      money: OrderMoney.fromJson(jsonObject(json['money'])),
      payment: OrderPayment.fromJson(jsonObject(json['payment'])),
      delivery: switch (jsonObjectOrNull(json['delivery'])) {
        final Json d => OrderDelivery.fromJson(d),
        null => null,
      },
      driveThru: switch (jsonObjectOrNull(json['drive_thru'])) {
        final Json d => DriveThru.fromJson(d),
        null => null,
      },
      timing: OrderTiming.fromJson(jsonObject(json['timing'])),
      notes: optText(json['notes']),
      cancelReason: optText(json['cancel_reason']),
      items: [for (final item in jsonList(json['items'])) OrderItem.fromJson(item)],
      timeline: [
        for (final entry in jsonList(json['timeline'])) OrderTimelineEntry.fromJson(entry),
      ],
      customer: switch (jsonObjectOrNull(json['customer'])) {
        final Json c => OrderCustomer.fromJson(c),
        null => null,
      },
      driver: switch (jsonObjectOrNull(json['driver'])) {
        final Json d => OrderDriver.fromJson(d),
        null => null,
      },
      elapsed: switch (jsonObjectOrNull(json['elapsed'])) {
        final Json e => OrderElapsed.fromJson(e),
        null => null,
      },
    );
  }

  final int id;

  /// Short public code, e.g. `K7Q4MZ`. Used in every order URL.
  final String code;
  final int brandId;
  final int branchId;

  /// Only present when the API loads it (single-order reads).
  final OrderBranchRef? branch;
  final OrderType type;
  final OrderChannel channel;
  final OrderStatus status;

  /// Localised by the server (Accept-Language).
  final String statusLabel;
  final bool isFinal;
  final bool canCancel;
  final OrderMoney money;
  final OrderPayment payment;

  /// Null for pickup and drive-thru orders.
  final OrderDelivery? delivery;

  /// The car, lane and check-ins. Null unless the order is drive-thru.
  final DriveThru? driveThru;
  final OrderTiming timing;

  /// Customer notes for the kitchen. Highlight them.
  final String? notes;
  final String? cancelReason;
  final List<OrderItem> items;

  /// Status changes, oldest first. Empty on the board list.
  final List<OrderTimelineEntry> timeline;

  /// Staff-only customer summary.
  final OrderCustomer? customer;

  /// Assigned driver (Phase 4). Null until one is assigned.
  final OrderDriver? driver;

  /// Server-computed timers at response time.
  final OrderElapsed? elapsed;

  bool get isDelivery => type == OrderType.delivery;
  bool get isPickup => type == OrderType.pickup;
  bool get isDriveThru => type == OrderType.driveThru;

  /// The customer collects it at the branch (counter or car): no driver,
  /// and the kitchen hands it over itself once it is ready.
  bool get isCollected => isPickup || isDriveThru;

  /// A delivery the branch can still hand to a driver by hand.
  bool get canAssignDriver =>
      isDelivery &&
      driver == null &&
      (status == OrderStatus.accepted || status == OrderStatus.preparing || status == OrderStatus.ready);

  /// A drive-thru customer has said they are at the window.
  bool get isCarAtWindow => isDriveThru && (driveThru?.hasArrived ?? false);

  /// A drive-thru order the kitchen holds until the car sets off ("start
  /// when I set off"): it can be accepted, but cooking waits. Only before
  /// cooking starts, so an optimistic "start preparing" ends the hold.
  bool get isHeldForCar =>
      isDriveThru &&
      (driveThru?.held ?? false) &&
      (status.awaitsAcceptance || status == OrderStatus.accepted);

  /// A drive-thru order for a pickup time the kitchen has not started yet
  /// ("at a time I choose"): it can be accepted, but cooking waits for its
  /// kitchen start (pickup time minus prep time). Only before cooking
  /// starts, so an optimistic "start preparing" ends the wait.
  bool get isWaitingForPickupTime =>
      isDriveThru &&
      (driveThru?.scheduled ?? false) &&
      (status.awaitsAcceptance || status == OrderStatus.accepted);

  /// The kitchen holds this drive-thru order: until its car sets off
  /// ([isHeldForCar]) or until its pickup time's kitchen start
  /// ([isWaitingForPickupTime]). Nothing to cook yet, never late.
  bool get isOnHold => isHeldForCar || isWaitingForPickupTime;

  /// A held drive-thru order whose car has set off, or a pickup-time order
  /// whose kitchen start came (or whose car arrived first), accepted but
  /// not started yet: the kitchen should start it now.
  bool get startsNow =>
      isDriveThru && status == OrderStatus.accepted && (driveThru?.isReleased ?? false);

  /// Total number of units across all lines.
  int get itemCount => items.fold(0, (sum, item) => sum + item.quantity);

  /// Same order with a new status, for optimistic board updates.
  Order withStatus(OrderStatus next) => Order(
    id: id,
    code: code,
    brandId: brandId,
    branchId: branchId,
    branch: branch,
    type: type,
    channel: channel,
    status: next,
    statusLabel: statusLabel,
    isFinal: next.isFinal,
    canCancel: canCancel,
    money: money,
    payment: payment,
    delivery: delivery,
    driveThru: driveThru,
    timing: timing,
    notes: notes,
    cancelReason: cancelReason,
    items: items,
    timeline: timeline,
    customer: customer,
    driver: driver,
    elapsed: elapsed,
  );

  @override
  String toString() => 'Order($code, ${status.wire})';
}

@immutable
class OrderBranchRef {
  const OrderBranchRef({required this.id, required this.name, this.phone, this.location});

  factory OrderBranchRef.fromJson(Json json) => OrderBranchRef(
    id: reqInt(json, 'id'),
    name: stringOr(json['name']),
    phone: optText(json['phone']),
    location: GeoPoint.maybeFromJson(json['location']),
  );

  final int id;
  final String name;
  final String? phone;
  final GeoPoint? location;
}

@immutable
class GeoPoint {
  const GeoPoint(this.lat, this.lng);

  /// Null unless both coordinates are present.
  static GeoPoint? maybeFromJson(Object? value) {
    final json = jsonObjectOrNull(value);
    if (json == null) return null;
    final lat = optDouble(json['lat']);
    final lng = optDouble(json['lng']);
    return (lat == null || lng == null) ? null : GeoPoint(lat, lng);
  }

  final double lat;
  final double lng;
}

/// Amounts in integer minor units (halalas, cents).
@immutable
class OrderMoney {
  const OrderMoney({
    required this.currency,
    required this.subtotal,
    required this.deliveryFee,
    required this.discount,
    required this.total,
  });

  factory OrderMoney.fromJson(Json json) => OrderMoney(
    currency: stringOr(json['currency'], 'SAR'),
    subtotal: intOr(json['subtotal']),
    deliveryFee: intOr(json['delivery_fee']),
    discount: intOr(json['discount']),
    total: intOr(json['total']),
  );

  final String currency;
  final int subtotal;
  final int deliveryFee;
  final int discount;
  final int total;
}

@immutable
class OrderPayment {
  const OrderPayment({required this.method, required this.status});

  factory OrderPayment.fromJson(Json json) => OrderPayment(
    method: PaymentMethod.fromJson(json['method']),
    status: stringOr(json['status'], 'pending'),
  );

  final PaymentMethod method;

  /// `pending` | `authorized` | `paid` | `voided` | `refunded` | `failed`.
  final String status;

  bool get isCash => method == PaymentMethod.cash;
  bool get isPaid => status == 'paid';
}

@immutable
class OrderDelivery {
  const OrderDelivery({this.location, this.address, this.distanceKm});

  factory OrderDelivery.fromJson(Json json) => OrderDelivery(
    location: GeoPoint.maybeFromJson(json['location']),
    address: switch (jsonObjectOrNull(json['address'])) {
      final Json a => DeliveryAddress.fromJson(a),
      null => null,
    },
    distanceKm: optDouble(json['distance_km']),
  );

  final GeoPoint? location;
  final DeliveryAddress? address;
  final double? distanceKm;
}

/// The address snapshot taken at checkout.
@immutable
class DeliveryAddress {
  const DeliveryAddress({
    this.label,
    this.street,
    this.building,
    this.floor,
    this.apartment,
    this.directions,
    this.carPlate,
  });

  factory DeliveryAddress.fromJson(Json json) => DeliveryAddress(
    label: optText(json['label']),
    street: optText(json['street']),
    building: optText(json['building']),
    floor: optText(json['floor']),
    apartment: optText(json['apartment']),
    directions: optText(json['directions']),
    carPlate: optText(json['car_plate']),
  );

  final String? label;
  final String? street;
  final String? building;
  final String? floor;
  final String? apartment;
  final String? directions;

  /// The car parked at the address.
  final String? carPlate;

  /// Street, building, floor and apartment on one line (directions excluded).
  String get oneLine =>
      [street, building, floor, apartment].whereType<String>().join(', ');
}

/// A drive-thru order's car, the lane it pulled into and the customer's
/// check-ins ("on my way", "I'm here"), and whether the kitchen holds the
/// order until the car sets off ("start when I set off") or until the
/// kitchen start of the pickup time the customer chose ("at a time I
/// choose").
@immutable
class DriveThru {
  const DriveThru({
    this.vehicle,
    this.startOnWay = false,
    this.held = false,
    this.pickupAt,
    this.kitchenStartAt,
    this.scheduled = false,
    this.lane,
    this.laneName,
    this.lanes = const [],
    this.onTheWayAt,
    this.arrivedAt,
    this.distanceM,
    this.locatedAt,
    this.approachM,
    this.arrivalM,
  });

  factory DriveThru.fromJson(Json json) => DriveThru(
    vehicle: switch (jsonObjectOrNull(json['vehicle'])) {
      final Json v => DriveThruVehicle.fromJson(v),
      null => null,
    },
    startOnWay: boolOr(json['start_on_way']),
    held: boolOr(json['held']),
    pickupAt: optDateTime(json['pickup_at']),
    kitchenStartAt: optDateTime(json['kitchen_start_at']),
    scheduled: boolOr(json['scheduled']),
    lane: optInt(json['lane']),
    laneName: optText(json['lane_name']),
    lanes: [
      for (final name in jsonValues(json['lanes']))
        ?optText(name),
    ],
    onTheWayAt: optDateTime(json['on_the_way_at']),
    arrivedAt: optDateTime(json['arrived_at']),
    distanceM: optInt(json['distance_m']),
    locatedAt: optDateTime(json['located_at']),
    approachM: optInt(json['approach_m']),
    arrivalM: optInt(json['arrival_m']),
  );

  final DriveThruVehicle? vehicle;

  /// The customer chose "start when I set off": the kitchen starts the
  /// order once the car is on its way.
  final bool startOnWay;

  /// Still waiting for the car to set off: accept it, but don't start
  /// cooking yet. False once the customer's "on my way", shared location or
  /// arrival released it.
  final bool held;

  /// The pickup time the customer chose ("at a time I choose"). UTC. Null
  /// for every other order.
  final DateTime? pickupAt;

  /// When the kitchen should start a pickup-time order: the pickup time
  /// minus the prep time. UTC. Null until the order is accepted.
  final DateTime? kitchenStartAt;

  /// A pickup-time order still waiting for its kitchen start: accept it,
  /// but don't start cooking yet. False once the start came, or the car
  /// arrived first.
  final bool scheduled;

  /// 1-based lane number. Null until the customer says which lane.
  final int? lane;

  /// The lane as the branch names it, localised by the server ("Lane 2").
  final String? laneName;

  /// Every lane of the branch, in order.
  final List<String> lanes;

  /// The customer set off. UTC.
  final DateTime? onTheWayAt;

  /// The customer is at the window. UTC.
  final DateTime? arrivedAt;

  /// Metres from the branch at the customer's last shared location. Null
  /// when they don't share it, or the last fix is too old to trust.
  final int? distanceM;

  /// When the customer last shared their location. UTC.
  final DateTime? locatedAt;

  /// The branch's "close" distance in metres: inside it, start the bag.
  final int? approachM;

  /// Within this many metres a sharing customer is checked in.
  final int? arrivalM;

  bool get hasArrived => arrivedAt != null;

  /// The customer chose a pickup time.
  bool get hasPickupTime => pickupAt != null;

  /// A "start when I set off" order whose car has set off, or a pickup-time
  /// order whose kitchen start came (or whose car arrived first): the
  /// kitchen should be cooking it now.
  bool get isReleased => (startOnWay && !held) || (hasPickupTime && !scheduled);

  /// On the road, not at the branch yet.
  bool get isOnTheWay => onTheWayAt != null && arrivedAt == null;

  /// The car's live distance is known and it is not at the window yet.
  bool get hasDistance => distanceM != null && arrivedAt == null;

  /// The car is within the branch's approach distance and not at the
  /// window yet: the moment to start the bag.
  bool get isClose {
    final distance = distanceM;
    final approach = approachM;
    return distance != null && approach != null && distance <= approach && arrivedAt == null;
  }

  /// [laneName], else the lane's name from [lanes]. Null without a lane.
  String? get laneLabel {
    if (laneName case final name?) return name;
    final index = (lane ?? 0) - 1;
    return (index >= 0 && index < lanes.length) ? lanes[index] : null;
  }
}

/// The customer's car, as they described it at checkout.
@immutable
class DriveThruVehicle {
  const DriveThruVehicle({required this.plate, this.color, this.make});

  factory DriveThruVehicle.fromJson(Json json) => DriveThruVehicle(
    plate: optText(json['plate']) ?? '',
    color: optText(json['color']),
    make: optText(json['make']),
  );

  /// The colours the customer app offers, as sent (lowercase). Each has a
  /// `customer.drive_thru.colors.*` translation.
  static const List<String> knownColors = [
    'white',
    'black',
    'silver',
    'grey',
    'red',
    'blue',
    'green',
    'beige',
    'brown',
    'gold',
  ];

  final String plate;

  /// Usually one of [knownColors], capitalised ("White"); may be free text.
  final String? color;

  /// Make and model, e.g. "Land Cruiser". Optional.
  final String? make;

  /// [color] as one of [knownColors], or null when it is free text.
  String? get colorKey => colorKeyOf(color);

  /// [color] as one of [knownColors] (case-insensitive, "gray" included),
  /// or null when it is free text or missing.
  static String? colorKeyOf(String? color) {
    final key = color?.trim().toLowerCase();
    if (key == null) return null;
    if (key == 'gray') return 'grey';
    return knownColors.contains(key) ? key : null;
  }
}

/// UTC timestamps. Convert with `toLocal()` for display.
@immutable
class OrderTiming {
  const OrderTiming({
    required this.placedAt,
    this.acceptedAt,
    this.readyAt,
    this.promisedAt,
    this.deliveredAt,
    this.predictedPrepMin,
    this.etaMin,
  });

  factory OrderTiming.fromJson(Json json) => OrderTiming(
    placedAt:
        optDateTime(json['placed_at']) ?? DateTime.fromMillisecondsSinceEpoch(0, isUtc: true),
    acceptedAt: optDateTime(json['accepted_at']),
    readyAt: optDateTime(json['ready_at']),
    promisedAt: optDateTime(json['promised_at']),
    deliveredAt: optDateTime(json['delivered_at']),
    predictedPrepMin: optInt(json['predicted_prep_min']),
    etaMin: optInt(json['eta_min']),
  );

  final DateTime placedAt;
  final DateTime? acceptedAt;

  /// Predicted "food ready" time.
  final DateTime? readyAt;

  /// What the customer was promised.
  final DateTime? promisedAt;
  final DateTime? deliveredAt;

  /// The AI's prep-time prediction, pre-filled in the accept sheet.
  final int? predictedPrepMin;
  final int? etaMin;
}

@immutable
class OrderItem {
  const OrderItem({
    required this.name,
    required this.quantity,
    required this.unitPrice,
    required this.lineTotal,
    this.productId,
    this.notes,
    this.options = const [],
  });

  factory OrderItem.fromJson(Json json) => OrderItem(
    productId: optInt(json['product_id']),
    name: stringOr(json['name']),
    quantity: intOr(json['quantity'], 1),
    unitPrice: intOr(json['unit_price']),
    lineTotal: intOr(json['line_total']),
    notes: optText(json['notes']),
    options: [for (final o in jsonList(json['options'])) OrderItemOption.fromJson(o)],
  );

  final int? productId;
  final String name;
  final int quantity;

  /// Unit price including options, minor units.
  final int unitPrice;
  final int lineTotal;
  final String? notes;
  final List<OrderItemOption> options;
}

@immutable
class OrderItemOption {
  const OrderItemOption({required this.group, required this.name, this.priceDelta = 0});

  factory OrderItemOption.fromJson(Json json) => OrderItemOption(
    group: stringOr(json['group']),
    name: stringOr(json['name']),
    priceDelta: intOr(json['price_delta']),
  );

  final String group;
  final String name;
  final int priceDelta;
}

@immutable
class OrderTimelineEntry {
  const OrderTimelineEntry({required this.status, required this.label, required this.at});

  factory OrderTimelineEntry.fromJson(Json json) => OrderTimelineEntry(
    status: OrderStatus.fromJson(json['status']),
    label: stringOr(json['label']),
    at: optDateTime(json['at']) ?? DateTime.fromMillisecondsSinceEpoch(0, isUtc: true),
  );

  final OrderStatus status;
  final String label;
  final DateTime at;
}

@immutable
class OrderCustomer {
  const OrderCustomer({this.name, this.phoneLast4, this.ordersCount = 0});

  factory OrderCustomer.fromJson(Json json) => OrderCustomer(
    name: optText(json['name']),
    phoneLast4: optText(json['phone_last4']),
    ordersCount: intOr(json['orders_count']),
  );

  final String? name;
  final String? phoneLast4;

  /// Orders this customer has placed with the brand (1 = first order).
  final int ordersCount;

  bool get isFirstOrder => ordersCount <= 1;
}

@immutable
class OrderDriver {
  const OrderDriver({required this.id, required this.name, this.phone, this.etaToBranchMin});

  factory OrderDriver.fromJson(Json json) => OrderDriver(
    id: intOr(json['id']),
    name: stringOr(json['name']),
    phone: optText(json['phone']),
    etaToBranchMin: optInt(json['eta_to_branch_min']),
  );

  final int id;
  final String name;
  final String? phone;
  final int? etaToBranchMin;
}

/// Timers the server computed when it answered. Add the time since the
/// response to keep them ticking locally.
@immutable
class OrderElapsed {
  const OrderElapsed({required this.sincePlacedSec, required this.lateBySec});

  factory OrderElapsed.fromJson(Json json) => OrderElapsed(
    sincePlacedSec: intOr(json['since_placed_sec']),
    lateBySec: intOr(json['late_by_sec']),
  );

  final int sincePlacedSec;

  /// Seconds past the predicted ready time, never negative.
  final int lateBySec;

  bool get isLate => lateBySec > 0;
}
