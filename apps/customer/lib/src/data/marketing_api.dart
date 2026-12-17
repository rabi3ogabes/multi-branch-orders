import 'package:core/core.dart';

import 'json.dart';

/// The marketing endpoints: the signed-in customer's cart snapshot (for
/// abandoned-cart reminders) and campaign open tracking.
///
/// Every method throws an [AppFailure] when the call fails. Callers treat
/// them as fire-and-forget: nothing here may ever block or fail a screen.
class MarketingApi {
  const MarketingApi(this._client);

  final ApiClient _client;

  /// `PUT /me/cart`: `{brand_slug, branch_id, items, subtotal, currency}`.
  Future<void> saveCart(Json snapshot) async =>
      _check(await _client.put<Object?>('me/cart', data: snapshot, decode: (_) => null));

  /// `DELETE /me/cart`: the cart was emptied or became an order.
  Future<void> clearCart() async =>
      _check(await _client.delete<Object?>('me/cart', decode: (_) => null));

  /// `POST /marketing/opens`: the customer opened a campaign message. No
  /// sign-in needed; the token says who and which campaign.
  Future<void> trackOpen(String token) async => _check(
    await _client.post<Object?>(
      'marketing/opens',
      data: {'token': token},
      auth: false,
      decode: (_) => null,
    ),
  );

  static void _check(Result<Object?> result) {
    if (result case Failure(:final failure)) throw failure;
  }
}
