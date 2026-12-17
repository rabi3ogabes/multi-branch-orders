import 'package:flutter/foundation.dart';

import '../json.dart';

/// A branch menu: exactly the `data` of `GET /branches/{id}/menu`
/// (the backend's MenuBuilder output), also embedded in the storefront (C2).
@immutable
class Menu {
  const Menu({
    required this.categories,
    this.branchId,
    this.brandId,
    this.currency,
    this.version,
  });

  factory Menu.fromJson(Json json) => Menu(
    categories: [for (final c in jsonList(json['categories'])) MenuCategory.fromJson(c)],
    branchId: optInt(json['branch_id']),
    brandId: optInt(json['brand_id']),
    currency: optText(json['currency']),
    version: optInt(json['version']),
  );

  static const empty = Menu(categories: []);

  final List<MenuCategory> categories;
  final int? branchId;
  final int? brandId;
  final String? currency;

  /// Bumped by the backend on every menu edit.
  final int? version;

  /// Every product, in menu order.
  Iterable<MenuProduct> get products => categories.expand((c) => c.products);

  /// The product with [id], or null when the menu no longer has it.
  MenuProduct? productById(int id) {
    for (final product in products) {
      if (product.id == id) return product;
    }
    return null;
  }

  bool get isEmpty => categories.every((c) => c.products.isEmpty);
}

@immutable
class MenuCategory {
  const MenuCategory({required this.id, required this.name, required this.products});

  factory MenuCategory.fromJson(Json json) => MenuCategory(
    id: reqInt(json, 'id'),
    name: stringOr(json['name']),
    products: [for (final p in jsonList(json['products'])) MenuProduct.fromJson(p)],
  );

  final int id;
  final String name;
  final List<MenuProduct> products;
}

@immutable
class MenuProduct {
  const MenuProduct({
    required this.id,
    required this.name,
    required this.price,
    this.description,
    this.imageUrl,
    this.available = true,
    this.prepMinutes,
    this.optionGroups = const [],
    this.isFeatured = false,
    this.calories,
  });

  factory MenuProduct.fromJson(Json json) => MenuProduct(
    id: reqInt(json, 'id'),
    name: stringOr(json['name']),
    description: optText(json['description']),
    imageUrl: optText(json['image_url']),
    price: intOr(json['price']),
    available: boolOr(json['is_available'] ?? json['available'], true),
    prepMinutes: optInt(json['prep_minutes']),
    optionGroups: [for (final g in jsonList(json['option_groups'])) OptionGroup.fromJson(g)],
    isFeatured: boolOr(json['is_featured']),
    calories: optInt(json['calories']),
  );

  final int id;
  final String name;
  final String? description;
  final String? imageUrl;

  /// Branch price in minor units, before options.
  final int price;

  /// False while the kitchen has it sold out.
  final bool available;
  final int? prepMinutes;
  final List<OptionGroup> optionGroups;
  final bool isFeatured;
  final int? calories;

  bool get hasOptions => optionGroups.isNotEmpty;

  /// The option with [id] in any group, or null.
  MenuOption? optionById(int id) {
    for (final group in optionGroups) {
      for (final option in group.options) {
        if (option.id == id) return option;
      }
    }
    return null;
  }

  /// The group that holds the option with [optionId], or null.
  OptionGroup? groupOf(int optionId) {
    for (final group in optionGroups) {
      if (group.options.any((o) => o.id == optionId)) return group;
    }
    return null;
  }

  Json toJson() => {
    'id': id,
    'name': name,
    'description': description,
    'image_url': imageUrl,
    'price': price,
    'is_available': available,
    'prep_minutes': prepMinutes,
    'is_featured': isFeatured,
    'calories': calories,
    'option_groups': [for (final g in optionGroups) g.toJson()],
  };
}

@immutable
class OptionGroup {
  const OptionGroup({
    required this.id,
    required this.name,
    required this.minSelect,
    required this.maxSelect,
    required this.options,
  });

  factory OptionGroup.fromJson(Json json) {
    final min = intOr(json['min'] ?? json['min_select']);
    final isRequired = boolOr(json['required']);
    return OptionGroup(
      id: reqInt(json, 'id'),
      name: stringOr(json['name']),
      // A group the server marks required needs at least one choice.
      minSelect: isRequired && min < 1 ? 1 : min,
      maxSelect: intOr(json['max'] ?? json['max_select']),
      options: [for (final o in jsonList(json['options'])) MenuOption.fromJson(o)],
    );
  }

  final int id;
  final String name;
  final int minSelect;

  /// 0 means no upper limit.
  final int maxSelect;
  final List<MenuOption> options;

  bool get required => minSelect > 0;

  /// One choice only (radio buttons rather than checkboxes).
  bool get isSingle => maxSelect == 1;

  /// Whether [count] more selections are still allowed.
  bool allows(int count) => maxSelect <= 0 || count <= maxSelect;

  Json toJson() => {
    'id': id,
    'name': name,
    'min': minSelect,
    'max': maxSelect,
    'required': required,
    'options': [for (final o in options) o.toJson()],
  };
}

@immutable
class MenuOption {
  const MenuOption({
    required this.id,
    required this.name,
    required this.priceDelta,
    this.available = true,
    this.isDefault = false,
  });

  factory MenuOption.fromJson(Json json) => MenuOption(
    id: reqInt(json, 'id'),
    name: stringOr(json['name']),
    priceDelta: intOr(json['price_delta']),
    available: boolOr(json['is_available'] ?? json['available'], true),
    isDefault: boolOr(json['is_default']),
  );

  final int id;
  final String name;

  /// Minor units added to the product price (may be 0).
  final int priceDelta;
  final bool available;
  final bool isDefault;

  Json toJson() => {
    'id': id,
    'name': name,
    'price_delta': priceDelta,
    'is_available': available,
    'is_default': isDefault,
  };

  @override
  bool operator ==(Object other) =>
      other is MenuOption &&
      other.id == id &&
      other.name == name &&
      other.priceDelta == priceDelta &&
      other.available == available;

  @override
  int get hashCode => Object.hash(id, name, priceDelta, available);
}
