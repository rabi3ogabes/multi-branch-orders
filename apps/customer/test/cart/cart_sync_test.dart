import 'dart:convert';

import 'package:customer/src/cart/cart_controller.dart';
import 'package:customer/src/cart/cart_sync.dart';
import 'package:customer/src/data/data_providers.dart';
import 'package:customer/src/data/key_value_store.dart';
import 'package:customer/src/data/models.dart';
import 'package:customer/src/session/session_controller.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import '../storefront/feature_harness.dart';
import '../support/marketing_fakes.dart';

const _debounce = Duration(milliseconds: 40);

/// Longer than the debounce, so a pending save has gone out.
Future<void> _afterDebounce() => Future<void>.delayed(const Duration(milliseconds: 120));

CartState _cart({int quantity = 1}) {
  final store = storefront();
  final burger = store.menu.productById(10)!;
  return CartState(
    brandId: 1,
    brandSlug: 'burger-house',
    branchId: 3,
    currency: 'SAR',
    lines: [
      CartLine(
        product: burger,
        quantity: quantity,
        options: [burger.optionById(4)!],
      ),
    ],
  );
}

/// The app's wiring, with a short debounce.
ProviderContainer _wired(
  FakeMarketingApi api, {
  required SessionState session,
  InMemoryKeyValueStore? store,
}) {
  final container = ProviderContainer(
    overrides: [
      marketingApiProvider.overrideWithValue(api),
      cartSyncDebounceProvider.overrideWithValue(_debounce),
      keyValueStoreProvider.overrideWithValue(store ?? InMemoryKeyValueStore()),
      sessionControllerProvider.overrideWith(() => FakeSession(session)),
      cartSwitchPromptProvider.overrideWithValue((current, next) async => true),
    ],
  );
  addTearDown(container.dispose);
  return container;
}

/// Starts the sync and waits for the saved cart to load.
Future<CartController> _start(ProviderContainer container) async {
  container.read(cartSyncProvider);
  final cart = container.read(cartControllerProvider.notifier);
  await cart.ready;
  await Future<void>.delayed(Duration.zero);
  return cart;
}

