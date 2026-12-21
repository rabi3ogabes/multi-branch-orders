import 'package:flutter/foundation.dart';

import '../json.dart';

/// What a coupon takes off. Anything the app doesn't know yet reads as
/// [other], so a newer server never breaks the screen.
enum CouponType {
  /// [RewardCoupon.value] percent off the subtotal.
  percent,

  /// [RewardCoupon.value] minor units off.
  fixed,

  /// The delivery fee is waived.
  freeDelivery,

  /// Buy one, get one free.
  bogo,
  other;

  static CouponType parse(Object? value) => switch (value) {
    'percent' => percent,
    'fixed' => fixed,
    'free_delivery' => freeDelivery,
    'bogo' => bogo,
    _ => other,
  };
}

/// A personal coupon the server hands out, e.g. the apology coupon after a
/// low rating: `{code, type, value, expires_at}`.
@immutable
class RewardCoupon {
  const RewardCoupon({required this.code, required this.type, this.value = 0, this.expiresAt});

  /// Null when [json] is missing or has no code.
  static RewardCoupon? tryParse(Object? json) {
    final data = jsonObjectOrNull(json);
    final code = optText(data?['code']);
    if (data == null || code == null) return null;
    return RewardCoupon(
      code: code,
      type: CouponType.parse(data['type']),
      value: intOr(data['value']),
      expiresAt: optDateTime(data['expires_at']),
    );
  }

  final String code;
  final CouponType type;

  /// Percent points for [CouponType.percent], minor units for
  /// [CouponType.fixed]; unused by the other types.
  final int value;
  final DateTime? expiresAt;
}

/// One of the customer's own vouchers (`GET /me/coupons`): the birthday
/// treat, an apology, a campaign reward… [title] is already in the
/// customer's language; [reason] says why it was given (`birthday`, …).
@immutable
class PersonalCoupon {
  const PersonalCoupon({
    required this.code,
    required this.reason,
    required this.title,
    required this.type,
    this.value = 0,
    this.maxDiscount,
    this.minSubtotal = 0,
    this.expiresAt,
    this.brandName,
  });

  factory PersonalCoupon.fromJson(Json json) => PersonalCoupon(
    code: stringOr(json['code']),
    reason: stringOr(json['reason']),
    title: stringOr(json['title']),
    type: CouponType.parse(json['type']),
    value: intOr(json['value']),
    maxDiscount: optInt(json['max_discount']),
    minSubtotal: intOr(json['min_subtotal']),
    expiresAt: optDateTime(json['expires_at']),
    brandName: optText(jsonObjectOrNull(json['brand'])?['name']),
  );

  final String code;
  final String reason;
  final String title;
  final CouponType type;

  /// Percent points for [CouponType.percent], minor units for
  /// [CouponType.fixed]; unused by the other types.
  final int value;
  final int? maxDiscount;
  final int minSubtotal;
  final DateTime? expiresAt;

  /// Set when the voucher only works at one brand.
  final String? brandName;

  bool get isBirthday => reason == 'birthday';
}
