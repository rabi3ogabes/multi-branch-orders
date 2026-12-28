import 'dart:async';
import 'dart:convert';

import 'package:core/core.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../data/auth_api.dart';
import '../data/data_providers.dart';
import '../data/json.dart';
import '../data/key_value_store.dart';
import '../data/models.dart';
import '../location/location_providers.dart';
import '../offline/offline_providers.dart';
import 'alerts_permission.dart';
import 'push_registrar.dart';
import 'session_state.dart';

export 'session_state.dart';

/// Owns sign-in and sign-out.
///
/// Starts in [SessionRestoring] and resolves on its own: a stored token plus
/// a cached user goes straight home (even offline) and refreshes in the
/// background. A 401 anywhere (`sessionExpiredProvider`) signs out.
class SessionController extends Notifier<SessionState> {
  @override
  SessionState build() {
    final expired = ref.read(sessionExpiredProvider).stream.listen((_) {
      unawaited(_onSessionExpired());
    });
    ref.onDispose(() => unawaited(expired.cancel()));
    unawaited(Future<void>.microtask(restore));
    return const SessionRestoring();
  }

  AuthApi get _auth => ref.read(authApiProvider);
  TokenStorage get _tokens => ref.read(tokenStorageProvider);
  KeyValueStore get _store => ref.read(keyValueStoreProvider);

  /// Reads the stored session. Called at start and by the splash "retry".
  Future<void> restore() async {
    state = const SessionRestoring();
    final store = _store;
    final token = await _readToken();
    if (!ref.mounted) return;
    if (token == null || token.isEmpty) {
      state = const SessionSignedOut();
      return;
    }

    final cached = await _readUser(store);
    if (!ref.mounted) return;
    if (cached != null) {
      state = SessionSignedIn(user: cached);
      unawaited(_syncFromServer());
      unawaited(_registerPush());
      return;
    }

    final failure = await _syncFromServer();
    if (!ref.mounted || state is SessionSignedOut) return;
    if (failure == null) {
      unawaited(_registerPush());
    } else if (failure is UnauthorizedFailure || failure is ForbiddenFailure) {
      state = const SessionSignedOut();
    } else {
      state = SessionRestoring(failure: failure);
    }
  }

  /// Step 1 of sign-in: sends a code to [phone] for the driver app. Failures
  /// carry the server's localised message (`ValidationFailure.errorFor('phone')`).
  Future<Result<OtpChallenge>> requestOtp(String phone) => _auth.requestOtp(phone: phone);

  /// Step 2: verifies the code and stores the token. Returns null on success
  /// (the router moves on by itself), or the failure to show
  /// (`ValidationFailure.errorFor('code')`).
  Future<AppFailure?> verifyOtp({required String phone, required String code}) async {
    final auth = _auth;
    final store = _store;
    final version = ref.read(appIdentityProvider).version;

    final result = await auth.verifyOtp(
      phone: phone,
      code: code,
      deviceName: _deviceName(),
      appVersion: version,
    );
    if (result case Failure(:final failure)) return failure;
    final signedIn = result.valueOrNull!;

    await _tokens.write(signedIn.token);
    await _writeUser(store, signedIn.user);
    if (!ref.mounted) return null;
    // A different driver may have used this phone before.
    ref.invalidate(driverProfileProvider);
    state = SessionSignedIn(user: signedIn.user);
    unawaited(_registerPush());
    return null;
  }

  /// Refetches the user. Returns the failure, if any.
  Future<AppFailure?> refresh() => _syncFromServer();

