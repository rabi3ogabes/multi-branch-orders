import 'package:flutter/foundation.dart';

import '../json.dart';
import 'order.dart';

/// Manager KPIs for one day (E8 `GET /branches/{id}/kpis`). Money in minor units.
@immutable
class Kpis {
  const Kpis({
    required this.date,
    required this.currency,
    this.orders = 0,
    this.completed = 0,
    this.cancelled = 0,
    this.revenue = 0,
    this.avgTicket = 0,
    this.avgPrepMin,
    this.latePercent,
    this.rating,
    this.byHour = const [],
  });

  factory Kpis.fromJson(Json json) => Kpis(
    date: stringOr(json['date']),
    currency: stringOr(json['currency'], 'SAR'),
    orders: intOr(json['orders']),
    completed: intOr(json['completed']),
    cancelled: intOr(json['cancelled']),
    revenue: intOr(json['revenue']),
    avgTicket: intOr(json['avg_ticket']),
    avgPrepMin: optDouble(json['avg_prep_min']),
    latePercent: optDouble(json['late_percent']),
    rating: optDouble(json['rating']),
    byHour: [for (final h in jsonList(json['by_hour'])) KpiHour.fromJson(h)],
  );

  /// `YYYY-MM-DD` in the branch's timezone.
  final String date;
  final String currency;
  final int orders;
  final int completed;
  final int cancelled;
  final int revenue;
  final int avgTicket;
  final double? avgPrepMin;

  /// Share of orders ready after the predicted time, 0–100.
  final double? latePercent;

  /// Null until ratings exist (Phase 7).
  final double? rating;
  final List<KpiHour> byHour;
}

@immutable
class KpiHour {
  const KpiHour({required this.hour, this.orders = 0, this.revenue = 0});

  factory KpiHour.fromJson(Json json) => KpiHour(
    hour: intOr(json['hour']),
    orders: intOr(json['orders']),
    revenue: intOr(json['revenue']),
  );

  /// 0–23, branch local time.
  final int hour;
  final int orders;
  final int revenue;
}

/// Shift cash summary (E9 `GET /branches/{id}/cash-summary`).
@immutable
class CashSummary {
  const CashSummary({
    required this.date,
    required this.currency,
    required this.cash,
    required this.card,
    required this.refunds,
    this.pickupCashToCollect = 0,
  });

  factory CashSummary.fromJson(Json json) => CashSummary(
    date: stringOr(json['date']),
    currency: stringOr(json['currency'], 'SAR'),
    cash: CashLine.fromJson(jsonObject(json['cash'])),
    card: CashLine.fromJson(jsonObject(json['card'])),
    refunds: CashLine.fromJson(jsonObject(json['refunds'])),
    pickupCashToCollect: intOr(json['pickup_cash_to_collect']),
  );

  final String date;
  final String currency;
  final CashLine cash;
  final CashLine card;
  final CashLine refunds;

  /// Cash still to collect at the counter for open pickup orders.
  final int pickupCashToCollect;
}

@immutable
class CashLine {
  const CashLine({this.orders = 0, this.amount = 0});

  factory CashLine.fromJson(Json json) =>
      CashLine(orders: intOr(json['orders']), amount: intOr(json['amount']));

  final int orders;
  final int amount;
}

/// One page of finished orders (E3), newest first, 25 per page.
@immutable
class OrderHistoryPage {
  const OrderHistoryPage({required this.orders, required this.meta});

  /// The full response body: `{data: [...], meta: {...}}`.
  factory OrderHistoryPage.fromJson(Json json) => OrderHistoryPage(
    orders: [for (final o in jsonList(json['data'])) Order.fromJson(o)],
    meta: PageMeta.fromJson(jsonObject(json['meta'])),
  );

  final List<Order> orders;
  final PageMeta meta;

  bool get hasMore => meta.currentPage < meta.lastPage;
}

@immutable
class PageMeta {
  const PageMeta({this.currentPage = 1, this.lastPage = 1, this.total = 0});

  factory PageMeta.fromJson(Json json) => PageMeta(
    currentPage: intOr(json['current_page'], 1),
    lastPage: intOr(json['last_page'], 1),
    total: intOr(json['total']),
  );

  final int currentPage;
  final int lastPage;
  final int total;
}
