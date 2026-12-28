import 'dart:async';

import 'package:core/core.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../data/data_providers.dart';
import '../data/models.dart';
import '../online/online_controller.dart';
import '../realtime/driver_event.dart';
import '../realtime/driver_feed.dart';
import '../session/session_controller.dart';
import '../trip/trip_controller.dart';

/// The time source for offer expiry. Override with a fixed clock in tests.
final offerClockProvider = Provider<DateTime Function()>((ref) => DateTime.now);

/// How often D4 is polled while online and idle (realtime and push may miss).
const offerPollInterval = Duration(seconds: 15);

/// Why an offer left the screen.
enum OfferClosure {
  /// Accepted: the trip screen takes over.
  accepted,

  /// The driver declined.
  declined,

  /// The countdown ran out.
  expired,

  /// Another driver got it.
  taken,

  /// The order was cancelled.
  cancelled;

  /// Translation key of the toast, or null when none is shown.
  String? get toastKey => switch (this) {
    OfferClosure.accepted => null,
    OfferClosure.declined => null,
    OfferClosure.expired => 'driver.offer.closed.expired',
    OfferClosure.taken => 'driver.offer.closed.taken',
    OfferClosure.cancelled => 'driver.offer.closed.cancelled',
  };

  static OfferClosure fromReason(String reason) => switch (reason) {
    'taken' => OfferClosure.taken,
    'cancelled' => OfferClosure.cancelled,
    _ => OfferClosure.expired,
  };
}

/// What the offer screen shows. One offer at a time.
@immutable
class OfferState {
  const OfferState({
    this.offer,
    this.isAccepting = false,
    this.isDeclining = false,
    this.closedId,
    this.closure,
  });

  /// The offer on screen, or null.
  final Offer? offer;
  final bool isAccepting;
  final bool isDeclining;

  /// The offer that just closed and why (for the toast and to pop the screen).
  final int? closedId;
  final OfferClosure? closure;

  bool get isShowing => offer != null;
  bool get isBusy => isAccepting || isDeclining;
}

/// Result of accepting.
sealed class AcceptResult {
  const AcceptResult();
}

final class OfferAccepted extends AcceptResult {
  const OfferAccepted(this.trip);

  final Trip trip;
}

final class OfferAcceptFailed extends AcceptResult {
  const OfferAcceptFailed(this.failure);

  final AppFailure failure;
}

/// Finds offers and holds the one on screen.
///
/// Offers arrive by realtime and push (through [driverEventsProvider]) and,
/// as a safety net, by polling `currentOffer()` every [offerPollInterval]
/// while the driver is online without a trip. The offer closes on accept,
/// decline, `offer.withdrawn`, or when its countdown runs out. Signing out, or
/// in as someone else, clears it.
class OfferController extends Notifier<OfferState> {
  Timer? _poll;
  Timer? _expiry;
  bool _polling = false;

  /// Rises with each sign-in or sign-out: an answer for the last one is dropped.
  int _session = 0;

  /// Offers that already closed: a late push or poll must not reopen them.
  final Set<int> _handled = {};

  @override
  OfferState build() {
    final driver = ref.watch(currentUserProvider.select((user) => user?.id));
    _session++;
    if (driver == null) return const OfferState();

    ref.onDispose(() {
      _poll?.cancel();
      _expiry?.cancel();
    });
    ref.listen<AsyncValue<DriverEvent>>(driverEventsProvider, (_, next) {
      if (next case AsyncData(:final value)) _onEvent(value);
    });
    ref.listen<bool>(_idleOnlineProvider, (previous, idle) => _schedulePolling(idle));
    ref.listen<int?>(
      driverProfileProvider.select((profile) => profile.value?.currentOfferId),
      (previous, id) {
        if (id != null && id != state.offer?.id && !_handled.contains(id)) {
          unawaited(pollNow());
        }
      },
    );
    unawaited(Future.microtask(() => _schedulePolling(ref.read(_idleOnlineProvider))));
    return const OfferState();
  }

  DateTime _now() => ref.read(offerClockProvider)();

  void _schedulePolling(bool idle) {
    _poll?.cancel();
    _poll = null;
    if (!ref.mounted || !idle) return;
    _poll = Timer.periodic(offerPollInterval, (_) => unawaited(pollNow()));
    unawaited(pollNow());
  }

