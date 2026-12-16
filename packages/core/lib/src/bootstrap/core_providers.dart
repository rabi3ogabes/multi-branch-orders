import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../auth/token_storage.dart';
import '../config/app_env.dart';
import '../health/health_api.dart';
import '../network/api_client.dart';
import '../realtime/reverb_client.dart';
import '../result/result.dart';

/// Provided by `bootstrap`. Reading it anywhere else is a programming error.
final envProvider = Provider<AppEnv>(
  (ref) => throw StateError('envProvider is provided by bootstrap()'),
);

final appIdentityProvider = Provider<AppIdentity>(
  (ref) => throw StateError('appIdentityProvider is provided by bootstrap()'),
);

final tokenStorageProvider = Provider<TokenStorage>((ref) => SecureTokenStorage());

/// Emits whenever the server rejects the session (401). The router listens
/// and sends the user to login.
final sessionExpiredProvider = Provider<StreamController<void>>((ref) {
  final controller = StreamController<void>.broadcast();
  ref.onDispose(controller.close);
  return controller;
});

final apiClientProvider = Provider<ApiClient>((ref) {
  // Owned and closed by sessionExpiredProvider.
  // ignore: close_sinks
  final expired = ref.watch(sessionExpiredProvider);
  return ApiClient.create(
    env: ref.watch(envProvider),
    identity: ref.watch(appIdentityProvider),
    tokens: ref.watch(tokenStorageProvider),
    onUnauthorized: () => expired.add(null),
  );
});

final realtimeClientProvider = Provider<ReverbClient>((ref) {
  final env = ref.watch(envProvider);
  final client = ReverbClient.forLaravel(
    uri: env.realtimeUri,
    authUri: env.broadcastAuthUri,
    dio: ref.watch(apiClientProvider).dio,
    tokens: ref.watch(tokenStorageProvider),
  );
  ref.onDispose(() => unawaited(client.dispose()));
  return client;
});

final healthApiProvider = Provider<HealthApi>((ref) => HealthApi(ref.watch(apiClientProvider)));

/// Server reachability, used by each app's startup screen. Invalidate to retry.
final healthCheckProvider = FutureProvider.autoDispose<Result<HealthStatus>>(
  (ref) => ref.watch(healthApiProvider).check(),
);
