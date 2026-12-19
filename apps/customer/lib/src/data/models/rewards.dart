import 'package:flutter/foundation.dart';

import '../json.dart';

/// The rewards wallet (C8b): what points can be swapped for, and the
/// personal codes the customer holds.
@immutable
class RewardsWallet {
  const RewardsWallet({
    required this.balance,
    required this.currency,
    required this.rewards,
    required this.codes,
  });

  factory RewardsWallet.fromJson(Json json) => RewardsWallet(
    balance: intOr(json['balance']),
    currency: stringOr(json['currency'], 'QAR'),
    rewards: [for (final r in jsonList(json['rewards'])) Reward.fromJson(r)],
    codes: [for (final c in jsonList(json['codes'])) RewardCode.fromJson(c)],
  );

  final int balance;
  final String currency;
  final List<Reward> rewards;
  final List<RewardCode> codes;
}

/// One reward: `kind` is amount | percent | free_delivery | free_item.
@immutable
class Reward {
  const Reward({
    required this.id,
    required this.kind,
    required this.name,
    required this.points,
    required this.value,
    required this.minSubtotal,
    required this.validDays,
    required this.canClaim,
    this.description,
    this.maxDiscount,
    this.brandName,
    this.productName,
    this.left,
  });

  factory Reward.fromJson(Json json) => Reward(
    id: intOr(json['id']),
    kind: stringOr(json['kind'], 'amount'),
    name: stringOr(json['name']),
    description: optString(json['description']),
    points: intOr(json['points']),
    value: intOr(json['value']),
    maxDiscount: optInt(json['max_discount']),
    minSubtotal: intOr(json['min_subtotal']),
    validDays: intOr(json['valid_days'], 30),
    brandName: optString(jsonObject(json['brand'])['name']),
    productName: optString(jsonObject(json['product'])['name']),
    left: optInt(json['left']),
    canClaim: json['can_claim'] == true,
  );

  final int id;
  final String kind;
  final String name;
  final String? description;
  final int points;
  final int value;
  final int? maxDiscount;
  final int minSubtotal;
  final int validDays;
  final String? brandName;
  final String? productName;
  final int? left;
  final bool canClaim;
}

/// A code made by a reward: `status` is available | used | expired.
@immutable
class RewardCode {
  const RewardCode({
    required this.id,
    required this.code,
    required this.name,
    required this.kind,
    required this.points,
    required this.status,
    this.expiresAt,
  });

  factory RewardCode.fromJson(Json json) => RewardCode(
    id: intOr(json['id']),
    code: stringOr(json['code']),
    name: stringOr(json['name']),
    kind: stringOr(json['kind'], 'amount'),
    points: intOr(json['points']),
    status: stringOr(json['status'], 'available'),
    expiresAt: optDateTime(json['expires_at']),
  );

  final int id;
  final String code;
  final String name;
  final String kind;
  final int points;
  final String status;
  final DateTime? expiresAt;

  bool get isAvailable => status == 'available';
}
