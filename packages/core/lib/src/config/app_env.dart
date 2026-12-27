import 'package:flutter/foundation.dart';

enum Flavor { dev, staging, prod }

/// Who is calling the API. Sent as headers so the backend can tell the apps
/// apart and refuse outdated versions.
@immutable
class AppIdentity {
  const AppIdentity({required this.name, this.version = buildVersion});

  /// The release this build is, set by the release workflows with
  /// `--dart-define=APP_VERSION=1.0.92`; `dev` in a build made without it.
  static const String buildVersion = String.fromEnvironment('APP_VERSION', defaultValue: 'dev');

  /// `restaurant`, `driver` or `customer`.
  final String name;

  /// Shown in the app's settings, sent with every call (`X-App-Version`) and
  /// saved with the device, so support can tell which release it runs.
  final String version;
}

/// Runtime configuration, injected at build time with `--dart-define`
/// (or `--dart-define-from-file=env/dev.json`).
@immutable
class AppEnv {
  const AppEnv({
    required this.flavor,
    required this.apiBaseUrl,
    required this.reverbHost,
    required this.reverbPort,
    required this.reverbScheme,
    required this.reverbAppKey,
    this.sentryDsn = '',
  });

  factory AppEnv.fromEnvironment() {
    const flavorName = String.fromEnvironment('FLAVOR', defaultValue: 'dev');
    const api = String.fromEnvironment('API_BASE_URL');
    const host = String.fromEnvironment('REVERB_HOST');
    const port = int.fromEnvironment('REVERB_PORT', defaultValue: 8080);
    const scheme = String.fromEnvironment('REVERB_SCHEME', defaultValue: 'http');
    const key = String.fromEnvironment('REVERB_APP_KEY', defaultValue: 'multibrand-key');
    const dsn = String.fromEnvironment('SENTRY_DSN');

    final devHost = _devHost();
    return AppEnv(
      flavor: Flavor.values.firstWhere(
        (f) => f.name == flavorName,
        orElse: () => Flavor.dev,
      ),
      apiBaseUrl: api.isNotEmpty ? api : 'http://$devHost:8000/api/v1',
      reverbHost: host.isNotEmpty ? host : devHost,
      reverbPort: port,
      reverbScheme: scheme,
      reverbAppKey: key,
      sentryDsn: dsn,
    );
  }

  final Flavor flavor;

  /// Versioned API root, e.g. `https://api.example.com/api/v1`.
  final String apiBaseUrl;
  final String reverbHost;
  final int reverbPort;

  /// `http` or `https` (mapped to `ws` / `wss`).
  final String reverbScheme;
  final String reverbAppKey;
  final String sentryDsn;

  bool get isProd => flavor == Flavor.prod;

  /// Pusher-protocol socket URL served by Laravel Reverb.
  Uri get realtimeUri => Uri(
    scheme: reverbScheme == 'https' ? 'wss' : 'ws',
    host: reverbHost,
    port: reverbPort,
    path: '/app/$reverbAppKey',
    queryParameters: const {
      'protocol': '7',
      'client': 'dart',
      'version': '1.0.0',
      'flash': 'false',
    },
  );

  /// Private-channel authorisation endpoint (Sanctum-guarded, under /api).
  Uri get broadcastAuthUri {
    final api = Uri.parse(apiBaseUrl);
    return Uri(
      scheme: api.scheme,
      host: api.host,
      port: api.hasPort ? api.port : null,
      path: '/api/broadcasting/auth',
    );
  }

  /// The Android emulator reaches the host machine at 10.0.2.2.
  static String _devHost() {
    if (!kIsWeb && defaultTargetPlatform == TargetPlatform.android) {
      return '10.0.2.2';
    }
    return 'localhost';
  }
}
