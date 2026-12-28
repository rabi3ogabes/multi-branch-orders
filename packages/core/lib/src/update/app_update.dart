import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:url_launcher/url_launcher.dart';

import '../bootstrap/core_providers.dart';
import '../network/api_client.dart';
import '../result/result.dart';

/// The version this app should be on, and its download (`GET /app-release`).
@immutable
class AppRelease {
  const AppRelease({required this.version, required this.url});

  /// Null when the server has nothing for this app, or a link that isn't
  /// secure: an app must never be offered over an open connection.
  static AppRelease? fromJson(Object? body) {
    final data = body is Map<String, Object?> ? body['data'] : null;
    if (data is! Map<String, Object?>) return null;
    final version = data['version'];
    final link = data['url'];
    if (version is! String || link is! String) return null;
    final url = Uri.tryParse(link);
    if (url == null || !url.isScheme('https')) return null;
    return AppRelease(version: version, url: url);
  }

  /// E.g. `1.0.95`.
  final String version;
  final Uri url;
}

/// Whether [running] is an older release than [wanted]. A version that isn't
/// a release number (`dev`, `web-12`) is never older.
bool isOlderVersion(String running, String wanted) {
  final have = _numbers(running);
  final want = _numbers(wanted);
  if (have == null || want == null) return false;
  for (var i = 0; i < want.length; i++) {
    final mine = i < have.length ? have[i] : 0;
    if (mine != want[i]) return mine < want[i];
  }
  return false;
}

List<int>? _numbers(String version) {
  final numbers = <int>[];
  for (final part in version.split('.')) {
    final number = int.tryParse(part);
    if (number == null) return null;
    numbers.add(number);
  }
  return numbers;
}

class AppReleaseApi {
  const AppReleaseApi(this._client);
  final ApiClient _client;

  Future<Result<AppRelease?>> forApp(String app) => _client.get(
    'app-release',
    auth: false,
    query: {'app': app},
    decode: AppRelease.fromJson,
  );
}

final appReleaseApiProvider = Provider<AppReleaseApi>(
  (ref) => AppReleaseApi(ref.watch(apiClientProvider)),
);

/// Only Android installs the app from a download.
final appUpdateSupportedProvider = Provider<bool>(
  (ref) => !kIsWeb && defaultTargetPlatform == TargetPlatform.android,
);

/// The newer release to offer on this phone, or null while it is up to date.
///
/// Staff apps are installed by hand, so nothing else tells a phone that its
/// app is old. Asks when first watched and then every few hours: a kitchen
/// tablet can run for weeks without a restart.
class AppUpdateController extends Notifier<AppRelease?> {
  /// Between two looks while all is well.
  static const Duration every = Duration(hours: 6);

  /// After a look that failed (no signal, a server in trouble).
  static const Duration afterFailure = Duration(minutes: 5);

  /// How long "Later" keeps the offer away.
  static const Duration snooze = Duration(hours: 12);

  Timer? _next;

  @override
  AppRelease? build() {
    ref.onDispose(() => _next?.cancel());
    if (ref.watch(appUpdateSupportedProvider)) unawaited(Future.microtask(_check));
    return null;
  }

  /// Puts the offer away until [snooze] has passed.
  void later() {
    state = null;
    _checkIn(snooze);
  }

  Future<void> _check() async {
    if (!ref.mounted) return;
    final identity = ref.read(appIdentityProvider);
    final result = await ref.read(appReleaseApiProvider).forApp(identity.name);
    if (!ref.mounted) return;
    switch (result) {
      case Success(:final value):
        state = value != null && isOlderVersion(identity.version, value.version) ? value : null;
        _checkIn(every);
      case Failure():
        _checkIn(afterFailure);
    }
  }

  void _checkIn(Duration wait) {
    _next?.cancel();
    _next = Timer(wait, () => unawaited(_check()));
  }
}

final appUpdateProvider = NotifierProvider<AppUpdateController, AppRelease?>(
  AppUpdateController.new,
);

/// Opens a link outside the app. False when nothing on the phone could.
typedef LinkOpener = Future<bool> Function(Uri link);

/// Override with a recording opener in tests.
final linkOpenerProvider = Provider<LinkOpener>((ref) => _openOutside);

Future<bool> _openOutside(Uri link) async {
  try {
    return await launchUrl(link, mode: LaunchMode.externalApplication);
  } on Object catch (error) {
    debugPrint('Update: cannot open $link: $error');
    return false;
  }
}
