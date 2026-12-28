import 'package:flutter/foundation.dart';

import '../json.dart';
import 'trip.dart';

/// A delivery offered to this driver (D4, `offer.new`, push). Stops show the
/// zone only: the customer's details appear once the offer is accepted.
@immutable
class Offer {
  const Offer({
    required this.id,
    required this.tripId,
    required this.expiresAt,
    required this.branch,
    this.timeoutS = 30,
    this.earnings = 0,
    this.currency = 'SAR',
    this.etaToBranchMin = 0,
    this.pickupToDropKm = 0,
    this.totalKm = 0,
    this.ordersCount = 1,
    this.cashToCollect = 0,
    this.stops = const [],
  });

  factory Offer.fromJson(Map<String, Object?> json) {
    final stops = [for (final stop in jsonList(json['stops'])) OfferStop.fromJson(stop)]
      ..sort((a, b) => a.sequence.compareTo(b.sequence));
    final timeout = intOr(json['timeout_s'], 30);
    final left = optDouble(json['expires_in_s']);
    return Offer(
      id: reqInt(json, 'id'),
      tripId: reqInt(json, 'trip_id'),
      expiresAt: left != null
          // Counted from now, so a phone whose clock is wrong still shows the
          // offer, for as long as it lasts.
          ? DateTime.now().toUtc().add(Duration(milliseconds: (left * 1000).round()))
          // An older server; a missing expiry would hang the countdown, so
          // then the full window.
          : optDateTime(json['expires_at']) ??
                DateTime.now().toUtc().add(Duration(seconds: timeout)),
      timeoutS: timeout,
      earnings: intOr(json['earnings']),
      currency: stringOr(json['currency'], 'SAR'),
      etaToBranchMin: intOr(json['eta_to_branch_min']),
      pickupToDropKm: doubleOr(json['pickup_to_drop_km']),
      totalKm: doubleOr(json['total_km']),
      ordersCount: intOr(json['orders_count'], stops.isEmpty ? 1 : stops.length),
      cashToCollect: intOr(json['cash_to_collect']),
      branch: TripBranch.fromJson(jsonObject(json['branch'])),
      stops: List<OfferStop>.unmodifiable(stops),
    );
  }

  final int id;
  final int tripId;

  /// UTC, by this phone's clock. The offer is gone after this.
  final DateTime expiresAt;

  /// The full offer window in seconds (for the countdown ring).
  final int timeoutS;

  /// What the driver earns for the trip (minor units).
  final int earnings;
  final String currency;
  final int etaToBranchMin;
  final double pickupToDropKm;
  final double totalKm;
  final int ordersCount;

  /// Sum of COD totals (minor units); 0 when every order is prepaid.
  final int cashToCollect;
  final TripBranch branch;
  final List<OfferStop> stops;

  /// Time left at [now] (never negative).
  Duration remaining([DateTime? now]) {
    final left = expiresAt.difference((now ?? DateTime.now()).toUtc());
    return left.isNegative ? Duration.zero : left;
  }

  bool isExpired([DateTime? now]) => remaining(now) == Duration.zero;
}

/// A drop-off on an offer: where, but not who.
@immutable
class OfferStop {
  const OfferStop({required this.sequence, required this.lat, required this.lng, this.area});

  factory OfferStop.fromJson(Map<String, Object?> json) => OfferStop(
    sequence: intOr(json['sequence'], 1),
    lat: doubleOr(json['lat']),
    lng: doubleOr(json['lng']),
    area: optText(json['area']),
  );

  final int sequence;
  final double lat;
  final double lng;

  /// The zone's number ("66"), or an area's name.
  final String? area;
}
