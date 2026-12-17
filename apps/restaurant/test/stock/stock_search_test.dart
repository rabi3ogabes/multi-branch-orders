import 'package:flutter_test/flutter_test.dart';
import 'package:restaurant/src/data/models.dart';
import 'package:restaurant/src/stock/stock_search.dart';

import 'stock_fixtures.dart';

void main() {
  group('normalizeForSearch', () {
    test('strips Arabic tashkeel and tatweel', () {
      expect(normalizeForSearch('بَرْجَر'), 'برجر');
      expect(normalizeForSearch('جُبْنَة'), normalizeForSearch('جبنه'));
      expect(normalizeForSearch('لحـــم'), 'لحم');
      expect(normalizeForSearch('مشويّة'), normalizeForSearch('مشويه'));
    });

    test('unifies alef, yeh and teh marbuta forms', () {
      expect(normalizeForSearch('أرز'), 'ارز');
      expect(normalizeForSearch('إفطار'), 'افطار');
      expect(normalizeForSearch('آيس كريم'), 'ايس كريم');
      expect(normalizeForSearch('حلوى'), 'حلوي');
      expect(normalizeForSearch('صلصة'), 'صلصه');
    });

    test('ignores case, Latin accents and extra spaces', () {
      expect(normalizeForSearch('  Iced   LATTE '), 'iced latte');
      expect(normalizeForSearch('Crème Brûlée'), 'creme brulee');
    });

    test('reads Arabic-Indic digits as Western digits', () {
      expect(normalizeForSearch('وجبة ٢'), 'وجبه 2');
    });
  });

  group('filterStock', () {
    final menu = arabicMenu();

    test('no filter keeps every category and product', () {
      final sections = filterStock(menu, const StockFilter());
      expect(sections.map((s) => s.category.id), [1, 2]);
      expect(sections.first.rows.map((r) => r.product.id), [10, 11]);
      expect(sections.first.rows.first.revealOptions, isFalse);
    });

    test('a search without tashkeel finds an option written with it', () {
      final sections = filterStock(menu, const StockFilter(query: 'جبنه'));
      expect(sections, hasLength(1));
      final row = sections.single.rows.single;
      expect(row.product.id, 10);
      expect(row.revealOptions, isTrue);
      expect(row.groups.single.options.map((o) => o.id), [51]);
    });

    test('a product match lists all of its options', () {
      final row = filterStock(menu, const StockFilter(query: 'كلاسيك')).single.rows.single;
      expect(row.revealOptions, isFalse);
      expect(row.optionCount, 2);
    });

    test('a category match lists the whole category', () {
      final sections = filterStock(menu, const StockFilter(query: 'مشروبات'));
      expect(sections.single.rows.single.product.name, 'Iced Latte');
    });

    test('Latin search is case-insensitive', () {
      expect(filterStock(menu, const StockFilter(query: 'LATTE')), hasLength(1));
      expect(filterStock(menu, const StockFilter(query: 'pizza')), isEmpty);
    });

    test('sold out only keeps sold-out products and products with sold-out options', () {
      final rows = filterStock(menu, const StockFilter(soldOutOnly: true)).single.rows;
      expect(rows.map((r) => r.product.id), [10, 11]);
      final burger = rows.first;
      expect(burger.revealOptions, isTrue);
      expect(burger.groups.single.options.map((o) => o.id), [52]);
    });

    test('counts sold-out products and options', () {
      expect(soldOutCount(menu), 2);
      expect(productCount(menu), 3);
    });

    test('reads one item state', () {
      expect(stockItemState(menu, (type: StockItemType.option, id: 52))?.available, isFalse);
      final chicken = stockItemState(menu, (type: StockItemType.product, id: 11));
      expect(chicken?.available, isFalse);
      expect(chicken?.until, fixtureTomorrow);
      expect(stockItemState(menu, (type: StockItemType.product, id: 999)), isNull);
    });
  });
}
