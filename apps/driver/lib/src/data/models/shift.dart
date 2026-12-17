import 'package:flutter/foundation.dart';

import '../json.dart';

/// One shift in the history (D14).
@immutable
class ShiftRecord {
  const ShiftRecord({
    required this.id,
    required this.startedAt,
    this.endedAt,
    this.ordersCount = 0,
    this.distanceKm = 0,
    this.earnings = 0,
    this.cashCollected = 0,
    this.cashHandedIn = 0,
    this.reconciled = false,
  });

  factory ShiftRecord.fromJson(Map<String, Object?> json) => ShiftRecord(
    id: reqInt(json, 'id'),
    startedAt: optDateTime(json['started_at']) ?? DateTime.now().toUtc(),
    endedAt: optDateTime(json['ended_at']),
    ordersCount: intOr(json['orders_count']),
    distanceKm: doubleOr(json['distance_km']),
    earnings: intOr(json['earnings']),
    cashCollected: intOr(json['cash_collected']),
    cashHandedIn: intOr(json['cash_handed_in']),
    reconciled: boolOr(json['reconciled']),
  );

  final int id;
  final DateTime startedAt;

  /// Null while the shift is still open.
  final DateTime? endedAt;
  final int ordersCount;
  final double distanceKm;

  /// Minor units.
  final int earnings;

  /// Minor units.
  final int cashCollected;

  /// Minor units.
  final int cashHandedIn;

  /// HQ has counted the cash handed in.
  final bool reconciled;

  bool get isOpen => endedAt == null;

  /// How long the shift lasted (or has lasted so far, at [now]).
  Duration duration([DateTime? now]) =>
      (endedAt ?? (now ?? DateTime.now()).toUtc()).difference(startedAt);
}

/// A page of D14 (20 per page).
@immutable
class ShiftPage {
  const ShiftPage({
    required this.items,
    this.currentPage = 1,
    this.lastPage = 1,
    this.total = 0,
  });

  /// Reads the whole response body: `{ "data": [...], "meta": {...} }`.
  factory ShiftPage.fromJson(Map<String, Object?> json) {
    final meta = jsonObject(json['meta']);
    final items = [for (final item in dataList(json)) ShiftRecord.fromJson(item)];
    return ShiftPage(
      items: List<ShiftRecord>.unmodifiable(items),
      currentPage: intOr(meta['current_page'], 1),
      lastPage: intOr(meta['last_page'], 1),
      total: intOr(meta['total'], items.length),
    );
  }

  final List<ShiftRecord> items;
  final int currentPage;
  final int lastPage;
  final int total;

  bool get hasMore => currentPage < lastPage;
}
