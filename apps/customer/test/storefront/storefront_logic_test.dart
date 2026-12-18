import 'package:customer/src/data/models.dart';
import 'package:customer/src/storefront/cart_drawer.dart';
import 'package:customer/src/storefront/item_rules.dart';
import 'package:customer/src/storefront/search_normalizer.dart';
import 'package:flutter_test/flutter_test.dart';

import 'feature_harness.dart';

Menu _arabicMenu() => Menu.fromJson({
  'currency': 'SAR',
  'categories': [
    {
      'id': 1,
      'name': 'مشروبات',
      'products': [
        {'id': 1, 'name': 'قهوة عربيّة', 'price': 1200, 'is_available': true},
        {'id': 2, 'name': 'شاي بالنعناع', 'price': 800, 'is_available': true},
      ],
    },
    {
      'id': 2,
      'name': 'Burgers',
      'products': [
        {
          'id': 3,
          'name': 'برجر دجاج',
          'description': 'Crispy chicken, garlic sauce',
          'price': 2200,
          'is_available': true,
        },
        {'id': 4, 'name': 'Double Beef', 'price': 3200, 'is_available': true},
      ],
    },
  ],
});

Menu _pairingMenu() => Menu.fromJson({
  'currency': 'QAR',
  'categories': [
    {
      'id': 1,
      'name': 'Burgers',
      'products': [
        {'id': 1, 'name': 'Classic', 'price': 2700, 'is_available': true},
        {'id': 2, 'name': 'Truffle', 'price': 3600, 'is_available': true},
      ],
    },
    {
      'id': 2,
      'name': 'Sides',
      'products': [
        {'id': 3, 'name': 'Fries', 'price': 900, 'is_available': true},
        {'id': 4, 'name': 'Onion rings', 'price': 1100, 'is_available': false},
        {
          'id': 5,
          'name': 'Loaded fries',
          'price': 1500,
          'is_available': true,
          'option_groups': [
            {
              'id': 9,
              'name': 'Sauce',
              'min_select': 1,
              'max_select': 1,
              'options': [
                {'id': 90, 'name': 'Cheese', 'price_delta': 0, 'is_available': true},
              ],
            },
          ],
        },
      ],
    },
    {
      'id': 3,
      'name': 'Drinks',
      'products': [
        {'id': 6, 'name': 'Cola', 'price': 500, 'is_available': true},
        {'id': 7, 'name': 'Karak', 'price': 400, 'is_available': true, 'is_featured': true},
      ],
    },
  ],
});

