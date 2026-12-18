/// The option rules of the item sheet, kept free of widgets so they can be
/// tested directly: min/max per group, single-choice groups, defaults and
/// the price of one configured unit.
library;

import 'package:flutter/foundation.dart';

import '../data/models.dart';

/// What happened when the customer tapped an option.
enum SelectionChange { selected, deselected, swapped, limitReached, unavailable }

/// The options chosen for one product, per group, in tap order.
@immutable
class OptionSelection {
  const OptionSelection._(this._byGroup);

  /// Nothing chosen yet.
  static const OptionSelection none = OptionSelection._({});

  /// The starting point for [product]: options the menu marks as default,
  /// plus the only available choice of a required single-choice group.
  factory OptionSelection.initial(MenuProduct product) {
    final byGroup = <int, List<int>>{};
    for (final group in product.optionGroups) {
      final available = group.options.where((o) => o.available).toList();
      final defaults = [
        for (final option in available)
          if (option.isDefault) option.id,
      ];
      final capped = group.maxSelect > 0 && defaults.length > group.maxSelect
          ? defaults.sublist(0, group.maxSelect)
          : defaults;
      if (capped.isNotEmpty) {
        byGroup[group.id] = capped;
      } else if (group.required && group.isSingle && available.length == 1) {
        byGroup[group.id] = [available.single.id];
      }
    }
    return OptionSelection._(Map.unmodifiable(byGroup));
  }

  final Map<int, List<int>> _byGroup;

  /// Option ids chosen in [group].
  List<int> idsIn(OptionGroup group) => _byGroup[group.id] ?? const [];

  int countIn(OptionGroup group) => idsIn(group).length;

  bool isSelected(OptionGroup group, MenuOption option) => idsIn(group).contains(option.id);

  /// Every chosen option id, in menu group order.
  List<int> allIds(MenuProduct product) => [
    for (final group in product.optionGroups) ...idsIn(group),
  ];

  /// Taps [option] in [group]:
  /// - a single-choice group swaps to it (or clears it when optional);
  /// - a multi-choice group toggles it, refusing past the group's maximum.
  (OptionSelection, SelectionChange) toggle(OptionGroup group, MenuOption option) {
    if (!option.available) return (this, SelectionChange.unavailable);
    final current = idsIn(group);
    final next = Map<int, List<int>>.of(_byGroup);

    if (current.contains(option.id)) {
      // A required single choice stays chosen: tapping it again is a no-op.
      if (group.isSingle && group.required) return (this, SelectionChange.selected);
      next[group.id] = [
        for (final id in current)
          if (id != option.id) id,
      ];
      return (OptionSelection._(Map.unmodifiable(next)), SelectionChange.deselected);
    }

    if (group.isSingle) {
      next[group.id] = [option.id];
      final change = current.isEmpty ? SelectionChange.selected : SelectionChange.swapped;
      return (OptionSelection._(Map.unmodifiable(next)), change);
    }

    if (group.maxSelect > 0 && current.length >= group.maxSelect) {
      return (this, SelectionChange.limitReached);
    }
    next[group.id] = [...current, option.id];
    return (OptionSelection._(Map.unmodifiable(next)), SelectionChange.selected);
  }

  /// Groups that still need more choices before the item can be added.
  List<OptionGroup> unmetGroups(MenuProduct product) => [
    for (final group in product.optionGroups)
      if (countIn(group) < group.minSelect) group,
  ];

  /// Groups holding more choices than allowed (only possible after the
  /// menu changed under a selection).
  List<OptionGroup> overfullGroups(MenuProduct product) => [
    for (final group in product.optionGroups)
      if (group.maxSelect > 0 && countIn(group) > group.maxSelect) group,
  ];

  /// Whether the item can go into the cart as configured.
  bool isComplete(MenuProduct product) =>
      product.available && unmetGroups(product).isEmpty && overfullGroups(product).isEmpty;

  /// The chosen options as menu objects, in group order.
  List<MenuOption> options(MenuProduct product) {
    final chosen = <MenuOption>[];
    for (final group in product.optionGroups) {
      for (final id in idsIn(group)) {
        for (final option in group.options) {
          if (option.id == id) chosen.add(option);
        }
      }
    }
    return chosen;
  }

  /// One configured unit, in minor units.
  int unitPrice(MenuProduct product) =>
      product.price + options(product).fold(0, (sum, o) => sum + o.priceDelta);

  @override
  bool operator ==(Object other) =>
      other is OptionSelection &&
      mapEquals(
        other._byGroup.map((k, v) => MapEntry(k, v.join(','))),
        _byGroup.map((k, v) => MapEntry(k, v.join(','))),
      );

  @override
  int get hashCode => Object.hashAllUnordered(
    _byGroup.entries.map((e) => Object.hash(e.key, Object.hashAll(e.value))),
  );
}

/// The hint under a group's title.
enum GroupRule { pickOne, pickExactly, pickAtLeast, pickBetween, upTo, any }

/// Which hint describes [group], with the numbers it needs.
({GroupRule rule, int min, int max}) groupRule(OptionGroup group) {
  final min = group.minSelect;
  final max = group.maxSelect;
  final GroupRule rule;
  if (max == 1) {
    rule = GroupRule.pickOne;
  } else if (min > 0 && max > 0 && min == max) {
    rule = GroupRule.pickExactly;
  } else if (min > 0 && max > 0) {
    rule = GroupRule.pickBetween;
  } else if (min > 0) {
    rule = GroupRule.pickAtLeast;
  } else if (max > 0) {
    rule = GroupRule.upTo;
  } else {
    rule = GroupRule.any;
  }
  return (rule: rule, min: min, max: max);
}

/// The allowed quantity range of one cart line.
int clampQuantity(int quantity, {int max = 50}) =>
    quantity < 1 ? 1 : (quantity > max ? max : quantity);

/// "Goes well with": up to [max] dishes from [menu] to suggest beside
/// [product]. Only dishes from the menu's other sections (a burger suggests
/// sides and drinks, not another burger), in stock and addable with one tap
/// (no required choices). Popular ones come first; otherwise menu order.
List<MenuProduct> pairingsFor(Menu menu, MenuProduct product, {int max = 8}) {
  final own = menu.categories.where((c) => c.products.any((p) => p.id == product.id));
  final ownIds = {for (final c in own) c.id};
  final picks = [
    for (final category in menu.categories)
      if (!ownIds.contains(category.id))
        for (final p in category.products)
          if (p.id != product.id && p.available && !p.optionGroups.any((g) => g.required)) p,
  ];
  // A stable sort: popular first, the rest keep their menu order.
  final indexed = picks.indexed.toList()
    ..sort((a, b) {
      final featured = (b.$2.isFeatured ? 1 : 0) - (a.$2.isFeatured ? 1 : 0);
      return featured != 0 ? featured : a.$1 - b.$1;
    });
  return [for (final (_, p) in indexed.take(max)) p];
}
