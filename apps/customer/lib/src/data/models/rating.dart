import 'package:flutter/foundation.dart';

import '../json.dart';
import 'coupon.dart';

/// The customer's rating of an order (C7).
///
/// The answer to a new rating may carry a follow-up: [reviewUrl] (a great
/// rating: invite a Google review) or [apologyCoupon] (a low one: a coupon
/// to make up for it). Older servers send neither.
@immutable
class OrderRating {
  const OrderRating({
    required this.foodStars,
    this.deliveryStars,
    this.tags = const [],
    this.comment,
    this.reviewUrl,
    this.apologyCoupon,
  });

  factory OrderRating.fromJson(Json json) => OrderRating(
    foodStars: intOr(json['food_stars']),
    deliveryStars: optInt(json['delivery_stars']),
    tags: [
      for (final tag in jsonValues(json['tags']))
        if (tag is String) tag,
    ],
    comment: optText(json['comment']),
    reviewUrl: webUrlOrNull(json['review_url']),
    apologyCoupon: RewardCoupon.tryParse(json['apology_coupon']),
  );

  /// The tags the API knows, positive first.
  static const knownTags = ['hot', 'fast', 'friendly', 'cold', 'late', 'missing_item'];

  /// 1–5.
  final int foodStars;

  /// 1–5, delivery orders with a driver only.
  final int? deliveryStars;
  final List<String> tags;
  final String? comment;

  /// Where to leave a public review (the branch's Google page), or null.
  final String? reviewUrl;

  /// A coupon offered after a disappointing order, or null.
  final RewardCoupon? apologyCoupon;

  /// The server asked for a follow-up after this rating.
  bool get hasFollowUp => reviewUrl != null || apologyCoupon != null;

  /// Request body for `POST /orders/{code}/rating`.
  Json toJson() => {
    'food_stars': foodStars,
    'delivery_stars': ?deliveryStars,
    'tags': tags,
    'comment': ?comment,
  };
}

/// [value] when it is an absolute `https` (or `http`) web address, else
/// null. Links from the server only ever open web pages.
String? webUrlOrNull(Object? value) {
  final text = optText(value);
  if (text == null) return null;
  final uri = Uri.tryParse(text);
  if (uri == null || !(uri.isScheme('https') || uri.isScheme('http')) || uri.host.isEmpty) {
    return null;
  }
  return text;
}
