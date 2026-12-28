import 'package:easy_localization/easy_localization.dart';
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
  OrderType.driveThru => Icons.directions_car_rounded,
  OrderType.unknown => Icons.receipt_long_rounded,
};

/// e.g. `restaurant.board.type.drive_thru`.
String typeLabelKey(OrderType type) => 'restaurant.board.type.${type.wire}';

/// The car's colour as staff read it: translated when it is one the
/// customer app offers ("White" → "أبيض"), otherwise exactly as typed.
String vehicleColorLabel(String color) {
  final typed = color.trim();
  final known = DriveThruVehicle.colorKeyOf(typed);
  if (known == null) return typed;
  final key = 'customer.drive_thru.colors.$known';
  final translated = key.tr();
  // Without translations (tests, a missing key) easy_localization echoes the key.
  return translated == key ? typed : translated;
}

/// Where the order goes, on one line and in the reader's language:
/// `Zone 66 · Street 840 · Building 25 · Floor 3 · Apartment 12`. Empty
/// parts are left out, and one that already reads as words ("Al Waab
/// Street", "Villa 7") stays as typed. Directions are not included.
String addressLine(DeliveryAddress address) => [
  _addressPart('zone', address.zone),
  _addressPart('street', address.street),
  _addressPart('building', address.building),
  _addressPart('floor', address.floor),
  _addressPart('apartment', address.apartment),
].nonNulls.join(' · ');

/// A word, not a number like `840`, `25A` or `12-B` that needs its label.
final RegExp _word = RegExp(r'\p{L}{3,}', unicode: true);

String? _addressPart(String name, String? value) {
  final text = value?.trim() ?? '';
  if (text.isEmpty) return null;
  return _word.hasMatch(text) ? text : 'restaurant.board.address.$name'.tr(args: [text]);
}

/// Colour and make, e.g. `White Land Cruiser`. Null when neither is known.
String? vehicleSummary(DriveThruVehicle vehicle) {
  final color = vehicle.color;
  final text = [
    if (color != null) vehicleColorLabel(color),
    ?vehicle.make,
  ].join(' ').trim();
  return text.isEmpty ? null : text;
}

/// Everything the window looks for on one line:
/// `White Land Cruiser · 123456 · Lane 2`. Null without any of them.
///
/// [lane] (1-based, e.g. from a check-in event) names the lane when the
/// order itself doesn't know it yet.
String? driveThruSummary(DriveThru driveThru, {int? lane}) {
  final vehicle = driveThru.vehicle;
  final laneName = switch (lane) {
    final n? when n >= 1 && n <= driveThru.lanes.length => driveThru.lanes[n - 1],
    _ => driveThru.laneLabel,
  };
  final parts = [
    if (vehicle != null) ?vehicleSummary(vehicle),
    if (vehicle != null && vehicle.plate.isNotEmpty) vehicle.plate,
    ?laneName,
  ];
  return parts.isEmpty ? null : parts.join(' · ');
}
