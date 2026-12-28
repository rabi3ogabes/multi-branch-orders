import 'dart:async';

import 'package:core/core.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../data/data_providers.dart';
import '../data/driver_api.dart';
import '../data/models.dart';
import '../location/location_providers.dart';
import '../offline/action_queue.dart';
import '../offline/action_runner.dart';
import '../offline/offline_providers.dart';
import '../realtime/driver_event.dart';
import '../realtime/driver_feed.dart';
import '../session/session_controller.dart';

/// How often the trip is read again while the driver waits for the kitchen:
/// the one moment only the server can end, if its event and push were missed.
const kitchenPollInterval = Duration(seconds: 25);

/// Something that happened to the trip without the driver, to tell them.
enum TripNotice {
  /// The branch or HQ gave them a trip.
  assigned('driver.trip.notice.assigned'),

  /// The kitchen finished while they waited at the branch.
  foodReady('driver.trip.notice.food_ready');

  const TripNotice(this.messageKey);

  /// Translation key of the message.
  final String messageKey;
}

/// A step the driver takes on a trip.
enum TripStepKind { arrivedBranch, pickup, arrivedCustomer, delivered, failed }

/// The trip as the driver should see it right after [kind] was taken, before
/// the server confirms. Used when a step is queued offline, so the single
/// context button moves on at once. Pure: unit tested.
Trip advanceTrip(Trip trip, TripStepKind kind, {String? orderCode, DateTime? now}) {
  final at = (now ?? DateTime.now()).toUtc();

  NextAction afterStops(List<TripStop> stops) =>
      stops.any((stop) => !stop.isFinal) ? NextAction.arriveCustomer : NextAction.done;

  List<TripStop> updateStop(TripStop Function(TripStop stop) update) {
    final code = orderCode ?? trip.currentStop?.orderCode;
    return [
      for (final stop in trip.stops)
        if (stop.orderCode == code) update(stop) else stop,
    ];
  }

  switch (kind) {
    case TripStepKind.arrivedBranch:
      final allReady = trip.stops.every((stop) => stop.ready || stop.isFinal);
      return trip.copyWith(
        status: TripStatus.atBranch,
        arrivedBranchAt: at,
        nextAction: allReady ? NextAction.pickup : NextAction.waitReady,
      );
    case TripStepKind.pickup:
      final stops = [
        for (final stop in trip.stops)
          if (stop.isFinal) stop else stop.copyWith(status: 'on_the_way'),
      ];
      return trip.copyWith(
        status: TripStatus.pickedUp,
        pickedUpAt: at,
        stops: stops,
        nextAction: afterStops(stops),
      );
    case TripStepKind.arrivedCustomer:
      return trip.copyWith(
        stops: updateStop((stop) => stop.copyWith(status: 'arrived', arrivedAt: at)),
        nextAction: NextAction.deliver,
      );
    case TripStepKind.delivered:
    case TripStepKind.failed:
      final delivered = kind == TripStepKind.delivered;
      final stops = updateStop(
        (stop) => stop.copyWith(
          status: delivered ? 'delivered' : 'failed_delivery',
          deliveredAt: delivered ? at : null,
        ),
      );
      final next = afterStops(stops);
      return trip.copyWith(
        status: next == NextAction.done ? TripStatus.completed : null,
        stops: stops,
        nextAction: next,
      );
  }
}

/// How far a trip has progressed. Compares a server copy with the local,
/// optimistic one: a server copy that is behind must not undo a queued step.
int tripProgress(Trip trip) {
  final finals = trip.stops.where((stop) => stop.isFinal).length;
  return switch (trip.nextAction) {
    NextAction.arriveBranch => 0,
    NextAction.waitReady => 1,
    NextAction.pickup => 2,
    NextAction.arriveCustomer => 3 + finals * 2,
    NextAction.deliver => 4 + finals * 2,
    NextAction.done => 1000,
  };
}

/// What the trip screen shows.
@immutable
class TripState {
  const TripState({
    this.trip,
    this.isLoading = false,
    this.isBusy = false,
    this.failure,
    this.withdrawnReason,
    this.notice,
  });

  /// The active trip (server copy with any queued steps applied), or null.
  final Trip? trip;

  /// First load or refresh running.
  final bool isLoading;

  /// A step is being sent right now.
  final bool isBusy;

  /// Why the last load failed (shown only when there is no trip to show).
  final AppFailure? failure;

  /// Set when dispatch took the trip away (`trip.withdrawn`).
  final String? withdrawnReason;

