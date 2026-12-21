import 'package:flutter/foundation.dart';

import '../json.dart';

/// A saved delivery address ("Home", "Work") from `/me/addresses`.
@immutable
class Address {
  const Address({
    required this.id,
    required this.label,
    required this.lat,
    required this.lng,
    this.zone,
    this.street,
    this.building,
    this.floor,
    this.apartment,
    this.directions,
    this.phone,
    this.carPlate,
    this.isDefault = false,
  });

  factory Address.fromJson(Json json) {
    final location = jsonObject(json['location']);
    return Address(
      id: reqInt(json, 'id'),
      label: stringOr(json['label']),
      lat: doubleOr(location['lat'] ?? json['lat']),
      lng: doubleOr(location['lng'] ?? json['lng']),
      zone: optText(json['zone']),
      street: optText(json['street']),
      building: optText(json['building']),
      floor: optText(json['floor']),
      apartment: optText(json['apartment']),
      directions: optText(json['directions']),
      phone: optText(json['phone']),
      carPlate: optText(json['car_plate']),
      isDefault: boolOr(json['is_default']),
    );
  }

  final int id;
  final String label;
  final double lat;
  final double lng;

  /// Qatar's address plate: zone, street and building numbers.
  final String? zone;
  final String? street;
  final String? building;
  final String? floor;
  final String? apartment;
  final String? directions;

  /// Who to call at the door, when not the account's own number.
  final String? phone;

  /// The car parked at the address, for the driver to spot.
  final String? carPlate;
  final bool isDefault;

  /// Street and building on one line, or null when neither is set.
  String? get summary {
    final parts = [?street, ?building];
    return parts.isEmpty ? null : parts.join(', ');
  }

  /// Whether the address carries any of the blue plate's three numbers.
  bool get hasPlate => zone != null || street != null || building != null;
}