void main() {
  late FakeMarketingApi api;
  late CartSync sync;

  setUp(() {
    api = FakeMarketingApi();
    sync = CartSync(api: api, debounce: _debounce);
    addTearDown(sync.dispose);
  });

  group('CartSnapshot', () {
    test('carries the contract fields', () {
      final cart = _cart(quantity: 2);
      final json = CartSnapshot.of(cart)!.toJson();
      expect(json['brand_slug'], 'burger-house');
      expect(json['branch_id'], 3);
      expect(json['currency'], 'SAR');
      expect(json['subtotal'], cart.subtotal);
      expect(json['items'], [
        {
          'product_id': 10,
          'quantity': 2,
          'option_ids': [4],
        },
      ]);
    });

    test('is null for an empty cart or one without a brand', () {
      expect(CartSnapshot.of(CartState.empty), isNull);
      expect(CartSnapshot.of(CartState(lines: _cart().lines)), isNull);
    });
  });

  group('CartSync', () {
    test('a burst of changes is one save, with the last cart', () async {
      sync
        ..update(_cart(), signedIn: true)
        ..update(_cart(quantity: 2), signedIn: true)
        ..update(_cart(quantity: 3), signedIn: true);
      expect(api.calls, isEmpty);
      expect(sync.hasPending, isTrue);

      await _afterDebounce();

      expect(api.calls, ['save']);
      expect((api.saved.single['items']! as List<Object?>).single, containsPair('quantity', 3));
    });

    test('the same cart is not sent twice', () async {
      sync.update(_cart(), signedIn: true);
      await _afterDebounce();
      sync.update(_cart(), signedIn: true);
      await _afterDebounce();
      expect(api.calls, ['save']);
    });

    test('changing back before the debounce sends nothing', () async {
      sync.update(_cart(), signedIn: true);
      await _afterDebounce();
      sync
        ..update(_cart(quantity: 2), signedIn: true)
        ..update(_cart(), signedIn: true);
      await _afterDebounce();
      expect(api.calls, ['save']);
    });

    test('guests send nothing', () async {
      sync
        ..update(_cart(), signedIn: false)
        ..update(CartState.empty, signedIn: false);
      await _afterDebounce();
      expect(api.calls, isEmpty);
    });

    test('clearing a synced cart deletes it at once', () async {
      sync.update(_cart(), signedIn: true);
      await _afterDebounce();

      sync.update(CartState.empty, signedIn: true);
      await Future<void>.delayed(Duration.zero);

      expect(api.calls, ['save', 'clear']);

      // Already gone: clearing again sends nothing.
      sync.update(CartState.empty, signedIn: true);
      await _afterDebounce();
      expect(api.calls, ['save', 'clear']);
    });

    test('clearing before the save went out sends nothing', () async {
      sync
        ..update(_cart(), signedIn: true)
        ..update(CartState.empty, signedIn: true);
      await _afterDebounce();
      expect(api.calls, isEmpty);
    });

    test('a seeded cart counts as synced: no save, but clearing deletes', () async {
      sync
        ..seed(_cart())
        ..update(_cart(), signedIn: true);
      await _afterDebounce();
      expect(api.calls, isEmpty);

      sync.update(CartState.empty, signedIn: true);
      await Future<void>.delayed(Duration.zero);
      expect(api.calls, ['clear']);
    });

    test('signing out drops the pending save; signing in sends the cart', () async {
      sync
        ..update(_cart(), signedIn: true)
        ..update(_cart(), signedIn: false);
      await _afterDebounce();
      expect(api.calls, isEmpty);

      sync.update(_cart(), signedIn: true);
      await _afterDebounce();
      expect(api.calls, ['save']);
    });

    test('failures are swallowed and the next change tries again', () async {
      api.error = const NetworkFailureStub();
      sync.update(_cart(), signedIn: true);
      await _afterDebounce();
      expect(api.calls, ['save']);

      api.error = null;
      sync.update(_cart(), signedIn: true);
      await _afterDebounce();
      expect(api.calls, ['save', 'save']);
    });

    test('nothing is sent after dispose', () async {
      sync
        ..update(_cart(), signedIn: true)
        ..dispose();
      await _afterDebounce();
      expect(api.calls, isEmpty);
    });
  });

  group('cartSyncProvider', () {
    test('a signed-in customer\'s cart is saved, then deleted when emptied', () async {
      final container = _wired(api, session: signedInSession());
      final cart = await _start(container);
      final store = storefront();
      final burger = store.menu.productById(10)!;

      await cart.add(burger, 2, [burger.optionById(4)!], null, store: store);
      await _afterDebounce();

      expect(api.calls, ['save']);
      expect(api.saved.single['brand_slug'], 'burger-house');

      cart.clear();
      await Future<void>.delayed(Duration.zero);
      expect(api.calls, ['save', 'clear']);
    });

    test('a guest\'s cart never leaves the device', () async {
      final container = _wired(api, session: const SessionState.signedOut());
      final cart = await _start(container);
      final store = storefront();
      final burger = store.menu.productById(10)!;

      await cart.add(burger, 1, [burger.optionById(4)!], null, store: store);
      await _afterDebounce();
      cart.clear();
      await _afterDebounce();

      expect(api.calls, isEmpty);
    });

    test('the cart restored at start is not sent again; a change is', () async {
      final saved = InMemoryKeyValueStore();
      await saved.write(StoreKeys.cart, jsonEncode(_cart().toJson()));
      final container = _wired(api, session: signedInSession(), store: saved);
      final cart = await _start(container);
      await _afterDebounce();
      expect(api.calls, isEmpty);

      cart.setQuantity(container.read(cartControllerProvider).lines.single.key, 2);
      await _afterDebounce();
      expect(api.calls, ['save']);
    });
  });
}

/// Any error will do: the sync must not let it escape.
class NetworkFailureStub implements Exception {
  const NetworkFailureStub();
}
