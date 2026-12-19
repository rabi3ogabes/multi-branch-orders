import 'package:flutter/foundation.dart';

import '../json.dart';
import 'brand.dart';
import 'menu.dart';

/// Everything a brand page needs in one call (C2).
@immutable
class Storefront {
  const Storefront({
    required this.brand,
    required this.branch,
    required this.delivery,
    required this.pickup,
    required this.currency,
    required this.menu,
    this.driveThru = StoreDriveThru.none,
  });

  factory Storefront.fromJson(Json json) => Storefront(
    brand: BrandSummary.fromJson(jsonObject(json['brand'])),
    branch: StoreBranch.fromJson(jsonObject(json['branch'])),
    delivery: DeliveryInfo.fromJson(jsonObject(json['delivery'])),
    pickup: PickupInfo.fromJson(jsonObject(json['pickup'])),
    driveThru: StoreDriveThru.fromJson(jsonObject(json['drive_thru'])),
    currency: stringOr(json['currency'], 'SAR'),
    menu: Menu.fromJson(jsonObject(json['menu'])),
  );

  final BrandSummary brand;
  final StoreBranch branch;
  final DeliveryInfo delivery;
  final PickupInfo pickup;

  /// Whether the branch serves a drive-thru right now.
  final StoreDriveThru driveThru;
  final String currency;
  final Menu menu;
}

/// The branch that would serve the order (or the nearest one for pickup).
@immutable
class StoreBranch {
  const StoreBranch({
    required this.id,
    required this.name,
    required this.status,
    required this.lat,
    required this.lng,
    this.phone,
    this.distanceKm,
    this.opensAt,
  });

  factory StoreBranch.fromJson(Json json) {
    final location = jsonObject(json['location']);
    return StoreBranch(
      id: reqInt(json, 'id'),
      name: stringOr(json['name']),
      status: stringOr(json['status'], 'open'),
      phone: optText(json['phone']),
      lat: doubleOr(location['lat']),
      lng: doubleOr(location['lng']),
      distanceKm: optDouble(json['distance_km']),
      opensAt: optDateTime(json['opens_at']),
    );
  }

  final int id;
  final String name;

  /// `open`, `busy`, `paused` or `closed`.
  final String status;
  final String? phone;
  final double lat;
  final double lng;
  final double? distanceKm;
  final DateTime? opensAt;

  bool get isOpen => status == 'open' || status == 'busy';
}

@immutable
class DeliveryInfo {
  const DeliveryInfo({
    required this.available,
    required this.deliveryFee,
    required this.minOrder,
    this.etaMin,
  });

  factory DeliveryInfo.fromJson(Json json) => DeliveryInfo(
    available: boolOr(json['available']),
    etaMin: optInt(json['eta_min']),
    deliveryFee: intOr(json['delivery_fee']),
    minOrder: intOr(json['min_order']),
  );

  final bool available;
  final int? etaMin;

  /// Minor units.
  final int deliveryFee;

  /// Minor units.
  final int minOrder;
}

@immutable
class PickupInfo {
  const PickupInfo({required this.available, this.prepMin});

  factory PickupInfo.fromJson(Json json) =>
      PickupInfo(available: boolOr(json['available']), prepMin: optInt(json['prep_min']));

  final bool available;
  final int? prepMin;
}

/// The branch's drive-thru: order ahead, drive up, the bag comes to the car.
@immutable
class StoreDriveThru {
  const StoreDriveThru({required this.available, this.prepMin, this.lanes = const []});

  factory StoreDriveThru.fromJson(Json json) => StoreDriveThru(
    available: boolOr(json['available']),
    prepMin: optInt(json['prep_min']),
    lanes: [
      for (final lane in jsonValues(json['lanes']))
        if (optText(lane) case final String name) name,
    ],
  );

  /// No drive-thru (older servers send nothing).
  static const none = StoreDriveThru(available: false);

  /// False when the branch has no drive-thru or is closed.
  final bool available;
  final int? prepMin;

  /// The lanes' names in the customer's language, lane 1 first.
  final List<String> lanes;
}
