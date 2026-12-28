import 'package:flutter/foundation.dart';

import '../json.dart';
import 'rating.dart';
import 'vehicle.dart';

/// How the order reaches the customer.
enum OrderType {
  delivery('delivery'),
  pickup('pickup'),

  /// Collected like pickup, but at the drive-thru window in the car.
  driveThru('drive_thru');

  const OrderType(this.apiValue);

  /// The value the API sends and expects.
  final String apiValue;

  /// Collected at the branch (pickup or drive-thru): no address, no driver,
  /// no delivery fee.
  bool get isCollected => this != delivery;

  /// A missing value reads as [delivery] (older carts and payloads). A value
  /// this app doesn't know yet reads as [pickup]: it is safer to show an
  /// order as collected at the branch than to invent a delivery for it.
  static OrderType parse(Object? value) => switch (value) {
    null || 'delivery' => delivery,
    'drive_thru' => driveThru,
    _ => pickup,
  };
}

/// How the customer pays.
enum PaymentMethod {
  cash,
  card;

  String get apiValue => name;

  static PaymentMethod parse(Object? value) => value == 'card' ? card : cash;
}

/// A customer's order (`GET /orders/{code}`, C5).
@immutable
class CustomerOrder {
  const CustomerOrder({
    required this.code,
    required this.status,
    required this.statusLabel,
    required this.isFinal,
    required this.canCancel,
    required this.canRate,
    required this.type,
    required this.total,
    required this.subtotal,
    required this.deliveryFee,
    required this.discount,
    required this.currency,
    required this.paymentMethod,
    required this.placedAt,
    required this.brandName,
    required this.branchName,
    this.trackingUrl,
    this.deliveryCode,
    this.promisedAt,
    this.etaMin,
    this.brandId,
    this.items = const [],
    this.timeline = const [],
    this.driver,
    this.rating,
    this.pointsEarned = 0,
    this.pointsRedeemed = 0,
    this.id,
    this.brandSlug,
    this.brandLogoUrl,
    this.branchId,
    this.branchPhone,
    this.branchLat,
    this.branchLng,
    this.destLat,
    this.destLng,
    this.deliveryAddress,
    this.notes,
    this.deliveredAt,
    this.driveThru,
  });

  factory CustomerOrder.fromJson(Json json) {
    final money = jsonObject(json['money']);
    final payment = jsonObject(json['payment']);
    final timing = jsonObject(json['timing']);
    final brand = jsonObject(json['brand']);
    final branch = jsonObject(json['branch']);
    final branchLocation = jsonObject(branch['location']);
    final delivery = jsonObjectOrNull(json['delivery']);
    final destination = jsonObject(delivery?['location']);
    final driver = jsonObjectOrNull(json['driver']);
    final rating = jsonObjectOrNull(json['rating']);
    final driveThru = jsonObjectOrNull(json['drive_thru']);

    return CustomerOrder(
      id: optInt(json['id']),
      code: reqString(json, 'code'),
      status: stringOr(json['status']),
      statusLabel: stringOr(json['status_label'], stringOr(json['status'])),
      isFinal: boolOr(json['is_final']),
      canCancel: boolOr(json['can_cancel']),
      canRate: boolOr(json['can_rate']),
      type: OrderType.parse(json['type']),
      total: intOr(money['total']),
      subtotal: intOr(money['subtotal']),
      deliveryFee: intOr(money['delivery_fee']),
      discount: intOr(money['discount']),
      currency: stringOr(money['currency'], 'SAR'),
      paymentMethod: stringOr(payment['method'] ?? json['payment_method'], 'cash'),
      trackingUrl: optText(json['tracking_url']),
      deliveryCode: optText(delivery?['code'] ?? json['delivery_code']),
      placedAt: optDateTime(timing['placed_at'] ?? json['created_at']) ?? DateTime.now().toUtc(),
      promisedAt: optDateTime(timing['promised_at']),
      deliveredAt: optDateTime(timing['delivered_at']),
      etaMin: optInt(timing['eta_min']),
      brandName: stringOr(brand['name'] ?? json['brand_name']),
      brandId: optInt(brand['id'] ?? json['brand_id']),
      brandSlug: optText(brand['slug'] ?? json['brand_slug']),
      brandLogoUrl: optText(brand['logo_url']),
      branchId: optInt(branch['id'] ?? json['branch_id']),
      branchName: stringOr(branch['name'] ?? json['branch_name']),
      branchPhone: optText(branch['phone']),
      branchLat: optDouble(branchLocation['lat']),
      branchLng: optDouble(branchLocation['lng']),
      destLat: optDouble(destination['lat']),
      destLng: optDouble(destination['lng']),
      deliveryAddress: OrderAddress.parse(delivery?['address']),
      items: [for (final item in jsonList(json['items'])) OrderItemLine.fromJson(item)],
      timeline: [for (final entry in jsonList(json['timeline'])) TimelineEntry.fromJson(entry)],
      driver: driver == null ? null : DriverInfo.fromJson(driver),
      rating: rating == null ? null : OrderRating.fromJson(rating),
      pointsEarned: intOr(json['points_earned']),
      pointsRedeemed: intOr(json['points_redeemed']),
      notes: optText(json['notes']),
      driveThru: driveThru == null ? null : DriveThruInfo.fromJson(driveThru),
    );
  }