  /// Signs this device out: stops tracking, goes offline for dispatch (best
  /// effort; the server refuses while a trip is active), revokes the token,
  /// forgets the cached session and empties the offline queue.
  Future<void> signOut() async {
    final auth = _auth;
    final tokens = _tokens;
    final store = _store;
    final api = ref.read(driverApiProvider);
    final uploader = ref.read(locationUploaderProvider);
    final queue = ref.read(actionQueueProvider);
    final realtime = ref.read(realtimeClientProvider);
    final push = ref.read(pushRegistrarProvider);

    await uploader.stop(flush: false);
    try {
      await api.setStatus(online: false).timeout(const Duration(seconds: 5));
    } on Object catch (error) {
      debugPrint('Session: could not go offline before signing out: $error');
    }
    // Best effort: the token is cleared locally either way.
    await auth.logout().timeout(
      const Duration(seconds: 5),
      onTimeout: () => const Failure<void>(TimeoutFailure()),
    );
    await tokens.clear();
    await _clearLocal(store);
    await queue.clear();
    await push.stop();
    unawaited(realtime.disconnect());
    if (!ref.mounted) return;
    ref.invalidate(driverProfileProvider);
    state = const SessionSignedOut();
  }

  // ---------------------------------------------------------------------------

  Future<String?> _readToken() async {
    try {
      return await _tokens.read();
    } on Object catch (error) {
      debugPrint('Session: token storage unreadable: $error');
      return null;
    }
  }

  /// Loads `me`, caches it and updates the state.
  Future<AppFailure?> _syncFromServer() async {
    final auth = _auth;
    final store = _store;
    final me = await auth.me();
    if (!ref.mounted) return null;
    switch (me) {
      case Failure(:final failure):
        return failure;
      case Success(value: final user):
        await _writeUser(store, user);
        if (!ref.mounted) return null;
        // Signed out while loading: stay out.
        if (state is! SessionSignedOut) state = SessionSignedIn(user: user);
        return null;
    }
  }

  Future<void> _registerPush() async {
    final platform = pushPlatform();
    if (platform == null) return;
    final auth = _auth;
    final version = ref.read(appIdentityProvider).version;
    final registrar = ref.read(pushRegistrarProvider);
    await registrar.start(
      (token) => auth.registerDevice(fcmToken: token, platform: platform, appVersion: version),
    );
    // Android has asked the driver by now: from here a "no" is shown.
    if (ref.mounted) unawaited(ref.read(alertsBlockedProvider.notifier).start());
  }

  Future<void> _onSessionExpired() async {
    if (state is SessionSignedOut) return;
    final store = _store;
    final uploader = ref.read(locationUploaderProvider);
    final queue = ref.read(actionQueueProvider);
    final push = ref.read(pushRegistrarProvider);
    // The auth interceptor has already cleared the token.
    await uploader.stop(flush: false);
    await _clearLocal(store);
    await queue.clear();
    await push.stop();
    if (!ref.mounted) return;
    ref.invalidate(driverProfileProvider);
    state = const SessionSignedOut();
  }

  static Future<SessionUser?> _readUser(KeyValueStore store) async {
    try {
      final raw = await store.read(StoreKeys.sessionUser);
      if (raw == null || raw.isEmpty) return null;
      return SessionUser.fromJson(jsonObject(jsonDecode(raw)));
    } on Object catch (error) {
      debugPrint('Session: ignoring unreadable cache: $error');
      return null;
    }
  }

  static Future<void> _writeUser(KeyValueStore store, SessionUser user) async {
    try {
      await store.write(StoreKeys.sessionUser, jsonEncode(user.toJson()));
    } on Object catch (error) {
      debugPrint('Session: could not cache the user: $error');
    }
  }

  static Future<void> _clearLocal(KeyValueStore store) async {
    try {
      await store.delete(StoreKeys.sessionUser);
    } on Object catch (error) {
      debugPrint('Session: could not clear the cache: $error');
    }
    await DriverProfileController.clearCache(store);
  }

  static String _deviceName() {
    final platform = kIsWeb ? 'web' : defaultTargetPlatform.name;
    return 'Driver app ($platform)';
  }
}

final sessionControllerProvider = NotifierProvider<SessionController, SessionState>(
  SessionController.new,
);

/// The signed-in user, or null.
final currentUserProvider = Provider<SessionUser?>((ref) {
  final session = ref.watch(sessionControllerProvider);
  return session is SessionSignedIn ? session.user : null;
});
