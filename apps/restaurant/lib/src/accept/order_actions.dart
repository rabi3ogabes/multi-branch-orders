import 'dart:async';

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import '../alarm/alarm_providers.dart';
import '../board/board_controller.dart';
import '../board/order_summary.dart';
import '../data/models.dart';
import '../offline/action_runner.dart';
import '../printing/printing.dart';
import '../session/session_controller.dart';
import '../shared/failure_text.dart';
import 'ticket_from_order.dart';

/// Shows a short message to the user (a snackbar). Captured before any
/// await so it survives the sheet or overlay that started the action.
typedef Notify = void Function(String message);

/// Accept / reject / advance an order from anywhere (card, overlay, sheet):
/// stops the alarm for it at once, moves the card optimistically, prints on
/// accept and reports problems without blocking the kitchen.
///
/// Lives in a provider so it outlives the widget that started the action.
class OrderActions {
  OrderActions(this._ref);

  final Ref _ref;

  BoardController get _board => _ref.read(boardControllerProvider.notifier);
  AlarmController get _alarm => _ref.read(alarmControllerProvider);

  /// Accepts with [prepMinutes] (1–120). Prints the auto-print documents
  /// when the accept succeeded or was queued. Returns false on failure.
  Future<bool> accept(Order order, int prepMinutes, {required Notify notify}) async {
    final alarm = _alarm;
    alarm.acknowledge(order.code);
    unawaited(AppHaptics.success());
    final outcome = await _board.setStatus(
      order,
      OrderStatus.accepted,
      prepMinutes: prepMinutes,
    );
    switch (outcome) {
      case ActionDone(:final value):
        unawaited(_printOnAccept(value, notify));
        return true;
      case ActionQueued():
        notify('restaurant.accept.queued'.tr());
        unawaited(_printOnAccept(order, notify));
        return true;
      case ActionFailed(:final failure):
        alarm.release(order.code);
        unawaited(AppHaptics.error());
        notify(failureText(failure));
        return false;
    }
  }

  /// Rejects with [reason]. Returns false on failure.
  Future<bool> reject(Order order, RejectReason reason, {required Notify notify}) async {
    final alarm = _alarm;
    alarm.acknowledge(order.code);
    unawaited(AppHaptics.warning());
    final outcome = await _board.setStatus(order, OrderStatus.rejected, reason: reason.wire);
    switch (outcome) {
      case ActionDone():
        return true;
      case ActionQueued():
        notify('restaurant.accept.queued'.tr());
        return true;
      case ActionFailed(:final failure):
        alarm.release(order.code);
        unawaited(AppHaptics.error());
        notify(failureText(failure));
        return false;
    }
  }

  /// Cancels an accepted order with [reason]. Returns false on failure.
  Future<bool> cancel(Order order, CancelReason reason, {required Notify notify}) async {
    unawaited(AppHaptics.warning());
    final outcome = await _board.setStatus(
      order,
      OrderStatus.cancelledByBranch,
      reason: reason.wire,
    );
    switch (outcome) {
      case ActionDone():
        return true;
      case ActionQueued():
        notify('restaurant.accept.queued'.tr());
        return true;
      case ActionFailed(:final failure):
        unawaited(AppHaptics.error());
        notify(failureText(failure));
        return false;
    }
  }

  /// Start preparing, ready, handed over. Returns false on failure.
  Future<bool> advance(Order order, OrderStatus next, {required Notify notify}) async {
    unawaited(AppHaptics.success());
    final outcome = await _board.setStatus(order, next);
    switch (outcome) {
      case ActionDone():
        return true;
      case ActionQueued():
        notify('restaurant.accept.queued'.tr());
        return true;
      case ActionFailed(:final failure):
        unawaited(AppHaptics.error());
        notify(failureText(failure));
        return false;
    }
  }

  /// Reprints from the order sheet and always reports the outcome.
  Future<void> reprint(
    Order order, {
    required bool kitchen,
    required bool receipt,
    required Notify notify,
  }) async {
    final outcome = await _ref
        .read(printServiceProvider)
        .printOrder(_ticket(order), kitchen: kitchen, receipt: receipt);
    if (outcome is! PrintDone) unawaited(AppHaptics.error());
    notify(outcome.messageKey.tr());
  }

  /// Prints what the printer settings print on accept, for an order the
  /// branch accepted by itself: nobody taps it, so nothing else prints it.
  Future<PrintOutcome> printAutoAccepted(Order order) =>
      _ref.read(printServiceProvider).printOnAccept(_ticket(order));

  Future<void> _printOnAccept(Order order, Notify notify) async {
    final outcome = await _ref.read(printServiceProvider).printOnAccept(_ticket(order));
    // Silent on success and when auto-print is off; failures never block.
    if (outcome is PrintFailed) notify(outcome.messageKey.tr());
  }

  TicketData _ticket(Order order) {
    // The order's own branch: on "All branches" it may not be this tablet's.
    final session = _ref.read(sessionControllerProvider);
    StaffBranch? branch = _ref.read(currentBranchProvider);
    if (session is SessionSignedIn) {
      for (final candidate in session.branches) {
        if (candidate.id == order.branchId) branch = candidate;
      }
    }
    return ticketFromOrder(
      order,
      brandName: branch?.brand.name ?? '',
      branchName: branch?.name ?? '',
      colorName: vehicleColorLabel,
    );
  }
}

final orderActionsProvider = Provider<OrderActions>(OrderActions.new);
