import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../orders/orders_providers.dart';
import '../shell/app_routes.dart';
import 'marketing_push.dart';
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

/// A push for the UI: show a banner, or open [link] at once when the
/// customer tapped the notification ([opened]). Each push is a new notice,
/// even when it repeats the last one.
@immutable
sealed class PushNotice {
  const PushNotice({required this.id, required this.opened});

  final int id;
  final bool opened;

  /// Where tapping it goes (an app path).
  String get link;

  /// Server-localised; null falls back to the app's wording.
  String? get title;
  String? get body;
}

/// An `order.status` push.
final class OrderPushNotice extends PushNotice {
  const OrderPushNotice({required super.id, required this.update, required super.opened});

  final OrderStatusPush update;

  @override
  String get link => update.link;

  @override
  String? get title => update.title;

  @override
  String? get body => update.body;
}

/// A campaign or rating-request push.
final class MarketingPushNotice extends PushNotice {
  const MarketingPushNotice({required super.id, required this.push, required super.opened});

  final MarketingPush push;

  @override
  String get link => push.link;

  @override
  String? get title => push.title;

  @override
  String? get body => push.body;
}

/// Turns pushes into [PushNotice]s.
///
/// `order.status` refreshes the order it is about (its page and the
/// orders list), so what the banner says is already on screen when the
/// customer taps it. A tapped campaign or rating push records the open
/// (its `mc` token) right away.
class PushInbox extends Notifier<PushNotice?> {
  int _count = 0;

  @override
  PushNotice? build() {
    final subscription = ref.watch(pushMessageSourceProvider).messages.listen(_receive);
    ref.onDispose(() => unawaited(subscription.cancel()));
    return null;
  }

  void _receive(PushMessage message) {
    if (!ref.mounted) return;
    final update = OrderStatusPush.tryParse(message);
    if (update != null) {
      ref
        ..invalidate(orderDetailProvider(update.orderCode))
        ..invalidate(ordersHistoryProvider);
      state = OrderPushNotice(id: ++_count, update: update, opened: message.opened);
      return;
    }
    final marketing = MarketingPush.tryParse(message);
    if (marketing == null) return;
    if (message.opened) unawaited(ref.read(marketingTrackerProvider).opened(marketing.token));
    state = MarketingPushNotice(id: ++_count, push: marketing, opened: message.opened);
  }
}

final pushInboxProvider = NotifierProvider<PushInbox, PushNotice?>(PushInbox.new);
