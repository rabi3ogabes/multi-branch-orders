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
    this.tier,
    this.expiring,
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
      tier: LoyaltyTier.tryParse(json['tier']),
      expiring: ExpiringPoints.tryParse(json['expiring']),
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

  /// The customer's tier, or null when the server has no tiers (older
  /// servers, or tiers switched off).
  final LoyaltyTier? tier;

  /// Points about to expire, or null when none are.
  final ExpiringPoints? expiring;
}

/// The customer's loyalty tier: `{key, name, multiplier, perks, next}`.
/// [name] and [perks] come localised from the server.
@immutable
class LoyaltyTier {
  const LoyaltyTier({
    required this.key,
    required this.name,
    this.multiplier = 1,
    this.perks = const [],
    this.next,
    this.minPoints,
  });

  /// Null when [json] is missing or has no key.
  static LoyaltyTier? tryParse(Object? json) {
    final data = jsonObjectOrNull(json);
    final key = optText(data?['key']);
    if (data == null || key == null) return null;
    return LoyaltyTier(
      key: key.toLowerCase(),
      name: optText(data['name']) ?? key,
      multiplier: doubleOr(data['multiplier'], 1),
      perks: [
        for (final perk in jsonValues(data['perks']))
          if (optText(perk) case final String text) text,
      ],
      next: NextTier.tryParse(data['next']),
      minPoints: optInt(data['min_points']),
    );
  }

  /// `bronze`, `silver`, `gold`, `platinum`… (lower case).
  final String key;
  final String name;

  /// Points earned per order are multiplied by this (1.5 = 50% more).
  final double multiplier;
  final List<String> perks;

  /// The tier above, or null at the top.
  final NextTier? next;

  /// Points where this tier starts, when the server says.
  final int? minPoints;

  bool get isTop => next == null;

  /// `1.5` or `2` (whole numbers lose the `.0`).
  String get multiplierLabel {
    final rounded = (multiplier * 100).round() / 100;
    if (rounded == rounded.roundToDouble()) return rounded.toStringAsFixed(0);
    final text = rounded.toStringAsFixed(2);
    return text.endsWith('0') ? text.substring(0, text.length - 1) : text;
  }

  /// How far along the way to [next] the customer is (0–1), or null when
  /// the server didn't say enough to tell.
  double? get progress {
    final up = next;
    if (up == null) return 1;
    final given = up.progress;
    if (given != null) return given.clamp(0, 1).toDouble();
    final from = minPoints;
    final to = up.minPoints;
    if (from == null || to == null || to <= from) return null;
    final span = to - from;
    return ((span - up.pointsNeeded) / span).clamp(0, 1).toDouble();
  }
}

/// The tier above the customer's: `{key, name, points_needed}`.
@immutable
class NextTier {
  const NextTier({
    required this.key,
    required this.name,
    required this.pointsNeeded,
    this.minPoints,
    this.progress,
  });

  static NextTier? tryParse(Object? json) {
    final data = jsonObjectOrNull(json);
    final key = optText(data?['key']);
    if (data == null || key == null) return null;
    final needed = intOr(data['points_needed']);
    return NextTier(
      key: key.toLowerCase(),
      name: optText(data['name']) ?? key,
      pointsNeeded: needed < 0 ? 0 : needed,
      minPoints: optInt(data['min_points']),
      progress: optDouble(data['progress']),
    );
  }

  final String key;
  final String name;

  /// Points still to earn to reach this tier.
  final int pointsNeeded;

  /// Points where this tier starts, when the server says.
  final int? minPoints;

  /// 0–1 when the server sends it.
  final double? progress;
}

/// Points that expire soon: `{points, at}`.
@immutable
class ExpiringPoints {
  const ExpiringPoints({required this.points, required this.at});

  /// Null when [json] is missing, has no date, or no points.
  static ExpiringPoints? tryParse(Object? json) {
    final data = jsonObjectOrNull(json);
    if (data == null) return null;
    final points = intOr(data['points']);
    final at = optDateTime(data['at']);
    if (points <= 0 || at == null) return null;
    return ExpiringPoints(points: points, at: at);
  }

  final int points;
  final DateTime at;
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
