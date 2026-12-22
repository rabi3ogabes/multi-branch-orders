import 'dart:async';

import 'package:core/core.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../data/data_providers.dart';
import '../session/session_controller.dart';
import 'orders_providers.dart';

/// How often an open order is re-read when no live event came in: the
/// safety net for a blocked socket or a missed push.
const orderLiveFallback = Duration(seconds: 30);

/// The fallback interval in use; tests turn it off with null.
final orderLivePollProvider = Provider<Duration?>((ref) => orderLiveFallback);

/// The event the branch, the driver and the system send on every move.
const orderStatusEvent = 'order.status_changed';

/// Which order to keep current: its id (the private channel) and its code.
typedef OrderLiveKey = ({int id, String code});

/// Keeps an open order on screen current without pulling to refresh: it
/// listens on the order's private channel (`private-order.{id}`) and
/// refreshes the order's page and the orders list on every status change,
/// re-reading every [orderLiveFallback] too. Pushes do the same while the
/// app is in the background (see `PushInbox`). Watch it while the order
/// is shown and not finished.
final orderLiveProvider = Provider.autoDispose.family<void, OrderLiveKey>((ref, key) {
  final signedIn = ref.watch(sessionControllerProvider.select((s) => s.signedIn));
  if (!signedIn) return;

  void refresh() {
    ref
      ..invalidate(orderDetailProvider(key.code))
      ..invalidate(ordersHistoryProvider);
  }

  if (ref.watch(orderLivePollProvider) case final every?) {
    final poll = Timer.periodic(every, (_) => refresh());
    ref.onDispose(poll.cancel);
  }

  // Without a socket (not configured, or failing to start) the fallback
  // re-read still keeps the order current.
  final ReverbClient client;
  try {
    client = ref.watch(realtimeProvider);
  } on Object {
    return;
  }
  final channel = 'private-order.${key.id}';
  client.connect();
  final events = client.subscribe(channel).listen((event) {
    final name = event.name.startsWith('.') ? event.name.substring(1) : event.name;
    if (name == orderStatusEvent) refresh();
  });
  ref.onDispose(() {
    unawaited(events.cancel());
    unawaited(client.unsubscribe(channel));
  });
});
