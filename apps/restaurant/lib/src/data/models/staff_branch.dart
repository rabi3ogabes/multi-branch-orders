import 'package:flutter/foundation.dart';

import '../json.dart';
import 'enums.dart';

/// A branch the signed-in staff member works at (E1 `GET /staff/branches`,
/// also the E5 controls response). Serialisable so the session survives
/// a restart without the network.
@immutable
class StaffBranch {
  const StaffBranch({
    required this.id,
    required this.name,
    required this.brand,
    required this.status,
    required this.role,
    this.busyExtraMinutes = 0,
    this.pausedUntil,
    this.autoAccept = false,
    this.timezone = 'UTC',
    this.openOrders = 0,
  });

  factory StaffBranch.fromJson(Json json) => StaffBranch(
    id: reqInt(json, 'id'),
    name: stringOr(json['name']),
    brand: BranchBrand.fromJson(jsonObject(json['brand'])),
    status: BranchStatus.fromJson(json['status']),
    busyExtraMinutes: intOr(json['busy_extra_minutes']),
    pausedUntil: optDateTime(json['paused_until']),
    autoAccept: boolOr(json['auto_accept']),
    timezone: stringOr(json['timezone'], 'UTC'),
    role: StaffRole.fromJson(json['role']),
    openOrders: intOr(json['open_orders']),
  );

  final int id;
  final String name;
  final BranchBrand brand;
  final BranchStatus status;

  /// Extra prep minutes while [status] is busy.
  final int busyExtraMinutes;

  /// When a pause (or close-today) ends on its own. UTC.
  final DateTime? pausedUntil;
  final bool autoAccept;

  /// IANA zone, e.g. `Asia/Riyadh`. KPIs and history days use it.
  final String timezone;

  /// The user's highest role here.
  final StaffRole role;
  final int openOrders;

  bool get isManager => role.isManager;

  Json toJson() => {
    'id': id,
    'name': name,
    'brand': brand.toJson(),
    'status': status.wire,
    'busy_extra_minutes': busyExtraMinutes,
    'paused_until': pausedUntil?.toIso8601String(),
    'auto_accept': autoAccept,
    'timezone': timezone,
    'role': role.wire,
    'open_orders': openOrders,
  };

  /// Applies a `branch.status_changed` event or a controls response.
  StaffBranch copyWith({
    BranchStatus? status,
    int? busyExtraMinutes,
    DateTime? pausedUntil,
    bool clearPausedUntil = false,
    bool? autoAccept,
    int? openOrders,
  }) => StaffBranch(
    id: id,
    name: name,
    brand: brand,
    status: status ?? this.status,
    busyExtraMinutes: busyExtraMinutes ?? this.busyExtraMinutes,
    pausedUntil: clearPausedUntil ? null : (pausedUntil ?? this.pausedUntil),
    autoAccept: autoAccept ?? this.autoAccept,
    timezone: timezone,
    role: role,
    openOrders: openOrders ?? this.openOrders,
  );

  @override
  bool operator ==(Object other) =>
      other is StaffBranch &&
      other.id == id &&
      other.name == name &&
      other.brand == brand &&
      other.status == status &&
      other.busyExtraMinutes == busyExtraMinutes &&
      other.pausedUntil == pausedUntil &&
      other.autoAccept == autoAccept &&
      other.timezone == timezone &&
      other.role == role &&
      other.openOrders == openOrders;

  @override
  int get hashCode => Object.hash(
    id,
    name,
    brand,
    status,
    busyExtraMinutes,
    pausedUntil,
    autoAccept,
    timezone,
    role,
    openOrders,
  );

  @override
  String toString() => 'StaffBranch($id, $name, ${status.wire})';
}

@immutable
class BranchBrand {
  const BranchBrand({required this.id, required this.name, this.primaryColor, this.logoUrl});

  factory BranchBrand.fromJson(Json json) => BranchBrand(
    id: intOr(json['id']),
    name: stringOr(json['name']),
    primaryColor: optText(json['primary_color']),
    logoUrl: optText(json['logo_url']),
  );

  final int id;
  final String name;

  /// `#RRGGBB`. Feed it to `BrandColors.fromHex`.
  final String? primaryColor;
  final String? logoUrl;

  Json toJson() => {
    'id': id,
    'name': name,
    'primary_color': primaryColor,
    'logo_url': logoUrl,
  };

  @override
  bool operator ==(Object other) =>
      other is BranchBrand &&
      other.id == id &&
      other.name == name &&
      other.primaryColor == primaryColor &&
      other.logoUrl == logoUrl;

  @override
  int get hashCode => Object.hash(id, name, primaryColor, logoUrl);
}
