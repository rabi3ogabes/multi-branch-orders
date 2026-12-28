import 'dart:async';

import 'package:core/core.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../alarm/notification_access.dart';
import '../data/auth_api.dart';
import '../data/data_providers.dart';
import '../data/models.dart';
import '../data/restaurant_api.dart';
import '../offline/offline_providers.dart';
import 'push_registrar.dart';
import 'session_cache.dart';
import 'session_state.dart';

export 'session_state.dart';

/// Owns sign-in, the chosen branch and sign-out.
///
/// Starts in [SessionRestoring] and resolves on its own: a stored token plus
/// a cached session goes straight to the board (even offline) and refreshes
/// in the background. A 401 anywhere (`sessionExpiredProvider`) signs out.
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
  RestaurantApi get _api => ref.read(restaurantApiProvider);
  TokenStorage get _tokens => ref.read(tokenStorageProvider);
  SessionCache get _cache => SessionCache(ref.read(keyValueStoreProvider));

  /// Reads the stored session. Called at start and by the splash "retry".
  Future<void> restore() async {
    state = const SessionRestoring();
    final cache = _cache;
    final token = await _readToken();
    if (!ref.mounted) return;
    if (token == null || token.isEmpty) {
      state = const SessionSignedOut();
      return;
    }

    final cached = await cache.read();
    final remembered = await cache.rememberedBranchId();
    if (!ref.mounted) return;

    if (cached != null) {
      state = resolveSession(cached.user, cached.branches, remembered);
      unawaited(_syncFromServer());
      unawaited(_registerPush());
      return;
    }

    final failure = await _syncFromServer();
    if (!ref.mounted || state is SessionSignedOut) return;
    if (failure == null) {
      unawaited(_registerPush());
    } else if (failure is UnauthorizedFailure) {
      state = const SessionSignedOut();
    } else {
      state = SessionRestoring(failure: failure);
    }
  }

  /// Step 1 of sign-in: sends a code to [phone]. Failures carry the
  /// server's localised message (`ValidationFailure.errorFor('phone')`).
  Future<Result<OtpChallenge>> requestOtp(String phone) => _auth.requestOtp(phone: phone);

  /// Step 2: verifies the code, stores the token and loads the branches.
  /// Returns null on success (the router moves on by itself), or the failure
  /// to show (`ValidationFailure.errorFor('code')`).
  Future<AppFailure?> verifyOtp({required String phone, required String code}) async {
    final auth = _auth;
    final api = _api;
    final cache = _cache;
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
    final branches = await api.staffBranches();
    if (!ref.mounted) return null;

    switch (branches) {
      case Failure(:final failure):
        // Signed in, but the branch list didn't load: the splash offers a retry.
        state = SessionRestoring(failure: failure);
      case Success(value: final list):
        await cache.write(signedIn.user, list);
        final remembered = await cache.rememberedBranchId();
        if (!ref.mounted) return null;
        state = resolveSession(signedIn.user, list, remembered);
        unawaited(_registerPush());
    }
    return null;
  }

  /// Works at [branch] from now on, and remembers it on this device.
  Future<void> selectBranch(StaffBranch branch) async {
    final (user, branches) = switch (state) {
      SessionChoosingBranch(user: final u, branches: final all) ||
      SessionSignedIn(user: final u, branches: final all) => (u, all),
      SessionRestoring() || SessionSignedOut() => (null, const <StaffBranch>[]),
    };
    if (user == null) return;
    await _cache.rememberBranch(branch.id);
    if (!ref.mounted) return;
    state = SessionSignedIn(user: user, branch: branch, branches: branches);
  }

  /// Back to the branch picker (keeps the user signed in).
  void switchBranch() {
    final current = state;
    if (current is SessionSignedIn) {
      state = SessionChoosingBranch(user: current.user, branches: current.branches);
    }
  }

  /// Refetches the user and branches (status, open orders, roles).
  /// Returns the failure, if any.
  Future<AppFailure?> refresh() => _syncFromServer();

  /// Replaces the current branch with a newer copy, e.g. the E5 controls
  /// response or a `branch.status_changed` event applied with `copyWith`.
  void applyBranchUpdate(StaffBranch updated) {
    final current = state;
    if (current is! SessionSignedIn || current.branch.id != updated.id) return;
    final branches = [
      for (final b in current.branches) b.id == updated.id ? updated : b,
    ];
    state = SessionSignedIn(user: current.user, branch: updated, branches: branches);
    unawaited(_cache.write(current.user, branches));
  }

  /// Signs this device out: revokes the token, forgets the cached session
  /// and empties the offline queue.
  Future<void> signOut() async {
    final auth = _auth;
    final tokens = _tokens;
    final cache = _cache;
    final queue = ref.read(actionQueueProvider);
    final realtime = ref.read(realtimeClientProvider);
    final push = ref.read(pushRegistrarProvider);

    // Best effort: the token is cleared locally either way.
    await auth.logout().timeout(
      const Duration(seconds: 5),
      onTimeout: () => const Failure<void>(TimeoutFailure()),
    );
    await tokens.clear();
    await cache.clear();
    await queue.clear();
    await push.stop();
    unawaited(realtime.disconnect());
    if (!ref.mounted) return;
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

  /// Loads `me` and the branch list, caches them and updates the state.
  Future<AppFailure?> _syncFromServer() async {
    final auth = _auth;
    final api = _api;
    final cache = _cache;
    final meCall = auth.me();
    final branchesCall = api.staffBranches();
    final me = await meCall;
    final branches = await branchesCall;
    if (!ref.mounted) return null;

    final failure = me.failureOrNull ?? branches.failureOrNull;
    if (failure != null) return failure;
    final user = me.valueOrNull!;
    final list = branches.valueOrNull!;
    await cache.write(user, list);
    final remembered = await cache.rememberedBranchId();
    if (!ref.mounted) return null;

    state = switch (state) {
      // Signed out while loading: stay out.
      final SessionSignedOut out => out,
      SessionSignedIn(:final branch) => resolveSession(user, list, branch.id),
      SessionChoosingBranch() => SessionChoosingBranch(user: user, branches: list),
      SessionRestoring() => resolveSession(user, list, remembered),
    };
    return null;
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
    // The permission question has been answered by now: say so when the
    // phone blocks new-order alerts.
    if (ref.mounted) await ref.read(notificationsBlockedProvider.notifier).check();
  }

  Future<void> _onSessionExpired() async {
    if (state is SessionSignedOut) return;
    final cache = _cache;
    final queue = ref.read(actionQueueProvider);
    final push = ref.read(pushRegistrarProvider);
    // The auth interceptor has already cleared the token.
    await cache.clear();
    await queue.clear();
    await push.stop();
    if (!ref.mounted) return;
    state = const SessionSignedOut();
  }

  static String _deviceName() {
    final platform = kIsWeb ? 'web' : defaultTargetPlatform.name;
    return 'Restaurant app ($platform)';
  }
}

final sessionControllerProvider = NotifierProvider<SessionController, SessionState>(
  SessionController.new,
);

/// The branch being worked at, or null when not signed in.
final currentBranchProvider = Provider<StaffBranch?>((ref) {
  final session = ref.watch(sessionControllerProvider);
  return session is SessionSignedIn ? session.branch : null;
});

/// The signed-in user (also while choosing a branch).
final currentUserProvider = Provider<SessionUser?>((ref) {
  return switch (ref.watch(sessionControllerProvider)) {
    SessionSignedIn(:final user) || SessionChoosingBranch(:final user) => user,
    SessionRestoring() || SessionSignedOut() => null,
  };
});

/// Branch manager or above at the current branch (manager views, close today).
final isManagerProvider = Provider<bool>(
  (ref) => ref.watch(currentBranchProvider)?.isManager ?? false,
);
