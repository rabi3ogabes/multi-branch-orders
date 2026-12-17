/// Menu search that reads Arabic the way people type it.
///
/// Both the query and the menu text go through the shared
/// [normalizeForSearch] (diacritics, tatweel and hamza forms folded, digits
/// made Western), then every word of the query must appear somewhere in the
/// product's name or description, in any order.
library;

import '../data/models.dart';
import '../shared/formatters.dart';

/// The words of [query], normalised. Empty when the query is blank.
List<String> searchWords(String query) =>
    normalizeForSearch(query).split(' ').where((w) => w.isNotEmpty).toList();

/// Whether every word of [query] appears in at least one of [fields].
/// An empty query matches everything.
bool matchesAllWords(String query, Iterable<String?> fields) {
  final words = searchWords(query);
  if (words.isEmpty) return true;
  final haystack = normalizeForSearch(fields.whereType<String>().join(' '));
  return words.every(haystack.contains);
}

/// A category with the products that survive the current search.
class StoreSection {
  const StoreSection({required this.category, required this.products});

  final MenuCategory category;
  final List<MenuProduct> products;
}

/// The menu as sections, filtered by [query]. A category whose name matches
/// keeps all its products; empty sections are dropped.
List<StoreSection> searchMenu(Menu menu, String query) {
  final searching = searchWords(query).isNotEmpty;
  final sections = <StoreSection>[];
  for (final category in menu.categories) {
    final categoryHit = searching && matchesAllWords(query, [category.name]);
    final products = categoryHit
        ? category.products
        : [
            for (final product in category.products)
              if (matchesAllWords(query, [product.name, product.description])) product,
          ];
    if (products.isNotEmpty) {
      sections.add(StoreSection(category: category, products: products));
    }
  }
  return sections;
}
