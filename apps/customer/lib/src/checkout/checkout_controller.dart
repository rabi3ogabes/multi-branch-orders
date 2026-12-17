import 'dart:async';
import 'dart:math' as math;

import 'package:core/core.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../cart/cart_controller.dart';
import '../data/data_providers.dart';
import '../data/models.dart';
import '../location/location_controller.dart';
import '../session/session_controller.dart';
import '../storefront/storefront_controller.dart';

/// How long typing pauses before the live quote refreshes.
const quoteDebounce = Duration(milliseconds: 400);

/// Why the order can't be placed yet, in the order the screen shows them.
enum CheckoutIssue {
  emptyCart,
  signIn,
  needsLocation,
  deliveryUnavailable,
  pickupUnavailable,
  unavailableItems,
  belowMinimum,
  noQuote,
}

/// 32 URL-safe random characters: one per checkout attempt, so a retried
/// request can never place the order twice.
String newIdempotencyKey([math.Random? random]) {
  const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_';
  final source = random ?? math.Random.secure();
  return String.fromCharCodes(
    List.generate(32, (_) => alphabet.codeUnitAt(source.nextInt(alphabet.length))),
  );
}

/// Lines that can't be ordered as they are against today's [menu]: the
/// product is gone or sold out, an option is gone, or a required group is
/// no longer satisfied (the menu changed since they were added).
List<CartLine> invalidCartLines(List<CartLine> lines, Menu? menu) {
  if (menu == null) return const [];
  final invalid = <CartLine>[];
  for (final line in lines) {
    final product = menu.productById(line.product.id);
    if (product == null || !product.available) {
      invalid.add(line);
      continue;
    }
    final optionsOk = line.options.every((o) => product.optionById(o.id)?.available ?? false);
    final groupsOk = product.optionGroups.every((group) {
      final chosen = line.options.where((o) => group.options.any((g) => g.id == o.id)).length;
      return chosen >= group.minSelect && (group.maxSelect <= 0 || chosen <= group.maxSelect);
    });
    if (!optionsOk || !groupsOk) invalid.add(line);
  }
  return invalid;
}

/// Everything that blocks placing the order. Pure, so it is unit-tested.
List<CheckoutIssue> checkoutIssues({
  required CartState cart,
  required bool signedIn,
  required bool hasDeliveryPoint,
  Storefront? store,
  Quote? quote,
}) {
  if (cart.isEmpty) return const [CheckoutIssue.emptyCart];
  final issues = <CheckoutIssue>[];
  if (!signedIn) issues.add(CheckoutIssue.signIn);
  final delivery = cart.type == OrderType.delivery;
  if (delivery && !hasDeliveryPoint) issues.add(CheckoutIssue.needsLocation);
  if (delivery && hasDeliveryPoint && store != null && !store.delivery.available) {
    issues.add(CheckoutIssue.deliveryUnavailable);
  }
  if (!delivery && store != null && !store.pickup.available) {
    issues.add(CheckoutIssue.pickupUnavailable);
  }
  if (invalidCartLines(cart.lines, store?.menu).isNotEmpty) {
    issues.add(CheckoutIssue.unavailableItems);
  }
  if (delivery && store != null && cart.shortfall(store.delivery.minOrder) > 0) {
    issues.add(CheckoutIssue.belowMinimum);
  }
  if (quote == null) issues.add(CheckoutIssue.noQuote);
  return issues;
}

@immutable
class CheckoutState {
  const CheckoutState({
    required this.idempotencyKey,
    this.payment = PaymentMethod.cash,
    this.usePoints = false,
    this.referralCode = '',
    this.notes = '',
    this.details = const {},
    this.quote,
    this.quoting = false,
    this.quoteError,
    this.placing = false,
    this.placeError,
    this.showErrors = false,
  });

  /// Sent with `POST /orders`; renewed whenever the order changes.
  final String idempotencyKey;
  final PaymentMethod payment;
  final bool usePoints;
  final String referralCode;
  final String notes;

  /// Street, building, floor, apartment, directions for a pinned point.
  final Map<String, String> details;

  /// The live quote (C3), null until the first answer.
  final Quote? quote;
  final bool quoting;
  final Object? quoteError;
  final bool placing;
  final Object? placeError;

  /// Highlight what's missing (after a first tap on "Place order").
  final bool showErrors;

