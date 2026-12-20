import 'dart:async';

import 'package:easy_localization/easy_localization.dart';
import 'package:firebase_core/firebase_core.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:sentry_flutter/sentry_flutter.dart';

import '../config/app_env.dart';
import '../i18n/app_locales.dart';
import '../push/push_setup.dart';
import 'core_providers.dart';

/// Single entry point used by every app's `main()`:
///
/// ```dart
/// void main() => bootstrap(
///   identity: const AppIdentity(name: 'driver', version: '1.0.0'),
///   app: () => const DriverApp(),
/// );
/// ```
///
/// Initialises bindings, localisation, Firebase and Sentry (when `SENTRY_DSN`
/// is set), then runs the app inside a [ProviderScope] with the environment
/// wired in. Firebase starts from [firebaseOptions] when given; otherwise,
/// with [remotePush], from the settings saved in the admin ([PushSetup]),
/// beside the app's start rather than before it.
Future<void> bootstrap({
  required AppIdentity identity,
  required Widget Function() app,
  AppEnv? env,
  FirebaseOptions? firebaseOptions,
  bool remotePush = false,
}) async {
  WidgetsFlutterBinding.ensureInitialized();
  final resolved = env ?? AppEnv.fromEnvironment();

  await EasyLocalization.ensureInitialized();

  if (firebaseOptions != null) {
    try {
      await Firebase.initializeApp(options: firebaseOptions);
    } on Object catch (error, stack) {
      // The app still works without push. Report it and continue.
      FlutterError.reportError(
        FlutterErrorDetails(exception: error, stack: stack, library: 'core/bootstrap'),
      );
    }
  } else if (remotePush) {
    unawaited(PushSetup.start(env: resolved, app: identity.name));
  }

  Widget root() => ProviderScope(
    overrides: [
      envProvider.overrideWithValue(resolved),
      appIdentityProvider.overrideWithValue(identity),
    ],
    child: EasyLocalization(
      supportedLocales: AppLocales.supported,
      path: AppLocales.assetPath,
      fallbackLocale: AppLocales.fallback,
      useFallbackTranslations: true,
      child: app(),
    ),
  );

  if (resolved.sentryDsn.isEmpty) {
    runApp(root());
    return;
  }

  await SentryFlutter.init((options) {
    options
      ..dsn = resolved.sentryDsn
      ..environment = resolved.flavor.name
      ..release = '${identity.name}@${identity.version}'
      ..tracesSampleRate = resolved.isProd ? 0.2 : 1.0
      ..sendDefaultPii = false
      ..debug = kDebugMode;
  }, appRunner: () => runApp(root()));
}
