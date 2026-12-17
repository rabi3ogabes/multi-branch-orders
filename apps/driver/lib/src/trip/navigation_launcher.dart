import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:url_launcher/url_launcher.dart';

/// Opens [uri] outside the app. Returns false when nothing could handle it.
typedef UrlOpener = Future<bool> Function(Uri uri);

/// Turn-by-turn navigation and phone calls in the apps the driver already
/// uses. Google Maps opens straight into navigation, with the web planner as
/// a fallback when the Maps app is missing.
class NavigationLauncher {
  const NavigationLauncher({UrlOpener opener = _openExternal}) : _open = opener;

  final UrlOpener _open;

  /// Android intent that starts Google Maps navigation immediately.
  static Uri googleNavigationUri(double lat, double lng) =>
      Uri.parse('google.navigation:q=${_coord(lat)},${_coord(lng)}');

  /// Works everywhere with a browser, and opens the Maps app when installed.
  static Uri googleWebUri(double lat, double lng) => Uri.https('www.google.com', '/maps/dir/', {
    'api': '1',
    'destination': '${_coord(lat)},${_coord(lng)}',
  });

  static Uri wazeUri(double lat, double lng) => Uri.https('waze.com', '/ul', {
    'll': '${_coord(lat)},${_coord(lng)}',
    'navigate': 'yes',
  });

  /// `tel:` link. Spaces and dashes are dropped so every dialer accepts it.
  static Uri telUri(String phone) =>
      Uri(scheme: 'tel', path: phone.replaceAll(RegExp(r'[\s\-()]'), ''));

  Future<bool> googleMaps(double lat, double lng) async {
    if (await _open(googleNavigationUri(lat, lng))) return true;
    return _open(googleWebUri(lat, lng));
  }

  Future<bool> waze(double lat, double lng) async {
    if (await _open(wazeUri(lat, lng))) return true;
    // Without Waze the link opens its web page, which only offers an install.
    return googleMaps(lat, lng);
  }

  Future<bool> call(String phone) => _open(telUri(phone));

  static String _coord(double value) => value.toStringAsFixed(6);

  static Future<bool> _openExternal(Uri uri) async {
    try {
      return await launchUrl(uri, mode: LaunchMode.externalApplication);
    } on Object catch (error) {
      debugPrint('NavigationLauncher: cannot open $uri: $error');
      return false;
    }
  }
}

/// Override with a recording opener in tests.
final navigationLauncherProvider = Provider<NavigationLauncher>((ref) => const NavigationLauncher());
