import 'dart:async';

import 'package:core/core.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../data/data_providers.dart';
import '../data/models.dart';
import '../data/restaurant_api.dart';
import '../offline/action_queue.dart';
import '../offline/action_runner.dart';
import '../offline/offline_providers.dart';
import '../offline/pending_action.dart';
import '../realtime/branch_event.dart';
import '../realtime/branch_feed.dart';
import '../session/session_controller.dart';
import 'board_columns.dart';
import 'board_scope.dart';
import 'board_state.dart';

export 'board_scope.dart';
export 'board_state.dart';

/// Loads the open orders of a branch (E2).
typedef BoardFetch = Future<Result<List<Order>>> Function(int branchId);

/// Loads the open orders of every branch the staff member works at.
typedef BoardAllFetch = Future<Result<List<Order>>> Function();

/// Moves an order to a new status, now or through the offline queue (E4).
typedef BoardStatusAction =
    Future<ActionOutcome<Order>> Function(
      String code,
      OrderStatus status, {
      String? reason,
      int? prepMinutes,
    });

/// The branch whose board is shown. Null while signed out.
final boardBranchIdProvider = Provider<int?>(
  (ref) => ref.watch(currentBranchProvider.select((branch) => branch?.id)),
);

/// E2 source. Override in tests.
final boardFetchProvider = Provider<BoardFetch>(
  (ref) => ref.watch(restaurantApiProvider).boardOrders,
);

/// "All branches" source. Override in tests.
final boardAllFetchProvider = Provider<BoardAllFetch>(
  (ref) => ref.watch(restaurantApiProvider).allBoardOrders,
);

/// E4 through the offline queue. Override in tests.
final boardStatusActionProvider = Provider<BoardStatusAction>(
  (ref) => ref.watch(actionRunnerProvider).updateOrderStatus,
);

/// The board's clock. Override in tests.
final boardClockProvider = Provider<DateTime Function()>((ref) => DateTime.now);

/// The live board for the current branch, or for every branch of the staff
/// member ([BoardScope.all]).
final boardControllerProvider = NotifierProvider<BoardController, BoardState>(
  BoardController.new,
);

enum _OverrideKind {
  /// Sent, waiting for the answer.
  inFlight,

  /// In the offline queue.
  queued,

  /// Just left the queue; kept until fresh data arrives so the card doesn't
  /// jump back for a moment.
  held,
}

class _Override {
  const _Override(this.status, this.kind, this.since);

  final OrderStatus status;
  final _OverrideKind kind;
  final DateTime since;
}

/// Holds the branch's open orders.
///
/// REST is the truth: the board loads E2 at start, on every order event
/// (debounced [eventDebounce]), on reconnect, on conflicts, on app resume
/// ([refresh] from the screen) and every [safetyPoll]. Local actions apply
/// optimistically on top of the server data and roll back on failure;
/// offline ones stay marked "pending sync" until the queue delivers them.
class BoardController extends Notifier<BoardState> {
  static const Duration eventDebounce = Duration(milliseconds: 300);
  static const Duration safetyPoll = Duration(seconds: 60);

  /// How often the board reloads while the live feed is down
  /// ([boardFallbackPollProvider]): a new order still shows within seconds.
  static const Duration fallbackPoll = Duration(seconds: 15);

  /// Server data, by code.
  final Map<String, BoardEntry> _server = {};

  /// Optimistic statuses, by code.
  final Map<String, _Override> _overrides = {};

  /// Codes updated from an action response, with the time: a fetch that
  /// started before that must not overwrite them.
  final Map<String, DateTime> _protected = {};

  Timer? _debounce;
  Timer? _poll;
  int? _branchId;
  bool _allBranches = false;
  int _fetchSeq = 0;
  Future<void>? _running;
  bool _again = false;

  DateTime _now() => ref.read(boardClockProvider)();

