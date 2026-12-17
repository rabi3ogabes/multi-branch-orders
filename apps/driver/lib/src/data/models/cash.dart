import 'package:flutter/foundation.dart';

import '../json.dart';

/// D15 `GET /driver/cash`: cash in hand and the latest ledger rows.
@immutable
class CashSummary {
  const CashSummary({
    this.cashInHand = 0,
    this.cashLimit,
    this.currency = 'SAR',
    this.ledger = const [],
  });

  factory CashSummary.fromJson(Map<String, Object?> json) => CashSummary(
    cashInHand: intOr(json['cash_in_hand']),
    cashLimit: optInt(json['cash_limit']),
    currency: stringOr(json['currency'], 'SAR'),
    ledger: List<CashEntry>.unmodifiable([
      for (final entry in jsonList(json['ledger'])) CashEntry.fromJson(entry),
    ]),
  );

  /// Minor units.
  final int cashInHand;

  /// Minor units; null = no limit.
  final int? cashLimit;
  final String currency;

  /// Newest first, at most 50.
  final List<CashEntry> ledger;

  /// Share of the limit in use, 0–1; null without a limit.
  double? get limitUsage {
    final limit = cashLimit;
    if (limit == null || limit <= 0) return null;
    return (cashInHand / limit).clamp(0, 1).toDouble();
  }

  /// At or over the limit: no new cash orders will be offered.
  bool get overLimit {
    final limit = cashLimit;
    return limit != null && cashInHand >= limit;
  }
}

/// One cash ledger row. [amount] is signed: collected +, handed in −.
@immutable
class CashEntry {
  const CashEntry({
    required this.id,
    required this.type,
    required this.amount,
    required this.createdAt,
    this.balanceAfter = 0,
    this.orderCode,
  });

  factory CashEntry.fromJson(Map<String, Object?> json) => CashEntry(
    id: reqInt(json, 'id'),
    type: stringOr(json['type'], 'adjustment'),
    amount: intOr(json['amount']),
    balanceAfter: intOr(json['balance_after']),
    orderCode: optText(json['order_code']),
    createdAt: optDateTime(json['created_at']) ?? DateTime.now().toUtc(),
  );

  static const codCollected = 'cod_collected';
  static const handedIn = 'handed_in';
  static const adjustment = 'adjustment';

  final int id;

  /// `cod_collected`, `handed_in` or `adjustment`.
  final String type;

  /// Minor units, signed.
  final int amount;

  /// Cash in hand after this row (minor units).
  final int balanceAfter;
  final String? orderCode;
  final DateTime createdAt;
}
