import 'package:flutter/foundation.dart';

import '../json.dart';
import 'menu.dart';

/// One line of the cart: a product with its chosen options and notes.
///
/// Two adds of the same product with the same options and notes share a
/// [key], so the cart merges them into one line.
@immutable
class CartLine {
  CartLine({
    required this.product,
    required this.quantity,
    this.options = const [],
    String? notes,
  }) : notes = _cleanNotes(notes),
       key = keyFor(product.id, [for (final o in options) o.id], _cleanNotes(notes));

  /// Restores a persisted line (see [toJson]).
  factory CartLine.fromJson(Json json) {
    final product = MenuProduct.fromJson(jsonObject(json['product']));
    return CartLine(
      product: product,
      quantity: intOr(json['quantity'], 1),
      options: [for (final o in jsonList(json['options'])) MenuOption.fromJson(o)],
      notes: optText(json['notes']),
    );
  }

  /// Most of one product a single line may hold (the API caps at 50).
  static const maxQuantity = 50;

  final String key;
  final MenuProduct product;
  final int quantity;
  final List<MenuOption> options;
  final String? notes;

  /// Product price plus every option, for one unit (minor units).
  int get unitPrice => product.price + options.fold(0, (sum, o) => sum + o.priceDelta);

  int get lineTotal => unitPrice * quantity;

  /// Option names, for the cart and receipts.
  List<String> get optionNames => [for (final o in options) o.name];

  CartLine copyWith({int? quantity, MenuProduct? product, List<MenuOption>? options}) => CartLine(
    product: product ?? this.product,
    quantity: quantity ?? this.quantity,
    options: options ?? this.options,
    notes: notes,
  );

  /// One entry of `items` for `POST /orders/quote` and `POST /orders`.
  Map<String, Object?> toQuoteJson() => {
    'product_id': product.id,
    'quantity': quantity,
    'option_ids': [for (final o in options) o.id],
    'notes': ?notes,
  };

  /// Full snapshot for the persisted cart.
  Json toJson() => {
    'product': product.toJson(),
    'quantity': quantity,
    'options': [for (final o in options) o.toJson()],
    'notes': notes,
  };

  /// Stable identity of a product + options + notes combination.
  static String keyFor(int productId, Iterable<int> optionIds, String? notes) {
    final ids = optionIds.toList()..sort();
    return '$productId|${ids.join(',')}|${_cleanNotes(notes) ?? ''}';
  }

  static String? _cleanNotes(String? notes) {
    final text = notes?.trim();
    return (text == null || text.isEmpty) ? null : text;
  }

  @override
  bool operator ==(Object other) =>
      other is CartLine &&
      other.key == key &&
      other.quantity == quantity &&
      other.product.price == product.price &&
      listEquals(other.options, options);

  @override
  int get hashCode => Object.hash(key, quantity, product.price);
}
