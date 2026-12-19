import 'package:core/core.dart';
import 'package:flutter/foundation.dart';

import '../data/json.dart';
import '../data/models.dart';

/// A typed event from the branch channel `private-branch.{id}`.
///
/// Treat every event as a hint: REST is the truth. The board refetches E2
/// (debounced ~300 ms) on any order event and on [FeedConnected].
@immutable
sealed class BranchEvent {
  const BranchEvent();

  /// Maps a raw Reverb event. Unknown names become [UnknownBranchEvent].
  static BranchEvent parse(RealtimeEvent event) {
    // Laravel sends broadcastAs() names; Echo-style clients prefix a dot.
    final name = event.name.startsWith('.') ? event.name.substring(1) : event.name;
    final data = event.data;
    try {
      return switch (name) {
        OrderStatusChanged.eventName => OrderStatusChanged.fromJson(data),
        OrderEscalated.eventName => OrderEscalated.fromJson(data),
        OrderRerouted.eventName => OrderRerouted.fromJson(data),
        CustomerCheckedIn.eventName => CustomerCheckedIn.fromJson(data),
        BranchStatusChanged.eventName => BranchStatusChanged.fromJson(data),
        MenuStockChanged.eventName => MenuStockChanged.fromJson(data),
        _ => UnknownBranchEvent(name, data),
      };
    } on Object {
      return UnknownBranchEvent(name, data);
    }
  }
}

/// `order.status_changed`: an order on this branch moved (including new
/// orders entering `pending_acceptance`).
final class OrderStatusChanged extends BranchEvent {
  const OrderStatusChanged({
    required this.code,
    required this.status,
    this.orderId,
    this.from,
    this.branchId,
    this.type,
  });

  factory OrderStatusChanged.fromJson(Json json) => OrderStatusChanged(
    orderId: optInt(json['id']),
    code: reqString(json, 'code'),
    status: OrderStatus.fromJson(json['status']),
    from: json['from'] == null ? null : OrderStatus.fromJson(json['from']),
    branchId: optInt(json['branch_id']),
    type: json['type'] == null ? null : OrderType.fromJson(json['type']),
  );

  static const eventName = 'order.status_changed';

  final int? orderId;
  final String code;
  final OrderStatus status;
  final OrderStatus? from;
  final int? branchId;
  final OrderType? type;

  /// A brand-new order is waiting for the kitchen: start the alarm.
  bool get isNewOrder => status.awaitsAcceptance;
}

/// `order.escalated`: an order has waited too long for acceptance.
final class OrderEscalated extends BranchEvent {
  const OrderEscalated({
    required this.code,
    required this.level,
    this.orderId,
    this.waitingSeconds,
  });

  factory OrderEscalated.fromJson(Json json) => OrderEscalated(
    orderId: optInt(json['id']),
    code: reqString(json, 'code'),
    level: intOr(json['level']),
    waitingSeconds: optInt(json['waiting_seconds']),
  );

  static const eventName = 'order.escalated';

  final int? orderId;
  final String code;

  /// 1, 2… Each level is louder.
  final int level;
  final int? waitingSeconds;
}

/// `order.rerouted`: an order moved to or away from this branch.
final class OrderRerouted extends BranchEvent {
  const OrderRerouted({
    required this.code,
    this.orderId,
    this.fromBranchId,
    this.branchId,
    this.promisedAt,
  });

  factory OrderRerouted.fromJson(Json json) => OrderRerouted(
    orderId: optInt(json['id']),
    code: reqString(json, 'code'),
    fromBranchId: optInt(json['from_branch_id']),
    branchId: optInt(json['branch_id']),
    promisedAt: optDateTime(json['promised_at']),
  );

  static const eventName = 'order.rerouted';

  final int? orderId;
  final String code;
  final int? fromBranchId;
  final int? branchId;
  final DateTime? promisedAt;
}

/// What a drive-thru customer told the branch (or, for [start], what the
/// clock did for their pickup time).
enum CheckInKind {
  /// "I'm on my way".
  onTheWay('on_the_way'),

  /// "I'm here": the car is at the window (tapped, or checked in by the
  /// shared location).
  arrived('arrived'),

  /// The car came within the branch's approach distance. Sent once per
  /// order: start the bag.
  close('close'),

  /// The car moved (shared location, at most every 45 s). Refresh only.
  located('located'),

