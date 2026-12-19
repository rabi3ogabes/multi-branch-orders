import 'package:flutter/foundation.dart';

import '../json.dart';

/// Badges: milestones unlocked by ordering. Every badge of the company,
/// earned or not, with how far along the customer is.
@immutable
class BadgeBoard {
  const BadgeBoard({required this.badges, required this.earned, this.awardedNow = 0, this.currency = 'QAR'});

  factory BadgeBoard.fromJson(Json json) => BadgeBoard(
    badges: [for (final b in jsonList(json['badges'])) LoyaltyBadge.fromJson(b)],
    earned: intOr(json['earned']),
    awardedNow: intOr(json['awarded_now']),
    currency: stringOr(json['currency'], 'QAR'),
  );

  final List<LoyaltyBadge> badges;
  final int earned;

  /// Badges this load gave (ones the customer had already reached): their
  /// bonus moved the points balance.
  final int awardedNow;
  final String currency;

  bool get isEmpty => badges.isEmpty;
}

/// One badge: `rule` is orders | brands_tried | spend | late_night | referrals.
/// For `spend`, [threshold] and [progress] are money in minor units.
@immutable
class LoyaltyBadge {
  const LoyaltyBadge({
    required this.id,
    required this.name,
    required this.icon,
    required this.rule,
    required this.threshold,
    required this.progress,
    required this.bonusPoints,
    required this.earned,
    this.description,
    this.brandName,
    this.earnedAt,
  });

  factory LoyaltyBadge.fromJson(Json json) => LoyaltyBadge(
    id: intOr(json['id']),
    name: stringOr(json['name']),
    description: optText(json['description']),
    icon: stringOr(json['icon'], 'emoji_events'),
    rule: stringOr(json['rule'], 'orders'),
    threshold: intOr(json['threshold'], 1),
    progress: intOr(json['progress']),
    bonusPoints: intOr(json['bonus_points']),
    brandName: optString(jsonObject(json['brand'])['name']),
    earned: json['earned'] == true,
    earnedAt: optDateTime(json['earned_at']),
  );

  final int id;
  final String name;
  final String? description;
  final String icon;
  final String rule;
  final int threshold;
  final int progress;
  final int bonusPoints;
  final String? brandName;
  final bool earned;
  final DateTime? earnedAt;

  bool get isMoney => rule == 'spend';

  /// 0 to 1, how far towards the badge.
  double get fraction => earned ? 1 : (threshold <= 0 ? 0 : (progress / threshold).clamp(0.0, 1.0));
}
