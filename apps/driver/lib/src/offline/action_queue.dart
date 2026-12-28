import 'dart:async';
import 'dart:convert';
import 'dart:math' as math;

import 'package:core/core.dart';
import 'package:flutter/foundation.dart';

import '../data/json.dart';
import '../data/key_value_store.dart';
import 'connectivity_service.dart';
import 'pending_action.dart';

/// Sends one queued action. The app uses [ApiActionTransport]; tests fake it.
abstract interface class ActionTransport {
  Future<Result<Object?>> send(PendingAction action);
}

class ApiActionTransport implements ActionTransport {
  const ApiActionTransport(this._client);

  final ApiClient _client;

  @override
  Future<Result<Object?>> send(PendingAction action) => _client.post<Object?>(
    action.path,
    data: action.body,
    idempotencyKey: action.idempotencyKey,
    decode: (body) => body,
  );
}

/// What the queue does with a failed send.
enum FailureHandling {
  /// The server wasn't reached (offline, timeout). Kept, never dropped.
  retryWhenOnline,

  /// 5xx, 408, 429: kept and retried with backoff. A trip step never gives
  /// up; anything else is dropped after `maxServerAttempts`.
  retryWithBackoff,

  /// 409: someone else changed it first. Dropped; the screen must refetch.
  conflict,

  /// Any other 4xx (422, 403, 404…): it will never succeed. Dropped and surfaced.
  drop,
}

FailureHandling classifyActionFailure(AppFailure failure) => switch (failure) {
  NetworkFailure() || TimeoutFailure() || CancelledFailure() => FailureHandling.retryWhenOnline,
  RateLimitedFailure() || ServerFailure() => FailureHandling.retryWithBackoff,
  ConflictFailure() => FailureHandling.conflict,
  // ErrorMapper reports statuses it has no type for (like 408) this way.
  UnknownFailure(:final error) when '$error'.startsWith('Unexpected HTTP 408') =>
    FailureHandling.retryWithBackoff,
  _ => FailureHandling.drop,
};

/// Something happened to a queued action. Listen via `actionQueueEventsProvider`.
sealed class QueueEvent {
  const QueueEvent(this.action);

  final PendingAction action;
}

/// The server accepted it. [response] is the decoded JSON body.
final class ActionSynced extends QueueEvent {
  const ActionSynced(super.action, this.response);

  final Object? response;
}

/// It can never succeed (validation, forbidden, gone), or a status change met
/// too many server errors.
/// Tell the user: [failure] carries the server's localised message.
final class ActionDropped extends QueueEvent {
  const ActionDropped(super.action, this.failure);

  final AppFailure failure;
}

/// 409: the trip or order moved on while this waited. Dropped. This is the
/// "refresh needed" signal: refetch the trip.
final class ActionConflicted extends QueueEvent {
  const ActionConflicted(super.action, this.failure);

  final AppFailure failure;
}

typedef TimerFactory = Timer Function(Duration delay, void Function() callback);

/// Persisted FIFO of mutations made while offline (or while earlier ones are
/// still waiting).
///
/// - Replays strictly in order (head-of-line), so "arrived at branch" always
///   reaches the server before "picked up" for the same trip.
/// - Each action keeps its idempotency key for its whole life.
/// - Retries use exponential backoff ([backoffFor]); going back online
///   retries at once.
/// - Drops on 4xx except 408/429 (emits [ActionDropped]); 409 emits
///   [ActionConflicted]. A trip step is never dropped because the server is
///   down or busy: a delivery the driver made must reach it in the end.
/// - Survives restarts (JSON in [KeyValueStore]).
class ActionQueue {
  ActionQueue({
    required KeyValueStore store,
    required ActionTransport transport,
    required NetworkStatusSource network,
    DateTime Function()? clock,
    TimerFactory? timer,
    this.baseDelay = const Duration(seconds: 2),
    this.maxDelay = const Duration(minutes: 2),
    this.maxServerAttempts = 6,
  }) : _store = store,
       _transport = transport,
       _network = network,
       _now = clock ?? DateTime.now,
       _timer = timer ?? Timer.new;

