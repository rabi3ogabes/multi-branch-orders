import 'dart:async';
import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../data/data_providers.dart';
import '../data/json.dart';
import '../data/key_value_store.dart';
import '../data/models.dart';
import 'cart_state.dart';
import 'cart_switch_dialog.dart';

export 'cart_state.dart';

/// Asks whether to empty a cart from [currentBrand] to start one at
/// [nextBrand]. True clears the cart.
typedef CartSwitchPrompt = Future<bool> Function(String? currentBrand, String nextBrand);

/// The dialog in the app; tests override it with a canned answer.
final cartSwitchPromptProvider = Provider<CartSwitchPrompt>((ref) => showCartSwitchDialog);

/// One brand per cart. Adding from another brand asks to clear first.
///
/// The cart needs to know which brand a product belongs to: pass `store:`
/// to [add], or call [attachStore] when a storefront opens (the storefront
/// screen does). Every change is saved on this device; [ready] completes
/// once the saved cart is back.
class CartController extends Notifier<CartState> {
  final Completer<void> _ready = Completer<void>();
  Storefront? _store;

  @override
  CartState build() {
    unawaited(_load());
    return CartState.empty;
  }

  Future<void> get ready => _ready.future;

  /// The storefront currently open, used by [add] when no `store:` is given.
  Storefront? get attachedStore => _store;

  KeyValueStore get _kv => ref.read(keyValueStoreProvider);

  /// Remembers [store] as the brand being browsed. An empty cart takes its
  /// brand, branch and a sensible order type at once, and keeps a voucher
  /// applied before anything was added.
  ///
  /// A cart of the same brand takes the store's current menu: each line's
  /// product and options come back in the store's language and at its
  /// prices, so a cart filled in English reads in Arabic after a language
  /// switch. Anything the menu no longer lists keeps its saved copy; the
  /// checkout quote still decides what can be ordered.
  void attachStore(Storefront store) {
    _store = store;
    if (state.isEmpty) {
      state = _branded(CartState(type: state.type, couponCode: state.couponCode, points: 0), store);
    } else if (state.brandId == store.brand.id) {
      final next = state.copyWith(
        branchId: store.branch.id,
        branchChosen: store.picked == BranchPick.chosen,
        brandName: store.brand.name,
        brandSlug: store.brand.slug,
        lines: [for (final line in state.lines) _fromMenu(line, store.menu)],
      );
      // Persisted, so a reload opens in the same language.
      _save(next);
    }
  }

  /// Adds [quantity] of [product] with [options] and [notes]. The same
  /// product with the same options and notes merges into one line.
  ///
  /// Returns false when nothing was added: the customer kept a cart from
  /// another brand, or [quantity] is not positive.
  Future<bool> add(
    MenuProduct product,
    int quantity,
    List<MenuOption> options,
    String? notes, {
    Storefront? store,
  }) async {
    if (quantity <= 0) return false;
    await ready;
    if (!ref.mounted) return false;
    final source = store ?? _store;
    if (store != null) _store = store;

    var cart = state;
    if (source != null && cart.isNotEmpty && cart.brandId != null && cart.brandId != source.brand.id) {
      final clear = await ref.read(cartSwitchPromptProvider)(cart.brandName, source.brand.name);
      if (!clear || !ref.mounted) return false;
      cart = CartState(type: cart.type);
    }
    if (source != null && (cart.isEmpty || cart.brandId == null)) {
      cart = _branded(cart, source);
    }

    final line = CartLine(product: product, quantity: quantity, options: options, notes: notes);
    final existing = cart.lineByKey(line.key);
    final lines = existing == null
        ? [...cart.lines, line]
        : [
            for (final l in cart.lines)
              if (l.key == line.key)
                l.copyWith(
                  quantity: (l.quantity + quantity).clamp(1, CartLine.maxQuantity),
                  product: product,
                  options: options,
                )
              else
                l,
          ];
    _save(cart.copyWith(lines: lines));
    return true;
  }

  /// Sets the line's quantity; 0 or less removes it.
  void setQuantity(String key, int quantity) {
    if (quantity <= 0) {
      remove(key);
      return;
    }
    final clamped = quantity.clamp(1, CartLine.maxQuantity);
    _save(
      state.copyWith(
        lines: [
          for (final line in state.lines) line.key == key ? line.copyWith(quantity: clamped) : line,
        ],
      ),
    );
  }

  void remove(String key) {
    final lines = [for (final line in state.lines) if (line.key != key) line];
    _save(lines.isEmpty ? _emptied() : state.copyWith(lines: lines));
  }

  /// Empties the cart (and its coupon and points); the order type stays.
  void clear() => _save(_emptied());

  void setType(OrderType type) => _save(state.copyWith(type: type));

  /// Null or blank removes the coupon.
  void setCoupon(String? code) {
    final clean = code?.trim().toUpperCase();
    _save(
      clean == null || clean.isEmpty
          ? state.copyWith(clearCoupon: true)
          : state.copyWith(couponCode: clean),
    );
  }