  /// What the driver has not been told yet (see `tellTripNotice`).
  final TripNotice? notice;

  bool get hasTrip => trip != null;

  TripState copyWith({
    Trip? trip,
    bool clearTrip = false,
    bool? isLoading,
    bool? isBusy,
    AppFailure? failure,
    bool clearFailure = false,
    String? withdrawnReason,
    bool clearWithdrawn = false,
    TripNotice? notice,
    bool clearNotice = false,
  }) => TripState(
    trip: clearTrip ? null : (trip ?? this.trip),
    isLoading: isLoading ?? this.isLoading,
    isBusy: isBusy ?? this.isBusy,
    failure: clearFailure ? null : (failure ?? this.failure),
    withdrawnReason: clearWithdrawn ? null : (withdrawnReason ?? this.withdrawnReason),
    notice: clearNotice ? null : (notice ?? this.notice),
  );
}

/// What a step did, for the screen to react (toast, close a sheet).
sealed class StepResult {
  const StepResult();
}

/// The server applied it.
final class StepDone extends StepResult {
  const StepDone();
}

/// Offline: shown as done and synced later ("Will sync").
final class StepQueued extends StepResult {
  const StepQueued();
}

/// Refused. Show [failure].
final class StepFailed extends StepResult {
  const StepFailed(this.failure);

  final AppFailure failure;
}

/// The active trip and every step of it.
///
/// Steps go through [ActionRunner]: online they are sent at once; offline
/// they are queued and the trip advances locally ([advanceTrip]) so the
/// driver keeps working. Realtime `trip.updated` and queue syncs keep the
/// server copy current without undoing queued steps. Missed events are made
/// up for: the trip is read again when the socket or the network comes back,
/// and every [kitchenPollInterval] while waiting for the kitchen.
///
/// It belongs to the signed-in driver: signing out, or in as someone else,
/// starts it afresh.
class TripController extends Notifier<TripState> {
  Timer? _kitchenPoll;

  /// Rises with each sign-in or sign-out: an answer for the last one is dropped.
  int _session = 0;

  /// Rises whenever something newer than a running [refresh] set the trip.
  int _changes = 0;

  /// The first copy arrived: a trip that appears from now on is news.
  bool _loaded = false;

  /// The trip of the offer the driver is accepting.
  int? _expected;

  @override
  TripState build() {
    final driver = ref.watch(currentUserProvider.select((user) => user?.id));
    _session++;
    _loaded = false;
    _expected = null;
    if (driver == null) return const TripState();

    ref.onDispose(() {
      _kitchenPoll?.cancel();
      _kitchenPoll = null;
    });
    listenSelf((_, next) => _pollKitchen(next.trip?.nextAction == NextAction.waitReady));
    ref.listen<AsyncValue<DriverEvent>>(driverEventsProvider, (_, next) {
      if (next case AsyncData(:final value)) _onEvent(value);
    });
    ref.listen<AsyncValue<QueueEvent>>(actionQueueEventsProvider, (_, next) {
      if (next case AsyncData(:final value)) _onQueueEvent(value);
    });
    ref.listen<bool>(connectivityProvider, (previous, online) {
      if (online && previous == false) unawaited(refresh());
    });
    ref.listen<AsyncValue<int>>(feedConnectionsProvider, (_, next) {
      if (next case AsyncData(:final value) when value > 0) unawaited(refresh());
    });
    unawaited(Future.microtask(refresh));
    return const TripState(isLoading: true);
  }

  /// Fetches the active trip (D7).
  Future<void> refresh() async {
    if (!ref.mounted || ref.read(currentUserProvider) == null) return;
    final api = ref.read(driverApiProvider);
    final session = _session;
    bool current() => ref.mounted && session == _session;

    state = state.copyWith(isLoading: true);
    try {
      Trip? trip;
      int before;
      do {
        // Again when a step or an event changed the trip while this was on
        // its way: the answer may be older than what is on screen.
        before = _changes;
        trip = await api.currentTrip();
        if (!current()) return;
      } while (before != _changes);
      state = state.copyWith(isLoading: false, clearFailure: true);
      _adopt(trip, authoritative: true);
      _loaded = true;
    } on AppFailure catch (failure) {
      if (!current()) return;
      state = state.copyWith(isLoading: false, failure: failure);
    }
  }

  /// Shows [trip] at once, e.g. the trip an accepted offer returned (D5).
  void show(Trip trip) {
    _changes++;
    state = state.copyWith(trip: trip, clearFailure: true, clearWithdrawn: true);
  }

