import 'package:shared_preferences/shared_preferences.dart';

/// Small async key-value persistence (settings, session cache, offline queue).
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
  static const settings = 'restaurant.settings';
  static const sessionUser = 'restaurant.session.user';
  static const sessionBranches = 'restaurant.session.branches';
  static const rememberedBranchId = 'restaurant.session.branch_id';
  static const actionQueue = 'restaurant.offline.queue';
  static const boardScope = 'restaurant.board.scope';

  /// Orders already handled by `AutoAcceptAlerts`; the branch id follows.
  static const autoAccepted = 'restaurant.board.auto_accepted';

  /// Prefix for feature-owned keys, e.g. `restaurant.printing.printer`.
  static const prefix = 'restaurant.';
}
