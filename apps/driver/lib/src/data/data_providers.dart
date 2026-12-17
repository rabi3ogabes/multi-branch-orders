import 'dart:async';
import 'dart:convert';

import 'package:core/core.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'auth_api.dart';
import 'driver_api.dart';
import 'json.dart';
import 'key_value_store.dart';
import 'models.dart';

/// Every driver endpoint. Override in tests with a fake `ApiClient`.
final driverApiProvider = Provider<DriverApi>((ref) => DriverApi(ref.watch(apiClientProvider)));

final authApiProvider = Provider<AuthApi>((ref) => AuthApi(ref.watch(apiClientProvider)));

/// Local persistence. Override with `InMemoryKeyValueStore` in tests.
final keyValueStoreProvider = Provider<KeyValueStore>((ref) => SharedPrefsKeyValueStore());

/// The signed-in driver's profile (D1).
///
/// Loads on first read. Without a connection it falls back to the last
/// profile seen on this device, so the home screen still shows the status.
/// Call [refresh] after anything that changes status, shift or cash, or
/// [replace] with a profile the server just returned (e.g. from D2).
class DriverProfileController extends AsyncNotifier<DriverProfile> {
  @override
  Future<DriverProfile> build() async {
    final api = ref.watch(driverApiProvider);
    final store = ref.watch(keyValueStoreProvider);
    try {
      final profile = await api.me();
      unawaited(_save(store, profile));
      return profile;
    } on AppFailure catch (failure) {
      final unreachable = failure is NetworkFailure || failure is TimeoutFailure;
      final cached = unreachable ? await _read(store) : null;
      if (cached != null) return cached;
      rethrow;
    }
  }

  /// Refetches D1. A failed refresh keeps the profile already shown.
  Future<void> refresh() async {
    final api = ref.read(driverApiProvider);
    final store = ref.read(keyValueStoreProvider);
    final next = await AsyncValue.guard(api.me);
    if (!ref.mounted) return;
    switch (next) {
      case AsyncData(:final value):
        state = AsyncData(value);
        unawaited(_save(store, value));
      case AsyncError(:final error, :final stackTrace):
        if (!state.hasValue) state = AsyncError(error, stackTrace);
      case AsyncLoading():
        break;
    }
  }

  /// Shows [profile] at once (e.g. the D2 response) and caches it.
  void replace(DriverProfile profile) {
    state = AsyncData(profile);
    unawaited(_save(ref.read(keyValueStoreProvider), profile));
  }

  /// Forgets the cached profile (sign-out).
  static Future<void> clearCache(KeyValueStore store) async {
    try {
      await store.delete(StoreKeys.driverProfile);
    } on Object catch (error) {
      debugPrint('DriverProfile: could not clear cache: $error');
    }
  }

  static Future<void> _save(KeyValueStore store, DriverProfile profile) async {
    try {
      await store.write(StoreKeys.driverProfile, jsonEncode(profile.toJson()));
    } on Object catch (error) {
      debugPrint('DriverProfile: could not cache: $error');
    }
  }

  static Future<DriverProfile?> _read(KeyValueStore store) async {
    try {
      final raw = await store.read(StoreKeys.driverProfile);
      if (raw == null || raw.isEmpty) return null;
      return DriverProfile.fromJson(jsonObject(jsonDecode(raw)));
    } on Object catch (error) {
      debugPrint('DriverProfile: ignoring unreadable cache: $error');
      return null;
    }
  }
}

final driverProfileProvider = AsyncNotifierProvider<DriverProfileController, DriverProfile>(
  DriverProfileController.new,
);
