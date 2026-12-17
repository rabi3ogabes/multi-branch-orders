/// Pure search and filtering for the stock screen (no Flutter widgets, unit-tested).
library;

import 'package:flutter/foundation.dart';

import '../data/models.dart';

/// Identifies one product or option across the menu.
typedef StockKey = ({StockItemType type, int id});

/// Folds [input] for matching: lower case, Arabic tashkeel and tatweel
/// removed, alef / yeh / teh marbuta variants unified, Latin accents
/// dropped, Arabic-Indic digits made Western and whitespace collapsed.
///
/// `"بَرْجَر"` and `"برجر"`, `"أرز"` and `"ارز"`, `"Crème"` and `"creme"` all match.
String normalizeForSearch(String input) {
  final buffer = StringBuffer();
  var lastWasSpace = true;
  for (final rune in input.toLowerCase().runes) {
    if (_isArabicMark(rune)) continue;
    final folded = _fold(rune);
    final isSpace = folded.trim().isEmpty;
    if (isSpace) {
      if (!lastWasSpace) buffer.write(' ');
      lastWasSpace = true;
      continue;
    }
    buffer.write(folded);
    lastWasSpace = false;
  }
  return buffer.toString().trimRight();
}

/// Tashkeel, Quranic annotation marks, superscript alef and tatweel.
bool _isArabicMark(int rune) =>
    (rune >= 0x0610 && rune <= 0x061A) ||
    (rune >= 0x064B && rune <= 0x065F) ||
    rune == 0x0670 ||
    (rune >= 0x06D6 && rune <= 0x06ED) ||
    rune == 0x0640;

String _fold(int rune) {
  switch (rune) {
    case 0x0622 || 0x0623 || 0x0625 || 0x0671: // آ أ إ ٱ
      return 'ا';
    case 0x0649 || 0x0626 || 0x06CC: // ى ئ ی
      return 'ي';
    case 0x0629: // ة
      return 'ه';
    case 0x0624: // ؤ
      return 'و';
    case 0x06A9: // ک
      return 'ك';
  }
  if (rune >= 0x0660 && rune <= 0x0669) return String.fromCharCode(0x30 + rune - 0x0660);
  if (rune >= 0x06F0 && rune <= 0x06F9) return String.fromCharCode(0x30 + rune - 0x06F0);
  final char = String.fromCharCode(rune);
  return _latinFolds[char] ?? char;
}

const Map<String, String> _latinFolds = {
  'à': 'a', 'á': 'a', 'â': 'a', 'ã': 'a', 'ä': 'a', 'å': 'a', //
  'ç': 'c',
  'è': 'e', 'é': 'e', 'ê': 'e', 'ë': 'e', //
  'ì': 'i', 'í': 'i', 'î': 'i', 'ï': 'i', //
  'ñ': 'n',
  'ò': 'o', 'ó': 'o', 'ô': 'o', 'õ': 'o', 'ö': 'o', //
  'ù': 'u', 'ú': 'u', 'û': 'u', 'ü': 'u', //
  'ý': 'y', 'ÿ': 'y',
};

/// True when [text] contains the already-normalised [query].
bool matchesSearch(String text, String normalizedQuery) =>
    normalizedQuery.isEmpty || normalizeForSearch(text).contains(normalizedQuery);

/// What the stock list shows.
@immutable
class StockFilter {
  const StockFilter({this.query = '', this.soldOutOnly = false});

  final String query;
  final bool soldOutOnly;

  bool get isActive => query.trim().isNotEmpty || soldOutOnly;

  StockFilter copyWith({String? query, bool? soldOutOnly}) => StockFilter(
    query: query ?? this.query,
    soldOutOnly: soldOutOnly ?? this.soldOutOnly,
  );
}

/// One category after filtering.
@immutable
class StockSection {
  const StockSection({required this.category, required this.rows});

  final StockCategory category;
  final List<StockRow> rows;
}

/// One product after filtering, with the option groups to list under it.
@immutable
class StockRow {
  const StockRow({required this.product, required this.groups, this.revealOptions = false});

  final StockProduct product;

  /// All groups when the product itself matched, otherwise only the
  /// matching (or sold-out) options.
  final List<StockOptionGroup> groups;

  /// The row is listed because of its options: show them without a tap.
  final bool revealOptions;

  int get optionCount => groups.fold(0, (sum, g) => sum + g.options.length);
}

/// Applies [filter] to [menu]. Categories left empty are dropped.
List<StockSection> filterStock(StockMenu menu, StockFilter filter) {
  final query = normalizeForSearch(filter.query);
  return [
    for (final category in menu.categories)
      if (_section(category, query, filter.soldOutOnly) case final StockSection section) section,
  ];
}

StockSection? _section(StockCategory category, String query, bool soldOutOnly) {
  final categoryMatches = query.isNotEmpty && matchesSearch(category.name, query);
  final rows = <StockRow>[
    for (final product in category.products)
      if (_row(product, query, soldOutOnly, categoryMatches: categoryMatches)
          case final StockRow row)
        row,
  ];
  return rows.isEmpty ? null : StockSection(category: category, rows: rows);
}

StockRow? _row(
  StockProduct product,
  String query,
  bool soldOutOnly, {
  required bool categoryMatches,
}) {
  var groups = product.optionGroups;
  var reveal = false;

  final productMatches = categoryMatches || matchesSearch(product.name, query);
  if (!productMatches) {
    groups = _keepOptions(
      groups,
      (group, option) => matchesSearch(group.name, query) || matchesSearch(option.name, query),
    );
    if (groups.isEmpty) return null;
    reveal = true;
  }

  if (soldOutOnly) {
    final soldOut = _keepOptions(groups, (_, option) => !option.isAvailable);
    if (product.isAvailable) {
      if (soldOut.isEmpty) return null;
      groups = soldOut;
      reveal = true;
    }
  }
  return StockRow(product: product, groups: groups, revealOptions: reveal);
}

List<StockOptionGroup> _keepOptions(
  List<StockOptionGroup> groups,
  bool Function(StockOptionGroup group, StockOption option) keep,
) => [
  for (final group in groups)
    if (group.options.where((o) => keep(group, o)).toList() case final List<StockOption> options
        when options.isNotEmpty)
      StockOptionGroup(id: group.id, name: group.name, options: options),
];

/// Products plus options currently switched off.
int soldOutCount(StockMenu menu) {
  var count = 0;
  for (final category in menu.categories) {
    for (final product in category.products) {
      if (!product.isAvailable) count++;
      for (final group in product.optionGroups) {
        count += group.options.where((o) => !o.isAvailable).length;
      }
    }
  }
  return count;
}

/// Total products in the menu.
int productCount(StockMenu menu) =>
    menu.categories.fold(0, (sum, c) => sum + c.products.length);

/// The availability of one item, or null when it isn't on the menu.
({bool available, DateTime? until})? stockItemState(StockMenu menu, StockKey key) {
  for (final category in menu.categories) {
    for (final product in category.products) {
      if (key.type == StockItemType.product) {
        if (product.id == key.id) {
          return (available: product.isAvailable, until: product.outOfStockUntil);
        }
        continue;
      }
      for (final group in product.optionGroups) {
        for (final option in group.options) {
          if (option.id == key.id) {
            return (available: option.isAvailable, until: option.outOfStockUntil);
          }
        }
      }
    }
  }
  return null;
}
