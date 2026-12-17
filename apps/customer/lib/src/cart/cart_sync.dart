import 'dart:async';
import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../data/data_providers.dart';
import '../data/json.dart';
import '../data/marketing_api.dart';
import '../session/session_controller.dart';
import 'cart_controller.dart';

/// What the server keeps of a signed-in customer's cart, so it can send an
/// abandoned-cart reminder (`PUT /me/cart`).
@immutable
class CartSnapshot {
  const CartSnapshot({
    required this.brandSlug,
    required this.items,
    required this.subtotal,
    required this.currency,
    this.branchId,
  });

  /// Null for an empty cart, or one not tied to a brand yet.
  static CartSnapshot? of(CartState cart) {
    final slug = cart.brandSlug;
    if (cart.isEmpty || slug == null || slug.isEmpty) return null;
    return CartSnapshot(
      brandSlug: slug,
      branchId: cart.branchId,
      items: [
        for (final line in cart.lines)
          {
            'product_id': line.product.id,
            'quantity': line.quantity,
            'option_ids': [for (final option in line.options) option.id],
          },
      ],
      subtotal: cart.subtotal,
      currency: cart.currency,
    );
  }

  final String brandSlug;
  final int? branchId;
  final List<Json> items;

  /// Minor units.
  final int subtotal;
  final String currency;

  Json toJson() => {
    'brand_slug': brandSlug,
    'branch_id': branchId,
    'items': items,
    'subtotal': subtotal,
    'currency': currency,
  };
}

/// Mirrors the cart to the server for signed-in customers.
///
/// Changes are debounced ([debounce], 3 s in the app) so a burst of taps is
/// one request, and an unchanged cart is never sent twice. An emptied cart
/// (cleared, or placed as an order) is deleted at once. Guests send
/// nothing. Every request is fire-and-forget: failures are logged, never
/// shown, and nothing waits on them.
class CartSync {
  CartSync({required MarketingApi api, this.debounce = const Duration(seconds: 3)}) : _api = api;

  final MarketingApi _api;
  final Duration debounce;

  Timer? _timer;
  CartSnapshot? _pending;

  /// The last snapshot the server has (JSON), or null.
  String? _sent;

  /// The server may hold a cart for this customer.
  bool _remote = false;
  bool _disposed = false;

  /// A request is waiting for the debounce.
  bool get hasPending => _timer?.isActive ?? false;

  /// Takes [cart] as what the server already has, without sending it: the
  /// cart restored at app start was synced in an earlier visit.
  void seed(CartState cart) {
    final snapshot = CartSnapshot.of(cart);
    _sent = snapshot == null ? null : jsonEncode(snapshot.toJson());
    _remote = snapshot != null;
  }

  /// Call on every cart or sign-in change.
  void update(CartState cart, {required bool signedIn}) {
    if (_disposed) return;
    if (!signedIn) {
      // A guest's cart is theirs alone; a new sign-in starts over.
      _cancel();
      _sent = null;
      _remote = false;
      return;
    }

    final snapshot = CartSnapshot.of(cart);
    if (snapshot == null) {
      _cancel();
      _sent = null;
      if (_remote) {
        _remote = false;
        unawaited(_send(_api.clearCart, 'clear'));
      }
      return;
    }

    if (jsonEncode(snapshot.toJson()) == _sent) {
      // Back to what the server has: nothing to send.
      _cancel();
      return;
    }
    _pending = snapshot;
    _timer?.cancel();
    _timer = Timer(debounce, _flush);
  }

  void dispose() {
    _disposed = true;
    _cancel();
  }

  void _cancel() {
    _timer?.cancel();
    _timer = null;
    _pending = null;
  }

  void _flush() {
    final snapshot = _pending;
    _timer = null;
    _pending = null;
    if (snapshot == null || _disposed) return;
    final body = snapshot.toJson();
    final encoded = jsonEncode(body);
    _remote = true;
    unawaited(
      _send(() async {
        await _api.saveCart(body);
        _sent = encoded;
      }, 'save'),
    );
  }

  static Future<void> _send(Future<void> Function() call, String what) async {
    try {
      await call();
    } on Object catch (error) {
      debugPrint('Cart sync: could not $what: $error');
    }
  }
}

/// How long the cart must stay unchanged before it is sent. Shorter in tests.
final cartSyncDebounceProvider = Provider<Duration>((ref) => const Duration(seconds: 3));

/// Starts mirroring the cart (the app reads it once at start). The cart
/// restored from this device counts as already synced; after that, every
/// change while signed in is sent.
final cartSyncProvider = Provider<CartSync>((ref) {
  final sync = CartSync(
    api: ref.watch(marketingApiProvider),
    debounce: ref.watch(cartSyncDebounceProvider),
  );
  ref.onDispose(sync.dispose);

  var ready = false;
  bool signedIn() => ref.read(sessionControllerProvider).signedIn;

  ref
    ..listen<CartState>(cartControllerProvider, (_, cart) {
      if (ready) sync.update(cart, signedIn: signedIn());
    })
    ..listen<bool>(sessionControllerProvider.select((s) => s.signedIn), (_, now) {
      if (ready) sync.update(ref.read(cartControllerProvider), signedIn: now);
    });

  Future<void> start() async {
    await ref.read(cartControllerProvider.notifier).ready;
    if (!ref.mounted) return;
    ready = true;
    final session = ref.read(sessionControllerProvider);
    // Restored at start (or still restoring): the server had this cart.
    if (session.signedIn || session.restoring) sync.seed(ref.read(cartControllerProvider));
  }

  unawaited(start());
  return sync;
});