  /// Not the customer: the kitchen start of their pickup-time order ("at a
  /// time I choose") came. Always [CustomerCheckedIn.released], with no
  /// lane or distance: start cooking. Never a car arrival, close or on the
  /// way.
  start('start'),

  /// A kind this build doesn't know.
  unknown('unknown');

  const CheckInKind(this.wire);
  final String wire;

  static CheckInKind fromJson(Object? value) =>
      values.firstWhere((v) => v.wire == value, orElse: () => unknown);
}

/// `order.customer_checked_in`: a drive-thru customer set off, came close,
/// moved or pulled in, or their pickup time's kitchen start came. An
/// arrival chimes once and tells the kitchen which car to look for; a car
/// coming close gets a quiet toast; a check-in that [released] a held order,
/// or a kitchen start, chimes once: start cooking.
final class CustomerCheckedIn extends BranchEvent {
  const CustomerCheckedIn({
    required this.code,
    required this.kind,
    this.orderId,
    this.branchId,
    this.lane,
    this.distanceM,
    this.released = false,
    this.at,
  });

  factory CustomerCheckedIn.fromJson(Json json) => CustomerCheckedIn(
    orderId: optInt(json['id']),
    code: reqString(json, 'code'),
    branchId: optInt(json['branch_id']),
    kind: CheckInKind.fromJson(json['kind']),
    lane: optInt(json['lane']),
    distanceM: optInt(json['distance_m']),
    released: boolOr(json['released']),
    at: optDateTime(json['at']),
  );

  static const eventName = 'order.customer_checked_in';

  final int? orderId;
  final String code;
  final int? branchId;
  final CheckInKind kind;

  /// 1-based lane the car pulled into, when the customer said. May be null
  /// on an automatic check-in at a branch with several lanes: the lane
  /// follows in another `arrived` event.
  final int? lane;

  /// Metres from the branch at the last shared location, when known.
  final int? distanceM;

  /// The kitchen was holding this order until the car set off ("start when
  /// I set off") or until its pickup time's kitchen start, and this
  /// check-in released it: start it now.
  final bool released;

  /// When the customer checked in. UTC.
  final DateTime? at;

  /// The car is at the window.
  bool get isArrival => kind == CheckInKind.arrived;

  /// The car came within the branch's approach distance.
  bool get isClose => kind == CheckInKind.close;

  /// The kitchen start of a pickup-time order came: start cooking. Not a
  /// car signal.
  bool get isKitchenStart => kind == CheckInKind.start;
}

/// `branch.status_changed`: open / busy / paused / closed changed
/// (manually, or by the overload guard).
final class BranchStatusChanged extends BranchEvent {
  const BranchStatusChanged({
    required this.branchId,
    required this.status,
    this.pausedUntil,
    this.reason,
  });

  factory BranchStatusChanged.fromJson(Json json) => BranchStatusChanged(
    branchId: reqInt(json, 'branch_id'),
    status: BranchStatus.fromJson(json['status']),
    pausedUntil: optDateTime(json['paused_until']),
    reason: optText(json['reason']),
  );

  static const eventName = 'branch.status_changed';

  final int branchId;
  final BranchStatus status;
  final DateTime? pausedUntil;

  /// `manual`, `overload`, `schedule`…
  final String? reason;
}

/// `menu.stock_changed`: a product or option was toggled (any device).
final class MenuStockChanged extends BranchEvent {
  const MenuStockChanged({
    required this.type,
    required this.id,
    required this.available,
    this.outOfStockUntil,
  });

  factory MenuStockChanged.fromJson(Json json) => MenuStockChanged(
    type: StockItemType.fromJson(json['type']) ?? StockItemType.product,
    id: reqInt(json, 'id'),
    available: boolOr(json['available'] ?? json['is_available'], true),
    outOfStockUntil: optDateTime(json['out_of_stock_until']),
  );

  static const eventName = 'menu.stock_changed';

  final StockItemType type;
  final int id;
  final bool available;
  final DateTime? outOfStockUntil;
}

/// The socket (re)connected and the channel is live again. Events may have
/// been missed: resync from REST.
final class FeedConnected extends BranchEvent {
  const FeedConnected({required this.isReconnect});

  /// False for the first connection after the feed started.
  final bool isReconnect;
}

/// An event this build doesn't know. Safe to ignore.
final class UnknownBranchEvent extends BranchEvent {
  const UnknownBranchEvent(this.name, this.data);

  final String name;
  final Map<String, Object?> data;
}
