import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../orders/orders_providers.dart';
import '../shell/app_routes.dart';
import 'web_push.dart';

/// An `order.status` push: the order moved on (accepted, on its way…).
/// The title and body come localised from the server.
@immutable
class OrderStatusPush {
  const OrderStatusPush({
    required this.orderCode,
    required this.status,
    required this.link,
    this.orderId,
    this.title,
    this.body,
  });

  static const wireType = 'order.status';

  /// Reads `{type: 'order.status', order_id, order_code, status, link}`.
  /// Null for any other push. A missing or outside [link] falls back to the
  /// order's page.
  static OrderStatusPush? tryParse(PushMessage message) {
    final data = message.data;
    if (data['type']?.toString() != wireType) return null;
    final code = data['order_code']?.toString().trim() ?? '';
    if (code.isEmpty) return null;
    final title = message.title?.trim();
    final body = message.body?.trim();
    return OrderStatusPush(
      orderCode: code,
      orderId: int.tryParse(data['order_id']?.toString() ?? ''),
      status: data['status']?.toString() ?? '',
      link: appPathOrNull(data['link']?.toString()) ?? AppRoutes.orderPath(code),
      title: (title == null || title.isEmpty) ? null : title,
      body: (body == null || body.isEmpty) ? null : body,
    );
  }

  final String orderCode;
  final int? orderId;

  /// The new status, e.g. `on_the_way`.
  final String status;

  /// Where tapping it goes, e.g. `/orders/BH7K2Q`.
  final String link;
  final String? title;
  final String? body;
}

/// An order push for the UI: show a banner, or open [OrderStatusPush.link]
/// when the customer tapped the notification ([opened]). Each push is a new
/// notice, even when it repeats the last one.
@immutable
class OrderPushNotice {
  const OrderPushNotice({required this.id, required this.update, required this.opened});

  final int id;
  final OrderStatusPush update;
  final bool opened;
}

/// Turns `order.status` pushes into [OrderPushNotice]s and refreshes the
/// order they are about (its page and the orders list), so what the banner
/// says is already on screen when the customer taps it.
class OrderPushInbox extends Notifier<OrderPushNotice?> {
  int _count = 0;

  @override
  OrderPushNotice? build() {
    final subscription = ref.watch(pushMessageSourceProvider).messages.listen(_receive);
    ref.onDispose(() => unawaited(subscription.cancel()));
    return null;
  }

  void _receive(PushMessage message) {
    final update = OrderStatusPush.tryParse(message);
    if (update == null || !ref.mounted) return;
    ref
      ..invalidate(orderDetailProvider(update.orderCode))
      ..invalidate(ordersHistoryProvider);
    state = OrderPushNotice(id: ++_count, update: update, opened: message.opened);
  }
}

final orderPushInboxProvider = NotifierProvider<OrderPushInbox, OrderPushNotice?>(
  OrderPushInbox.new,
);
