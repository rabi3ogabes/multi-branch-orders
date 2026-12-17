import 'package:flutter/widgets.dart';

/// The root navigator, for dialogs raised outside a widget (the cart's
/// "start a new cart?" question).
final rootNavigatorKey = GlobalKey<NavigatorState>(debugLabel: 'root');

/// Every route path (contract §4).
abstract final class AppRoutes {
  static const foodCourt = '/';

  /// Route pattern; navigate with [storefrontPath].
  static const storefront = '/b/:slug';
  static const checkout = '/checkout';

  /// Route pattern (query `k` = tracking token); navigate with [trackingPath].
  static const tracking = '/t/:code';
  static const orders = '/orders';

  /// Route pattern; navigate with [orderPath].
  static const orderDetail = '/orders/:code';
  static const wallet = '/wallet';
  static const account = '/account';

  /// Route pattern of the sign-in link sent on WhatsApp
  /// (`/wa/{token}?b={brandSlug}`). Full screen, outside the shell.
  static const whatsAppLink = '/wa/:token';

  /// `/b/burger-house`.
  static String storefrontPath(String slug) => '/b/${Uri.encodeComponent(slug)}';

  /// `/t/BH7K2Q?k=…`.
  static String trackingPath(String code, String token) =>
      Uri(path: '/t/${Uri.encodeComponent(code)}', queryParameters: {'k': token}).toString();

  /// `/orders/BH7K2Q`.
  static String orderPath(String code) => '/orders/${Uri.encodeComponent(code)}';

  /// Screens that need a signed-in customer (the shell asks guests to sign in).
  static bool requiresAccount(String location) =>
      isUnderPath(location, orders) || location == wallet || location == account;

  /// Screens where the location chip makes sense.
  static bool showsLocation(String location) =>
      location == foodCourt || isUnderPath(location, '/b');

  /// Screens where the cart button makes sense.
  static bool showsCart(String location) =>
      location != checkout && !isUnderPath(location, '/t');
}

/// [raw] when it is a path inside this app (`/b/burger-house`,
/// `/orders/BH7K2Q`), else null. Paths from the server or a push message
/// can never send the customer to another site.
String? appPathOrNull(String? raw) {
  final path = raw?.trim();
  if (path == null || !path.startsWith('/') || path.startsWith('//') || path.contains(r'\')) {
    return null;
  }
  final uri = Uri.tryParse(path);
  if (uri == null || uri.hasScheme || uri.hasAuthority) return null;
  return path;
}

/// Where a WhatsApp sign-in link lands once the customer is signed in: the
/// server's [redirect] when it is a path in this app (never back to
/// `/wa/…`), else [whatsAppFallbackPath].
String whatsAppLinkTarget({String? redirect, String? brandSlug}) {
  final path = appPathOrNull(redirect);
  if (path != null && !isUnderPath(Uri.parse(path).path, '/wa')) return path;
  return whatsAppFallbackPath(brandSlug);
}

/// The storefront of the brand the WhatsApp link named (`?b=`), else the
/// food court.
String whatsAppFallbackPath(String? brandSlug) {
  final slug = brandSlug?.trim() ?? '';
  return slug.isEmpty ? AppRoutes.foodCourt : AppRoutes.storefrontPath(slug);
}

/// True for [root] itself and anything nested below it.
bool isUnderPath(String location, String root) =>
    location == root || location.startsWith('$root/');

/// What a link's query asks of the app: a referral code to keep for
/// checkout (`?ref=`), a language (`?lang=ar|en`) and a campaign tracking
/// token (`?mc=`, sent once as an open).
@immutable
class LinkParams {
  const LinkParams({this.referralCode, this.language, this.marketingToken, this.cleanLocation});

  /// As given in the link; normalise before storing.
  final String? referralCode;

  /// `ar` or `en` (anything else is ignored).
  final String? language;

  /// As given in the link (trimmed).
  final String? marketingToken;

  /// The same location without `ref`, `lang` and `mc`, or null when the
  /// link had none of them (no redirect needed).
  final String? cleanLocation;

  bool get isEmpty => referralCode == null && language == null && marketingToken == null;
}

/// The query parameters [readLinkParams] takes out of the address.
const _linkParamKeys = {'ref', 'lang', 'mc'};

/// Reads `?ref=`, `?lang=` and `?mc=` from [uri] and drops them from the
/// address (other query parameters, like the tracking `k` or `rate`,
/// stay). Pure, so it is unit-tested without a router.
LinkParams readLinkParams(Uri uri) {
  final query = uri.queryParameters;
  if (!query.keys.any(_linkParamKeys.contains)) return const LinkParams();

  final ref = query['ref']?.trim();
  final lang = query['lang']?.trim().toLowerCase();
  final mc = query['mc']?.trim();
  final rest = {
    for (final entry in query.entries)
      if (!_linkParamKeys.contains(entry.key)) entry.key: entry.value,
  };
  final path = uri.path.isEmpty ? '/' : uri.path;
  final clean = Uri(path: path, queryParameters: rest.isEmpty ? null : rest).toString();
  return LinkParams(
    referralCode: (ref == null || ref.isEmpty) ? null : ref,
    language: (lang == 'ar' || lang == 'en') ? lang : null,
    marketingToken: (mc == null || mc.isEmpty) ? null : mc,
    cleanLocation: clean,
  );
}
