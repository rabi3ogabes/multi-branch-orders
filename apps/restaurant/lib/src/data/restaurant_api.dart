import 'package:core/core.dart';

import 'json.dart';
import 'models.dart';

/// Every Phase 3 branch endpoint (see `docs/phase3-restaurant-contract.md`).
///
/// Methods never throw: they return a [Result]. Calls that change state send
/// an `Idempotency-Key`, so retries and offline replays can't apply twice.
/// For board mutations that must survive going offline, use `ActionRunner`
/// (offline/) instead of calling these directly.
class RestaurantApi {
  const RestaurantApi(this._client);

  final ApiClient _client;

  // --- Reads -----------------------------------------------------------------

  /// E1: branches the signed-in staff member works at.
  Future<Result<List<StaffBranch>>> staffBranches() => _client.get(
    'staff/branches',
    decode: (body) => [for (final b in dataList(body)) StaffBranch.fromJson(b)],
  );

  /// E2: open orders for the live board, oldest first.
  Future<Result<List<Order>>> boardOrders(int branchId) => _client.get(
    'branches/$branchId/orders',
    decode: (body) => [for (final o in dataList(body)) Order.fromJson(o)],
  );

  /// Open orders of every branch the staff member works at ("All branches"),
  /// oldest first; each carries its branch.
  Future<Result<List<Order>>> allBoardOrders() => _client.get(
    'staff/orders',
    decode: (body) => [for (final o in dataList(body)) Order.fromJson(o)],
  );

  /// E3: finished orders, newest first, 25 per page. Dates are branch-local days.
  Future<Result<OrderHistoryPage>> orderHistory(
    int branchId, {
    DateTime? from,
    DateTime? to,
    HistoryFilter status = HistoryFilter.all,
    String? query,
    int page = 1,
  }) {
    final q = query?.trim();
    return _client.get(
      'branches/$branchId/orders/history',
      query: {
        'from': ?(from == null ? null : formatApiDate(from)),
        'to': ?(to == null ? null : formatApiDate(to)),
        'status': status.wire,
        'q': ?((q == null || q.isEmpty) ? null : q),
        'page': page,
      },
      decode: (body) => OrderHistoryPage.fromJson(jsonObject(body)),
    );
  }

  /// E10: one order with items and timeline.
  Future<Result<Order>> order(String code) =>
      _client.get('orders/$code', decode: decodeOrder);

  /// E6: menu with availability for the stock screen.
  Future<Result<StockMenu>> stock(int branchId) => _client.get(
    'branches/$branchId/stock',
    decode: (body) => StockMenu.fromJson(dataObject(body)),
  );

  /// E8: KPIs for [date] (branch timezone). Defaults to today.
  Future<Result<Kpis>> kpis(int branchId, {DateTime? date}) => _client.get(
    'branches/$branchId/kpis',
    query: {'date': ?(date == null ? null : formatApiDate(date))},
    decode: (body) => Kpis.fromJson(dataObject(body)),
  );

  /// E9: shift cash summary for [date]. Defaults to today.
  Future<Result<CashSummary>> cashSummary(int branchId, {DateTime? date}) => _client.get(
    'branches/$branchId/cash-summary',
    query: {'date': ?(date == null ? null : formatApiDate(date))},
    decode: (body) => CashSummary.fromJson(dataObject(body)),
  );

  /// Online drivers the branch can hand an order to, best pick first,
  /// each with the orders they carry now.
  Future<Result<List<BranchDriver>>> branchDrivers(int branchId) => _client.get(
    'branches/$branchId/drivers',
    decode: (body) => [for (final d in dataList(body)) BranchDriver.fromJson(d)],
  );

  // --- Mutations ---------------------------------------------------------------

  /// Hands a delivery order to [driverId] by hand. Returns the updated order.
  Future<Result<Order>> assignDriver(String code, int driverId, {String? idempotencyKey}) =>
      _client.post(
        'orders/$code/driver',
        data: {'driver_id': driverId},
        idempotencyKey: idempotencyKey ?? ApiClient.newIdempotencyKey(),
        decode: decodeOrder,
      );

  /// E4: moves an order to [status]. [reason] is required for `rejected`
  /// (use [RejectReason.wire]) and `cancelled_by_branch`. [prepMinutes]
  /// (1–120) overrides the predicted prep time when accepting.
  Future<Result<Order>> updateOrderStatus(
    String code,
    OrderStatus status, {
    String? reason,
    int? prepMinutes,
    String? idempotencyKey,
  }) => _client.post(
    orderStatusPath(code),
    data: orderStatusBody(status, reason: reason, prepMinutes: prepMinutes),
    idempotencyKey: idempotencyKey ?? ApiClient.newIdempotencyKey(),
    decode: decodeOrder,
  );

  /// E5: busy / pause / close today / open. Returns the updated branch.
  /// [minutes] must be one of [BranchControl.allowedMinutes] for busy and pause.
  Future<Result<StaffBranch>> branchControl(
    int branchId,
    BranchControl action, {
    int? minutes,
    String? idempotencyKey,
  }) => _client.post(
    'branches/$branchId/controls',
    data: {'action': action.wire, 'minutes': ?(action.needsMinutes ? minutes : null)},
    idempotencyKey: idempotencyKey ?? ApiClient.newIdempotencyKey(),
    decode: (body) => StaffBranch.fromJson(dataObject(body)),
  );

  /// E7: marks a product or option (un)available. [until] only applies when
  /// [available] is false.
  Future<Result<StockToggleResult>> setStock(
    int branchId, {
    required StockItemType type,
    required int id,
    required bool available,
    StockUntil until = StockUntil.tomorrow,
    String? idempotencyKey,
  }) => _client.post(
    stockPath(branchId),
    data: stockBody(type: type, id: id, available: available, until: until),
    idempotencyKey: idempotencyKey ?? ApiClient.newIdempotencyKey(),
    decode: (body) => StockToggleResult.fromJson(dataObject(body)),
  );

  // --- Request shapes (shared with the offline queue) ----------------------------

  static String orderStatusPath(String code) => 'orders/$code/status';

  static Map<String, Object?> orderStatusBody(
    OrderStatus status, {
    String? reason,
    int? prepMinutes,
  }) => {
    'status': status.wire,
    'reason': ?reason,
    'prep_minutes': ?(status == OrderStatus.accepted ? prepMinutes : null),
  };

  static String stockPath(int branchId) => 'branches/$branchId/stock';

  static Map<String, Object?> stockBody({
    required StockItemType type,
    required int id,
    required bool available,
    StockUntil until = StockUntil.tomorrow,
  }) => {
    'type': type.wire,
    'id': id,
    'available': available,
    'until': ?(available ? null : until.wire),
  };

  /// Decodes `{"data": {order}}`.
  static Order decodeOrder(Object? body) => Order.fromJson(dataObject(body));
}
