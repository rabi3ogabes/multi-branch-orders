import 'package:restaurant/src/data/models.dart';

/// 12:00 UTC on the day of the tests. Every fixture time is relative to it.
final DateTime t0 = DateTime.utc(2026, 12, 16, 12);

/// A board order with sensible defaults; override only what a test needs.
/// [history] is the statuses its timeline went through.
Order testOrder(
  String code, {
  OrderStatus status = OrderStatus.pendingAcceptance,
  OrderType type = OrderType.pickup,
  OrderChannel channel = OrderChannel.app,
  DateTime? placedAt,
  DateTime? acceptedAt,
  DateTime? readyAt,
  int? predictedPrepMin = 15,
  int? sincePlacedSec,
  int lateBySec = 0,
  String? notes,
  String? customerName = 'Sara Ahmed',
  int ordersCount = 3,
  OrderDriver? driver,
  DriveThru? driveThru,
  List<OrderItem>? items,
  int branchId = 3,
  OrderDelivery? delivery,
  List<OrderStatus> history = const [],
}) {
  return Order(
    id: code.hashCode & 0xFFFF,
    code: code,
    brandId: 1,
    branchId: branchId,
    type: type,
    channel: channel,
    status: status,
    statusLabel: status.wire,
    isFinal: status.isFinal,
    money: const OrderMoney(
      currency: 'SAR',
      subtotal: 5600,
      deliveryFee: 600,
      discount: 0,
      total: 6200,
    ),
    payment: const OrderPayment(method: PaymentMethod.cash, status: 'pending'),
    timing: OrderTiming(
      placedAt: placedAt ?? t0,
      acceptedAt: acceptedAt,
      readyAt: readyAt,
      predictedPrepMin: predictedPrepMin,
    ),
    delivery: delivery,
    driveThru: driveThru,
    notes: notes,
    timeline: [
      for (final entry in history)
        OrderTimelineEntry(status: entry, label: entry.wire, at: placedAt ?? t0),
    ],
    items:
        items ??
        const [
          OrderItem(
            name: 'Classic',
            quantity: 2,
            unitPrice: 2200,
            lineTotal: 4400,
            options: [OrderItemOption(group: 'Extras', name: 'Cheese')],
          ),
          OrderItem(name: 'Fries', quantity: 1, unitPrice: 1200, lineTotal: 1200),
        ],
    customer: OrderCustomer(name: customerName, phoneLast4: '4821', ordersCount: ordersCount),
    driver: driver,
    elapsed: sincePlacedSec == null
        ? null
        : OrderElapsed(sincePlacedSec: sincePlacedSec, lateBySec: lateBySec),
  );
}

/// A drive-thru order's car: a white Land Cruiser, plate 123456, on a
/// branch with two lanes. [arrivedAt] and [onTheWayAt] are the check-ins;
/// [distanceM] is the shared location's distance (the branch counts a car
/// within 1500 m as close, and checks it in within 120 m). [startOnWay]
/// and [held] are "start when I set off"; [pickupAt], [kitchenStartAt]
/// and [scheduled] are "at a time I choose".
DriveThru testDriveThru({
  DateTime? onTheWayAt,
  DateTime? arrivedAt,
  int? lane,
  int? distanceM,
  bool startOnWay = false,
  bool held = false,
  DateTime? pickupAt,
  DateTime? kitchenStartAt,
  bool scheduled = false,
}) => DriveThru(
  vehicle: const DriveThruVehicle(plate: '123456', color: 'White', make: 'Land Cruiser'),
  startOnWay: startOnWay,
  held: held,
  pickupAt: pickupAt,
  kitchenStartAt: kitchenStartAt,
  scheduled: scheduled,
  lane: lane,
  laneName: lane == null ? null : 'Lane $lane',
  lanes: const ['Lane 1', 'Lane 2'],
  onTheWayAt: onTheWayAt,
  arrivedAt: arrivedAt,
  distanceM: distanceM,
  locatedAt: distanceM == null ? null : onTheWayAt ?? t0,
  approachM: 1500,
  arrivalM: 120,
);

/// A drive-thru order for a pickup time ("at a time I choose"), accepted,
/// with a 15 min prediction. [pickupAt] is t0 + 60 min unless given; the
/// kitchen starts 15 min before it. [scheduled] while the kitchen waits for
/// that start.
Order testPickupTimeOrder(
  String code, {
  OrderStatus status = OrderStatus.accepted,
  DateTime? placedAt,
  DateTime? pickupAt,
  DateTime? kitchenStartAt,
  bool planned = true,
  bool scheduled = true,
  DateTime? arrivedAt,
}) {
  final pickup = pickupAt ?? t0.add(const Duration(minutes: 60));
  return testOrder(
    code,
    status: status,
    type: OrderType.driveThru,
    placedAt: placedAt,
    acceptedAt: status == OrderStatus.pendingAcceptance ? null : placedAt ?? t0,
    readyAt: pickup,
    predictedPrepMin: 15,
    driveThru: testDriveThru(
      arrivedAt: arrivedAt,
      pickupAt: pickup,
      kitchenStartAt: planned
          ? kitchenStartAt ?? pickup.subtract(const Duration(minutes: 15))
          : null,
      scheduled: scheduled,
    ),
  );
}
