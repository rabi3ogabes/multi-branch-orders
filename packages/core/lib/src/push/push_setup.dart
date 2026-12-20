import 'package:dio/dio.dart';
import 'package:firebase_core/firebase_core.dart';
import 'package:flutter/foundation.dart';

import '../config/app_env.dart';

/// The public Firebase values an app starts push with, as saved in the
/// admin (Settings → Integrations → Push) and served by `GET /push-config`.
@immutable
class PushConfig {
  const PushConfig({
    required this.apiKey,
    required this.appId,
    required this.senderId,
    required this.projectId,
    this.vapidKey = '',
  });

  /// Null when push is off for this app (`enabled: false`) or a value is
  /// missing.
  static PushConfig? fromJson(Object? body) {
    if (body is! Map<String, Object?>) return null;
    final data = body['data'];
    if (data is! Map<String, Object?> || data['enabled'] != true) return null;
    String text(String key) => (data[key] as String? ?? '').trim();
    final config = PushConfig(
      apiKey: text('api_key'),
      appId: text('app_id'),
      senderId: text('sender_id'),
      projectId: text('project_id'),
      vapidKey: text('vapid_key'),
    );
    return config.isComplete ? config : null;
  }

  final String apiKey;
  final String appId;
  final String senderId;
  final String projectId;

  /// The web push certificate (browsers only).
  final String vapidKey;

  bool get isComplete =>
      apiKey.isNotEmpty && appId.isNotEmpty && senderId.isNotEmpty && projectId.isNotEmpty;

  FirebaseOptions get options => FirebaseOptions(
    apiKey: apiKey,
    appId: appId,
    messagingSenderId: senderId,
    projectId: projectId,
  );
}

/// Starts Firebase from the admin's settings, so a new Firebase project
/// needs no new build. Runs beside the app's start ([bootstrap] doesn't wait
/// for it); push code awaits [ready] before it looks at Firebase.
abstract final class PushSetup {
  static Future<void> _ready = Future<void>.value();
  static PushConfig? _config;

  /// Completes once Firebase is started, or known not to be.
  static Future<void> get ready => _ready;

  /// The values Firebase was started with from the server, if it was.
  static PushConfig? get config => _config;

  /// `web`, `android`, or null where the server has nothing to offer.
  static String? get platform {
    if (kIsWeb) return 'web';
    return defaultTargetPlatform == TargetPlatform.android ? 'android' : null;
  }

  /// Starts Firebase for [app] (`customer`, `restaurant`, `driver`).
  static Future<void> start({required AppEnv env, required String app, Dio? dio}) =>
      _ready = _start(env, app, dio);

  static Future<void> _start(AppEnv env, String app, Dio? dio) async {
    final platform = PushSetup.platform;
    if (platform == null || _started) return;

    // An APK built with the project's values (see apk.yml) starts Firebase
    // natively, which is what lets pushes arrive while the app is closed.
    if (platform == 'android') {
      try {
        await Firebase.initializeApp();
        return;
      } on Object {
        // No values in this build: ask the server.
      }
    }

    final config = await fetch(env: env, app: app, platform: platform, dio: dio);
    if (config == null) return;
    try {
      await Firebase.initializeApp(options: config.options);
      _config = config;
    } on Object catch (error) {
      debugPrint('Push: Firebase did not start: $error');
    }
  }

  static bool get _started {
    try {
      return Firebase.apps.isNotEmpty;
    } on Object {
      return false;
    }
  }

  /// The values for [app] on [platform], or null when push is off or the
  /// server can't be reached.
  static Future<PushConfig?> fetch({
    required AppEnv env,
    required String app,
    required String platform,
    Dio? dio,
  }) async {
    final client =
        dio ??
        Dio(
          BaseOptions(
            connectTimeout: const Duration(seconds: 6),
            receiveTimeout: const Duration(seconds: 6),
          ),
        );
    try {
      final response = await client.get<Object?>(
        '${env.apiBaseUrl}/push-config',
        queryParameters: {'app': app, 'platform': platform},
      );
      return PushConfig.fromJson(response.data);
    } on Object catch (error) {
      debugPrint('Push: no settings from the server: $error');
      return null;
    }
  }
}