  CheckoutState copyWith({
    String? idempotencyKey,
    PaymentMethod? payment,
    bool? usePoints,
    String? referralCode,
    String? notes,
    Map<String, String>? details,
    Quote? quote,
    bool? quoting,
    Object? quoteError,
    bool clearQuoteError = false,
    bool? placing,
    Object? placeError,
    bool clearPlaceError = false,
    bool? showErrors,
  }) => CheckoutState(
    idempotencyKey: idempotencyKey ?? this.idempotencyKey,
    payment: payment ?? this.payment,
    usePoints: usePoints ?? this.usePoints,
    referralCode: referralCode ?? this.referralCode,
    notes: notes ?? this.notes,
    details: details ?? this.details,
    quote: quote ?? this.quote,
    quoting: quoting ?? this.quoting,
    quoteError: clearQuoteError ? null : (quoteError ?? this.quoteError),
    placing: placing ?? this.placing,
    placeError: clearPlaceError ? null : (placeError ?? this.placeError),
    showErrors: showErrors ?? this.showErrors,
  );
}

/// The one-screen checkout: order type, address, payment, coupon, points,
/// referral and notes, with a live quote debounced by 400 ms.
///
/// Type, coupon and the saved address live in the cart (persisted); the
/// rest lives here for the attempt.
class CheckoutController extends Notifier<CheckoutState> {
  Timer? _debounce;
  int _quoteSeq = 0;
  bool _referralEdited = false;

  @override
  CheckoutState build() {
    ref.onDispose(() => _debounce?.cancel());

    ref.listen(cartControllerProvider, (previous, next) {
      if (previous == null || _quoteInputsChanged(previous, next)) _requote();
    });
    ref.listen(locationControllerProvider, (previous, next) {
      if (previous?.lat != next?.lat || previous?.lng != next?.lng) _requote();
    });
    ref.listen(sessionControllerProvider.select((s) => s.signedIn), (_, _) => _requote());
    ref.listen(referralCodeProvider, (_, next) {
      if (!_referralEdited && next != null) {
        state = state.copyWith(referralCode: next);
      }
    });

    _debounce = Timer(Duration.zero, () => unawaited(_quote()));
    return CheckoutState(
      idempotencyKey: newIdempotencyKey(),
      referralCode: ref.read(referralCodeProvider) ?? '',
      quoting: true,
    );
  }

  CartController get _cart => ref.read(cartControllerProvider.notifier);

  /// The storefront of the cart's brand (min order, availability, menu).
  Storefront? get store {
    final slug = ref.read(cartControllerProvider).brandSlug;
    if (slug == null || slug.isEmpty) return null;
    return ref.read(storefrontProvider(slug)).value;
  }

  void setType(OrderType type) {
    _renewAttempt();
    _cart.setType(type);
  }

  /// A saved address, or null for the pinned point.
  void setAddress(int? addressId) {
    _renewAttempt();
    _cart.setAddressId(addressId);
  }

  void setCoupon(String? code) {
    _renewAttempt();
    _cart.setCoupon(code);
  }

  void setPayment(PaymentMethod payment) {
    _renewAttempt();
    state = state.copyWith(payment: payment);
  }

  void setUsePoints(bool use) {
    if (use == state.usePoints) return;
    _renewAttempt();
    state = state.copyWith(usePoints: use);
    _cart.setPoints(use ? (state.quote?.loyalty.balance ?? 0) : 0);
  }

  void setReferral(String code) {
    _referralEdited = true;
    _renewAttempt();
    state = state.copyWith(referralCode: code);
  }

  void setNotes(String notes) {
    _renewAttempt();
    state = state.copyWith(notes: notes);
  }

  void setDetail(String field, String value) {
    _renewAttempt();
    state = state.copyWith(details: {...state.details, field: value});
  }

  /// Requotes now (retry button).
  void refreshQuote() => _requote(delay: Duration.zero);

  /// What blocks the order right now.
  List<CheckoutIssue> issues() {
    final cart = ref.read(cartControllerProvider);
    return checkoutIssues(
      cart: cart,
      signedIn: ref.read(sessionControllerProvider).signedIn,
      hasDeliveryPoint: cart.addressId != null || ref.read(locationControllerProvider) != null,
      store: store,
      quote: state.quote,
    );
  }

