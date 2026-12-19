import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../data/models.dart';

/// A restaurant's food rating: the average stars and how many ratings.
typedef BrandRating = ({double average, int count});

/// Each restaurant's rating as the food court last listed it, by slug.
///
/// The storefront payload carries no rating, so a storefront opened from
/// the list shows the one the list had. Opened straight from a link (no
/// list loaded yet), it has none and shows its delivery time instead.
final brandRatingsProvider = NotifierProvider<BrandRatings, Map<String, BrandRating>>(
  BrandRatings.new,
);

class BrandRatings extends Notifier<Map<String, BrandRating>> {
  @override
  Map<String, BrandRating> build() => const {};

  /// Keeps the ratings of [entries]; restaurants without one are left out.
  void remember(Iterable<FoodCourtEntry> entries) {
    final next = {...state};
    for (final e in entries) {
      final average = e.ratingAverage;
      if (average == null) continue;
      next[e.brand.slug] = (average: average, count: e.ratingCount);
    }
    state = next;
  }
}

/// "12", "350", "1k+", "12k+": how many ratings, the way delivery apps
/// round them.
String ratingCountLabel(int count) => count >= 1000 ? '${count ~/ 1000}k+' : '$count';