  final String code;

  /// API status, e.g. `on_the_way`.
  final String status;

  /// Localised by the server.
  final String statusLabel;
  final bool isFinal;
  final bool canCancel;
  final bool canRate;
  final OrderType type;

  /// Minor units.
  final int total;
  final int subtotal;
  final int deliveryFee;
  final int discount;
  final String currency;

  /// `cash` or `card`.
  final String paymentMethod;

  /// `{APP_URL}/t/{code}?k={token}`: the public tracking link.
  final String? trackingUrl;

  /// What the customer reads to the driver (delivery only, until final).
  final String? deliveryCode;
  final DateTime placedAt;
  final DateTime? promisedAt;
  final int? etaMin;
  final String brandName;
  final int? brandId;
  final String branchName;
  final List<OrderItemLine> items;
  final List<TimelineEntry> timeline;

  /// From `driver_assigned` until the order is final, otherwise null.
  final DriverInfo? driver;
  final OrderRating? rating;

  /// 0 until delivered.
  final int pointsEarned;
  final int pointsRedeemed;

  final int? id;
  final String? brandSlug;
  final String? brandLogoUrl;
  final int? branchId;
  final String? branchPhone;
  final double? branchLat;
  final double? branchLng;
  final double? destLat;
  final double? destLng;
  final OrderAddress? deliveryAddress;
  final String? notes;
  final DateTime? deliveredAt;

  /// The car, the lane and the check-ins of a drive-thru order; null for
  /// other types.
  final DriveThruInfo? driveThru;

  int get itemsCount => items.fold(0, (sum, item) => sum + item.quantity);

  bool get isDelivered => status == 'delivered';

  /// The tracking token (`k`) from [trackingUrl], or null.
  String? get trackingToken {
    final url = trackingUrl;
    if (url == null) return null;
    return Uri.tryParse(url)?.queryParameters['k'];
  }

  /// The in-app tracking route for this order (`/t/{code}?k={token}`), or
  /// null when the server sent no tracking link.
  String? get trackingPath {
    final token = trackingToken;
    if (token == null || token.isEmpty) return null;
    return Uri(path: '/t/$code', queryParameters: {'k': token}).toString();
  }
}

@immutable
class OrderItemLine {
  const OrderItemLine({
    required this.productId,
    required this.name,
    required this.quantity,
    required this.lineTotal,
    this.options = const [],
    this.unitPrice,
    this.notes,
  });

  factory OrderItemLine.fromJson(Json json) => OrderItemLine(
    productId: intOr(json['product_id']),
    name: stringOr(json['name']),
    quantity: intOr(json['quantity'], 1),
    lineTotal: intOr(json['line_total']),
    unitPrice: optInt(json['unit_price']),
    notes: optText(json['notes']),
    options: [
      for (final option in jsonValues(json['options']))
        if (option is String)
          option
        else if (option is Map<String, Object?>)
          stringOr(option['name']),
    ],
  );

  final int productId;
  final String name;
  final int quantity;
  final int lineTotal;

  /// Option names, e.g. `["Large", "Extra cheese"]`.
  final List<String> options;
  final int? unitPrice;
  final String? notes;
}

@immutable
class TimelineEntry {
  const TimelineEntry({required this.status, required this.label, required this.at});

  factory TimelineEntry.fromJson(Json json) => TimelineEntry(
    status: stringOr(json['status']),
    label: stringOr(json['label'], stringOr(json['status'])),
    at: optDateTime(json['at']) ?? DateTime.fromMillisecondsSinceEpoch(0, isUtc: true),
  );

  final String status;
  final String label;
  final DateTime at;
}