  /// Asks the server for a pending offer (D4) unless one is already shown.
  Future<void> pollNow() async {
    if (_polling || state.isShowing || ref.read(currentUserProvider) == null) return;
    _polling = true;
    final session = _session;
    try {
      final offer = await ref.read(driverApiProvider).currentOffer();
      if (ref.mounted && session == _session && offer != null) present(offer);
    } on AppFailure catch (failure) {
      debugPrint('Offer poll failed: $failure');
    } finally {
      _polling = false;
    }
  }

  /// Shows [offer] unless another one is on screen, it already closed, or
  /// it has expired.
  void present(Offer offer) {
    if (!ref.mounted) return;
    if (state.isShowing || _handled.contains(offer.id)) return;
    final left = offer.expiresAt.difference(_now());
    if (left <= Duration.zero) {
      _handled.add(offer.id);
      return;
    }
    _expiry?.cancel();
    _expiry = Timer(left, expireIfDue);
    state = OfferState(offer: offer);
  }

  /// Closes the offer when its time is up. The countdown ring calls this at
  /// zero, and a timer backs it up.
  void expireIfDue() {
    final offer = state.offer;
    if (!ref.mounted || offer == null || state.isAccepting) return;
    if (offer.expiresAt.isAfter(_now())) {
      // Early (clock skew): re-arm for the remainder.
      _expiry?.cancel();
      _expiry = Timer(offer.expiresAt.difference(_now()), expireIfDue);
      return;
    }
    _close(offer.id, OfferClosure.expired);
  }

  /// Accepts the offer on screen (D5). Needs a connection: never queued.
  Future<AcceptResult?> accept() async {
    final offer = state.offer;
    if (offer == null || state.isBusy) return null;
    state = OfferState(offer: offer, isAccepting: true);
    final session = _session;
    final trips = ref.read(tripControllerProvider.notifier)..expectTrip(offer.tripId);
    try {
      final trip = await ref.read(driverApiProvider).acceptOffer(offer.id);
      if (!ref.mounted || session != _session) return OfferAccepted(trip);
      trips.show(trip);
      unawaited(ref.read(driverProfileProvider.notifier).refresh());
      _close(offer.id, OfferClosure.accepted);
      return OfferAccepted(trip);
    } on AppFailure catch (failure) {
      if (!ref.mounted || session != _session) return OfferAcceptFailed(failure);
      // The branch may still hand them this very trip.
      trips.expectTrip(null);
      if (failure is ConflictFailure || failure is NotFoundFailure) {
        // Expired, withdrawn or taken while the driver decided.
        _close(offer.id, OfferClosure.taken);
      } else {
        state = OfferState(offer: offer);
        if (!offer.expiresAt.isAfter(_now())) expireIfDue();
      }
      return OfferAcceptFailed(failure);
    }
  }

  /// Declines the offer on screen (D6). It closes at once; the server call
  /// is best effort (the offer expires on its own anyway).
  Future<void> decline({String? reason}) async {
    final offer = state.offer;
    if (offer == null || state.isBusy) return;
    state = OfferState(offer: offer, isDeclining: true);
    final session = _session;
    try {
      await ref.read(driverApiProvider).declineOffer(offer.id, reason: reason);
    } on AppFailure catch (failure) {
      debugPrint('Decline failed: $failure');
    }
    if (ref.mounted && session == _session) _close(offer.id, OfferClosure.declined);
  }

  /// Forgets the last closure once the screen has reacted to it.
  void acknowledgeClosure() {
    if (state.closure != null) state = OfferState(offer: state.offer);
  }

  void _close(int offerId, OfferClosure closure) {
    _handled.add(offerId);
    if (state.offer?.id != offerId) return;
    _expiry?.cancel();
    _expiry = null;
    state = OfferState(closedId: offerId, closure: closure);
  }

  void _onEvent(DriverEvent event) {
    if (event case OfferNew(:final offer)) {
      present(offer);
    } else if (event case OfferWithdrawn(:final offerId, :final reason)) {
      _close(offerId, OfferClosure.fromReason(reason));
    }
  }
}

/// Online without an active trip: the only time offers are polled.
final _idleOnlineProvider = Provider<bool>((ref) {
  final online = ref.watch(isOnlineProvider);
  final onTrip = ref.watch(tripControllerProvider.select((state) => state.trip?.isActive ?? false));
  return online && !onTrip;
});

final offerControllerProvider = NotifierProvider<OfferController, OfferState>(
  OfferController.new,
);
