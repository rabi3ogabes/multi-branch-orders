import 'package:shared_preferences/shared_preferences.dart';

/// Small async key-value persistence (settings, session cache, cart, location).
///
/// Backed by shared_preferences in the app. Tests use [InMemoryKeyValueStore]
/// or `SharedPreferences.setMockInitialValues`.
abstract interface class KeyValueStore {
  Future<String?> read(String key);
  Future<void> write(String key, String value);
  Future<void> delete(String key);
}

class SharedPrefsKeyValueStore implements KeyValueStore {
  SharedPrefsKeyValueStore();

  // getInstance() caches its own future, so this is cheap after the first call.
  Future<SharedPreferences> get _prefs => SharedPreferences.getInstance();

  @override
  Future<String?> read(String key) async => (await _prefs).getString(key);

  @override
  Future<void> write(String key, String value) async {
    await (await _prefs).setString(key, value);
  }

  @override
  Future<void> delete(String key) async {
    await (await _prefs).remove(key);
  }
}

class InMemoryKeyValueStore implements KeyValueStore {
  InMemoryKeyValueStore([Map<String, String>? initial]) : values = {...?initial};

  final Map<String, String> values;

  @override
  Future<String?> read(String key) async => values[key];

  @override
  Future<void> write(String key, String value) async {
    values[key] = value;
  }

  @override
  Future<void> delete(String key) async {
    values.remove(key);
  }
}

/// Every key the app persists, in one place.
abstract final class StoreKeys {
  static const settings = 'customer.settings';
  static const sessionUser = 'customer.session.user';
  static const cart = 'customer.cart';
  static const location = 'customer.location';
  static const referralCode = 'customer.referral_code';
  static const pushOffered = 'customer.push.offered';

  /// Prefix for feature-owned keys, e.g. `customer.checkout.draft`.
  static const prefix = 'customer.';
}
