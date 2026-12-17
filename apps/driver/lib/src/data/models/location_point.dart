import 'package:flutter/foundation.dart';

import '../json.dart';

/// One GPS fix for D3 `POST /driver/locations`.
@immutable
class LocationPoint {
  const LocationPoint({
    required this.lat,
    required this.lng,
    required this.recordedAt,
    this.accuracy,
    this.speed,
    this.heading,
    this.battery,
  });

  factory LocationPoint.fromJson(Map<String, Object?> json) => LocationPoint(
    lat: doubleOr(json['lat']),
    lng: doubleOr(json['lng']),
    accuracy: optDouble(json['accuracy']),
    speed: optDouble(json['speed']),
    heading: optInt(json['heading']),
    battery: optInt(json['battery']),
    recordedAt: optDateTime(json['recorded_at']) ?? DateTime.now().toUtc(),
  );

  final double lat;
  final double lng;

  /// Metres.
  final double? accuracy;

  /// km/h.
  final double? speed;

  /// Degrees, 0–359 (0 = north).
  final int? heading;

  /// Percent, 0–100.
  final int? battery;
  final DateTime recordedAt;

  LocationPoint copyWith({DateTime? recordedAt, int? battery}) => LocationPoint(
    lat: lat,
    lng: lng,
    accuracy: accuracy,
    speed: speed,
    heading: heading,
    battery: battery ?? this.battery,
    recordedAt: recordedAt ?? this.recordedAt,
  );

  /// The D3 point shape. Unknown optional values are left out.
  Map<String, Object?> toJson() => {
    'lat': lat,
    'lng': lng,
    'accuracy': ?accuracy,
    'speed': ?speed,
    'heading': ?heading,
    'battery': ?battery,
    'recorded_at': recordedAt.toUtc().toIso8601String(),
  };

  @override
  String toString() => 'LocationPoint($lat, $lng @ ${recordedAt.toIso8601String()})';
}
