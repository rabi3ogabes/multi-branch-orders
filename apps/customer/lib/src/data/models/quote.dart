import 'package:flutter/foundation.dart';

import '../json.dart';
import 'coupon.dart';

/// `POST /orders/quote` (C3): which branch, what it costs, when it arrives.
@immutable
class Quote {
  const Quote({
    required this.subtotal,
    required this.deliveryFee,
    required this.discount,
    required this.total,
    required this.currency,
    required this.loyalty,
    required this.branchId,
    this.etaMin,
    this.couponError,
    this.branchName,
    this.branchStatus,
    this.couponCode,
    this.prepMinutes,
    this.distanceKm,
    this.couponType,
    this.freeDelivery,
    this.cardAccepted = false,
  });

  factory Quote.fromJson(Json json) {
    final money = jsonObject(json['money']);
    final branch = jsonObject(json['branch']);
    // `coupon` is the code; newer servers may send `{code, type}` instead,
    // or the type beside it as `coupon_type`.
    final coupon = jsonObjectOrNull(json['coupon']);
    final freeDelivery = optText(json['free_delivery']);
    final couponType =
        coupon?['type'] ?? json['coupon_type'] ?? (freeDelivery == 'coupon' ? 'free_delivery' : null);
    return Quote(
      subtotal: intOr(money['subtotal']),
      deliveryFee: intOr(money['delivery_fee']),
      discount: intOr(money['discount']),
      total: intOr(money['total']),
      currency: stringOr(money['currency'], 'SAR'),
      etaMin: optInt(json['eta_minutes'] ?? json['eta_min']),
      loyalty: LoyaltyQuote.fromJson(jsonObject(json['loyalty'])),
      branchId: intOr(branch['id'], intOr(json['branch_id'])),
      branchName: optText(branch['name']),
      branchStatus: optText(branch['status']),
      couponCode: coupon == null ? optText(json['coupon']) : optText(coupon['code']),
      couponType: couponType == null ? null : CouponType.parse(couponType),
      freeDelivery: freeDelivery,
      prepMinutes: optInt(json['prep_minutes']),
      distanceKm: optDouble(json['distance_km']),
      cardAccepted: switch (json['payment_methods']) {
        final List<Object?> methods => methods.contains('card'),
        _ => false,
      },
    );
  }

  /// Minor units, before the delivery fee and discounts.
  final int subtotal;
  final int deliveryFee;

  /// Coupon and points together (minor units).
  final int discount;
  final int total;
  final String currency;
  final int? etaMin;

  /// Why the coupon was not applied (the server's localised message), or
  /// null. The quote is then priced without the coupon.
  final String? couponError;
  final LoyaltyQuote loyalty;
  final int branchId;
  final String? branchName;
  final String? branchStatus;

  /// The coupon that was applied, as the server normalised it.
  final String? couponCode;

  /// What the applied coupon does, when the server says.
  final CouponType? couponType;

  /// Why the delivery fee is zero: `coupon` (a free-delivery code) or
  /// `perk` (the customer's tier); null when it isn't waived.
  final String? freeDelivery;
  final int? prepMinutes;
  final double? distanceKm;

  /// Whether the server takes a card today; cash always works.
  final bool cardAccepted;

  Quote withCouponError(String? error) => Quote(
    subtotal: subtotal,
    deliveryFee: deliveryFee,
    discount: discount,
    total: total,
    currency: currency,
    loyalty: loyalty,
    branchId: branchId,
    etaMin: etaMin,
    couponError: error,
    branchName: branchName,
    branchStatus: branchStatus,
    couponCode: couponCode,
    prepMinutes: prepMinutes,
    distanceKm: distanceKm,
    couponType: couponType,
    freeDelivery: freeDelivery,
    cardAccepted: cardAccepted,
  );
}

/// The `loyalty` block of a quote: how many points can be used, and what
/// they take off.
@immutable
class LoyaltyQuote {
  const LoyaltyQuote({
    required this.enabled,
    required this.balance,
    required this.pointValue,
    required this.maxPoints,
    required this.appliedPoints,
    required this.discount,
  });

  factory LoyaltyQuote.fromJson(Json json) => LoyaltyQuote(
    enabled: boolOr(json['enabled']),
    balance: intOr(json['balance']),
    pointValue: intOr(json['point_value']),
    maxPoints: intOr(json['max_points']),
    appliedPoints: intOr(json['applied_points']),
    discount: intOr(json['discount']),
  );

  static const none = LoyaltyQuote(
    enabled: false,
    balance: 0,
    pointValue: 0,
    maxPoints: 0,
    appliedPoints: 0,
    discount: 0,
  );

  final bool enabled;
  final int balance;

  /// Minor units per point.
  final int pointValue;

  /// Most points this order can use.
  final int maxPoints;
  final int appliedPoints;

  /// Minor units taken off by [appliedPoints].
  final int discount;

  /// Whether the points toggle makes sense for this order.
  bool get canRedeem => enabled && maxPoints > 0;

  /// What [maxPoints] would take off (minor units).
  int get maxDiscount => maxPoints * pointValue;
}