/// The driver bringing the order, with their last known position.
@immutable
class DriverInfo {
  const DriverInfo({
    required this.name,
    this.phone,
    this.vehicle,
    this.rating,
    this.lat,
    this.lng,
    this.updatedAt,
  });

  factory DriverInfo.fromJson(Json json) {
    final location = jsonObject(json['location']);
    return DriverInfo(
      name: stringOr(json['name']),
      phone: optText(json['phone']),
      vehicle: optText(json['vehicle']),
      rating: optDouble(json['rating']),
      lat: optDouble(location['lat'] ?? json['lat']),
      lng: optDouble(location['lng'] ?? json['lng']),
      updatedAt: optDateTime(location['updated_at'] ?? json['updated_at']),
    );
  }

  final String name;
  final String? phone;

  /// `motorbike`, `car`, `bicycle`…
  final String? vehicle;
  final double? rating;
  final double? lat;
  final double? lng;
  final DateTime? updatedAt;

  bool get hasLocation => lat != null && lng != null;

  DriverInfo withLocation(double lat, double lng, DateTime at) => DriverInfo(
    name: name,
    phone: phone,
    vehicle: vehicle,
    rating: rating,
    lat: lat,
    lng: lng,
    updatedAt: at,
  );
}

/// The cart rebuilt from a past order against today's menu (C6).
@immutable
class ReorderDraft {
  const ReorderDraft({
    required this.brandId,
    required this.brandSlug,
    required this.branchId,
    required this.type,
    required this.items,
    required this.unavailable,
    this.addressId,
  });

  factory ReorderDraft.fromJson(Json json) {
    final brand = jsonObject(json['brand']);
    return ReorderDraft(
      brandId: intOr(brand['id'], intOr(json['brand_id'])),
      brandSlug: stringOr(brand['slug'] ?? json['brand_slug']),
      branchId: intOr(json['branch_id']),
      type: OrderType.parse(json['type']),
      addressId: optInt(json['address_id']),
      items: [for (final item in jsonList(json['items'])) ReorderItem.fromJson(item)],
      unavailable: [for (final item in jsonList(json['unavailable'])) UnavailableItem.fromJson(item)],
    );
  }

  final int brandId;
  final String brandSlug;
  final int branchId;
  final OrderType type;
  final int? addressId;
  final List<ReorderItem> items;
  final List<UnavailableItem> unavailable;
}

@immutable
class ReorderItem {
  const ReorderItem({
    required this.productId,
    required this.quantity,
    this.optionIds = const [],
    this.notes,
  });

  factory ReorderItem.fromJson(Json json) => ReorderItem(
    productId: intOr(json['product_id']),
    quantity: intOr(json['quantity'], 1),
    optionIds: [
      for (final id in jsonValues(json['option_ids']))
        if (optInt(id) case final int value) value,
    ],
    notes: optText(json['notes']),
  );

  final int productId;
  final int quantity;
  final List<int> optionIds;
  final String? notes;
}

/// A past item that can't be ordered again as it was.
@immutable
class UnavailableItem {
  const UnavailableItem({required this.name, required this.reason});

  factory UnavailableItem.fromJson(Json json) =>
      UnavailableItem(name: stringOr(json['name']), reason: stringOr(json['reason'], 'removed'));

  final String name;

  /// `sold_out`, `removed` or `option_removed`.
  final String reason;
}

/// Where a delivery order goes, as it was when the order was placed.
@immutable
class OrderAddress {
  const OrderAddress({
    this.label,
    this.zone,
    this.street,
    this.building,
    this.floor,
    this.apartment,
    this.directions,
  });

  /// The server sends the address's fields; one written as a line of text
  /// is its label. Null when nothing is known.
  static OrderAddress? parse(Object? value) {
    if (value is String) {
      final label = optText(value);
      return label == null ? null : OrderAddress(label: label);
    }
    final json = jsonObjectOrNull(value);
    if (json == null) return null;
    final address = OrderAddress(
      label: optText(json['label']),
      zone: optText(json['zone']),
      street: optText(json['street']),
      building: optText(json['building']),
      floor: optText(json['floor']),
      apartment: optText(json['apartment']),
      directions: optText(json['directions']),
    );
    return address._isEmpty ? null : address;
  }

  final String? label;
  final String? zone;
  final String? street;
  final String? building;
  final String? floor;
  final String? apartment;
  final String? directions;

  /// Whether it carries any of the blue plate's three numbers.
  bool get hasPlate => zone != null || street != null || building != null;

  bool get _isEmpty =>
      label == null && !hasPlate && floor == null && apartment == null && directions == null;
}
