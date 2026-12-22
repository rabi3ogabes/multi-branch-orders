import 'package:core/core.dart';

import '../data/driver_api.dart';
import '../data/models.dart';
import 'action_queue.dart';
import 'connectivity_service.dart';
import 'pending_action.dart';

/// Result of a mutation that may have been deferred.
sealed class ActionOutcome<T> {
  const ActionOutcome();
}

/// The server applied it. [value] is what the call returned.
final class ActionDone<T> extends ActionOutcome<T> {
  const ActionDone(this.value);

  final T value;
}

/// Offline (or behind earlier queued actions): it will be sent automatically.
/// Advance the UI optimistically and show it as "will sync".
final class ActionQueued<T> extends ActionOutcome<T> {
  const ActionQueued(this.action);

  final PendingAction action;
}

/// The server refused it (validation, conflict, forbidden…). Show
/// `failure.serverMessage ?? failure.messageKey.tr()`; refetch on `ConflictFailure`.
final class ActionFailed<T> extends ActionOutcome<T> {
  const ActionFailed(this.failure);

  final AppFailure failure;
}

/// Runs a trip step now when possible, or queues it when offline.
///
/// ```dart
/// final outcome = await runner.run(
///   PendingAction.arrivedAtBranch(trip.id),
///   () => api.arrivedAtBranch(trip.id),
/// );
/// ```
///
/// - Offline, or while anything is already queued: [action] is queued and the
///   call is not made (order is preserved).
/// - Online: `call` runs. A failure that never reached the server (network,
///   timeout) queues [action]; any other failure is returned as
///   [ActionFailed].
///
/// The convenience methods below ([arrivedAtBranch]…) build the action and
/// the call together and share one idempotency key between them.
class ActionRunner {
  const ActionRunner({
    required ActionQueue queue,
    required NetworkStatusSource network,
    required DriverApi api,
  }) : _queue = queue,
       _network = network,
       _api = api;

  final ActionQueue _queue;
  final NetworkStatusSource _network;
  final DriverApi _api;

  Future<ActionOutcome<T>> run<T>(PendingAction action, Future<T> Function() call) async {
    await _queue.load();

    Future<ActionOutcome<T>> queue() async => ActionQueued<T>(await _queue.add(action));

    if (!_network.isOnline || _queue.actions.isNotEmpty) return queue();

    try {
      return ActionDone<T>(await call());
    } on AppFailure catch (failure) {
      if (classifyActionFailure(failure) == FailureHandling.retryWhenOnline) return queue();
      return ActionFailed<T>(failure);
    } on Object catch (error, stack) {
      return ActionFailed<T>(UnknownFailure(error, stack));
    }
  }

  /// D8 through the queue, [at] where the phone is.
  Future<ActionOutcome<Trip>> arrivedAtBranch(int tripId, {LocationPoint? at}) {
    final action = PendingAction.arrivedAtBranch(tripId, at: at);
    return run(
      action,
      () => _api.arrivedAtBranch(tripId, at: at, idempotencyKey: action.idempotencyKey),
    );
  }

  /// D9 through the queue.
  Future<ActionOutcome<Trip>> pickup(int tripId, List<String> orderCodes) {
    final action = PendingAction.pickup(tripId, orderCodes);
    return run(
      action,
      () => _api.pickup(tripId, orderCodes, idempotencyKey: action.idempotencyKey),
    );
  }

  /// D10 through the queue, [at] where the phone is.
  Future<ActionOutcome<Trip>> arrivedAtCustomer(String orderCode, {LocationPoint? at}) {
    final action = PendingAction.arrivedAtCustomer(orderCode, at: at);
    return run(
      action,
      () => _api.arrivedAtCustomer(orderCode, at: at, idempotencyKey: action.idempotencyKey),
    );
  }

  /// D11 with an OTP through the queue. Photo deliveries can't be queued:
  /// call `DriverApi.deliver` directly.
  Future<ActionOutcome<Trip>> deliverWithOtp(
    String orderCode, {
    required String otp,
    int? cashCollected,
  }) {
    final action = PendingAction.deliverWithOtp(
      orderCode,
      otp: otp,
      cashCollected: cashCollected,
    );
    return run(
      action,
      () => _api.deliver(
        orderCode,
        method: ProofMethod.otp,
        otp: otp,
        cashCollected: cashCollected,
        idempotencyKey: action.idempotencyKey,
      ),
    );
  }

  /// D11 handed over without a code, through the queue (where the admin
  /// turned the code off).
  Future<ActionOutcome<Trip>> deliverHanded(String orderCode, {int? cashCollected}) {
    final action = PendingAction.deliverHanded(orderCode, cashCollected: cashCollected);
    return run(
      action,
      () => _api.deliver(
        orderCode,
        method: ProofMethod.handed,
        cashCollected: cashCollected,
        idempotencyKey: action.idempotencyKey,
      ),
    );
  }

  /// D12 through the queue.
  Future<ActionOutcome<Trip>> fail(String orderCode, {required FailReason reason, String? note}) {
    final action = PendingAction.fail(orderCode, reason: reason, note: note);
    return run(
      action,
      () => _api.fail(
        orderCode,
        reason: reason,
        note: note,
        idempotencyKey: action.idempotencyKey,
      ),
    );
  }

  /// D2 through the queue.
  Future<ActionOutcome<DriverProfile>> setStatus({required bool online}) {
    final action = PendingAction.setStatus(online: online);
    return run(
      action,
      () => _api.setStatus(online: online, idempotencyKey: action.idempotencyKey),
    );
  }
}
