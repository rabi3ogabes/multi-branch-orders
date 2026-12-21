import 'dart:async';

import 'package:core/core.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../session/session_controller.dart';
import 'auth_api.dart';
import 'customer_api.dart';
import 'key_value_store.dart';
import 'marketing_api.dart';
import 'models.dart';
import 'notification_preferences_api.dart';

/// The language the server writes names, menus and statuses in. The app
/// sets it when the UI language changes; everything loaded through
/// [customerApiProvider] then loads again in that language.
class ContentLanguage extends Notifier<String> {
  @override
  String build() => ref.read(apiClientProvider).language;

  void set(String code) => state = code;
}

final contentLanguageProvider = NotifierProvider<ContentLanguage, String>(ContentLanguage.new);

/// Every customer endpoint. Override in tests with a fake.
final customerApiProvider = Provider<CustomerApi>((ref) {
  // A new language: storefronts, brands and orders load again, translated.
  ref.watch(contentLanguageProvider);
  return CustomerApi(ref.watch(apiClientProvider));
});

final authApiProvider = Provider<AuthApi>((ref) => AuthApi(ref.watch(apiClientProvider)));

/// Notification preferences endpoints. Override in tests with a fake.
final notificationPreferencesApiProvider = Provider<NotificationPreferencesApi>(
  (ref) => NotificationPreferencesApi(ref.watch(apiClientProvider)),
);

/// Cart snapshots and campaign open tracking. Override in tests with a fake.
final marketingApiProvider = Provider<MarketingApi>(
  (ref) => MarketingApi(ref.watch(apiClientProvider)),
);

/// Local persistence. Override with `InMemoryKeyValueStore` in tests.
final keyValueStoreProvider = Provider<KeyValueStore>((ref) => SharedPrefsKeyValueStore());

/// Core's Reverb client, used here for public channels only
/// (`track.{token}` needs no auth). Call `connect()` before subscribing.
final realtimeProvider = Provider<ReverbClient>((ref) => ref.watch(realtimeClientProvider));

/// The signed-in customer's profile, or null for guests.
///
/// Reloads on sign-in and sign-out. Offline, it falls back to the profile
/// cached at sign-in. Call [MeController.refresh] after an order (the
/// orders count drives the referral field) or [MeController.update] to
/// change the profile.
class MeController extends AsyncNotifier<Me?> {
  @override
  Future<Me?> build() async {
    final signedIn = ref.watch(sessionControllerProvider.select((s) => s.signedIn));
    if (!signedIn) return null;
    final cached = ref.read(sessionControllerProvider).user;
    final api = ref.watch(customerApiProvider);
    try {
      final me = await api.me();
      if (ref.mounted) ref.read(sessionControllerProvider.notifier).updateUser(me);
      return me;
    } on AppFailure catch (failure) {
      final unreachable = failure is NetworkFailure || failure is TimeoutFailure;
      if (unreachable && cached != null) return cached;
      rethrow;
    }
  }

  /// Refetches `/me`. A failed refresh keeps the profile already shown.
  Future<void> refresh() async {
    if (!ref.read(sessionControllerProvider).signedIn) return;
    final api = ref.read(customerApiProvider);
    final next = await AsyncValue.guard(api.me);
    if (!ref.mounted) return;
    switch (next) {
      case AsyncData(:final value):
        _apply(value);
      case AsyncError(:final error, :final stackTrace):
        if (!state.hasValue) state = AsyncError(error, stackTrace);
      case AsyncLoading():
        break;
    }
  }

  /// C10: updates the profile and shows the server's answer. Throws an
  /// [AppFailure] when the update fails.
  Future<Me> save({String? name, String? locale, bool? pushOptIn, DateTime? birthday}) async {
    final me = await ref
        .read(customerApiProvider)
        .updateMe(name: name, locale: locale, pushOptIn: pushOptIn, birthday: birthday);
    if (ref.mounted) _apply(me);
    return me;
  }

  void _apply(Me me) {
    state = AsyncData(me);
    ref.read(sessionControllerProvider.notifier).updateUser(me);
  }
}

final meProvider = AsyncNotifierProvider<MeController, Me?>(MeController.new);

/// The customer's saved addresses (empty for guests). Invalidate after
/// adding or deleting one.
final addressesProvider = FutureProvider.autoDispose<List<Address>>((ref) async {
  final signedIn = ref.watch(sessionControllerProvider.select((s) => s.signedIn));
  if (!signedIn) return const [];
  return ref.watch(customerApiProvider).addresses();
});

/// The customer's saved cars for drive-thru, the default first (empty for
/// guests). Invalidate after adding or removing one.
final vehiclesProvider = FutureProvider.autoDispose<List<Vehicle>>((ref) async {
  final signedIn = ref.watch(sessionControllerProvider.select((s) => s.signedIn));
  if (!signedIn) return const [];
  return ref.watch(customerApiProvider).vehicles();
});

/// A referral code from a `?ref=CODE` link, kept until the first order.
///
/// Checkout prefills its referral field from it (first order only) and
/// calls [ReferralCodeController.clear] once the order is placed.
class ReferralCodeController extends Notifier<String?> {
  @override
  String? build() {
    unawaited(_load());
    return null;
  }

  KeyValueStore get _store => ref.read(keyValueStoreProvider);

  /// Stores [code] (trimmed, upper-cased; at most 12 characters).
  Future<void> set(String code) async {
    final clean = normalizeReferralCode(code);
    if (clean == null) return;
    state = clean;
    try {
      await _store.write(StoreKeys.referralCode, clean);
    } on Object catch (error) {
      debugPrint('Referral: could not save: $error');
    }
  }

  Future<void> clear() async {
    state = null;
    try {
      await _store.delete(StoreKeys.referralCode);
    } on Object catch (error) {
      debugPrint('Referral: could not clear: $error');
    }
  }

  Future<void> _load() async {
    final store = _store;
    try {
      final raw = await store.read(StoreKeys.referralCode);
      // A link opened while loading wins over the stored code.
      if (!ref.mounted || state != null) return;
      state = normalizeReferralCode(raw ?? '');
    } on Object catch (error) {
      debugPrint('Referral: ignoring unreadable code: $error');
    }
  }
}

final referralCodeProvider = NotifierProvider<ReferralCodeController, String?>(
  ReferralCodeController.new,
);

/// `SARA7K` from ` sara7k `; null when empty, too long (over 12) or not
/// made of letters and digits.
String? normalizeReferralCode(String raw) {
  final code = raw.trim().toUpperCase();
  if (code.isEmpty || code.length > 12) return null;
  return RegExp(r'^[A-Z0-9_-]+$').hasMatch(code) ? code : null;
}
