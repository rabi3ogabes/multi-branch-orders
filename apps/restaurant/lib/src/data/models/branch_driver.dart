import 'package:flutter/foundation.dart';

import '../json.dart';

/// Why a driver can't take an order now.
enum DriverBusy {
  /// Out delivering this branch's orders (already picked up).
  onRoad('on_road'),

  /// Collecting from or delivering for another branch.
  elsewhere('elsewhere'),

  /// Free, but their phone hasn't sent its location lately (app closed, no
  /// signal): dispatch would take an order straight back.
  notReporting('not_reporting');

  const DriverBusy(this.wire);

  final String wire;

  static DriverBusy? fromJson(Object? value) {
    for (final busy in values) {
      if (busy.wire == value) return busy;
    }
    return null;
  }
}

/// One online driver the branch could hand an order to
/// (`GET /branches/{id}/drivers`), with what they carry now.
@immutable
class BranchDriver {
  const BranchDriver({
    required this.id,
    required this.name,
    required this.activeOrders,
    required this.assignable,
    required this.live,
    this.phone,
    this.vehicle,
    this.distanceKm,
    this.lastSeenAt,
    this.here = false,
    this.busy,
  });

  factory BranchDriver.fromJson(Json json) => BranchDriver(
    id: intOr(json['id']),
    name: stringOr(json['name']),
    phone: optText(json['phone']),
    vehicle: optText(json['vehicle']),
    distanceKm: optDouble(json['distance_km']),
    activeOrders: intOr(json['active_orders']),
    live: boolOr(json['live']),
    lastSeenAt: optDateTime(json['last_seen_at']),
    here: boolOr(json['here']),
    assignable: boolOr(json['assignable']),
    busy: DriverBusy.fromJson(json['busy']),
  );

  final int id;
  final String name;
  final String? phone;

  /// `motorbike`, `car`, `bicycle`… as the server sends it.
  final String? vehicle;

  /// Straight-line distance to the branch; null without a location.
  final double? distanceKm;

  /// Orders the driver carries now (assigned, collecting or on the road).
  final int activeOrders;

  /// Their phone reported in the last minute or so.
  final bool live;
  final DateTime? lastSeenAt;

  /// Their current trip is from this branch.
  final bool here;

  /// Can take the order now: free, or still collecting here, with their
  /// phone reporting.
  final bool assignable;
  final DriverBusy? busy;
}
