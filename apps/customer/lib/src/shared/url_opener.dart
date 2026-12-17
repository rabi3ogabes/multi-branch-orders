import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:url_launcher/url_launcher.dart';

/// Opens [uri] outside the app (a new tab on the web, WhatsApp on a phone).
/// True when something opened it.
typedef UrlOpener = Future<bool> Function(Uri uri);

/// Overridden in tests to record what would open.
final urlOpenerProvider = Provider<UrlOpener>(
  (ref) => (uri) => launchUrl(uri, mode: LaunchMode.externalApplication),
);