  /// The trip of the offer being accepted, or null when it was not: its
  /// arrival is no news to the driver.
  void expectTrip(int? tripId) => _expected = tripId;

  /// The driver has been told.
  void acknowledgeNotice() {
    if (state.notice != null) state = state.copyWith(clearNotice: true);
  }

  /// Clears a finished trip and the withdrawn notice.
  void dismiss() {
    state = const TripState();
  }

  Future<StepResult> arriveBranch() {
    final trip = state.trip;
    if (trip == null) return Future.value(const StepDone());
    return _step(
      () async => ref.read(actionRunnerProvider).arrivedAtBranch(trip.id, at: await _arrivalFix()),
      TripStepKind.arrivedBranch,
    );
  }

  Future<StepResult> pickup(List<String> orderCodes) {
    final trip = state.trip;
    if (trip == null) return Future.value(const StepDone());
    return _step(
      () => ref.read(actionRunnerProvider).pickup(trip.id, orderCodes),
      TripStepKind.pickup,
    );
  }

  Future<StepResult> arriveCustomer() {
    final stop = state.trip?.currentStop;
    if (stop == null) return Future.value(const StepDone());
    return _step(
      () async => ref
          .read(actionRunnerProvider)
          .arrivedAtCustomer(stop.orderCode, at: await _arrivalFix()),
      TripStepKind.arrivedCustomer,
      orderCode: stop.orderCode,
    );
  }

  /// Delivered with the customer's code. Queued when offline.
  Future<StepResult> deliverWithOtp(String orderCode, {required String otp, int? cashCollected}) {
    return _step(
      () => ref
          .read(actionRunnerProvider)
          .deliverWithOtp(orderCode, otp: otp, cashCollected: cashCollected),
      TripStepKind.delivered,
      orderCode: orderCode,
    );
  }

  /// Handed over without a code, where the admin turned the code off.
  Future<StepResult> deliverHanded(String orderCode, {int? cashCollected}) {
    return _step(
      () => ref.read(actionRunnerProvider).deliverHanded(orderCode, cashCollected: cashCollected),
      TripStepKind.delivered,
      orderCode: orderCode,
    );
  }

  /// Delivered with a photo. Never queued: it needs a connection.
  Future<StepResult> deliverWithPhoto(
    String orderCode, {
    required String photoPath,
    int? cashCollected,
  }) async {
    if (!ref.read(connectivityProvider)) return const StepFailed(NetworkFailure());
    final session = _session;
    state = state.copyWith(isBusy: true);
    try {
      final trip = await ref
          .read(driverApiProvider)
          .deliver(
            orderCode,
            method: ProofMethod.photo,
            photoPath: photoPath,
            cashCollected: cashCollected,
          );
      if (!ref.mounted || session != _session) return const StepDone();
      state = state.copyWith(isBusy: false);
      _changes++;
      _adopt(trip, authoritative: true);
      _afterStep();
      return const StepDone();
    } on AppFailure catch (failure) {
      if (ref.mounted && session == _session) state = state.copyWith(isBusy: false);
      return StepFailed(failure);
    }
  }

  Future<StepResult> fail(String orderCode, {required FailReason reason, String? note}) {
    return _step(
      () => ref.read(actionRunnerProvider).fail(orderCode, reason: reason, note: note),
      TripStepKind.failed,
      orderCode: orderCode,
    );
  }

  Future<StepResult> _step(
    Future<ActionOutcome<Trip>> Function() run,
    TripStepKind kind, {
    String? orderCode,
  }) async {
    if (state.isBusy) return const StepFailed(ConflictFailure());
    final session = _session;
    state = state.copyWith(isBusy: true);
    final outcome = await run();
    if (!ref.mounted || session != _session) return const StepDone();
    state = state.copyWith(isBusy: false);
    switch (outcome) {
      case ActionDone(:final value):
        _changes++;
        _adopt(value, authoritative: true);
        _afterStep();
        return const StepDone();
      case ActionQueued():
        _changes++;
        final trip = state.trip;
        if (trip != null) {
          state = state.copyWith(trip: advanceTrip(trip, kind, orderCode: orderCode));
        }
        _afterStep();
        return const StepQueued();
      case ActionFailed(:final failure):
        // Out of step with the server, or the orders to pick up changed
        // unseen: without a new copy every retry would fail the same way.
        if (failure is ConflictFailure ||
            failure is NotFoundFailure ||
            (kind == TripStepKind.pickup && failure is ValidationFailure)) {
          unawaited(refresh());
        }
        return StepFailed(failure);
    }
  }

