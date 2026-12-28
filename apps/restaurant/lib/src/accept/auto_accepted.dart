import 'dart:async';
import 'dart:convert';

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/widgets.dart' show AppLifecycleState, WidgetsBinding;
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../board/board_controller.dart';
import '../data/data_providers.dart';
import '../data/key_value_store.dart';
import '../data/models.dart';
import '../drive_thru/arrival_alerts.dart' show arrivalChimeProvider;
import '../printing/printing.dart';
import 'order_actions.dart';

/// Orders the branch accepted by itself, for the UI: either just in, or
/// ([printError] set) not printed.
@immutable
class AutoAcceptNotice {
  const AutoAcceptNotice({required this.id, required this.codes, this.printError});

  /// Grows with every notice, so each one is new for listeners.
  final int id;
  final List<String> codes;

  /// Translation key of why the ticket of the order in [codes] didn't print.
  final String? printError;
}

/// Prints what the printer settings print on accept. Override in tests.
final autoAcceptPrintProvider = Provider<Future<PrintOutcome> Function(Order order)>(
  (ref) => ref.watch(orderActionsProvider).printAutoAccepted,
);

/// Whether the app is on screen. Override in tests.
final appInFrontProvider = Provider<bool Function()>(
  (ref) => () {
    final state = WidgetsBinding.instance.lifecycleState;
    return state == null || state == AppLifecycleState.resumed;
  },
);

/// Whether nobody at the branch had to accept [order]: it went straight to
/// the kitchen, without ever waiting for acceptance.
bool wasAutoAccepted(Order order) {
  final statuses = {for (final entry in order.timeline) entry.status};
  return statuses.contains(OrderStatus.accepted) &&
      !statuses.contains(OrderStatus.pendingAcceptance);
}

/// Tells the kitchen about orders the branch accepted by itself: they never
/// ring, so without this they would only appear on the board.
///
/// Each new one chimes once, shows a notice and prints its kitchen ticket
/// when auto-print is on. An order that staff accept with a tap waited for
/// acceptance first, so it is never one of these (its tap prints it).
///
/// Every order is handled once per device: the codes are remembered across a
/// restart, and written down before printing. On the first board of a branch
/// this device has never worked at, everything already there counts as known.
/// Orders that came while the app was closed print when it opens, without a
/// chime (their push chimed), unless they are older than [printWindow].
class AutoAcceptAlerts extends Notifier<AutoAcceptNotice?> {
  static const Duration printWindow = Duration(minutes: 30);

  /// How many codes a device remembers. Far more than a branch has on its
  /// board at once; the oldest are forgotten first.
  static const int _memory = 200;

  /// Codes already handled, oldest first. Null until the memory is read, or
  /// when this device has none for the branch yet.
  Set<String>? _known;
  bool _restored = false;
  bool _firstBoard = true;
  int _run = 0;
  int _count = 0;

  static String _key(int branchId) => '${StoreKeys.autoAccepted}.$branchId';

  @override
  AutoAcceptNotice? build() {
    final branchId = ref.watch(boardBranchIdProvider);
    final run = ++_run;
    _known = null;
    _restored = false;
    _firstBoard = true;
    if (branchId == null) return null;
    ref.listen<BoardState>(boardControllerProvider, (_, board) => _check(branchId, run, board));
    unawaited(_restore(branchId, run));
    return null;
  }

  bool _isCurrent(int run) => ref.mounted && run == _run;

  Future<void> _restore(int branchId, int run) async {
    Set<String>? known;
    try {
      final stored = await ref.read(keyValueStoreProvider).read(_key(branchId));
      if (stored != null) {
        known = {for (final code in jsonDecode(stored) as List<Object?>) '$code'};
      }
    } on Object catch (error) {
      debugPrint('Auto-accepted orders: memory unreadable: $error');
    }
    if (!_isCurrent(run)) return;
    _known = known;
    _restored = true;
    _check(branchId, run, ref.read(boardControllerProvider));
  }

  void _check(int branchId, int run, BoardState board) {
    if (!_restored || !board.hasData || !_isCurrent(run)) return;
    final firstBoard = _firstBoard;
    _firstBoard = false;

    final memory = _known;
    final known = memory ?? <String>{};
    final fresh = [
      // "All branches" shows other kitchens' orders too: they print there.
      for (final entry in board.entries)
        if (entry.order.branchId == branchId &&
            wasAutoAccepted(entry.order) &&
            !known.contains(entry.code))
          entry,
    ];
    if (memory != null && fresh.isEmpty) return;

    known.addAll([for (final entry in fresh) entry.code]);
    while (known.length > _memory) {
      known.remove(known.first);
    }
    _known = known;
    final saved = _save(branchId, known);
    // Nothing to compare with: these orders were here before this device.
    if (memory == null) return;

    final now = ref.read(boardClockProvider)();
    final orders = [
      for (final entry in fresh)
        if (_isForTheKitchen(entry, now)) entry.order,
    ];
    if (orders.isEmpty) return;
    if (!firstBoard && ref.read(appInFrontProvider)()) {
      unawaited(ref.read(arrivalChimeProvider).play());
    }
    state = AutoAcceptNotice(id: ++_count, codes: [for (final order in orders) order.code]);
    unawaited(_print(orders, run, after: saved));
  }

  static bool _isForTheKitchen(BoardEntry entry, DateTime now) {
    final order = entry.order;
    final cooking = order.status == OrderStatus.accepted || order.status == OrderStatus.preparing;
    final acceptedAt = (order.timing.acceptedAt ?? order.timing.placedAt).add(entry.skew);
    return cooking && now.difference(acceptedAt) < printWindow;
  }

  Future<void> _print(List<Order> orders, int run, {required Future<void> after}) async {
    final printTicket = ref.read(autoAcceptPrintProvider);
    await after;
    for (final order in orders) {
      final outcome = await printTicket(order);
      if (outcome is PrintFailed && _isCurrent(run)) {
        state = AutoAcceptNotice(
          id: ++_count,
          codes: [order.code],
          printError: outcome.messageKey,
        );
      }
    }
  }

  Future<void> _save(int branchId, Set<String> known) async {
    try {
      await ref.read(keyValueStoreProvider).write(_key(branchId), jsonEncode(known.toList()));
    } on Object catch (error) {
      debugPrint('Auto-accepted orders: memory not saved: $error');
    }
  }
}

final autoAcceptAlertsProvider = NotifierProvider<AutoAcceptAlerts, AutoAcceptNotice?>(
  AutoAcceptAlerts.new,
);

/// What the notice says: "New order #K7Q4MZ · accepted automatically", how
/// many came in at once, or which ticket didn't print.
String autoAcceptText(AutoAcceptNotice notice) {
  final codes = notice.codes;
  final error = notice.printError;
  if (error != null) return '#${codes.first} · ${error.tr()}';
  return codes.length == 1
      ? 'restaurant.accept.auto_one'.tr(args: [codes.first])
      : 'restaurant.accept.auto_many'.tr(args: ['${codes.length}']);
}
