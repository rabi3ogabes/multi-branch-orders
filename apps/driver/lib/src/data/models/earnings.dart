import 'package:flutter/foundation.dart';

import '../json.dart';

/// D13 periods, in the driver's timezone.
enum EarningsPeriod {
  today('today'),
  week('week');

  const EarningsPeriod(this.wire);

  final String wire;

  static EarningsPeriod fromJson(Object? value) =>
      value == EarningsPeriod.week.wire ? EarningsPeriod.week : EarningsPeriod.today;
}

/// D13 `GET /driver/earnings?period=…`: totals, breakdown and trips.
@immutable
class Earnings {
  const Earnings({
    required this.period,
    required this.from,
    required this.to,
    this.currency = 'SAR',
    this.total = 0,
    this.tripsCount = 0,
    this.ordersCount = 0,
    this.distanceKm = 0,
    this.onlineMinutes = 0,
    this.byType = const {},
    this.trips = const [],
  });

  factory Earnings.fromJson(Map<String, Object?> json) {
    final now = DateTime.now().toUtc();
    final byType = jsonObject(json['by_type']);
    return Earnings(
      period: EarningsPeriod.fromJson(json['period']),
      from: optDateTime(json['from']) ?? now,
      to: optDateTime(json['to']) ?? now,
      currency: stringOr(json['currency'], 'SAR'),
      total: intOr(json['total']),
      tripsCount: intOr(json['trips_count']),
      ordersCount: intOr(json['orders_count']),
      distanceKm: doubleOr(json['distance_km']),
      onlineMinutes: intOr(json['online_minutes']),
      byType: Map<String, int>.unmodifiable({
        for (final entry in byType.entries) entry.key: intOr(entry.value),
      }),
      trips: List<EarningsTrip>.unmodifiable([
        for (final trip in jsonList(json['trips'])) EarningsTrip.fromJson(trip),
      ]),
    );
  }

  /// The order the breakdown is shown in. Keys of [byType].
  static const typeOrder = ['base', 'distance', 'per_order', 'peak_bonus', 'adjustment'];

  final EarningsPeriod period;
  final DateTime from;
  final DateTime to;
  final String currency;

  /// Minor units.
  final int total;
  final int tripsCount;
  final int ordersCount;
  final double distanceKm;
  final int onlineMinutes;

  /// `base`, `distance`, `per_order`, `peak_bonus`, `adjustment` → minor units.
  final Map<String, int> byType;
  final List<EarningsTrip> trips;
}

/// One completed trip in the earnings list.
@immutable
class EarningsTrip {
  const EarningsTrip({
    required this.tripId,
    required this.completedAt,
    required this.branch,
    this.ordersCount = 1,
    this.distanceKm = 0,
    this.earnings = 0,
  });

  factory EarningsTrip.fromJson(Map<String, Object?> json) => EarningsTrip(
    tripId: reqInt(json, 'trip_id'),
    completedAt: optDateTime(json['completed_at']) ?? DateTime.now().toUtc(),
    branch: stringOr(json['branch']),
    ordersCount: intOr(json['orders_count'], 1),
    distanceKm: doubleOr(json['distance_km']),
    earnings: intOr(json['earnings']),
  );

  final int tripId;
  final DateTime completedAt;

  /// Branch name.
  final String branch;
  final int ordersCount;
  final double distanceKm;

  /// Minor units.
  final int earnings;
}
