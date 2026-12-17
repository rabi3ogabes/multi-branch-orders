import 'package:flutter/material.dart';

import '../data/models.dart';

/// `2× Classic (Cheese, Large) · 1× Fries`: what the cook reads first.
String itemsSummary(List<OrderItem> items) => items.map(itemLine).join(' · ');

/// One line: quantity, name and the chosen options, compact.
String itemLine(OrderItem item) {
  final options = item.options.map((o) => o.name).where((n) => n.isNotEmpty).toList();
  final base = '${item.quantity}× ${item.name}';
  return options.isEmpty ? base : '$base (${options.join(', ')})';
}

/// The customer's first name only (privacy, and it fits on the card).
String? customerFirstName(Order order) {
  final name = order.customer?.name?.trim();
  if (name == null || name.isEmpty) return null;
  return name.split(RegExp(r'\s+')).first;
}

IconData channelIcon(OrderChannel channel) => switch (channel) {
  OrderChannel.app => Icons.phone_iphone_rounded,
  OrderChannel.web => Icons.language_rounded,
  OrderChannel.whatsapp => Icons.chat_rounded,
  OrderChannel.pos => Icons.point_of_sale_rounded,
  OrderChannel.unknown => Icons.receipt_long_rounded,
};

/// e.g. `restaurant.board.channel.whatsapp`.
String channelLabelKey(OrderChannel channel) => 'restaurant.board.channel.${channel.wire}';

IconData typeIcon(OrderType type) => switch (type) {
  OrderType.delivery => Icons.delivery_dining_rounded,
  OrderType.pickup => Icons.shopping_bag_rounded,
  OrderType.unknown => Icons.receipt_long_rounded,
};

/// e.g. `restaurant.board.type.pickup`.
String typeLabelKey(OrderType type) => 'restaurant.board.type.${type.wire}';
