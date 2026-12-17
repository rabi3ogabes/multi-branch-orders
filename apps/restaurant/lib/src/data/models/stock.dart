import 'package:flutter/foundation.dart';

import '../json.dart';
import 'enums.dart';

/// The branch menu with availability (E6 `GET /branches/{id}/stock`).
@immutable
class StockMenu {
  const StockMenu({required this.categories});

  factory StockMenu.fromJson(Json json) => StockMenu(
    categories: [for (final c in jsonList(json['categories'])) StockCategory.fromJson(c)],
  );

  final List<StockCategory> categories;

  /// Returns a copy with one product or option's availability changed
  /// (optimistic toggle, or a `menu.stock_changed` event).
  StockMenu withAvailability({
    required StockItemType type,
    required int id,
    required bool available,
    DateTime? outOfStockUntil,
  }) => StockMenu(
    categories: [
      for (final c in categories)
        c.withAvailability(type: type, id: id, available: available, until: outOfStockUntil),
    ],
  );
}

@immutable
class StockCategory {
  const StockCategory({required this.id, required this.name, this.products = const []});

  factory StockCategory.fromJson(Json json) => StockCategory(
    id: reqInt(json, 'id'),
    name: stringOr(json['name']),
    products: [for (final p in jsonList(json['products'])) StockProduct.fromJson(p)],
  );

  final int id;
  final String name;
  final List<StockProduct> products;

  StockCategory withAvailability({
    required StockItemType type,
    required int id,
    required bool available,
    DateTime? until,
  }) => StockCategory(
    id: this.id,
    name: name,
    products: [
      for (final p in products)
        p.withAvailability(type: type, id: id, available: available, until: until),
    ],
  );
}

@immutable
class StockProduct {
  const StockProduct({
    required this.id,
    required this.name,
    required this.isAvailable,
    this.imageUrl,
    this.outOfStockUntil,
    this.optionGroups = const [],
  });

  factory StockProduct.fromJson(Json json) => StockProduct(
    id: reqInt(json, 'id'),
    name: stringOr(json['name']),
    imageUrl: optText(json['image_url']),
    isAvailable: boolOr(json['is_available'], true),
    outOfStockUntil: optDateTime(json['out_of_stock_until']),
    optionGroups: [for (final g in jsonList(json['option_groups'])) StockOptionGroup.fromJson(g)],
  );

  final int id;
  final String name;
  final String? imageUrl;
  final bool isAvailable;

  /// When it comes back on its own (UTC). Null with `isAvailable == false`
  /// means "until someone turns it back on".
  final DateTime? outOfStockUntil;
  final List<StockOptionGroup> optionGroups;

  StockProduct withAvailability({
    required StockItemType type,
    required int id,
    required bool available,
    DateTime? until,
  }) {
    if (type == StockItemType.product) {
      if (id != this.id) return this;
      return StockProduct(
        id: this.id,
        name: name,
        imageUrl: imageUrl,
        isAvailable: available,
        outOfStockUntil: available ? null : until,
        optionGroups: optionGroups,
      );
    }
    return StockProduct(
      id: this.id,
      name: name,
      imageUrl: imageUrl,
      isAvailable: isAvailable,
      outOfStockUntil: outOfStockUntil,
      optionGroups: [
        for (final g in optionGroups) g.withAvailability(id: id, available: available, until: until),
      ],
    );
  }
}

@immutable
class StockOptionGroup {
  const StockOptionGroup({required this.id, required this.name, this.options = const []});

  factory StockOptionGroup.fromJson(Json json) => StockOptionGroup(
    id: reqInt(json, 'id'),
    name: stringOr(json['name']),
    options: [for (final o in jsonList(json['options'])) StockOption.fromJson(o)],
  );

  final int id;
  final String name;
  final List<StockOption> options;

  StockOptionGroup withAvailability({required int id, required bool available, DateTime? until}) =>
      StockOptionGroup(
        id: this.id,
        name: name,
        options: [
          for (final o in options)
            o.id == id
                ? StockOption(
                    id: o.id,
                    name: o.name,
                    isAvailable: available,
                    outOfStockUntil: available ? null : until,
                  )
                : o,
        ],
      );
}

@immutable
class StockOption {
  const StockOption({
    required this.id,
    required this.name,
    required this.isAvailable,
    this.outOfStockUntil,
  });

  factory StockOption.fromJson(Json json) => StockOption(
    id: reqInt(json, 'id'),
    name: stringOr(json['name']),
    isAvailable: boolOr(json['is_available'], true),
    outOfStockUntil: optDateTime(json['out_of_stock_until']),
  );

  final int id;
  final String name;
  final bool isAvailable;
  final DateTime? outOfStockUntil;
}

/// E7 response: the toggled item's new state. Also the payload of the
/// `menu.stock_changed` realtime event.
@immutable
class StockToggleResult {
  const StockToggleResult({
    required this.type,
    required this.id,
    required this.isAvailable,
    this.outOfStockUntil,
  });

  factory StockToggleResult.fromJson(Json json) => StockToggleResult(
    type: StockItemType.fromJson(json['type']) ?? StockItemType.product,
    id: reqInt(json, 'id'),
    isAvailable: boolOr(json['is_available'] ?? json['available'], true),
    outOfStockUntil: optDateTime(json['out_of_stock_until']),
  );

  final StockItemType type;
  final int id;
  final bool isAvailable;
  final DateTime? outOfStockUntil;
}
