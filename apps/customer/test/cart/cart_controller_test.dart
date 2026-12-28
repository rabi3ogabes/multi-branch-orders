import 'dart:convert';

import 'package:customer/src/cart/cart_controller.dart';
import 'package:customer/src/data/data_providers.dart';
import 'package:customer/src/data/key_value_store.dart';
import 'package:customer/src/data/models.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/fixtures.dart';

void main() {
  late InMemoryKeyValueStore store;
  late bool clearAnswer;
  late List<String> prompts;

  ProviderContainer makeContainer() {
    final container = ProviderContainer(
      overrides: [
        keyValueStoreProvider.overrideWithValue(store),
        cartSwitchPromptProvider.overrideWithValue((current, next) async {
          prompts.add('$current -> $next');
          return clearAnswer;
        }),
      ],
    );
    addTearDown(container.dispose);
    return container;
  }

  setUp(() {
    store = InMemoryKeyValueStore();
    clearAnswer = true;
    prompts = [];
  });

  test('adds, merges identical lines and prices options', () async {
    final container = makeContainer();
    final cart = container.read(cartControllerProvider.notifier);
    final store1 = storefront();
    final burger = store1.menu.productById(10)!;
    final large = burger.optionById(5)!;

    expect(await cart.add(burger, 1, [large], null, store: store1), isTrue);
    expect(await cart.add(burger, 2, [large], null, store: store1), isTrue);
    expect(await cart.add(burger, 1, [burger.optionById(4)!], null), isTrue);

    final state = container.read(cartControllerProvider);
    expect(state.brandId, 1);
    expect(state.brandSlug, 'burger-house');
    expect(state.branchId, 3);
    expect(state.lines, hasLength(2));
    expect(state.lines.first.quantity, 3);
    expect(state.itemCount, 4);
    expect(state.subtotal, 3 * 3000 + 2500);
    expect(state.quantityOf(10), 4);
    expect(state.shortfall(3000), 0);
  });

  test('a voucher applied before anything is added survives opening a store', () {
    final container = makeContainer();
    final cart = container.read(cartControllerProvider.notifier)..setCoupon('REWARD-7KQ2MX');

    cart.attachStore(storefront());

    expect(container.read(cartControllerProvider).couponCode, 'REWARD-7KQ2MX');
    expect(container.read(cartControllerProvider).brandId, 1);
  });

  test('a store loaded in another language renames the cart', () async {
    final container = makeContainer();
    final cart = container.read(cartControllerProvider.notifier);
    final english = storefront();
    final burger = english.menu.productById(10)!;
    await cart.add(burger, 2, [burger.optionById(5)!], 'no onions', store: english);
    cart.attachStore(english);

    final json = storefrontJson(name: 'برجر هاوس');
    final menu = json['menu']! as Map<String, Object?>;
    final products = ((menu['categories']! as List).first as Map<String, Object?>)['products']! as List;
    final product = products.first as Map<String, Object?>;
    product['name'] = 'كلاسيك برجر';
    final size = (product['option_groups']! as List).first as Map<String, Object?>;
    ((size['options']! as List)[1] as Map<String, Object?>)['name'] = 'كبير';
    cart.attachStore(Storefront.fromJson(json));

    final state = container.read(cartControllerProvider);
    final line = state.lines.single;
    expect(state.brandName, 'برجر هاوس');
    expect(line.product.name, 'كلاسيك برجر');
    expect(line.optionNames, ['كبير']);
    expect(line.quantity, 2);
    expect(line.notes, 'no onions');
    expect(state.subtotal, 2 * 3000);

    // Kept on the device, so a reload opens in the same language.
    await Future<void>.delayed(Duration.zero);
    expect(store.values[StoreKeys.cart], contains('كلاسيك برجر'));
  });

  test('quantity changes, removal and clear', () async {
    final container = makeContainer();
    final cart = container.read(cartControllerProvider.notifier);
    final store1 = storefront();
    final burger = store1.menu.productById(10)!;
    await cart.add(burger, 1, [burger.optionById(4)!], 'no onions', store: store1);
    final key = container.read(cartControllerProvider).lines.single.key;

    cart.setQuantity(key, 5);
    expect(container.read(cartControllerProvider).lines.single.quantity, 5);
    cart.setQuantity(key, 999);
    expect(container.read(cartControllerProvider).lines.single.quantity, 50);
    cart.setQuantity(key, 0);
    expect(container.read(cartControllerProvider).isEmpty, isTrue);

    await cart.add(burger, 1, const [], null, store: store1);
    cart
      ..setCoupon(' save10 ')
      ..setPoints(200);
    expect(container.read(cartControllerProvider).couponCode, 'SAVE10');
    cart.clear();
    final cleared = container.read(cartControllerProvider);
    expect(cleared.isEmpty, isTrue);
    expect(cleared.couponCode, isNull);
    expect(cleared.points, 0);
  });

  test('another brand asks before clearing the cart', () async {
    final container = makeContainer();
    final cart = container.read(cartControllerProvider.notifier);
    final burgers = storefront();
    final pizza = storefront(brandId: 2, slug: 'pizza-co', name: 'Pizza Co');
    final burger = burgers.menu.productById(10)!;
    await cart.add(burger, 1, const [], null, store: burgers);

    clearAnswer = false;
    expect(await cart.add(burger, 1, const [], null, store: pizza), isFalse);
    expect(prompts, ['Burger House -> Pizza Co']);
    expect(container.read(cartControllerProvider).brandId, 1);

    clearAnswer = true;
    expect(await cart.add(burger, 2, const [], null, store: pizza), isTrue);
    final state = container.read(cartControllerProvider);
    expect(state.brandId, 2);
    expect(state.brandSlug, 'pizza-co');
    expect(state.lines.single.quantity, 2);
  });

  test('remembers a branch the customer picked, for delivery too', () async {
    final first = makeContainer();
    final cart = first.read(cartControllerProvider.notifier);
    final picked = Storefront.fromJson({...storefrontJson(), 'picked': 'chosen'});
    final burger = picked.menu.productById(10)!;
    await cart.add(burger, 1, [burger.optionById(5)!], null, store: picked);
    expect(first.read(cartControllerProvider).branchChosen, isTrue);
    await Future<void>.delayed(Duration.zero);

    // Kept with the cart across a restart.
    final second = makeContainer();
    second.read(cartControllerProvider);
    await second.read(cartControllerProvider.notifier).ready;
    expect(second.read(cartControllerProvider).branchChosen, isTrue);

    // Back to the app's own pick: routing chooses the delivery branch again.
    second.read(cartControllerProvider.notifier).attachStore(storefront());
    expect(second.read(cartControllerProvider).branchChosen, isFalse);
  });

  test('persists and restores the cart', () async {
    final first = makeContainer();
    final cart = first.read(cartControllerProvider.notifier);
    final store1 = storefront();
    final burger = store1.menu.productById(10)!;
    await cart.add(burger, 2, [burger.optionById(5)!], 'well done', store: store1);
    cart.setType(OrderType.pickup);
    await Future<void>.delayed(Duration.zero);

    final saved = jsonDecode(store.values[StoreKeys.cart]!) as Map<String, Object?>;
    expect(saved['brand_id'], 1);

    final second = makeContainer();
    second.read(cartControllerProvider);
    await second.read(cartControllerProvider.notifier).ready;
    final restored = second.read(cartControllerProvider);
    expect(restored.brandSlug, 'burger-house');
    expect(restored.type, OrderType.pickup);
    expect(restored.lines.single.notes, 'well done');
    expect(restored.subtotal, 2 * 3000);
  });

  test('a reorder maps items against the current menu', () async {
    final container = makeContainer();
    final cart = container.read(cartControllerProvider.notifier);
    await cart.ready;
    const draft = ReorderDraft(
      brandId: 1,
      brandSlug: 'burger-house',
      branchId: 3,
      type: OrderType.delivery,
      addressId: 9,
      items: [
        ReorderItem(productId: 10, quantity: 2, optionIds: [5, 7, 8]),
        ReorderItem(productId: 12, quantity: 1),
        ReorderItem(productId: 99, quantity: 1),
      ],
      unavailable: [UnavailableItem(name: 'Onion Rings', reason: 'removed')],
    );

    final missing = cart.loadReorder(draft, storefront());
    final state = container.read(cartControllerProvider);
    expect(state.lines, hasLength(1));
    final line = state.lines.single;
    // Bacon (8) is sold out and dropped; Large and Cheese stay.
    expect([for (final o in line.options) o.id], [5, 7]);
    expect(line.lineTotal, 2 * (2500 + 500 + 300));
    expect(state.addressId, 9);
    expect(missing.map((u) => u.name), ['Onion Rings', 'Truffle Fries', '#99']);
    expect(missing[1].reason, 'sold_out');
  });

  test('a required group without a choice makes the item unavailable', () {
    final container = makeContainer();
    final cart = container.read(cartControllerProvider.notifier);
    const draft = ReorderDraft(
      brandId: 1,
      brandSlug: 'burger-house',
      branchId: 3,
      type: OrderType.pickup,
      items: [ReorderItem(productId: 10, quantity: 1, optionIds: [7])],
      unavailable: [],
    );
    final missing = cart.loadReorder(draft, storefront());
    expect(container.read(cartControllerProvider).isEmpty, isTrue);
    expect(missing.single.reason, 'option_removed');
  });
}
