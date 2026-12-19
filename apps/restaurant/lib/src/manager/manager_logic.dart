/// Pure helpers for the manager views (unit-tested, no widgets).
library;

import 'package:core/core.dart';
import 'package:flutter/foundation.dart';

import '../data/models.dart';

/// Shown where a KPI has no data yet.
const String kNoValue = '—';

/// The history API refuses ranges longer than this (inclusive days).
const int kMaxHistoryDays = 92;

/// Midnight of [time]'s calendar day (device local).
DateTime dateOnly(DateTime time) => DateTime(time.year, time.month, time.day);

/// [day] shifted by [days] calendar days (safe across DST changes).
DateTime addDays(DateTime day, int days) => DateTime(day.year, day.month, day.day + days);

bool isSameDay(DateTime a, DateTime b) =>
    a.year == b.year && a.month == b.month && a.day == b.day;

/// Orders by hour for the chart: sorted, duplicates summed, and every hour
/// between the first and the last one present (missing hours become zeros).
List<KpiHour> normalizeByHour(List<KpiHour> hours) {
  final byHour = <int, KpiHour>{};
  for (final entry in hours) {
    if (entry.hour < 0 || entry.hour > 23) continue;
    final existing = byHour[entry.hour];
    byHour[entry.hour] = existing == null
        ? entry
        : KpiHour(
            hour: entry.hour,
            orders: existing.orders + entry.orders,
            revenue: existing.revenue + entry.revenue,
          );
  }
  if (byHour.isEmpty) return const [];
  final first = byHour.keys.reduce((a, b) => a < b ? a : b);
  final last = byHour.keys.reduce((a, b) => a > b ? a : b);
  return [for (var hour = first; hour <= last; hour++) byHour[hour] ?? KpiHour(hour: hour)];
}

/// The busiest hour, or null when there were no orders.
KpiHour? peakHour(List<KpiHour> hours) {
  KpiHour? peak;
  for (final entry in hours) {
    if (entry.orders > 0 && (peak == null || entry.orders > peak.orders)) peak = entry;
  }
  return peak;
}

/// One decimal at most, without a trailing `.0`: 7.94 → `7.9`, 12.0 → `12`.
String formatDecimal(double value) {
  final rounded = (value * 10).round() / 10;
  return rounded == rounded.roundToDouble()
      ? rounded.toInt().toString()
      : rounded.toStringAsFixed(1);
}

/// Late share as a number string, or null when there is nothing to measure.
String? latePercentValue(Kpis kpis) {
  final share = kpis.latePercent;
  if (share == null || kpis.orders == 0) return null;
  return formatDecimal(share.clamp(0, 100).toDouble());
}

/// Average prep minutes, or null when no order reached "ready" (the API
/// sends 0.0 then).
String? avgPrepValue(Kpis kpis) {
  final minutes = kpis.avgPrepMin;
  if (minutes == null || minutes <= 0) return null;
  return formatDecimal(minutes);
}

/// Rating out of 5, or null until ratings exist.
String? ratingValue(Kpis kpis) => kpis.rating?.toStringAsFixed(1);

/// `HH:00` for an hour of the day (digits stay Latin, as on kitchen screens).
String hourLabel(int hour) => '${hour.toString().padLeft(2, '0')}:00';

/// e.g. `restaurant.manager.type_drive_thru`. A type this build doesn't know
/// reads as pickup, as before drive-thru existed.
String orderTypeLabelKey(OrderType type) => switch (type) {
  OrderType.delivery => 'restaurant.manager.type_delivery',
  OrderType.driveThru => 'restaurant.manager.type_drive_thru',
  OrderType.pickup || OrderType.unknown => 'restaurant.manager.type_pickup',
};

/// A history date range, inclusive, in branch-local days.
@immutable
class HistoryRange {
  const HistoryRange({required this.from, required this.to});

  /// The API's default: the last 7 days including today.
  factory HistoryRange.lastWeek(DateTime now) {
    final today = dateOnly(now);
    return HistoryRange(from: addDays(today, -6), to: today);
  }

  final DateTime from;
  final DateTime to;

  int get days => (dateOnly(to).difference(dateOnly(from)).inHours / 24).round() + 1;

  /// Puts the ends in order and keeps at most [kMaxHistoryDays], counting
  /// back from [to]. [wasClamped] tells the UI to say so.
  static ({HistoryRange range, bool wasClamped}) clamp(DateTime a, DateTime b) {
    var from = dateOnly(a.isBefore(b) ? a : b);
    final to = dateOnly(a.isBefore(b) ? b : a);
    final tooLong = HistoryRange(from: from, to: to).days > kMaxHistoryDays;
    if (tooLong) from = addDays(to, -(kMaxHistoryDays - 1));
    return (range: HistoryRange(from: from, to: to), wasClamped: tooLong);
  }

  @override
  bool operator ==(Object other) =>
      other is HistoryRange && isSameDay(other.from, from) && isSameDay(other.to, to);

  @override
  int get hashCode => Object.hash(from.year, from.month, from.day, to.year, to.month, to.day);
}

/// Appends [incoming] to [existing], dropping orders already listed (new
/// orders arriving between page loads shift the pages).
List<Order> mergeHistory(List<Order> existing, List<Order> incoming) {
  final seen = <String>{for (final order in existing) order.code};
  return [
    ...existing,
    for (final order in incoming)
      if (seen.add(order.code)) order,
  ];
}

/// The order history list: filters, loaded orders and paging.
@immutable
class HistoryState {
  const HistoryState({
    required this.range,
    this.status = HistoryFilter.all,
    this.code = '',
    this.orders = const [],
    this.page = 0,
    this.hasMore = false,
    this.total = 0,
    this.isLoading = false,
    this.isLoadingMore = false,
    this.loadMoreFailed = false,
    this.failure,
  });

  final HistoryRange range;
  final HistoryFilter status;

  /// Order code prefix (`q`).
  final String code;
  final List<Order> orders;

  /// Last page loaded; 0 before the first.
  final int page;
  final bool hasMore;
  final int total;
  final bool isLoading;
  final bool isLoadingMore;
  final bool loadMoreFailed;

  /// The first page failed.
  final AppFailure? failure;

  /// Same filters, nothing loaded: what a filter change starts from.
  HistoryState restart({HistoryRange? range, HistoryFilter? status, String? code}) =>
      HistoryState(
        range: range ?? this.range,
        status: status ?? this.status,
        code: code ?? this.code,
        isLoading: true,
      );

  /// Applies page [pageNumber]: page 1 replaces the list, later pages append.
  HistoryState withPage(OrderHistoryPage result, {required int pageNumber}) => HistoryState(
    range: range,
    status: status,
    code: code,
    orders: mergeHistory(pageNumber <= 1 ? const <Order>[] : orders, result.orders),
    page: pageNumber,
    hasMore: result.hasMore,
    total: result.meta.total,
  );

  HistoryState copyWith({
    bool? isLoading,
    bool? isLoadingMore,
    bool? loadMoreFailed,
    AppFailure? failure,
  }) => HistoryState(
    range: range,
    status: status,
    code: code,
    orders: orders,
    page: page,
    hasMore: hasMore,
    total: total,
    isLoading: isLoading ?? this.isLoading,
    isLoadingMore: isLoadingMore ?? this.isLoadingMore,
    loadMoreFailed: loadMoreFailed ?? this.loadMoreFailed,
    failure: failure,
  );
}
