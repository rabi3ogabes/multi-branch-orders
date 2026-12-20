import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../data/data_providers.dart';
import '../data/models.dart';
import '../location/location_controller.dart';
import 'feature_kit.dart';
import 'search_normalizer.dart';

/// C2 for [slug], at the customer's point when there is one.
///
/// Only a change of coordinates reloads it (not a new label). Without a
/// point the menu still loads at once, for pickup or for checkout to ask.
final storefrontProvider = FutureProvider.autoDispose.family<Storefront, String>((ref, slug) {
  final point = ref.watch(
    locationControllerProvider.select((l) => l == null ? null : (l.lat, l.lng)),
  );
  final branchId = ref.watch(chosenBranchProvider(slug));
  return ref
      .watch(customerApiProvider)
      .storefront(slug, lat: point?.$1, lng: point?.$2, branchId: branchId);
}, retry: featureRetry);

/// The branch the customer chose for [slug], or null to let the app pick
/// (the one that delivers, else the nearest). Kept while the app runs.
class ChosenBranch extends Notifier<int?> {
  ChosenBranch(this.slug);

  final String slug;

  @override
  int? build() => null;

  /// [branchId] serves from now on; null goes back to the app's pick.
  void choose(int? branchId) => state = branchId;
}

final chosenBranchProvider = NotifierProvider.family<ChosenBranch, int?, String>(ChosenBranch.new);

/// What the storefront screen shows on top of the data: the search query
/// and the category the customer is looking at.
@immutable
class StorefrontView {
  const StorefrontView({this.query = '', this.activeCategoryId});

  final String query;

  /// The category tab to highlight (synced with the scroll position).
  final int? activeCategoryId;

  bool get searching => query.trim().isNotEmpty;

  StorefrontView copyWith({String? query, int? activeCategoryId}) => StorefrontView(
    query: query ?? this.query,
    activeCategoryId: activeCategoryId ?? this.activeCategoryId,
  );
}

/// The per-brand view state of one storefront page.
class StorefrontController extends Notifier<StorefrontView> {
  StorefrontController(this.slug);

  final String slug;

  @override
  StorefrontView build() => const StorefrontView();

  void search(String query) {
    if (query == state.query) return;
    state = StorefrontView(query: query, activeCategoryId: state.activeCategoryId);
  }

  void clearSearch() => search('');

  /// Called while scrolling (and on tab taps) with the category in view.
  void showCategory(int categoryId) {
    if (categoryId == state.activeCategoryId) return;
    state = state.copyWith(activeCategoryId: categoryId);
  }
}

final storefrontControllerProvider = NotifierProvider.autoDispose
    .family<StorefrontController, StorefrontView, String>(StorefrontController.new);

/// The menu sections the page lists for [slug], filtered by the search.
/// Empty while the storefront loads.
final storeSectionsProvider = Provider.autoDispose.family<List<StoreSection>, String>((ref, slug) {
  final store = ref.watch(storefrontProvider(slug)).value;
  if (store == null) return const [];
  final query = ref.watch(storefrontControllerProvider(slug).select((v) => v.query));
  return searchMenu(store.menu, query);
});

/// A reorder waiting for its storefront: the page opens the cart drawer
/// and lists what couldn't come back.
@immutable
class ReorderNotice {
  const ReorderNotice({required this.slug, required this.unavailable});

  final String slug;
  final List<UnavailableItem> unavailable;
}

class ReorderNoticeController extends Notifier<ReorderNotice?> {
  @override
  ReorderNotice? build() => null;

  void post(ReorderNotice notice) => state = notice;

  /// The notice for [slug], once; null when there is none.
  ReorderNotice? take(String slug) {
    final notice = state;
    if (notice == null || notice.slug != slug) return null;
    state = null;
    return notice;
  }
}

final reorderNoticeProvider = NotifierProvider<ReorderNoticeController, ReorderNotice?>(
  ReorderNoticeController.new,
);
