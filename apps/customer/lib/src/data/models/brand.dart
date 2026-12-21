import 'package:flutter/foundation.dart';

import '../json.dart';

/// A brand as the food court and the storefront show it (C1 `brand`).
@immutable
class BrandSummary {
  const BrandSummary({
    required this.id,
    required this.slug,
    required this.name,
    this.tagline,
    this.logoUrl,
    this.coverUrl,
    this.primaryColor,
    this.heroMotion,
  });

  factory BrandSummary.fromJson(Json json) => BrandSummary(
    id: reqInt(json, 'id'),
    slug: stringOr(json['slug']),
    name: stringOr(json['name']),
    tagline: optText(json['tagline']),
    logoUrl: optText(json['logo_url']),
    coverUrl: optText(json['cover_url']),
    primaryColor: optText(jsonObject(json['colors'])['primary']),
    heroMotion: optText(json['hero_motion']),
  );

  final int id;
  final String slug;
  final String name;
  final String? tagline;
  final String? logoUrl;
  final String? coverUrl;

  /// `#RRGGBB`, or null when the brand has no colour set.
  final String? primaryColor;

  /// The storefront's signature motion piece (`burger`, `pizza`, `sushi`,
  /// `coffee`, `bowl` or `cloche`), chosen in the admin or guessed from the
  /// name; null for none.
  final String? heroMotion;

  Json toJson() => {
    'id': id,
    'slug': slug,
    'name': name,
    'tagline': tagline,
    'logo_url': logoUrl,
    'cover_url': coverUrl,
    'colors': {'primary': ?primaryColor},
    'hero_motion': ?heroMotion,
  };

  @override
  bool operator ==(Object other) =>
      other is BrandSummary &&
      other.id == id &&
      other.slug == slug &&
      other.name == name &&
      other.tagline == tagline &&
      other.logoUrl == logoUrl &&
      other.coverUrl == coverUrl &&
      other.primaryColor == primaryColor &&
      other.heroMotion == heroMotion;

  @override
  int get hashCode => Object.hash(id, slug, name, tagline, logoUrl, coverUrl, primaryColor, heroMotion);
}

/// One card of the food court (C1): a brand that delivers to the point,
/// with the branch that would serve it.
@immutable
class FoodCourtEntry {
  const FoodCourtEntry({
    required this.brand,
    required this.branchId,
    required this.branchName,
    required this.deliveryFee,
    required this.minOrder,
    required this.currency,
    required this.open,
    this.distanceKm,
    this.etaMin,
    this.opensAt,
    this.ratingAverage,
    this.ratingCount = 0,
  });

  factory FoodCourtEntry.fromJson(Json json) {
    final branch = jsonObject(json['branch']);
    return FoodCourtEntry(
      brand: BrandSummary.fromJson(jsonObject(json['brand'])),
      branchId: intOr(branch['id']),
      branchName: stringOr(branch['name']),
      distanceKm: optDouble(branch['distance_km']),
      etaMin: optInt(json['eta_min']),
      deliveryFee: intOr(json['delivery_fee']),
      minOrder: intOr(json['min_order']),
      currency: stringOr(json['currency'], 'SAR'),
      open: boolOr(json['open'], true),
      opensAt: optDateTime(json['opens_at']),
      ratingAverage: optDouble(jsonObjectOrNull(json['rating'])?['average']),
      ratingCount: intOr(jsonObjectOrNull(json['rating'])?['count']),
    );
  }

  final BrandSummary brand;
  final int branchId;
  final String branchName;
  final double? distanceKm;
  final int? etaMin;

  /// Minor units.
  final int deliveryFee;

  /// Minor units.
  final int minOrder;
  final String currency;

  /// False for brands that cover the point but are closed right now.
  final bool open;

  /// When a closed brand opens again (UTC).
  final DateTime? opensAt;

  /// Average food stars (1–5, one decimal); null until someone rates it.
  final double? ratingAverage;

  /// How many ratings [ratingAverage] is over.
  final int ratingCount;
}