  final KeyValueStore _store;
  final ActionTransport _transport;
  final NetworkStatusSource _network;
  final DateTime Function() _now;
  final TimerFactory _timer;

  /// First retry delay; doubles each attempt.
  final Duration baseDelay;

  /// Backoff cap.
  final Duration maxDelay;

  /// Failed sends after which a 5xx/408/429 drops an action that is not a trip
  /// step (going online or offline: later it would no longer be meant).
  final int maxServerAttempts;

  final ValueNotifier<List<PendingAction>> _pending = ValueNotifier<List<PendingAction>>(const []);
  final StreamController<QueueEvent> _events = StreamController<QueueEvent>.broadcast();
  StreamSubscription<bool>? _networkSub;
  Timer? _retryTimer;
  Future<void>? _loading;
  Future<void>? _inFlight;
  bool _runAgain = false;
  bool _ignoreBackoffNext = false;
  bool _disposed = false;

  /// Waiting actions, oldest first.
  ValueListenable<List<PendingAction>> get pending => _pending;

  List<PendingAction> get actions => _pending.value;

  Stream<QueueEvent> get events => _events.stream;

  /// Restores the persisted queue and starts listening for connectivity.
  /// Idempotent; every other method awaits it.
  Future<void> load() => _loading ??= _load();

  /// Adds a mutation at the end of the queue and tries to send right away.
  Future<PendingAction> enqueue({
    required String kind,
    required String path,
    Map<String, Object?>? body,
    Map<String, Object?> meta = const {},
    String? idempotencyKey,
  }) => add(
    PendingAction.create(
      kind: kind,
      path: path,
      body: body,
      meta: meta,
      idempotencyKey: idempotencyKey,
      now: _now(),
    ),
  );

  /// Adds a ready-made [action] (see the `PendingAction` constructors) at the
  /// end of the queue and tries to send right away. Its idempotency key is
  /// kept for its whole life.
  Future<PendingAction> add(PendingAction action) async {
    await load();
    _pending.value = [..._pending.value, action];
    await _persist();
    unawaited(replay());
    return action;
  }

  /// Sends what is due, in order. With [ignoreBackoff] the head is retried
  /// now even if its backoff hasn't elapsed (used when the network returns).
  ///
  /// Calls made while a replay runs join it: the returned future completes
  /// when the queue has done everything it can for now.
  Future<void> replay({bool ignoreBackoff = false}) {
    if (_disposed) return Future<void>.value();
    _ignoreBackoffNext = _ignoreBackoffNext || ignoreBackoff;
    final running = _inFlight;
    if (running != null) {
      _runAgain = true;
      return running;
    }
    final run = _run();
    _inFlight = run;
    return run;
  }

  Future<void> _run() async {
    try {
      do {
        _runAgain = false;
        final ignore = _ignoreBackoffNext;
        _ignoreBackoffNext = false;
        await _drain(ignoreBackoff: ignore);
      } while (_runAgain && !_disposed);
    } finally {
      _inFlight = null;
    }
  }

  /// Removes one action without sending it (e.g. the user discards it).
  Future<void> discard(String id) => _remove(id);

  /// Empties the queue (sign-out).
  Future<void> clear() async {
    _retryTimer?.cancel();
    _retryTimer = null;
    _pending.value = const [];
    try {
      await _store.delete(StoreKeys.actionQueue);
    } on Object catch (error) {
      debugPrint('ActionQueue: could not clear: $error');
    }
  }

  /// Delay before retry number [attempts] (1-based): base · 2^(attempts−1), capped.
  Duration backoffFor(int attempts) {
    final exponent = math.min(math.max(attempts - 1, 0), 16);
    final ms = baseDelay.inMilliseconds * math.pow(2, exponent).toInt();
    return Duration(milliseconds: math.min(ms, maxDelay.inMilliseconds));
  }