  @override
  BoardState build() {
    _branchId = ref.watch(boardBranchIdProvider);
    _allBranches = ref.watch(effectiveBoardScopeProvider) == BoardScope.all;
    _server.clear();
    _overrides.clear();
    _protected.clear();
    _fetchSeq++;

    ref.listen<AsyncValue<BranchEvent>>(boardEventsProvider, (_, next) {
      if (next case AsyncData(:final value)) _onBranchEvent(value);
    });
    ref.listen<AsyncValue<QueueEvent>>(actionQueueEventsProvider, (_, next) {
      if (next case AsyncData(:final value)) _onQueueEvent(value);
    });
    _onPending(ref.read(pendingActionsProvider), emit: false);
    ref.listen<List<PendingAction>>(pendingActionsProvider, (_, next) => _onPending(next));

    _poll?.cancel();
    _poll = Timer.periodic(safetyPoll, (_) => unawaited(refresh()));
    ref.onDispose(() {
      _debounce?.cancel();
      _poll?.cancel();
    });

    if (_branchId == null) return const BoardState();
    unawaited(Future<void>.microtask(refresh));
    return const BoardState(loading: true);
  }

  // --- Loading ----------------------------------------------------------------

  /// Reloads E2 now. Concurrent calls coalesce into one extra run.
  Future<void> refresh() {
    final running = _running;
    if (running != null) {
      _again = true;
      return running;
    }
    final done = Completer<void>();
    _running = done.future;
    unawaited(
      _refreshLoop().whenComplete(() {
        _running = null;
        done.complete();
      }),
    );
    return done.future;
  }

  /// Refetches after [eventDebounce]; bursts of events cost one request.
  void scheduleRefresh() {
    _debounce?.cancel();
    _debounce = Timer(eventDebounce, () => unawaited(refresh()));
  }

  Future<void> _refreshLoop() async {
    try {
      do {
        _again = false;
        await _fetchOnce();
      } while (_again && ref.mounted);
    } on Object catch (error) {
      debugPrint('Board refresh failed: $error');
    }
  }

  Future<void> _fetchOnce() async {
    final branchId = _branchId;
    if (branchId == null || !ref.mounted) return;
    final seq = _fetchSeq;
    final startedAt = _now();
    if (!state.hasData && !state.loading) state = state.copyWith(loading: true);

    final result = _allBranches
        ? await ref.read(boardAllFetchProvider)()
        : await ref.read(boardFetchProvider)(branchId);
    // Signed out, branch or scope switched, or rebuilt meanwhile: drop the answer.
    if (!ref.mounted || seq != _fetchSeq) return;

    switch (result) {
      case Success(:final value):
        _mergeServer(value, startedAt: startedAt, receivedAt: _now());
        _emit(syncedAt: _now(), clearFailure: true);
      case Failure(:final failure):
        state = state.copyWith(loading: false, failure: failure);
    }
  }

  void _mergeServer(
    List<Order> orders, {
    required DateTime startedAt,
    required DateTime receivedAt,
  }) {
    final next = <String, BoardEntry>{};
    for (final order in orders) {
      next[order.code] = BoardEntry(order: order, receivedAt: receivedAt);
    }
    // Answers to our own actions that are newer than this fetch win.
    _protected.forEach((code, at) {
      if (!at.isBefore(startedAt)) {
        final mine = _server[code];
        if (mine != null && !mine.order.status.isFinal) {
          next[code] = mine;
        } else {
          next.remove(code);
        }
      }
    });
    _protected.removeWhere((_, at) => at.isBefore(startedAt));
    _overrides.removeWhere(
      (_, o) => o.kind == _OverrideKind.held && o.since.isBefore(startedAt),
    );
    _server
      ..clear()
      ..addAll(next);
  }

  // --- Actions ----------------------------------------------------------------

  /// Moves [order] to [status] optimistically and sends it (or queues it).
  ///
  /// - [ActionDone]: the server's order replaces the card.
  /// - [ActionQueued]: the card stays moved, marked "pending sync".
  /// - [ActionFailed]: the card moves back and the board refetches. Show
  ///   `failureText(outcome.failure)`.
  Future<ActionOutcome<Order>> setStatus(
    Order order,
    OrderStatus status, {
    String? reason,
    int? prepMinutes,
  }) async {
    final code = order.code;
    final send = ref.read(boardStatusActionProvider);
    _overrides[code] = _Override(status, _OverrideKind.inFlight, _now());
    _emit();

    final ActionOutcome<Order> outcome;
    try {
      outcome = await send(code, status, reason: reason, prepMinutes: prepMinutes);
    } on Object catch (error) {
      // ActionRunner never throws; this is a last line of defence.
      if (ref.mounted) {
        _overrides.remove(code);
        _emit();
        scheduleRefresh();
      }
      return ActionFailed<Order>(UnknownFailure(error));
    }
    if (!ref.mounted) return outcome;

    switch (outcome) {
      case ActionDone(:final value):
        _overrides.remove(code);
        final now = _now();
        _server[code] = BoardEntry(order: value, receivedAt: now);
        _protected[code] = now;
        _emit();
      case ActionQueued():
        _overrides[code] = _Override(status, _OverrideKind.queued, _now());
        _emit();
      case ActionFailed():
        _overrides.remove(code);
        _emit();
        scheduleRefresh();
    }
    return outcome;
  }

