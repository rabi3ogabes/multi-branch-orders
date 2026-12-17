import 'package:flutter/foundation.dart';

import '../json.dart';

/// The customer's points wallet and referral programme (C8).
@immutable
class Loyalty {
  const Loyalty({
    required this.balance,
    required this.value,
    required this.currency,
    required this.pointValue,
    required this.pointsPerUnit,
    required this.referralCode,
    required this.referralUrl,
    required this.referees,
    required this.earnedPoints,
    required this.referrerPoints,
    required this.refereePoints,
    required this.ledger,
  });

  factory Loyalty.fromJson(Json json) {
    final referral = jsonObject(json['referral']);
    return Loyalty(
      balance: intOr(json['balance']),
      value: intOr(json['value']),
      currency: stringOr(json['currency'], 'SAR'),
      pointValue: intOr(json['point_value']),
      pointsPerUnit: intOr(json['points_per_unit']),
      referralCode: stringOr(referral['code']),
      referralUrl: stringOr(referral['url']),
      referees: intOr(referral['referees']),
      earnedPoints: intOr(referral['earned_points']),
      referrerPoints: intOr(referral['referrer_points']),
      refereePoints: intOr(referral['referee_points']),
      ledger: [for (final entry in jsonList(json['ledger'])) LoyaltyEntry.fromJson(entry)],
    );
  }

  /// Points available.
  final int balance;

  /// What [balance] is worth, in minor units.
  final int value;
  final String currency;

  /// Minor units per point.
  final int pointValue;

  /// Points earned per major currency unit spent.
  final int pointsPerUnit;
  final String referralCode;

  /// `{APP_URL}/?ref={code}`.
  final String referralUrl;

  /// Friends who ordered with the code.
  final int referees;

  /// Points earned from referrals so far.
  final int earnedPoints;

  /// What the customer gets per friend.
  final int referrerPoints;

  /// What the friend gets on their first order.
  final int refereePoints;

  /// Newest first, the last 50 entries.
  final List<LoyaltyEntry> ledger;
}

@immutable
class LoyaltyEntry {
  const LoyaltyEntry({
    required this.id,
    required this.type,
    required this.points,
    required this.balanceAfter,
    required this.createdAt,
    this.orderCode,
  });

  factory LoyaltyEntry.fromJson(Json json) => LoyaltyEntry(
    id: reqInt(json, 'id'),
    type: stringOr(json['type']),
    points: intOr(json['points']),
    balanceAfter: intOr(json['balance_after']),
    orderCode: optText(json['order_code']),
    createdAt: optDateTime(json['created_at']) ?? DateTime.fromMillisecondsSinceEpoch(0, isUtc: true),
  );

  final int id;

  /// `earn`, `redeem`, `referral_bonus`, `welcome_bonus`, `reversal` or
  /// `adjustment`.
  final String type;

  /// Signed: negative for redemptions and reversals.
  final int points;
  final int balanceAfter;
  final String? orderCode;
  final DateTime createdAt;

  bool get isCredit => points >= 0;
}
