import 'package:core/core.dart';

import '../data/json.dart';
import '../data/models.dart';
import '../data/restaurant_api.dart';
import 'action_queue.dart';
import 'connectivity_service.dart';
import 'pending_action.dart';

/// Result of a mutation that may have been deferred.
sealed class ActionOutcome<T> {
  const ActionOutcome();
}

/// The server applied it. [value] is the decoded response.
final class ActionDone<T> extends ActionOutcome<T> {
  const ActionDone(this.value);

  final T value;
}

/// Offline (or behind earlier queued actions): it will be sent automatically.
/// Update the UI optimistically and show it as "syncing".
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

/// Runs a mutation now when possible, or queues it when offline.
///
/// Order is preserved: while anything is queued, new actions queue behind it.
/// A send that fails without reaching the server is queued with the same
/// idempotency key, so it can never apply twice.
class ActionRunner {
  const ActionRunner({
    required ApiClient client,
    required ActionQueue queue,
    required NetworkStatusSource network,
  }) : _client = client,
       _queue = queue,
       _network = network;

  final ApiClient _client;
  final ActionQueue _queue;
  final NetworkStatusSource _network;

  Future<ActionOutcome<T>> run<T>({
    required String kind,
    required String path,
    required Map<String, Object?> body,
    required FromJson<T> decode,
    Map<String, Object?> meta = const {},
    String? idempotencyKey,
  }) async {
    final key = idempotencyKey ?? ApiClient.newIdempotencyKey();
    await _queue.load();

    Future<ActionOutcome<T>> queue() async => ActionQueued<T>(
      await _queue.enqueue(kind: kind, path: path, body: body, meta: meta, idempotencyKey: key),
    );

    if (!_network.isOnline || _queue.actions.isNotEmpty) return queue();

    final result = await _client.post<T>(path, data: body, idempotencyKey: key, decode: decode);
    switch (result) {
      case Success(:final value):
        return ActionDone<T>(value);
      case Failure(:final failure):
        if (classifyActionFailure(failure) == FailureHandling.retryWhenOnline) return queue();
        return ActionFailed<T>(failure);
    }
  }

  /// E4 through the queue: accept / reject / preparing / ready / delivered / cancel.
  Future<ActionOutcome<Order>> updateOrderStatus(
    String code,
    OrderStatus status, {
    String? reason,
    int? prepMinutes,
  }) => run<Order>(
    kind: ActionKinds.orderStatus,
    path: RestaurantApi.orderStatusPath(code),
    body: RestaurantApi.orderStatusBody(status, reason: reason, prepMinutes: prepMinutes),
    meta: {'code': code, 'status': status.wire},
    decode: RestaurantApi.decodeOrder,
  );

  /// E7 through the queue.
  Future<ActionOutcome<StockToggleResult>> setStock(
    int branchId, {
    required StockItemType type,
    required int id,
    required bool available,
    StockUntil until = StockUntil.tomorrow,
  }) => run<StockToggleResult>(
    kind: ActionKinds.stockToggle,
    path: RestaurantApi.stockPath(branchId),
    body: RestaurantApi.stockBody(type: type, id: id, available: available, until: until),
    meta: {'type': type.wire, 'id': id, 'available': available},
    decode: (body) => StockToggleResult.fromJson(dataObject(body)),
  );
}
