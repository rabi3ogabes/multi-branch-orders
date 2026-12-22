import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../board/board_controller.dart';
import '../data/models.dart';
import '../dispatch/assign_driver_sheet.dart';
import 'accept_sheet.dart';
import 'cancel_sheet.dart';
import 'order_actions.dart';
import 'prep_time.dart';
import 'reject_sheet.dart';

/// A snackbar sink that stays valid after [context] is gone.
Notify notifierFor(BuildContext context) {
  final messenger = ScaffoldMessenger.maybeOf(context);
  return (message) {
    messenger
      ?..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text(message), behavior: SnackBarBehavior.floating));
  };
}

/// Accepts in one tap with the suggested prep time (the button shows it).
/// Returns true when the order was accepted (or queued).
Future<bool> startAccept(BuildContext context, WidgetRef ref, Order order) {
  final notify = notifierFor(context);
  return ref.read(orderActionsProvider).accept(order, initialPrepMinutes(order), notify: notify);
}

/// Accept sheet → accept: for a kitchen that wants another prep time first.
Future<bool> startAcceptWithTime(BuildContext context, WidgetRef ref, Order order) async {
  final notify = notifierFor(context);
  final actions = ref.read(orderActionsProvider);
  final minutes = await showAcceptSheet(context, order);
  if (minutes == null) return false;
  return actions.accept(order, minutes, notify: notify);
}

/// Reject sheet → reject. Returns true when the order was rejected (or queued).
Future<bool> startReject(BuildContext context, WidgetRef ref, Order order) async {
  final notify = notifierFor(context);
  final actions = ref.read(orderActionsProvider);
  final reason = await showRejectSheet(context, order);
  if (reason == null) return false;
  return actions.reject(order, reason, notify: notify);
}

/// One-tap column action (start preparing, ready, handed over).
Future<bool> startAdvance(BuildContext context, WidgetRef ref, Order order, OrderStatus next) {
  final notify = notifierFor(context);
  return ref.read(orderActionsProvider).advance(order, next, notify: notify);
}

/// Cancel sheet → cancel. Returns true when the order was cancelled (or queued).
Future<bool> startCancel(BuildContext context, WidgetRef ref, Order order) async {
  final notify = notifierFor(context);
  final actions = ref.read(orderActionsProvider);
  final reason = await showCancelSheet(context, order);
  if (reason == null) return false;
  return actions.cancel(order, reason, notify: notify);
}

/// Driver picker → assign. Returns the updated order once a driver took it.
Future<Order?> startAssignDriver(BuildContext context, WidgetRef ref, Order order) async {
  final updated = await showAssignDriverSheet(context, order);
  if (updated != null) unawaited(ref.read(boardControllerProvider.notifier).refresh());
  return updated;
}
