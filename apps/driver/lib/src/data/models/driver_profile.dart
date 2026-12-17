import 'package:flutter/foundation.dart';

import '../json.dart';

/// Where the driver stands for dispatch. Wire values: `offline`,
/// `available`, `on_trip`.
enum DriverStatus {
  offline('offline'),
  available('available'),
  onTrip('on_trip');

  const DriverStatus(this.wire);

  final String wire;

  /// Online means dispatch may reach the driver (idle or on a trip).
  bool get isOnline => this != DriverStatus.offline;

  /// Unknown values read as [offline]: the app then never assumes it is
  /// receiving offers when it might not be.
  static DriverStatus fromJson(Object? value) {
    for (final status in values) {
      if (status.wire == value) return status;
    }
    return DriverStatus.offline;
  }
}

/// D1 `GET /driver/me`: who is driving, their status, open shift and cash.
@immutable
class DriverProfile {
  const DriverProfile({
    required this.id,
    required this.name,
    required this.phone,
    required this.status,
    this.userId,
    this.vehicle = 'motorbike',
    this.rating = 5,
    this.cashInHand = 0,
    this.cashLimit,
    this.currency = 'SAR',
    this.shift,
    this.currentOfferId,
    this.currentTripId,
    this.onTripIntervalS = 4,
    this.idleIntervalS = 45,
  });

  factory DriverProfile.fromJson(Map<String, Object?> json) {
    final interval = jsonObject(json['location_interval']);
    final shift = jsonObjectOrNull(json['shift']);
    return DriverProfile(
      id: reqInt(json, 'id'),
      userId: optInt(json['user_id']),
      name: stringOr(json['name']),
      phone: stringOr(json['phone']),
      status: DriverStatus.fromJson(json['status']),
      vehicle: stringOr(json['vehicle'], 'motorbike'),
      rating: doubleOr(json['rating'], 5),
      cashInHand: intOr(json['cash_in_hand']),
      cashLimit: optInt(json['cash_limit']),
      currency: stringOr(json['currency'], 'SAR'),
      shift: shift == null ? null : ShiftSummary.fromJson(shift),
      currentOfferId: optInt(json['current_offer_id']),
      currentTripId: optInt(json['current_trip_id']),
      onTripIntervalS: _positive(interval['on_trip_s'], 4),
      idleIntervalS: _positive(interval['idle_s'], 45),
    );
  }

  final int id;

  /// The user account id: the private channel is `driver.{userId}`.
  final int? userId;
  final String name;

  /// E.164, e.g. `+966500000005`.
  final String phone;
  final DriverStatus status;

  /// `motorbike`, `car` or `bicycle`.
  final String vehicle;
  final double rating;

  /// Cash collected from customers and not yet handed in (minor units).
  final int cashInHand;

  /// Above this no new cash orders are offered. Null = no limit.
  final int? cashLimit;
  final String currency;

  /// The open shift; null while offline.
  final ShiftSummary? shift;
  final int? currentOfferId;
  final int? currentTripId;

  /// Seconds between location uploads while on a trip.
  final int onTripIntervalS;

  /// Seconds between location uploads while online and idle.
  final int idleIntervalS;

  bool get isOnline => status.isOnline;

  bool get isOnTrip => status == DriverStatus.onTrip || currentTripId != null;

  /// The upload interval that fits the current status.
  Duration get locationInterval =>
      Duration(seconds: isOnTrip ? onTripIntervalS : idleIntervalS);

  /// Name, or the phone number when the name is blank.
  String get displayName => name.trim().isEmpty ? phone : name;

  DriverProfile copyWith({
    DriverStatus? status,
    int? cashInHand,
    ShiftSummary? shift,
    bool clearShift = false,
    int? currentOfferId,
    bool clearCurrentOffer = false,
    int? currentTripId,
    bool clearCurrentTrip = false,
  }) => DriverProfile(
    id: id,
    userId: userId,
    name: name,
    phone: phone,
    status: status ?? this.status,
    vehicle: vehicle,
    rating: rating,
    cashInHand: cashInHand ?? this.cashInHand,
    cashLimit: cashLimit,
    currency: currency,
    shift: clearShift ? null : (shift ?? this.shift),
    currentOfferId: clearCurrentOffer ? null : (currentOfferId ?? this.currentOfferId),
    currentTripId: clearCurrentTrip ? null : (currentTripId ?? this.currentTripId),
    onTripIntervalS: onTripIntervalS,
    idleIntervalS: idleIntervalS,
  );

  /// The same shape as D1, for the offline cache.
  Json toJson() => {
    'id': id,
    'user_id': userId,
    'name': name,
    'phone': phone,
    'status': status.wire,
    'vehicle': vehicle,
    'rating': rating,
    'cash_in_hand': cashInHand,
    'cash_limit': cashLimit,
    'currency': currency,
    'shift': shift?.toJson(),
    'current_offer_id': currentOfferId,
    'current_trip_id': currentTripId,
    'location_interval': {'on_trip_s': onTripIntervalS, 'idle_s': idleIntervalS},
  };

  static int _positive(Object? value, int fallback) {
    final parsed = optInt(value);
    return parsed == null || parsed <= 0 ? fallback : parsed;
  }
}

/// The open shift inside D1.
@immutable
class ShiftSummary {
  const ShiftSummary({
    required this.id,
    required this.startedAt,
    this.ordersCount = 0,
    this.earnings = 0,
    this.cashCollected = 0,
  });

  factory ShiftSummary.fromJson(Map<String, Object?> json) => ShiftSummary(
    id: reqInt(json, 'id'),
    startedAt: optDateTime(json['started_at']) ?? DateTime.now().toUtc(),
    ordersCount: intOr(json['orders_count']),
    earnings: intOr(json['earnings']),
    cashCollected: intOr(json['cash_collected']),
  );

  final int id;
  final DateTime startedAt;
  final int ordersCount;

  /// Minor units.
  final int earnings;

  /// Minor units.
  final int cashCollected;

  Json toJson() => {
    'id': id,
    'started_at': startedAt.toUtc().toIso8601String(),
    'orders_count': ordersCount,
    'earnings': earnings,
    'cash_collected': cashCollected,
  };
}
