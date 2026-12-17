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
