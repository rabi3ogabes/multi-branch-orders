import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../data/data_providers.dart';
import '../data/marketing_api.dart';
import '../shell/app_routes.dart';
import 'web_push.dart';

/// A campaign push (`marketing`) or the ask to rate a delivered order
/// (`rating.request`). Title and body come localised from the server.
@immutable
class MarketingPush {
  const MarketingPush({
    required this.link,
    required this.isRatingRequest,
    this.token,
    this.title,
    this.body,
  });

  static const marketingType = 'marketing';
  static const ratingType = 'rating.request';

  /// Reads `{type, mc, link}`. Null for any other push. A missing or
  /// outside [link] falls back to the food court (campaigns) or the orders
  /// list (rating requests).
  static MarketingPush? tryParse(PushMessage message) {
    final data = message.data;
    final type = data['type']?.toString();
    if (type != marketingType && type != ratingType) return null;
    final rating = type == ratingType;
    final link =
        appPathOrNull(data['link']?.toString()) ??
        (rating ? AppRoutes.orders : AppRoutes.foodCourt);
    final token =
        normalizeMarketingToken(data['mc']?.toString()) ??
        normalizeMarketingToken(Uri.tryParse(link)?.queryParameters['mc']);
    final title = message.title?.trim();
    final body = message.body?.trim();
    return MarketingPush(
      link: link,
      isRatingRequest: rating,
      token: token,
      title: (title == null || title.isEmpty) ? null : title,
      body: (body == null || body.isEmpty) ? null : body,
    );
  }

  /// An app path, e.g. `/b/burger-house` or `/orders/BH7K2Q?rate=1`.
  final String link;
  final bool isRatingRequest;

  /// The campaign tracking token (`mc`), or null.
  final String? token;
  final String? title;
  final String? body;
}

/// A trimmed tracking token, or null when blank or implausibly long.
String? normalizeMarketingToken(String? raw) {
  final token = raw?.trim();
  if (token == null || token.isEmpty || token.length > 200) return null;
  return token;
}

/// Records that the customer opened a campaign message
/// (`POST /marketing/opens`), once per token for this app run, whichever
/// way it arrived: a tapped push, its banner, or a link with `?mc=`.
/// Never throws and never blocks the caller.
class MarketingTracker {
  MarketingTracker(this._api);

  final MarketingApi _api;
  final Set<String> _seen = {};

  /// Sends [token] unless it was sent before. Completes when done; callers
  /// need not wait.
  Future<void> opened(String? token) async {
    final clean = normalizeMarketingToken(token);
    if (clean == null || !_seen.add(clean)) return;
    try {
      await _api.trackOpen(clean);
    } on Object catch (error) {
      debugPrint('Marketing: could not record the open: $error');
    }
  }
}

final marketingTrackerProvider = Provider<MarketingTracker>(
  (ref) => MarketingTracker(ref.watch(marketingApiProvider)),
);
