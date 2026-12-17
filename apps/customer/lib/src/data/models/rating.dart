import 'package:flutter/foundation.dart';

import '../json.dart';

/// The customer's rating of an order (C7).
@immutable
class OrderRating {
  const OrderRating({
    required this.foodStars,
    this.deliveryStars,
    this.tags = const [],
    this.comment,
  });

  factory OrderRating.fromJson(Json json) => OrderRating(
    foodStars: intOr(json['food_stars']),
    deliveryStars: optInt(json['delivery_stars']),
    tags: [
      for (final tag in jsonValues(json['tags']))
        if (tag is String) tag,
    ],
    comment: optText(json['comment']),
  );

  /// The tags the API knows, positive first.
  static const knownTags = ['hot', 'fast', 'friendly', 'cold', 'late', 'missing_item'];

  /// 1–5.
  final int foodStars;

  /// 1–5, delivery orders with a driver only.
  final int? deliveryStars;
  final List<String> tags;
  final String? comment;

  /// Request body for `POST /orders/{code}/rating`.
  Json toJson() => {
    'food_stars': foodStars,
    'delivery_stars': ?deliveryStars,
    'tags': tags,
    'comment': ?comment,
  };
}
