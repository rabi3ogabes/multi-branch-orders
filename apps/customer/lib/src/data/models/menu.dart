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
    this.builderScene,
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
    builderScene: json['order_style'] == 'builder'
        ? BuilderScene.parse(jsonObject(json['builder'])['scene'])
        : null,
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

  /// Where the dish is built when the admin chose the visual builder for it;
  /// null for the standard list of choices.
  final BuilderScene? builderScene;

  /// Ordered with the visual dish builder rather than the item sheet. Needs
  /// steps to build with.
  bool get isBuilder => builderScene != null && optionGroups.isNotEmpty;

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
    'order_style': builderScene == null ? 'standard' : 'builder',
    'builder': builderScene == null ? null : {'scene': builderScene!.name},
    'option_groups': [for (final g in optionGroups) g.toJson()],
  };
}

/// The surface a builder dish is put together on.
enum BuilderScene {
  /// Seen from above, on a stone board: pizza, flatbread.
  board,

  /// Seen from above, in a bowl: pasta, salad, rice.
  bowl,

  /// Seen from above, on a plate: tacos, platters.
  plate,

  /// Seen from the side, each layer on the one below: burgers, sandwiches.
  stack;

  /// The scene named [value], the board when unknown.
  static BuilderScene parse(Object? value) {
    for (final scene in values) {
      if (scene.name == value) return scene;
    }
    return board;
  }

  bool get isStack => this == stack;
}

/// The picture a choice adds to a builder dish: a transparent image drawn on
/// the same canvas as the others, and its height over its width.
@immutable
class LayerArt {
  const LayerArt({required this.url, required this.aspect});

  static LayerArt? fromJson(Object? value) {
    final json = jsonObjectOrNull(value);
    final url = optText(json?['url']);
    if (json == null || url == null) return null;
    final aspect = doubleOr(json['aspect'], 1);
    return LayerArt(url: url, aspect: aspect > 0 ? aspect : 1);
  }

  final String url;

  /// Height divided by width.
  final double aspect;

  bool get isSvg => isSvgUrl(url);

  /// Whether [url] points at an SVG drawing rather than a raster image.
  static bool isSvgUrl(String url) => Uri.tryParse(url)?.path.toLowerCase().endsWith('.svg') ?? false;

  Json toJson() => {'url': url, 'aspect': aspect};

  @override
  bool operator ==(Object other) => other is LayerArt && other.url == url && other.aspect == aspect;

  @override
  int get hashCode => Object.hash(url, aspect);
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
    this.layer,
    this.layerTop,
  });

  factory MenuOption.fromJson(Json json) => MenuOption(
    id: reqInt(json, 'id'),
    name: stringOr(json['name']),
    priceDelta: intOr(json['price_delta']),
    available: boolOr(json['is_available'] ?? json['available'], true),
    isDefault: boolOr(json['is_default']),
    layer: LayerArt.fromJson(json['layer']),
    layerTop: LayerArt.fromJson(json['layer_top']),
  );

  final int id;
  final String name;

  /// Minor units added to the product price (may be 0).
  final int priceDelta;
  final bool available;
  final bool isDefault;

  /// What this choice adds to a builder dish's picture, if anything.
  final LayerArt? layer;

  /// For a stack: the part that closes it, on top of everything (a bun's crown).
  final LayerArt? layerTop;

  Json toJson() => {
    'id': id,
    'name': name,
    'price_delta': priceDelta,
    'is_available': available,
    'is_default': isDefault,
    'layer': layer?.toJson(),
    'layer_top': layerTop?.toJson(),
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