void main() {
  group('pairings', () {
    test('suggests in-stock, one-tap dishes from other sections, popular first', () {
      final menu = _pairingMenu();
      final picks = pairingsFor(menu, menu.productById(1)!);
      // Not the other burger, not the sold-out rings, not the fries that need
      // a sauce; Karak is popular so it leads.
      expect(picks.map((p) => p.id), [7, 3, 6]);
    });

    test('caps the list', () {
      final menu = _pairingMenu();
      expect(pairingsFor(menu, menu.productById(3)!, max: 2), hasLength(2));
    });
  });

  group('search normalisation', () {
    test('splits on whitespace after normalising', () {
      expect(searchWords('  Double   BEEF '), ['double', 'beef']);
      expect(searchWords('   '), isEmpty);
    });

    test('ignores harakat, shadda and hamza forms', () {
      expect(matchesAllWords('قهوه عربيه', ['قَهْوَة عَرَبِيّة']), isTrue);
      expect(matchesAllWords('احمد', ['أحمد']), isTrue);
      expect(matchesAllWords('مستشفي', ['مستشفى']), isTrue);
    });

    test('every word has to match some field', () {
      expect(matchesAllWords('chicken garlic', ['برجر دجاج', 'Crispy chicken, garlic sauce']), isTrue);
      expect(matchesAllWords('chicken cheese', ['Crispy chicken, garlic sauce']), isFalse);
      expect(matchesAllWords('anything', [null, '']), isFalse);
    });

    test('Arabic-Indic digits match Latin digits', () {
      expect(matchesAllWords('٧ up', ['7 Up']), isTrue);
    });

    test('searchMenu keeps matching products and drops empty sections', () {
      final sections = searchMenu(_arabicMenu(), 'قهوه');
      expect(sections, hasLength(1));
      expect(sections.single.products.map((p) => p.id), [1]);
    });

    test('a category-name hit keeps the whole category', () {
      final sections = searchMenu(_arabicMenu(), 'burgers');
      expect(sections.single.category.id, 2);
      expect(sections.single.products.map((p) => p.id), [3, 4]);
    });

    test('an empty query returns the full menu', () {
      final sections = searchMenu(_arabicMenu(), '');
      expect(sections.expand((s) => s.products), hasLength(4));
    });

    test('description words are searched too', () {
      final sections = searchMenu(_arabicMenu(), 'GARLIC');
      expect(sections.single.products.single.id, 3);
    });
  });

  group('item option rules', () {
    final store = storefront();
    final burger = store.menu.productById(10)!;
    final size = burger.optionGroups.firstWhere((g) => g.id == 1);
    final extras = burger.optionGroups.firstWhere((g) => g.id == 2);

    test('starts with the default of a required single group', () {
      final selection = OptionSelection.initial(burger);
      expect(selection.idsIn(size), [4]);
      expect(selection.idsIn(extras), isEmpty);
      expect(selection.isComplete(burger), isTrue);
      expect(selection.unitPrice(burger), 2500);
    });

    test('a single group swaps; a required one never clears', () {
      var selection = OptionSelection.initial(burger);
      final (swapped, change) = selection.toggle(size, size.options[1]);
      expect(change, SelectionChange.swapped);
      expect(swapped.idsIn(size), [5]);
      selection = swapped;
      final (same, _) = selection.toggle(size, size.options[1]);
      expect(same.idsIn(size), [5]);
      expect(same.unitPrice(burger), 3000);
    });

    test('a required group left empty blocks the item', () {
      final (cleared, _) = OptionSelection.none.toggle(extras, extras.options.first);
      expect(cleared.unmetGroups(burger).map((g) => g.id), [1]);
      expect(cleared.isComplete(burger), isFalse);
    });

    test('sold-out options are refused', () {
      final bacon = extras.options.firstWhere((o) => o.id == 8);
      final (next, change) = OptionSelection.initial(burger).toggle(extras, bacon);
      expect(change, SelectionChange.unavailable);
      expect(next.idsIn(extras), isEmpty);
    });

    test('a multi group refuses past its maximum', () {
      final group = OptionGroup.fromJson({
        'id': 9,
        'name': 'Sauces',
        'min': 0,
        'max': 2,
        'options': [
          for (final id in [1, 2, 3]) {'id': id, 'name': 'S$id', 'price_delta': 100, 'is_available': true},
        ],
      });
      var selection = OptionSelection.none;
      for (final option in group.options.take(2)) {
        final (next, change) = selection.toggle(group, option);
        expect(change, SelectionChange.selected);
        selection = next;
      }
      final (after, change) = selection.toggle(group, group.options[2]);
      expect(change, SelectionChange.limitReached);
      expect(after.countIn(group), 2);
      final (removed, removedChange) = after.toggle(group, group.options.first);
      expect(removedChange, SelectionChange.deselected);
      expect(removed.countIn(group), 1);
    });

    test('rule hints follow min and max', () {
      expect(groupRule(size).rule, GroupRule.pickOne);
      expect(groupRule(extras).rule, GroupRule.upTo);
      OptionGroup group(int min, int max) =>
          OptionGroup.fromJson({'id': 1, 'name': 'G', 'min': min, 'max': max, 'options': <Object?>[]});
      expect(groupRule(group(2, 2)).rule, GroupRule.pickExactly);
      expect(groupRule(group(1, 3)).rule, GroupRule.pickBetween);
      expect(groupRule(group(2, 0)).rule, GroupRule.pickAtLeast);
      expect(groupRule(group(0, 0)).rule, GroupRule.any);
    });

    test('quantity stays within 1..50', () {
      expect(clampQuantity(0), 1);
      expect(clampQuantity(7), 7);
      expect(clampQuantity(99), 50);
    });
  });

  group('minimum order gap', () {
    test('is what is missing, never negative', () {
      expect(minimumOrderGap(subtotal: 2500, minOrder: 3000), 500);
      expect(minimumOrderGap(subtotal: 3000, minOrder: 3000), 0);
      expect(minimumOrderGap(subtotal: 4000, minOrder: 3000), 0);
      expect(minimumOrderGap(subtotal: 0, minOrder: 0), 0);
    });
  });
}
