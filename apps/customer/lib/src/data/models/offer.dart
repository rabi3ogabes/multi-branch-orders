import 'package:flutter/foundation.dart';

import '../json.dart';
import 'coupon.dart';

/// An offer on the store's home (`GET /offers`): a public code with what it
/// takes off and, when it is one brand's, that brand.
@immutable
class StoreOffer {
  const StoreOffer({
    required this.code,
    required this.headline,
    required this.type,
    this.value,
    this.minSubtotal = 0,
    this.firstOrderOnly = false,
    this.expiresAt,
    this.brandSlug,
    this.brandName,
    this.brandColor,
  });

  factory StoreOffer.fromJson(Json json) {
    final brand = jsonObjectOrNull(json['brand']);
    return StoreOffer(
      code: reqString(json, 'code'),
      headline: stringOr(json['headline']),
      type: CouponType.parse(json['type']),
      value: optInt(json['value']),
      minSubtotal: intOr(json['min_subtotal']),
      firstOrderOnly: boolOr(json['first_order_only']),
      expiresAt: optDateTime(json['expires_at']),
      brandSlug: optString(brand?['slug']),
      brandName: optString(brand?['name']),
      brandColor: optString(jsonObject(brand?['colors'])['primary']),
    );
  }

  final String code;
  final String headline;
  final CouponType type;

  /// Percent points or minor units, for the types that use it.
  final int? value;
  final int minSubtotal;
  final bool firstOrderOnly;
  final DateTime? expiresAt;

  /// Null when the offer works at every brand.
  final String? brandSlug;
  final String? brandName;
  final String? brandColor;
}
