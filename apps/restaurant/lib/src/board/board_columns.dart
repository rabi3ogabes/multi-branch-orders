import '../data/models.dart';

/// The four Kanban columns of the live board, left to right (right to left
/// in Arabic).
enum BoardColumn {
  /// Waiting for the kitchen to accept or reject. The alarm rings here.
  incoming('new'),

  /// Accepted or being cooked.
  preparing('preparing'),

  /// Food is ready: pickup and drive-thru wait for the customer, delivery
  /// for a driver.
  ready('ready'),

  /// A driver has it (assigned, at the branch, or on the road).
  out('out');

  const BoardColumn(this.key);

  /// Stable id, also the translation suffix.
  final String key;

  /// e.g. `restaurant.board.columns.new`.
  String get labelKey => 'restaurant.board.columns.$key';

  /// e.g. `restaurant.board.empty.new`.
  String get emptyKey => 'restaurant.board.empty.$key';
}

/// Which column [status] belongs to, or null when the order is not on the
/// board (finished, cancelled, or a status this build doesn't know).
BoardColumn? boardColumnOf(OrderStatus status) => switch (status) {
  OrderStatus.placed || OrderStatus.pendingAcceptance => BoardColumn.incoming,
  OrderStatus.accepted || OrderStatus.preparing => BoardColumn.preparing,
  OrderStatus.ready => BoardColumn.ready,
  OrderStatus.driverAssigned ||
  OrderStatus.driverAtBranch ||
  OrderStatus.pickedUp ||
  OrderStatus.onTheWay ||
  OrderStatus.arrived => BoardColumn.out,
  OrderStatus.delivered ||
  OrderStatus.rejected ||
  OrderStatus.cancelledByCustomer ||
  OrderStatus.cancelledByBranch ||
  OrderStatus.failedDelivery ||
  OrderStatus.refunded ||
  OrderStatus.unknown => null,
};

/// Oldest first (the kitchen works the queue in order); ties by code so the
/// order is stable between refreshes.
int compareOldestFirst(Order a, Order b) {
  final byTime = a.timing.placedAt.compareTo(b.timing.placedAt);
  return byTime != 0 ? byTime : a.code.compareTo(b.code);
}

/// The order of cards inside [column]. In Preparing and Ready, drive-thru
/// cars already at the window come first (the one waiting longest on top):
/// someone has to walk that bag out now. Cars close to the branch come
/// next, nearest first: their bag should be on its way to the window.
/// Everything else is oldest first, except orders the kitchen holds, until
/// their car sets off ("start when I set off") or until their pickup time's
/// kitchen start ("at a time I choose"): nothing to cook yet, so they go
/// last. Among them, the earliest kitchen start comes first; orders whose
/// start isn't known yet (waiting for a car) follow, oldest first.
int compareInColumn(BoardColumn column, Order a, Order b) {
  if (column == BoardColumn.preparing || column == BoardColumn.ready) {
    final aHeld = a.isOnHold;
    final bHeld = b.isOnHold;
    if (aHeld != bHeld) return aHeld ? 1 : -1;
    if (aHeld && bHeld) {
      final aStart = _kitchenStart(a);
      final bStart = _kitchenStart(b);
      if (aStart != null && bStart == null) return -1;
      if (aStart == null && bStart != null) return 1;
      if (aStart != null && bStart != null) {
        final byStart = aStart.compareTo(bStart);
        if (byStart != 0) return byStart;
      }
      return compareOldestFirst(a, b);
    }
    final aArrived = a.isCarAtWindow ? a.driveThru?.arrivedAt : null;
    final bArrived = b.isCarAtWindow ? b.driveThru?.arrivedAt : null;
    if (aArrived != null && bArrived == null) return -1;
    if (aArrived == null && bArrived != null) return 1;
    if (aArrived != null && bArrived != null) {
      final byArrival = aArrived.compareTo(bArrived);
      if (byArrival != 0) return byArrival;
    } else {
      final aClose = _closeDistance(a);
      final bClose = _closeDistance(b);
      if (aClose != null && bClose == null) return -1;
      if (aClose == null && bClose != null) return 1;
      if (aClose != null && bClose != null) {
        final byDistance = aClose.compareTo(bClose);
        if (byDistance != 0) return byDistance;
      }
    }
  }
  return compareOldestFirst(a, b);
}

/// When the kitchen should start a pickup-time order that is waiting for
/// it, else null.
DateTime? _kitchenStart(Order order) =>
    order.isWaitingForPickupTime ? order.driveThru?.kitchenStartAt : null;

/// Metres to the branch of a drive-thru car that is close, else null.
int? _closeDistance(Order order) {
  final driveThru = order.driveThru;
  if (!order.isDriveThru || driveThru == null || !driveThru.isClose) return null;
  return driveThru.distanceM;
}

/// Splits [orders] into the four columns, each sorted by [compareInColumn].
/// Every column is present (empty when it has no orders); orders that are
/// not on the board are dropped.
Map<BoardColumn, List<T>> groupByColumn<T>(Iterable<T> items, Order Function(T item) orderOf) {
  final columns = {for (final column in BoardColumn.values) column: <T>[]};
  for (final item in items) {
    final column = boardColumnOf(orderOf(item).status);
    if (column != null) columns[column]!.add(item);
  }
  columns.forEach((column, list) {
    list.sort((a, b) => compareInColumn(column, orderOf(a), orderOf(b)));
  });
  return columns;
}

/// The action that moves an order to the next column (or out of the
/// board), or null when the kitchen has nothing to do (waiting for a driver,
/// or out for delivery). Acceptance goes through the accept sheet instead.
OrderStatus? nextKitchenStatus(Order order) => switch (order.status) {
  OrderStatus.accepted => OrderStatus.preparing,
  OrderStatus.preparing => OrderStatus.ready,
  // Pickup and drive-thru: the kitchen hands it over (at the counter or to
  // the car). Delivery: the driver flow takes over.
  OrderStatus.ready when order.isCollected => OrderStatus.delivered,
  _ => null,
};