  Future<void> dispose() async {
    _disposed = true;
    _retryTimer?.cancel();
    await _networkSub?.cancel();
    await _events.close();
    // [_pending] is left undisposed on purpose: listeners may still detach later.
  }

  // ---------------------------------------------------------------------------

  Future<void> _load() async {
    _networkSub = _network.changes.listen((online) {
      if (online) unawaited(replay(ignoreBackoff: true));
    });
    final restored = _decode(await _readSafely());
    if (restored.isNotEmpty) {
      _pending.value = [...restored, ..._pending.value];
    }
    unawaited(replay());
  }

  Future<String?> _readSafely() async {
    try {
      return await _store.read(StoreKeys.actionQueue);
    } on Object catch (error) {
      debugPrint('ActionQueue: could not read: $error');
      return null;
    }
  }

  Future<void> _drain({required bool ignoreBackoff}) async {
    _retryTimer?.cancel();
    _retryTimer = null;
    var ignore = ignoreBackoff;

    while (!_disposed && _pending.value.isNotEmpty) {
      // Offline: the connectivity listener resumes the queue.
      if (!_network.isOnline) return;

      final action = _pending.value.first;
      final due = action.nextAttemptAt;
      final now = _now();
      if (!ignore && due != null && due.isAfter(now)) {
        _scheduleRetry(due.difference(now));
        return;
      }
      ignore = false;

      final result = await _transport.send(action);
      if (_disposed) return;

      switch (result) {
        case Success(:final value):
          await _remove(action.id);
          _emit(ActionSynced(action, value));
        case Failure(:final failure):
          final keepGoing = await _onFailure(action, failure);
          if (!keepGoing) return;
      }
    }
  }

  /// Returns whether the next action may be sent now.
  Future<bool> _onFailure(PendingAction action, AppFailure failure) async {
    final handling = classifyActionFailure(failure);
    final exhausted =
        handling == FailureHandling.retryWithBackoff &&
        !action.isTripStep &&
        action.attempts + 1 >= maxServerAttempts;

    if (handling == FailureHandling.conflict) {
      await _remove(action.id);
      _emit(ActionConflicted(action, failure));
      return true;
    }
    if (handling == FailureHandling.drop || exhausted) {
      await _remove(action.id);
      _emit(ActionDropped(action, failure));
      return true;
    }

    final attempts = action.attempts + 1;
    var delay = backoffFor(attempts);
    final retryAfter = failure is RateLimitedFailure ? failure.retryAfter : null;
    if (retryAfter != null && retryAfter > delay) delay = retryAfter;

    final updated = action.retryLater(attempts: attempts, nextAttemptAt: _now().add(delay));
    _pending.value = [
      for (final a in _pending.value) a.id == action.id ? updated : a,
    ];
    await _persist();
    _scheduleRetry(delay);
    return false;
  }

  void _scheduleRetry(Duration delay) {
    _retryTimer?.cancel();
    _retryTimer = _timer(delay, () => unawaited(replay()));
  }

  Future<void> _remove(String id) async {
    _pending.value = [
      for (final a in _pending.value)
        if (a.id != id) a,
    ];
    await _persist();
  }

  void _emit(QueueEvent event) {
    if (!_events.isClosed) _events.add(event);
  }

  Future<void> _persist() async {
    try {
      final encoded = jsonEncode([for (final a in _pending.value) a.toJson()]);
      await _store.write(StoreKeys.actionQueue, encoded);
    } on Object catch (error) {
      debugPrint('ActionQueue: could not persist: $error');
    }
  }

  static List<PendingAction> _decode(String? raw) {
    if (raw == null || raw.isEmpty) return const [];
    final Object? decoded;
    try {
      decoded = jsonDecode(raw);
    } on FormatException {
      return const [];
    }
    final restored = <PendingAction>[];
    for (final item in jsonList(decoded)) {
      try {
        restored.add(PendingAction.fromJson(item));
      } on Object {
        // Skip a corrupt entry rather than lose the whole queue.
      }
    }
    return restored;
  }
}