  /// Where the phone is, for the server's arrival check. Never fails the
  /// step: without a fix the server uses the last upload.
  Future<LocationPoint?> _arrivalFix() async {
    try {
      return await ref.read(arrivalFixProvider)();
    } on Object {
      return null;
    }
  }

  /// Cash, shift totals and status change with every finished stop.
  void _afterStep() {
    final trip = state.trip;
    if (trip == null || trip.currentStop == null || trip.nextAction == NextAction.done) {
      unawaited(ref.read(driverProfileProvider.notifier).refresh());
    }
  }

  /// Takes a server copy of the trip. While steps for it are still queued, a
  /// copy that is behind the local one is ignored, so nothing jumps back.
  void _adopt(Trip? trip, {required bool authoritative}) {
    final current = state.trip;
    if (trip == null) {
      if (authoritative && !_hasQueuedSteps(current?.id)) {
        // Keep a just-completed trip on screen until the driver dismisses it.
        if (current != null && current.nextAction == NextAction.done) return;
        state = state.copyWith(clearTrip: true, clearNotice: true);
      }
      return;
    }
    if (current != null &&
        current.id == trip.id &&
        _hasQueuedSteps(trip.id) &&
        tripProgress(trip) < tripProgress(current)) {
      return;
    }
    state = state.copyWith(trip: trip, clearWithdrawn: true, notice: _noticeFor(current, trip));
  }

  /// What to tell the driver about [next] replacing [current]; null when they
  /// did it themself or already know.
  TripNotice? _noticeFor(Trip? current, Trip next) {
    if (!next.isActive) return null;
    if (current?.id != next.id) {
      return _loaded && next.id != _expected ? TripNotice.assigned : null;
    }
    return current?.nextAction == NextAction.waitReady && next.nextAction == NextAction.pickup
        ? TripNotice.foodReady
        : null;
  }

  /// Reads the trip again now and then while the driver waits for the food.
  void _pollKitchen(bool waiting) {
    if (!waiting) {
      _kitchenPoll?.cancel();
      _kitchenPoll = null;
      return;
    }
    _kitchenPoll ??= Timer.periodic(kitchenPollInterval, (_) {
      if (!state.isBusy && ref.read(connectivityProvider)) unawaited(refresh());
    });
  }

  bool _hasQueuedSteps(int? tripId) {
    if (tripId == null) return false;
    final trip = state.trip;
    final codes = {...?trip?.orderCodes};
    return ref
        .read(pendingActionsProvider)
        .any(
          (action) =>
              action.isTripStep &&
              (action.tripId == tripId || codes.contains(action.orderCode)),
        );
  }

  void _onEvent(DriverEvent event) {
    if (event case TripUpdated(:final trip)) {
      _changes++;
      _adopt(trip, authoritative: false);
    } else if (event case TripWithdrawn(:final tripId, :final reason)) {
      if (state.trip?.id == tripId) {
        _changes++;
        // Given back to them later, it is news again.
        _expected = null;
        state = TripState(withdrawnReason: reason);
        unawaited(ref.read(driverProfileProvider.notifier).refresh());
      }
    }
  }

  void _onQueueEvent(QueueEvent event) {
    if (!event.action.isTripStep) return;
    switch (event) {
      case ActionSynced(:final response):
        final trip = _decode(response);
        if (trip != null) {
          _changes++;
          _adopt(trip, authoritative: false);
        }
        if (!_hasQueuedSteps(state.trip?.id)) unawaited(refresh());
      case ActionDropped():
      case ActionConflicted():
        unawaited(refresh());
    }
  }

  static Trip? _decode(Object? response) {
    try {
      return DriverApi.decodeTrip(response);
    } on Object {
      return null;
    }
  }
}

final tripControllerProvider = NotifierProvider<TripController, TripState>(TripController.new);

/// True while a step of the active trip waits to sync (the "Will sync" chip).
final tripSyncingProvider = Provider<bool>((ref) {
  final trip = ref.watch(tripControllerProvider.select((state) => state.trip));
  if (trip == null) return false;
  final codes = trip.orderCodes.toSet();
  return ref
      .watch(pendingActionsProvider)
      .any(
        (action) =>
            action.isTripStep && (action.tripId == trip.id || codes.contains(action.orderCode)),
      );
});
