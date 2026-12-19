import 'package:core/core.dart';
import 'package:flutter/foundation.dart';

import '../data/models.dart';
import 'board_columns.dart';
import 'order_timing.dart';

/// One card on the board: the order as shown (optimistic status applied)
/// plus what the card needs to tick its timer.
@immutable
class BoardEntry {
  BoardEntry({required this.order, required this.receivedAt, this.pendingSync = false})
    : skew = clockSkewOf(order, receivedAt);

  const BoardEntry._(this.order, this.receivedAt, this.pendingSync, this.skew);

  final Order order;

  /// Device time when this order JSON arrived.
  final DateTime receivedAt;

  /// The last change was made offline and waits in the action queue.
  final bool pendingSync;

  /// Device clock minus server clock for this order (see [clockSkewOf]).
  final Duration skew;

  String get code => order.code;

  BoardColumn? get column => boardColumnOf(order.status);

  /// Same entry with an optimistic status.
  BoardEntry withStatus(OrderStatus status, {required bool pendingSync}) =>
      BoardEntry._(order.withStatus(status), receivedAt, pendingSync, skew);

  @override
  String toString() => 'BoardEntry(${order.code}, ${order.status.wire}, pending: $pendingSync)';
}

/// Everything the board screen draws.
@immutable
class BoardState {
  const BoardState({
    this.entries = const [],
    this.loading = false,
    this.failure,
    this.syncedAt,
  });

  /// Open orders, sorted oldest first, optimistic changes applied.
  final List<BoardEntry> entries;

  /// The first load is running (no data yet).
  final bool loading;

  /// The last refresh failed. With [hasData] the board shows the last data
  /// and a "couldn't refresh" strip; without it, an error state.
  final AppFailure? failure;

  /// Device time of the last successful refresh. Null until the first one.
  final DateTime? syncedAt;

  bool get hasData => syncedAt != null;

  /// Entries per column (cars at the window first, then oldest first; see
  /// [compareInColumn]). Every column is present.
  Map<BoardColumn, List<BoardEntry>> get columns =>
      groupByColumn<BoardEntry>(entries, (entry) => entry.order);

  /// Orders waiting for acceptance (they ring).
  List<Order> get awaiting => [
    for (final entry in entries)
      if (entry.order.status.awaitsAcceptance) entry.order,
  ];

  BoardEntry? entryFor(String code) {
    for (final entry in entries) {
      if (entry.code == code) return entry;
    }
    return null;
  }

  BoardState copyWith({
    List<BoardEntry>? entries,
    bool? loading,
    AppFailure? failure,
    bool clearFailure = false,
    DateTime? syncedAt,
  }) => BoardState(
    entries: entries ?? this.entries,
    loading: loading ?? this.loading,
    failure: clearFailure ? null : (failure ?? this.failure),
    syncedAt: syncedAt ?? this.syncedAt,
  );
}
