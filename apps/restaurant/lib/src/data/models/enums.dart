/// Wire enums shared by the models. Every `fromJson` tolerates values this
/// build doesn't know yet (they map to `unknown`), so a newer backend never
/// crashes an older tablet.
library;

/// The order lifecycle, mirroring the backend's `OrderStatus` (16 values).
enum OrderStatus {
  placed('placed'),
  pendingAcceptance('pending_acceptance'),
  accepted('accepted'),
  preparing('preparing'),
  ready('ready'),
  driverAssigned('driver_assigned'),
  driverAtBranch('driver_at_branch'),
  pickedUp('picked_up'),
  onTheWay('on_the_way'),
  arrived('arrived'),
  delivered('delivered'),
  rejected('rejected'),
  cancelledByCustomer('cancelled_by_customer'),
  cancelledByBranch('cancelled_by_branch'),
  failedDelivery('failed_delivery'),
  refunded('refunded'),

  /// A status this build doesn't know.
  unknown('unknown');

  const OrderStatus(this.wire);

  /// The value the API sends and expects.
  final String wire;

  static OrderStatus fromJson(Object? value) {
    for (final status in values) {
      if (status.wire == value) return status;
    }
    return unknown;
  }

  /// Translation key for the short label, e.g. `restaurant.order_status.ready`.
  String get labelKey => 'restaurant.order_status.$wire';

  /// The order is finished, one way or another.
  bool get isFinal => const {
    delivered,
    rejected,
    cancelledByCustomer,
    cancelledByBranch,
    failedDelivery,
    refunded,
  }.contains(this);

  bool get isCancellation =>
      const {rejected, cancelledByCustomer, cancelledByBranch}.contains(this);

  /// Waiting for the kitchen to accept or reject (the alarm rings).
  bool get awaitsAcceptance => this == placed || this == pendingAcceptance;

  /// Statuses only a delivery order passes through.
  bool get isDeliveryOnly => const {
    driverAssigned,
    driverAtBranch,
    pickedUp,
    onTheWay,
    arrived,
    failedDelivery,
  }.contains(this);

  /// Counts against the kitchen's capacity.
  bool get isKitchenLoad => const {pendingAcceptance, accepted, preparing}.contains(this);
}

enum OrderType {
  delivery('delivery'),
  pickup('pickup'),

  /// Ordered ahead and handed to the customer's car at the branch.
  driveThru('drive_thru'),
  unknown('unknown');

  const OrderType(this.wire);
  final String wire;

  static OrderType fromJson(Object? value) =>
      values.firstWhere((v) => v.wire == value, orElse: () => unknown);
}

enum OrderChannel {
  app('app'),
  web('web'),
  whatsapp('whatsapp'),
  pos('pos'),
  unknown('unknown');

  const OrderChannel(this.wire);
  final String wire;

  static OrderChannel fromJson(Object? value) =>
      values.firstWhere((v) => v.wire == value, orElse: () => unknown);
}

enum PaymentMethod {
  cash('cash'),
  card('card'),
  unknown('unknown');

  const PaymentMethod(this.wire);
  final String wire;

  static PaymentMethod fromJson(Object? value) =>
      values.firstWhere((v) => v.wire == value, orElse: () => unknown);
}

/// Whether the branch takes orders right now.
enum BranchStatus {
  open('open'),
  busy('busy'),
  paused('paused'),
  closed('closed'),
  unknown('unknown');

  const BranchStatus(this.wire);
  final String wire;

  static BranchStatus fromJson(Object? value) =>
      values.firstWhere((v) => v.wire == value, orElse: () => unknown);

  /// Translation key, e.g. `restaurant.branch_status.busy`.
  String get labelKey => 'restaurant.branch_status.$wire';

  bool get acceptsOrders => this == open || this == busy;
}

/// The user's highest role at a branch (E1 `role`).
enum StaffRole {
  branchStaff('branch_staff', 0),
  branchManager('branch_manager', 1),
  brandManager('brand_manager', 2),
  companyAdmin('company_admin', 3),
  hqAdmin('hq_admin', 3),
  unknown('unknown', -1);

  const StaffRole(this.wire, this.rank);
  final String wire;

  /// Higher means more authority.
  final int rank;

  static StaffRole fromJson(Object? value) =>
      values.firstWhere((v) => v.wire == value, orElse: () => unknown);

  /// Branch manager and above: manager views and "close today".
  bool get isManager => rank >= branchManager.rank;

  String get labelKey => 'restaurant.roles.$wire';
}

/// Reasons a kitchen gives when rejecting an order (sent as `reason`).
enum RejectReason {
  outOfStock('out_of_stock'),
  tooBusy('too_busy'),
  closingSoon('closing_soon'),
  itemIssue('item_issue'),
  other('other');

  const RejectReason(this.wire);
  final String wire;

  static RejectReason? fromJson(Object? value) {
    for (final reason in values) {
      if (reason.wire == value) return reason;
    }
    return null;
  }

  String get labelKey => 'restaurant.reject_reasons.$wire';
}

/// Reasons a branch gives when it cancels an order it had accepted (sent as
/// `reason` with `cancelled_by_branch`).
enum CancelReason {
  outOfStock('out_of_stock'),
  tooBusy('too_busy'),
  closed('closed'),
  customerUnreachable('customer_unreachable'),
  other('other');

  const CancelReason(this.wire);
  final String wire;

  String get labelKey => 'restaurant.cancel_reasons.$wire';
}

/// E5 `POST /branches/{id}/controls` actions.
enum BranchControl {
  /// Adds prep time to every channel. Minutes: [allowedMinutes].
  busy('busy', [10, 20, 30]),

  /// Stops new orders for a while. Minutes: [allowedMinutes].
  pause('pause', [15, 30, 60]),

  /// Closed until the next opening. Branch managers and above only.
  closeToday('close_today', []),

  /// Back to normal: clears busy, pause and closed.
  open('open', []);

  const BranchControl(this.wire, this.allowedMinutes);
  final String wire;

  /// Valid `minutes` values. Empty when the action takes none.
  final List<int> allowedMinutes;

  bool get needsMinutes => allowedMinutes.isNotEmpty;
  bool get managerOnly => this == closeToday;
}

enum StockItemType {
  product('product'),
  option('option');

  const StockItemType(this.wire);
  final String wire;

  static StockItemType? fromJson(Object? value) {
    for (final type in values) {
      if (type.wire == value) return type;
    }
    return null;
  }
}

/// How long an item stays out of stock (E7 `until`).
enum StockUntil {
  /// Back automatically at the branch's next opening.
  tomorrow('tomorrow'),

  /// Until someone turns it back on.
  manual('manual');

  const StockUntil(this.wire);
  final String wire;
}

/// E3 history `status` filter.
enum HistoryFilter {
  all('all'),
  delivered('delivered'),
  cancelled('cancelled');

  const HistoryFilter(this.wire);
  final String wire;
}
