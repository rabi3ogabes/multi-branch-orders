import 'package:core/core.dart';
import 'package:customer/src/cart/cart_controller.dart';
import 'package:customer/src/data/auth_api.dart';
import 'package:customer/src/data/data_providers.dart';
import 'package:customer/src/data/key_value_store.dart';
import 'package:customer/src/location/location_controller.dart';
import 'package:customer/src/session/session_controller.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import '../storefront/feature_harness.dart';

class _FakeAuthApi implements AuthApi {
  @override
  Future<Result<Object?>> logout() async => const Success(null);

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

Future<ProviderContainer> _signedIn(PickedLocation location) async {
  final container = ProviderContainer(
    overrides: [
      authApiProvider.overrideWithValue(_FakeAuthApi()),
      tokenStorageProvider.overrideWithValue(InMemoryTokenStorage()),
      keyValueStoreProvider.overrideWithValue(InMemoryKeyValueStore()),
      sessionControllerProvider.overrideWith(() => FakeSession(signedInSession())),
    ],
  );
  addTearDown(container.dispose);
  final cart = container.read(cartControllerProvider.notifier);
  await cart.ready;
  cart.setAddressId(7);
  final controller = container.read(locationControllerProvider.notifier);
  await controller.ready;
  await controller.set(location);
  return container;
}

void main() {
  test('signing out leaves no saved address behind for the next person', () async {
    final container = await _signedIn(
      const PickedLocation(lat: 24.72, lng: 46.69, label: 'Home', addressId: 7),
    );

    await container.read(sessionControllerProvider.notifier).signOut();

    expect(container.read(sessionControllerProvider).signedIn, isFalse);
    expect(container.read(cartControllerProvider).addressId, isNull);
    expect(container.read(locationControllerProvider), isNull);
  });

  test('a plain pin stays, so browsing goes on where it was', () async {
    final container = await _signedIn(const PickedLocation(lat: 24.72, lng: 46.69));

    await container.read(sessionControllerProvider.notifier).signOut();

    expect(container.read(cartControllerProvider).addressId, isNull);
    expect(container.read(locationControllerProvider)?.lat, 24.72);
  });
}