  /// Places the order (C4). Returns it on success, or null when something
  /// blocks it ([CheckoutState.showErrors] turns on) or the call failed
  /// ([CheckoutState.placeError]). A retry after a failure reuses the same
  /// idempotency key unless the order was changed in between.
  Future<CustomerOrder?> place() async {
    if (state.placing) return null;
    final blocking = issues();
    if (blocking.isNotEmpty) {
      state = state.copyWith(showErrors: true);
      return null;
    }
    final cart = ref.read(cartControllerProvider);
    final quote = state.quote!;
    final location = ref.read(locationControllerProvider);
    final delivery = cart.type == OrderType.delivery;
    final addressId = delivery ? cart.addressId : null;
    final pinned = delivery && addressId == null;
    final firstOrder = ref.read(meProvider).value?.isFirstOrder ?? true;
    final referral = state.referralCode.trim();
    final coupon = quote.couponError == null ? cart.couponCode : null;

    state = state.copyWith(placing: true, clearPlaceError: true, showErrors: true);
    try {
      final order = await ref
          .read(customerApiProvider)
          .placeOrder(
            brandId: cart.brandId!,
            type: cart.type,
            branchId: cart.branchId ?? quote.branchId,
            addressId: addressId,
            lat: pinned ? location?.lat : null,
            lng: pinned ? location?.lng : null,
            addressDetails: pinned ? state.details : null,
            lines: cart.lines,
            payment: state.payment,
            couponCode: coupon,
            points: state.usePoints ? quote.loyalty.appliedPoints : 0,
            referralCode: firstOrder && referral.isNotEmpty ? referral : null,
            notes: state.notes,
            idempotencyKey: state.idempotencyKey,
          );
      if (!ref.mounted) return order;
      _cart.clear();
      unawaited(ref.read(referralCodeProvider.notifier).clear());
      unawaited(ref.read(meProvider.notifier).refresh());
      state = state.copyWith(placing: false);
      return order;
    } on AppFailure catch (failure) {
      if (ref.mounted) state = state.copyWith(placing: false, placeError: failure);
      return null;
    }
  }

  // ---------------------------------------------------------------------------

  void _renewAttempt() {
    state = state.copyWith(idempotencyKey: newIdempotencyKey(), clearPlaceError: true);
  }

  static bool _quoteInputsChanged(CartState a, CartState b) =>
      !identical(a.lines, b.lines) ||
      a.type != b.type ||
      a.couponCode != b.couponCode ||
      a.addressId != b.addressId ||
      a.points != b.points ||
      a.brandId != b.brandId ||
      a.branchId != b.branchId;

  void _requote({Duration delay = quoteDebounce}) {
    _debounce?.cancel();
    _debounce = Timer(delay, () => unawaited(_quote()));
    if (!state.quoting) state = state.copyWith(quoting: true);
  }

  Future<void> _quote() async {
    final seq = ++_quoteSeq;
    final cart = ref.read(cartControllerProvider);
    final brandId = cart.brandId;
    final location = ref.read(locationControllerProvider);
    final delivery = cart.type == OrderType.delivery;
    final addressId = delivery ? cart.addressId : null;
    final hasPoint = addressId != null || location != null;
    if (cart.isEmpty || brandId == null || (delivery && !hasPoint)) {
      state = CheckoutState(
        idempotencyKey: state.idempotencyKey,
        payment: state.payment,
        usePoints: state.usePoints,
        referralCode: state.referralCode,
        notes: state.notes,
        details: state.details,
        showErrors: state.showErrors,
      );
      return;
    }
    final points = state.usePoints ? (state.quote?.loyalty.balance ?? cart.points) : 0;
    try {
      final quote = await ref
          .read(customerApiProvider)
          .quote(
            brandId: brandId,
            type: cart.type,
            branchId: cart.branchId,
            addressId: addressId,
            lat: delivery && addressId == null ? location?.lat : null,
            lng: delivery && addressId == null ? location?.lng : null,
            lines: cart.lines,
            couponCode: cart.couponCode,
            points: points,
          );
      if (!ref.mounted || seq != _quoteSeq) return;
      final usable = quote.loyalty.canRedeem;
      state = state.copyWith(
        quote: quote,
        quoting: false,
        clearQuoteError: true,
        usePoints: state.usePoints && usable,
      );
    } on AppFailure catch (failure) {
      if (!ref.mounted || seq != _quoteSeq) return;
      state = state.copyWith(quoting: false, quoteError: failure);
    }
  }
}

final checkoutControllerProvider = NotifierProvider.autoDispose<CheckoutController, CheckoutState>(
  CheckoutController.new,
);

/// The order a web-push offer is waiting for: set right after the first
/// order, shown once on its tracking page.
class PushOfferController extends Notifier<String?> {
  @override
  String? build() => null;

  void offerFor(String orderCode) => state = orderCode;

  void dismiss() => state = null;
}

final pushOfferProvider = NotifierProvider<PushOfferController, String?>(PushOfferController.new);