  void setPoints(int points) => _save(state.copyWith(points: points < 0 ? 0 : points));

  /// Null clears the saved address choice.
  void setAddressId(int? id) =>
      _save(id == null ? state.copyWith(clearAddress: true) : state.copyWith(addressId: id));

  /// The customer chose where to deliver outside checkout (the map, "where I
  /// am now"): a saved address picked for this cart earlier no longer holds.
  /// Null for a point that is no saved address.
  Future<void> deliverTo(int? addressId) async {
    await ready;
    if (!ref.mounted || state.addressId == addressId) return;
    setAddressId(addressId);
  }

  /// Replaces the cart with a reorder (C6) matched against [store]'s menu.
  /// Returns what couldn't come back: the server's `unavailable` list plus
  /// anything the current menu no longer offers.
  List<UnavailableItem> loadReorder(ReorderDraft draft, Storefront store) {
    _store = store;
    final missing = [...draft.unavailable];
    final lines = <CartLine>[];
    for (final item in draft.items) {
      final product = store.menu.productById(item.productId);
      if (product == null || !product.available) {
        missing.add(
          UnavailableItem(
            name: product?.name ?? '#${item.productId}',
            reason: product == null ? 'removed' : 'sold_out',
          ),
        );
        continue;
      }
      final options = <MenuOption>[];
      for (final id in item.optionIds) {
        final option = product.optionById(id);
        if (option != null && option.available) options.add(option);
      }
      if (!_requiredGroupsMet(product, options)) {
        missing.add(UnavailableItem(name: product.name, reason: 'option_removed'));
        continue;
      }
      final line = CartLine(
        product: product,
        quantity: item.quantity.clamp(1, CartLine.maxQuantity),
        options: options,
        notes: item.notes,
      );
      final index = lines.indexWhere((l) => l.key == line.key);
      if (index < 0) {
        lines.add(line);
      } else {
        lines[index] = lines[index].copyWith(
          quantity: (lines[index].quantity + line.quantity).clamp(1, CartLine.maxQuantity),
        );
      }
    }

    _save(
      CartState(
        brandId: draft.brandId,
        brandSlug: draft.brandSlug.isEmpty ? store.brand.slug : draft.brandSlug,
        branchId: draft.branchId == 0 ? store.branch.id : draft.branchId,
        lines: lines,
        type: draft.type,
        brandName: store.brand.name,
        currency: store.currency,
        addressId: draft.addressId,
      ),
    );
    return missing;
  }

  // ---------------------------------------------------------------------------

  /// [line] with its product and options as [menu] has them now.
  static CartLine _fromMenu(CartLine line, Menu menu) {
    final product = menu.productById(line.product.id);
    if (product == null) return line;
    return line.copyWith(
      product: product,
      options: [for (final option in line.options) product.optionById(option.id) ?? option],
    );
  }

  static bool _requiredGroupsMet(MenuProduct product, List<MenuOption> options) {
    for (final group in product.optionGroups) {
      final chosen = options.where((o) => group.options.any((g) => g.id == o.id)).length;
      if (chosen < group.minSelect) return false;
    }
    return true;
  }

  static CartState _branded(CartState cart, Storefront store) {
    final type = switch (cart.type) {
      OrderType.delivery when !store.delivery.available && store.pickup.available =>
        OrderType.pickup,
      OrderType.pickup when !store.pickup.available && store.delivery.available =>
        OrderType.delivery,
      // A branch without a drive-thru: collect at the counter instead.
      OrderType.driveThru when !store.driveThru.available && store.pickup.available =>
        OrderType.pickup,
      OrderType.driveThru when !store.driveThru.available && store.delivery.available =>
        OrderType.delivery,
      final current => current,
    };
    return cart.copyWith(
      brandId: store.brand.id,
      brandSlug: store.brand.slug,
      branchId: store.branch.id,
      branchChosen: store.picked == BranchPick.chosen,
      brandName: store.brand.name,
      currency: store.currency,
      type: type,
    );
  }

  CartState _emptied() => CartState(type: state.type);

  void _save(CartState next) {
    state = next;
    unawaited(_persist(next));
  }

  Future<void> _persist(CartState cart) async {
    try {
      if (cart.isEmpty && cart.brandId == null) {
        await _kv.delete(StoreKeys.cart);
      } else {
        await _kv.write(StoreKeys.cart, jsonEncode(cart.toJson()));
      }
    } on Object catch (error) {
      debugPrint('Cart: could not save: $error');
    }
  }

  Future<void> _load() async {
    final store = _kv;
    try {
      final raw = await store.read(StoreKeys.cart);
      // Something added while loading wins over the saved cart.
      if (raw != null && raw.isNotEmpty && ref.mounted && state.isEmpty) {
        state = CartState.fromJson(jsonObject(jsonDecode(raw)));
      }
    } on Object catch (error) {
      debugPrint('Cart: ignoring unreadable cart: $error');
    } finally {
      if (!_ready.isCompleted) _ready.complete();
    }
  }
}

final cartControllerProvider = NotifierProvider<CartController, CartState>(CartController.new);
