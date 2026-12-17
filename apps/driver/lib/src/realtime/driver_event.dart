import 'package:core/core.dart';
import 'package:flutter/foundation.dart';

import '../data/json.dart';
import '../data/models.dart';

/// A typed event for this driver, from the private channel `driver.{userId}`
/// or from a push.
///
/// Treat every event as a hint: REST (D4, D7) is the truth.
@immutable
sealed class DriverEvent {
  const DriverEvent();

  /// Maps a raw Reverb event; null for names this build doesn't know.
  static DriverEvent? parse(RealtimeEvent event) => parseNamed(event.name, event.data);

  /// Maps an event by its `broadcastAs` name (with or without the leading
  /// dot Echo-style clients use); null when unknown or malformed.
  static DriverEvent? parseNamed(String rawName, Map<String, Object?> data) {
    final name = rawName.startsWith('.') ? rawName.substring(1) : rawName;
    try {
      return switch (name) {
        OfferNew.eventName => OfferNew.fromJson(data),
        OfferWithdrawn.eventName => OfferWithdrawn.fromJson(data),
        TripUpdated.eventName => TripUpdated.fromJson(data),
        TripWithdrawn.eventName => TripWithdrawn.fromJson(data),
        _ => null,
      };
    } on Object catch (error) {
      debugPrint('DriverEvent: ignoring malformed $name: $error');
      return null;
    }
  }
}

/// `offer.new`: a delivery is offered to this driver. Open it full screen.
final class OfferNew extends DriverEvent {
  const OfferNew(this.offer);

  /// Accepts `{ "offer": {…} }`, `{ "data": {…} }` or the bare offer.
  factory OfferNew.fromJson(Map<String, Object?> json) =>
      OfferNew(Offer.fromJson(_unwrap(json, 'offer')));

  static const eventName = 'offer.new';

  final Offer offer;
}

/// `offer.withdrawn`: the offer is gone. Close it with a toast.
final class OfferWithdrawn extends DriverEvent {
  const OfferWithdrawn({required this.offerId, this.reason = 'expired'});

  factory OfferWithdrawn.fromJson(Map<String, Object?> json) => OfferWithdrawn(
    offerId: reqInt(json, 'offer_id'),
    reason: stringOr(json['reason'], 'expired'),
  );

  static const eventName = 'offer.withdrawn';

  final int offerId;

  /// `expired`, `taken` or `cancelled`.
  final String reason;
}

/// `trip.updated`: the active trip changed (an order became ready, a stop
/// was cancelled…). Replace the local copy.
final class TripUpdated extends DriverEvent {
  const TripUpdated(this.trip);

  /// Accepts `{ "trip": {…} }`, `{ "data": {…} }` or the bare trip.
  factory TripUpdated.fromJson(Map<String, Object?> json) =>
      TripUpdated(Trip.fromJson(_unwrap(json, 'trip')));

  static const eventName = 'trip.updated';

  final Trip trip;
}

/// `trip.withdrawn`: the trip was taken away (driver offline or stalled,
/// cancelled, or reassigned by HQ). Leave the trip screen.
final class TripWithdrawn extends DriverEvent {
  const TripWithdrawn({required this.tripId, this.reason = 'manual'});

  factory TripWithdrawn.fromJson(Map<String, Object?> json) => TripWithdrawn(
    tripId: reqInt(json, 'trip_id'),
    reason: stringOr(json['reason'], 'manual'),
  );

  static const eventName = 'trip.withdrawn';

  final int tripId;

  /// `driver_offline`, `driver_stalled`, `cancelled` or `manual`.
  final String reason;
}

Json _unwrap(Json json, String key) {
  final nested = jsonObjectOrNull(json[key]) ?? jsonObjectOrNull(json['data']);
  return nested ?? json;
}
