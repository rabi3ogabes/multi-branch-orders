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
  branchClosed,
  needsLocation,
  deliveryUnavailable,
  pickupUnavailable,
  driveThruUnavailable,
  carMissing,
  pickupTimeMissing,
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

/// The car a drive-thru order goes with: one of the customer's saved cars,
/// or one typed at checkout.
@immutable
class CheckoutCar {
  const CheckoutCar.saved(Vehicle this.saved) : typed = null;
  const CheckoutCar.typed(CarDetails this.typed) : saved = null;

  final Vehicle? saved;
  final CarDetails? typed;

  CarDetails get car => saved?.car ?? typed!;
}

/// Which car a drive-thru order goes with: the saved car the customer
/// picked, else the car they typed, else their default saved car (the first
/// when none is marked), else none.
CheckoutCar? chosenCar({required List<Vehicle> saved, int? vehicleId, CarDetails? typed}) {
  for (final vehicle in saved) {
    if (vehicle.id == vehicleId) return CheckoutCar.saved(vehicle);
  }
  if (typed != null) return CheckoutCar.typed(typed);
  if (saved.isEmpty) return null;
  return CheckoutCar.saved(
    saved.firstWhere((vehicle) => vehicle.isDefault, orElse: () => saved.first),
  );
}

/// Everything that blocks placing the order. Pure, so it is unit-tested.
List<CheckoutIssue> checkoutIssues({
  required CartState cart,
  required bool signedIn,
  required bool hasDeliveryPoint,
  Storefront? store,
  Quote? quote,
  bool hasCar = false,
  bool hasPickupTime = true,
}) {
  if (cart.isEmpty) return const [CheckoutIssue.emptyCart];
  final issues = <CheckoutIssue>[];
  if (!signedIn) issues.add(CheckoutIssue.signIn);
  // A closed branch takes no order of any kind: say that once, not that
  // each way of ordering is unavailable.
  final closed = store != null && !store.branch.isOpen;
  if (closed) issues.add(CheckoutIssue.branchClosed);
  final delivery = cart.type == OrderType.delivery;
  if (delivery && !hasDeliveryPoint) issues.add(CheckoutIssue.needsLocation);
  // The store page speaks for where the customer browses; a quote speaks for
  // the address this order goes to, so once there is one, it decides.
  final deliversHere = quote != null || store == null || store.delivery.available;
  if (!closed && delivery && hasDeliveryPoint && !deliversHere) {
    issues.add(CheckoutIssue.deliveryUnavailable);
  }
  if (!closed && cart.type == OrderType.pickup && store != null && !store.pickup.available) {
    issues.add(CheckoutIssue.pickupUnavailable);
  }
  final driveThru = cart.type == OrderType.driveThru;
  if (!closed && driveThru && store != null && !store.driveThru.available) {
    issues.add(CheckoutIssue.driveThruUnavailable);
  }
  if (driveThru && !hasCar) issues.add(CheckoutIssue.carMissing);
  if (driveThru && !hasPickupTime) issues.add(CheckoutIssue.pickupTimeMissing);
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
    this.cardAccepted = false,
    this.usePoints = false,
    this.referralCode = '',
    this.notes = '',
    this.details = const {},
    this.vehicleId,
    this.newCar,
    this.saveCar = true,
    this.start = DriveThruStart.now,
    this.pickupAt,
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

  /// Whether a card can be used, as the last quote said; cash until then.
  final bool cardAccepted;
  final bool usePoints;
  final String referralCode;
  final String notes;

  /// Street, building, floor, apartment, directions for a pinned point.
  final Map<String, String> details;

  /// The saved car picked for drive-thru; null for the car typed here or,
  /// when none was typed, the default saved car (see [chosenCar]).
  final int? vehicleId;

  /// A car typed at checkout for drive-thru.
  final CarDetails? newCar;

  /// Keep [newCar] in "My cars" for next time.
  final bool saveCar;

  /// Drive-thru "Start cooking": right away, held until the customer sets
  /// off, or in time for [pickupAt].
  final DriveThruStart start;

  /// Drive-thru "At a time I choose": the pickup time picked from the
  /// branch's offered times (UTC); kept when another start is picked, so
  /// coming back to it keeps the choice.
  final DateTime? pickupAt;

  /// "At a time I choose" is picked but no time yet.
  bool get pickupTimeMissing => start == DriveThruStart.scheduled && pickupAt == null;

  /// The live quote (C3), null until the first answer and after a refused
  /// one: an old price never stays on screen for an order that can't go.
  final Quote? quote;
  final bool quoting;
  final Object? quoteError;
  final bool placing;
  final Object? placeError;

  /// The last quote was refused because no branch delivers to the address.
  bool get outsideZone => switch (quoteError) {
    ValidationFailure(:final reason) => reason == 'outside_zone',
    _ => false,
  };

  /// Nothing to pay for: the quote failed and no other price stands.
  bool get quoteFailed => quote == null && quoteError != null;

  /// Highlight what's missing (after a first tap on "Place order").
  final bool showErrors;

  CheckoutState copyWith({
    String? idempotencyKey,
    PaymentMethod? payment,
    bool? cardAccepted,
    bool? usePoints,
    String? referralCode,
    String? notes,
    Map<String, String>? details,
    int? vehicleId,
    bool clearVehicle = false,
    CarDetails? newCar,
    bool clearNewCar = false,
    bool? saveCar,
    DriveThruStart? start,
    DateTime? pickupAt,
    Quote? quote,
    bool clearQuote = false,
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
    cardAccepted: cardAccepted ?? this.cardAccepted,
    usePoints: usePoints ?? this.usePoints,
    referralCode: referralCode ?? this.referralCode,
    notes: notes ?? this.notes,
    details: details ?? this.details,
    vehicleId: clearVehicle ? null : (vehicleId ?? this.vehicleId),
    newCar: clearNewCar ? null : (newCar ?? this.newCar),
    saveCar: saveCar ?? this.saveCar,
    start: start ?? this.start,
    pickupAt: pickupAt ?? this.pickupAt,
    quote: clearQuote ? null : (quote ?? this.quote),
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
/// rest, the drive-thru car included, lives here for the attempt.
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

  /// Drive-thru: go with this saved car.
  void selectVehicle(int id) {
    if (id == state.vehicleId) return;
    _renewAttempt();
    state = state.copyWith(vehicleId: id);
  }

  /// Drive-thru: go with the car typed here, or forget it (null, e.g. while
  /// the form is incomplete).
  void setCar(CarDetails? car) {
    _renewAttempt();
    state = car == null
        ? state.copyWith(clearNewCar: true)
        : state.copyWith(newCar: car, clearVehicle: true);
  }

  /// Drive-thru: go back to the car typed here, over a saved one.
  void useNewCar() {
    if (state.newCar == null || state.vehicleId == null) return;
    _renewAttempt();
    state = state.copyWith(clearVehicle: true);
  }

  void setSaveCar(bool save) {
    if (save == state.saveCar) return;
    _renewAttempt();
    state = state.copyWith(saveCar: save);
  }

  /// Drive-thru "Start cooking": right away, when the customer sets off, or
  /// at a pickup time (picked with [setPickupAt]).
  void setStart(DriveThruStart start) {
    if (start == state.start) return;
    _renewAttempt();
    state = state.copyWith(start: start);
  }

  /// Drive-thru "At a time I choose": pick up at [at], one of the branch's
  /// offered times. Picks that start too.
  void setPickupAt(DateTime at) {
    final utc = at.toUtc();
    if (utc == state.pickupAt && state.start == DriveThruStart.scheduled) return;
    _renewAttempt();
    state = state.copyWith(start: DriveThruStart.scheduled, pickupAt: utc);
  }

  /// The car this drive-thru order goes with, from the saved cars loaded so
  /// far (the screen keeps [vehiclesProvider] alive) and the car typed here.
  CheckoutCar? car() => chosenCar(
    saved: ref.read(vehiclesProvider).value ?? const [],
    vehicleId: state.vehicleId,
    typed: state.newCar,
  );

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
      hasCar: cart.type == OrderType.driveThru && car() != null,
      hasPickupTime: !state.pickupTimeMissing,
    );
  }

  /// Places the order (C4). Returns it on success, or null when something
  /// blocks it ([CheckoutState.showErrors] turns on) or the call failed
  /// ([CheckoutState.placeError]). A retry after a failure reuses the same
  /// idempotency key unless the order was changed in between. While the price
  /// is being worked out again nothing is placed: the one on screen is old.
  Future<CustomerOrder?> place() async {
    if (state.placing || state.quoting) return null;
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
    final chosen = cart.type == OrderType.driveThru ? car() : null;
    final saveCar = chosen?.typed != null && state.saveCar;
    final start = cart.type == OrderType.driveThru ? state.start : DriveThruStart.now;

    state = state.copyWith(placing: true, clearPlaceError: true, showErrors: true);
    try {
      final order = await ref
          .read(customerApiProvider)
          .placeOrder(
            brandId: cart.brandId!,
            type: cart.type,
            branchId: cart.branchId ?? quote.branchId,
            branchChosen: cart.branchChosen,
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
            vehicleId: chosen?.saved?.id,
            vehicle: chosen?.typed,
            saveVehicle: saveCar,
            start: start,
            pickupAt: start == DriveThruStart.scheduled ? state.pickupAt : null,
            idempotencyKey: state.idempotencyKey,
          );
      if (!ref.mounted) return order;
      _cart.clear();
      if (saveCar) ref.invalidate(vehiclesProvider);
      // A pinned point was saved with the order: the address list (and the
      // chip, which moves onto the saved address) catch up.
      if (pinned) ref.invalidate(addressesProvider);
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
        cardAccepted: state.cardAccepted,
        usePoints: state.usePoints,
        referralCode: state.referralCode,
        notes: state.notes,
        details: state.details,
        vehicleId: state.vehicleId,
        newCar: state.newCar,
        saveCar: state.saveCar,
        start: state.start,
        pickupAt: state.pickupAt,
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
            branchChosen: cart.branchChosen,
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
        cardAccepted: quote.cardAccepted,
        payment: quote.cardAccepted ? state.payment : PaymentMethod.cash,
        usePoints: state.usePoints && usable,
      );
    } on Object catch (failure) {
      if (!ref.mounted || seq != _quoteSeq) return;
      if (failure is! AppFailure) debugPrint('Checkout: quote unreadable: $failure');
      // Drop the old price with it: a fee, an arrival time and a live
      // "Place order" must not stand for an order the server refused.
      state = state.copyWith(quoting: false, quoteError: failure, clearQuote: true);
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
