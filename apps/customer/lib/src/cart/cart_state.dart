import 'package:flutter/foundation.dart';

import '../data/json.dart';
import '../data/models.dart';

/// The cart: lines from one brand, plus the checkout choices that belong
/// with it (order type, coupon, points). Persisted on this device.
@immutable
class CartState {
  const CartState({
    this.brandId,
    this.brandSlug,
    this.branchId,
    this.branchChosen = false,
    this.lines = const [],
    this.type = OrderType.delivery,
    this.couponCode,
    this.points = 0,
    this.brandName,
    this.currency = 'SAR',
    this.addressId,
  });

  factory CartState.fromJson(Json json) => CartState(
    brandId: optInt(json['brand_id']),
    brandSlug: optText(json['brand_slug']),
    branchId: optInt(json['branch_id']),
    branchChosen: json['branch_chosen'] == true,
    lines: [for (final line in jsonList(json['lines'])) CartLine.fromJson(line)],
    type: OrderType.parse(json['type']),
    couponCode: optText(json['coupon_code']),
    points: intOr(json['points']),
    brandName: optText(json['brand_name']),
    currency: stringOr(json['currency'], 'SAR'),
    addressId: optInt(json['address_id']),
  );

  static const empty = CartState();

  final int? brandId;
  final String? brandSlug;

  /// The branch the storefront showed (pickup and drive-thru orders go there).
  final int? branchId;

  /// The customer picked [branchId] themselves ("Change branch"): a delivery
  /// goes there too when it delivers to the address.
  final bool branchChosen;
  final List<CartLine> lines;
  final OrderType type;
  final String? couponCode;

  /// Points the customer chose to redeem (0 = none).
  final int points;
  final String? brandName;
  final String currency;

  /// Saved address picked for delivery (from a reorder or checkout).
  final int? addressId;

  bool get isEmpty => lines.isEmpty;

  bool get isNotEmpty => lines.isNotEmpty;

  /// Units across every line (the cart badge).
  int get itemCount => lines.fold(0, (sum, line) => sum + line.quantity);

  /// Minor units, before delivery and discounts.
  int get subtotal => lines.fold(0, (sum, line) => sum + line.lineTotal);

  /// How much is missing to reach [minOrder] (0 once reached).
  int shortfall(int minOrder) => subtotal >= minOrder ? 0 : minOrder - subtotal;

  /// Units of [productId] across its lines (badges on menu items).
  int quantityOf(int productId) => lines
      .where((line) => line.product.id == productId)
      .fold(0, (sum, line) => sum + line.quantity);

  CartLine? lineByKey(String key) {
    for (final line in lines) {
      if (line.key == key) return line;
    }
    return null;
  }

  /// Every line as `items` for the quote and checkout.
  List<Map<String, Object?>> get quoteItems => [for (final line in lines) line.toQuoteJson()];

  CartState copyWith({
    int? brandId,
    String? brandSlug,
    int? branchId,
    bool? branchChosen,
    List<CartLine>? lines,
    OrderType? type,
    String? couponCode,
    bool clearCoupon = false,
    int? points,
    String? brandName,
    String? currency,
    int? addressId,
    bool clearAddress = false,
  }) => CartState(
    brandId: brandId ?? this.brandId,
    brandSlug: brandSlug ?? this.brandSlug,
    branchId: branchId ?? this.branchId,
    branchChosen: branchChosen ?? this.branchChosen,
    lines: lines ?? this.lines,
    type: type ?? this.type,
    couponCode: clearCoupon ? null : (couponCode ?? this.couponCode),
    points: points ?? this.points,
    brandName: brandName ?? this.brandName,
    currency: currency ?? this.currency,
    addressId: clearAddress ? null : (addressId ?? this.addressId),
  );

  Json toJson() => {
    'brand_id': brandId,
    'brand_slug': brandSlug,
    'branch_id': branchId,
    'branch_chosen': branchChosen,
    'lines': [for (final line in lines) line.toJson()],
    'type': type.apiValue,
    'coupon_code': couponCode,
    'points': points,
    'brand_name': brandName,
    'currency': currency,
    'address_id': addressId,
  };
}
