import 'package:core/core.dart';
import 'package:flutter/foundation.dart';

import '../data/driver_api.dart';
import '../data/json.dart';
import '../data/models.dart';

/// Kinds of queued mutation. A photo delivery is never queued: it needs a
/// connection.
abstract final class ActionKinds {
  /// D8 `POST driver/trips/{id}/arrived-branch`. Meta: `trip_id`.
  static const tripArrivedBranch = 'trip.arrived_branch';

  /// D9 `POST driver/trips/{id}/pickup`. Meta: `trip_id`, `order_codes`.
  static const tripPickup = 'trip.pickup';

  /// D10 `POST driver/orders/{code}/arrived`. Meta: `order_code`.
  static const orderArrived = 'order.arrived';

  /// D11 with an OTP. Meta: `order_code`, `cash_collected`.
  static const orderDeliverOtp = 'order.deliver_otp';

  /// D11 handed over without a code. Meta: `order_code`, `cash_collected`.
  static const orderDeliverHanded = 'order.deliver_handed';

  /// D12 `POST driver/orders/{code}/fail`. Meta: `order_code`, `reason`.
  static const orderFail = 'order.fail';

  /// D2 `POST driver/status`. Meta: `online`.
  static const driverStatus = 'driver.status';

  /// Every kind that belongs to a trip (the trip screen shows them as syncing).
  static const tripSteps = {
    tripArrivedBranch,
    tripPickup,
    orderArrived,
    orderDeliverOtp,
    orderDeliverHanded,
    orderFail,
  };
}

/// One mutation waiting to reach the server. Persisted as JSON, replayed in
/// order with the same idempotency key, so a replay can never apply twice.
///
/// Build one with the named constructors ([PendingAction.arrivedAtBranch]…)
/// and hand it to `ActionRunner.run` with the matching `DriverApi` call.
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

  /// A fresh action with its own id and idempotency key.
  factory PendingAction.create({
    required String kind,
    required String path,
    Map<String, Object?>? body,
    Map<String, Object?> meta = const {},
    String? idempotencyKey,
    DateTime? now,
  }) => PendingAction(
    id: ApiClient.newIdempotencyKey(),
    kind: kind,
    path: path,
    body: body,
    meta: meta,
    idempotencyKey: idempotencyKey ?? ApiClient.newIdempotencyKey(),
    createdAt: (now ?? DateTime.now()).toUtc(),
  );

  /// D8: arrived at the branch, with where the phone was at the tap.
  factory PendingAction.arrivedAtBranch(int tripId, {LocationPoint? at}) => PendingAction.create(
    kind: ActionKinds.tripArrivedBranch,
    path: DriverApi.arrivedBranchPath(tripId),
    body: DriverApi.arrivalBody(at),
    meta: {'trip_id': tripId},
  );

  /// D9: picked up [orderCodes].
  factory PendingAction.pickup(int tripId, List<String> orderCodes) => PendingAction.create(
    kind: ActionKinds.tripPickup,
    path: DriverApi.pickupPath(tripId),
    body: DriverApi.pickupBody(orderCodes),
    meta: {'trip_id': tripId, 'order_codes': [...orderCodes]},
  );

  /// D10: arrived at the customer of [orderCode], with where the phone was
  /// at the tap (a queued arrival is checked against that, not the replay).
  factory PendingAction.arrivedAtCustomer(String orderCode, {LocationPoint? at}) =>
      PendingAction.create(
        kind: ActionKinds.orderArrived,
        path: DriverApi.arrivedCustomerPath(orderCode),
        body: DriverApi.arrivalBody(at),
        meta: {'order_code': orderCode},
      );

  /// D11 with an OTP (and the cash collected for a cash order).
  factory PendingAction.deliverWithOtp(
    String orderCode, {
    required String otp,
    int? cashCollected,
  }) => PendingAction.create(
    kind: ActionKinds.orderDeliverOtp,
    path: DriverApi.deliverPath(orderCode),
    body: DriverApi.deliverOtpBody(otp: otp, cashCollected: cashCollected),
    meta: {'order_code': orderCode, 'cash_collected': cashCollected},
  );

  /// D11: handed over without a code.
  factory PendingAction.deliverHanded(String orderCode, {int? cashCollected}) =>
      PendingAction.create(
        kind: ActionKinds.orderDeliverHanded,
        path: DriverApi.deliverPath(orderCode),
        body: DriverApi.deliverHandedBody(cashCollected: cashCollected),
        meta: {'order_code': orderCode, 'cash_collected': cashCollected},
      );

  /// D12: failed delivery.
  factory PendingAction.fail(String orderCode, {required FailReason reason, String? note}) =>
      PendingAction.create(
        kind: ActionKinds.orderFail,
        path: DriverApi.failPath(orderCode),
        body: DriverApi.failBody(reason: reason, note: note),
        meta: {'order_code': orderCode, 'reason': reason.wire},
      );

  /// D2: online or offline.
  factory PendingAction.setStatus({required bool online}) => PendingAction.create(
    kind: ActionKinds.driverStatus,
    path: DriverApi.statusPath,
    body: DriverApi.statusBody(online: online),
    meta: {'online': online},
  );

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

  /// Local id (unique per action).
  final String id;

  /// What it does, e.g. [ActionKinds.tripPickup].
  final String kind;

  /// HTTP method. The queue sends POST only.
  final String method;

  /// API path relative to `/api/v1`, e.g. `driver/trips/55/pickup`.
  final String path;
  final Map<String, Object?>? body;

  /// What the UI needs to show it (trip id, order code…).
  final Map<String, Object?> meta;
  final String idempotencyKey;
  final DateTime createdAt;

  /// Failed sends so far.
  final int attempts;

  /// Earliest time of the next retry (backoff). Null = as soon as online.
  final DateTime? nextAttemptAt;

  /// The trip this step belongs to, when known.
  int? get tripId => optInt(meta['trip_id']);

  /// The order this step belongs to, when known.
  String? get orderCode => optText(meta['order_code']);

  bool get isTripStep => ActionKinds.tripSteps.contains(kind);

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
