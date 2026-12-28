import 'dart:async';
import 'dart:convert';

import 'package:core/core.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../cart/cart_controller.dart';
import '../data/auth_api.dart';
import '../data/data_providers.dart';
import '../data/json.dart';
import '../data/key_value_store.dart';
import '../data/models.dart';
import '../location/location_controller.dart';
import '../push/web_push.dart';
import 'session_state.dart';

export 'session_state.dart';

/// Owns sign-in and sign-out.
///
/// Customers browse as guests; signing in happens inline (the OTP sheet,
/// or the checkout's phone step). Starts in [SessionStatus.restoring] and
/// resolves on its own from the stored token. A 401 anywhere
/// (`sessionExpiredProvider`) turns the session back into a guest one.
class SessionController extends Notifier<SessionState> {
  @override
  SessionState build() {
    final expired = ref.read(sessionExpiredProvider).stream.listen((_) {
      unawaited(_onSessionExpired());
    });
    ref.onDispose(() => unawaited(expired.cancel()));
    unawaited(Future<void>.microtask(restore));
    return const SessionState.restoring();
  }

  AuthApi get _auth => ref.read(authApiProvider);
  TokenStorage get _tokens => ref.read(tokenStorageProvider);
  KeyValueStore get _store => ref.read(keyValueStoreProvider);

  /// Reads the stored token and cached profile. A token without a profile
  /// still counts as signed in; `meProvider` loads the profile.
  Future<void> restore() async {
    final store = _store;
    final token = await _readToken();
    // A sign-in that finished first (a WhatsApp link) wins over the restore.
    if (!ref.mounted || !state.restoring) return;
    if (token == null || token.isEmpty) {
      state = const SessionState.signedOut();
      return;
    }
    final cached = await _readUser(store);
    if (!ref.mounted || !state.restoring) return;
    state = SessionState(status: SessionStatus.signedIn, user: cached);
  }

  /// Step 1 of sign-in: sends a code to [phone]. Throws an [AppFailure]
  /// (`ValidationFailure.errorFor('phone')` for a bad number).
  Future<OtpChallenge> requestCode(String phone) async {
    final result = await _auth.requestOtp(phone: phone);
    return switch (result) {
      Success(:final value) => value,
      Failure(:final failure) => throw failure,
    };
  }

  /// Step 2: verifies the code and stores the token. Use the phone from the
  /// [OtpChallenge] (normalised by the server). Throws an [AppFailure]
  /// (`ValidationFailure.errorFor('code')` for a wrong code).
  Future<void> verify(String phone, String code, {String? name}) async {
    final auth = _auth;
    final tokens = _tokens;
    final store = _store;
    final version = ref.read(appIdentityProvider).version;

    final result = await auth.verifyOtp(
      phone: phone,
      code: code,
      name: name,
      deviceName: _deviceName(),
      appVersion: version,
    );
    final signedIn = switch (result) {
      Success(:final value) => value,
      Failure(:final failure) => throw failure,
    };
    await _complete(signedIn, tokens, store);
  }

  /// Signs in with the one-time token of a WhatsApp ordering link
  /// (`/wa/{token}`) and returns where the link points (`redirect`, not yet
  /// checked). The token is stored exactly as an OTP sign-in stores it.
  /// Throws an [AppFailure]; `isExpiredLinkFailure` tells a used or expired
  /// link apart from a network problem.
  Future<String?> signInWithWhatsAppLink(String token) async {
    final auth = _auth;
    final tokens = _tokens;
    final store = _store;

    final result = await auth.exchangeWhatsAppLink(token: token, deviceName: _deviceName());
    final link = switch (result) {
      Success(:final value) => value,
      Failure(:final failure) => throw failure,
    };
    await _complete(link.auth, tokens, store);
    return link.redirect;
  }

  /// Keeps the cached profile in step with the latest `/me` (called by
  /// `meProvider`).
  void updateUser(Me user) {
    if (!state.signedIn) return;
    state = SessionState(status: SessionStatus.signedIn, user: user);
    unawaited(_writeUser(_store, user));
  }

  /// Signs this browser out: stops its pushes, revokes the token (best
  /// effort) and forgets the cached profile. The cart's dishes stay, and a
  /// location that is only a pin; a saved address belongs to the account,
  /// so whoever uses this phone next doesn't find it.
  Future<void> signOut() async {
    final auth = _auth;
    final tokens = _tokens;
    final store = _store;
    // While the session can still remove this device's push token.
    try {
      await ref.read(webPushProvider).forget();
    } on Object catch (error) {
      debugPrint('Session: push not stopped: $error');
    }
    await auth.logout().timeout(
      const Duration(seconds: 5),
      onTimeout: () => const Failure<Object?>(TimeoutFailure()),
    );
    await tokens.clear();
    await _clearUser(store);
    if (!ref.mounted) return;
    final location = ref.read(locationControllerProvider.notifier);
    if (ref.read(locationControllerProvider)?.addressId != null) await location.clear();
    if (!ref.mounted) return;
    await ref.read(cartControllerProvider.notifier).deliverTo(null);
    if (!ref.mounted) return;
    state = const SessionState.signedOut();
  }

  // ---------------------------------------------------------------------------

  /// Stores the device token and the profile, then marks the session signed in.
  Future<void> _complete(AuthResult signedIn, TokenStorage tokens, KeyValueStore store) async {
    await tokens.write(signedIn.token);
    await _writeUser(store, signedIn.user);
    if (!ref.mounted) return;
    state = SessionState(status: SessionStatus.signedIn, user: signedIn.user);
  }

  Future<String?> _readToken() async {
    try {
      return await _tokens.read();
    } on Object catch (error) {
      debugPrint('Session: token storage unreadable: $error');
      return null;
    }
  }

  Future<void> _onSessionExpired() async {
    if (!state.signedIn) return;
    // The auth interceptor has already cleared the token.
    await _clearUser(_store);
    if (!ref.mounted) return;
    // A guest can't order to a saved address; signing back in picks it again.
    await ref.read(cartControllerProvider.notifier).deliverTo(null);
    if (!ref.mounted) return;
    state = const SessionState.signedOut();
  }

  static Future<Me?> _readUser(KeyValueStore store) async {
    try {
      final raw = await store.read(StoreKeys.sessionUser);
      if (raw == null || raw.isEmpty) return null;
      return Me.fromJson(jsonObject(jsonDecode(raw)));
    } on Object catch (error) {
      debugPrint('Session: ignoring unreadable cache: $error');
      return null;
    }
  }

  static Future<void> _writeUser(KeyValueStore store, Me user) async {
    try {
      await store.write(StoreKeys.sessionUser, jsonEncode(user.toJson()));
    } on Object catch (error) {
      debugPrint('Session: could not cache the user: $error');
    }
  }

  static Future<void> _clearUser(KeyValueStore store) async {
    try {
      await store.delete(StoreKeys.sessionUser);
    } on Object catch (error) {
      debugPrint('Session: could not clear the cache: $error');
    }
  }

  static String _deviceName() {
    final platform = kIsWeb ? 'web' : defaultTargetPlatform.name;
    return 'Customer app ($platform)';
  }
}

final sessionControllerProvider = NotifierProvider<SessionController, SessionState>(
  SessionController.new,
);
