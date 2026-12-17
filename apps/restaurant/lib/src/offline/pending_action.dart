import 'package:flutter/foundation.dart';

import '../data/json.dart';

/// Kinds of queued mutation. Feature code may add its own strings.
abstract final class ActionKinds {
  /// `POST orders/{code}/status`. Meta: `code`, `status`.
  static const orderStatus = 'order.status';

  /// `POST branches/{id}/stock`. Meta: `type`, `id`, `available`.
  static const stockToggle = 'stock.toggle';
}

/// One mutation waiting to reach the server. Persisted as JSON, replayed in
/// order with the same idempotency key, so a replay can never apply twice.
@immutable
class PendingAction {
  const PendingAction({
    required this.id,
    required this.kind,
    required this.path,
    required this.idempotencyKey,
    required this.createdAt,
    this.method = 'POST',
    this.body,
    this.meta = const {},
    this.attempts = 0,
    this.nextAttemptAt,
  });

  factory PendingAction.fromJson(Json json) => PendingAction(
    id: reqString(json, 'id'),
    kind: reqString(json, 'kind'),
    method: stringOr(json['method'], 'POST'),
    path: reqString(json, 'path'),
    body: jsonObjectOrNull(json['body']),
    meta: jsonObject(json['meta']),
    idempotencyKey: reqString(json, 'idempotency_key'),
    createdAt:
        optDateTime(json['created_at']) ?? DateTime.fromMillisecondsSinceEpoch(0, isUtc: true),
    attempts: intOr(json['attempts']),
    nextAttemptAt: optDateTime(json['next_attempt_at']),
  );

  /// Local id (the idempotency key's twin; unique per action).
  final String id;

  /// What it does, e.g. [ActionKinds.orderStatus].
  final String kind;

  /// HTTP method. The queue sends POST only today.
  final String method;

  /// API path relative to `/api/v1`, e.g. `orders/K7Q4MZ/status`.
  final String path;
  final Map<String, Object?>? body;

  /// What the UI needs to show it (e.g. the order code and target status).
  final Map<String, Object?> meta;
  final String idempotencyKey;
  final DateTime createdAt;

  /// Failed sends so far.
  final int attempts;

  /// Earliest time of the next retry (backoff). Null = as soon as online.
  final DateTime? nextAttemptAt;

  PendingAction retryLater({required int attempts, required DateTime? nextAttemptAt}) =>
      PendingAction(
        id: id,
        kind: kind,
        method: method,
        path: path,
        body: body,
        meta: meta,
        idempotencyKey: idempotencyKey,
        createdAt: createdAt,
        attempts: attempts,
        nextAttemptAt: nextAttemptAt,
      );

  Json toJson() => {
    'id': id,
    'kind': kind,
    'method': method,
    'path': path,
    'body': body,
    'meta': meta,
    'idempotency_key': idempotencyKey,
    'created_at': createdAt.toUtc().toIso8601String(),
    'attempts': attempts,
    'next_attempt_at': nextAttemptAt?.toUtc().toIso8601String(),
  };

  @override
  String toString() => 'PendingAction($kind $path, attempts: $attempts)';
}