  // --- Signals ----------------------------------------------------------------

  void _onBranchEvent(BranchEvent event) {
    switch (event) {
      case FeedConnected(:final isReconnect):
        // The first connection follows the initial load; reconnects may
        // have missed events.
        if (isReconnect) scheduleRefresh();
      case OrderStatusChanged() || OrderEscalated() || OrderRerouted() || CustomerCheckedIn():
        // A check-in changes the card (car on the way, at the window, lane).
        scheduleRefresh();
      case BranchStatusChanged() || MenuStockChanged() || UnknownBranchEvent():
        break;
    }
  }

  void _onQueueEvent(QueueEvent event) {
    if (event.action.kind != ActionKinds.orderStatus) return;
    final code = event.action.meta['code']?.toString();
    final status = OrderStatus.fromJson(event.action.meta['status']);
    if (code == null) return;

    switch (event) {
      case ActionSynced(:final response):
        final order = _tryDecode(response);
        if (order != null) {
          final now = _now();
          _server[code] = BoardEntry(order: order, receivedAt: now);
          _protected[code] = now;
        }
        _dropOverrideFor(code, status);
      case ActionDropped() || ActionConflicted():
        // Roll back: the server refused it.
        _dropOverrideFor(code, status);
    }
    _emit();
    scheduleRefresh();
  }

  void _dropOverrideFor(String code, OrderStatus status) {
    final current = _overrides[code];
    if (current == null) return;
    if (current.kind == _OverrideKind.held || current.status == status) {
      _overrides.remove(code);
    }
  }

  /// Mirrors the persisted queue: queued statuses survive a restart.
  void _onPending(List<PendingAction> pending, {bool emit = true}) {
    final queued = <String, OrderStatus>{};
    for (final action in pending) {
      if (action.kind != ActionKinds.orderStatus) continue;
      final code = action.meta['code']?.toString();
      if (code == null) continue;
      queued[code] = OrderStatus.fromJson(action.meta['status']);
    }
    final now = _now();
    // Left the queue: hold until fresh data or the sync event arrives.
    for (final entry in _overrides.entries.toList()) {
      if (entry.value.kind == _OverrideKind.queued && !queued.containsKey(entry.key)) {
        _overrides[entry.key] = _Override(entry.value.status, _OverrideKind.held, now);
      }
    }
    queued.forEach((code, status) {
      if (_overrides[code]?.kind == _OverrideKind.inFlight) return;
      _overrides[code] = _Override(status, _OverrideKind.queued, now);
    });
    if (emit) _emit();
  }

  static Order? _tryDecode(Object? response) {
    try {
      return response == null ? null : RestaurantApi.decodeOrder(response);
    } on Object catch (error) {
      debugPrint('Board: unreadable sync response: $error');
      return null;
    }
  }

  // --- Output -----------------------------------------------------------------

  void _emit({DateTime? syncedAt, bool clearFailure = false}) {
    if (!ref.mounted) return;
    final entries = <BoardEntry>[];
    for (final entry in _server.values) {
      final override = _overrides[entry.code];
      final visible = override == null
          ? entry
          : entry.withStatus(
              override.status,
              pendingSync: override.kind == _OverrideKind.queued,
            );
      if (boardColumnOf(visible.order.status) != null) entries.add(visible);
    }
    entries.sort((a, b) => compareOldestFirst(a.order, b.order));
    state = state.copyWith(
      entries: entries,
      loading: false,
      syncedAt: syncedAt,
      clearFailure: clearFailure,
    );
  }
}
