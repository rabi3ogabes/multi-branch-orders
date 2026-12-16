import 'package:core/core.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'auth_api.dart';
import 'key_value_store.dart';
import 'restaurant_api.dart';

/// All branch endpoints. Override in tests with a fake `ApiClient`.
final restaurantApiProvider = Provider<RestaurantApi>(
  (ref) => RestaurantApi(ref.watch(apiClientProvider)),
);

final authApiProvider = Provider<AuthApi>((ref) => AuthApi(ref.watch(apiClientProvider)));

/// Local persistence. Override with `InMemoryKeyValueStore` in tests.
final keyValueStoreProvider = Provider<KeyValueStore>((ref) => SharedPrefsKeyValueStore());
