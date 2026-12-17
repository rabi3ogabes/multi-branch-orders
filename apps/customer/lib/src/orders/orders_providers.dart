import 'package:core/core.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../cart/cart_controller.dart';
import '../data/customer_api.dart';
import '../data/data_providers.dart';
import '../data/models.dart';
import '../location/location_controller.dart';
import '../session/session_controller.dart';
import '../shared/failure_text.dart';
import '../shell/app_routes.dart';
import '../storefront/feature_kit.dart';
import '../storefront/storefront_controller.dart';

/// Orders per page of `GET /orders`.
const ordersPageSize = 20;

/// The loaded part of the order history.
@immutable
class OrdersPage {
  const OrdersPage({this.orders = const [], this.hasMore = false, this.loadingMore = false});

  static const empty = OrdersPage();

  final List<CustomerOrder> orders;
  final bool hasMore;
  final bool loadingMore;

  /// Orders still in progress, newest first.
  List<CustomerOrder> get active => [
    for (final order in orders)
      if (!order.isFinal) order,
  ];

  /// Finished orders (delivered, cancelled…), newest first.
  List<CustomerOrder> get past => [
    for (final order in orders)
      if (order.isFinal) order,
  ];
}

/// The signed-in customer's orders, newest first, a page at a time.
class OrdersHistoryController extends AsyncNotifier<OrdersPage> {
  int _page = 1;

  @override
  Future<OrdersPage> build() async {
    final signedIn = ref.watch(sessionControllerProvider.select((s) => s.signedIn));
    if (!signedIn) return OrdersPage.empty;
    _page = 1;
    final orders = await ref.watch(customerApiProvider).orders();
    return OrdersPage(orders: orders, hasMore: orders.length >= ordersPageSize);
  }

  /// Appends the next page. A failure keeps what is shown.
  Future<void> loadMore() async {
    final current = state.value;
    if (current == null || !current.hasMore || current.loadingMore) return;
    state = AsyncData(
      OrdersPage(orders: current.orders, hasMore: current.hasMore, loadingMore: true),
    );
    try {
      final next = await ref.read(customerApiProvider).orders(page: _page + 1);
      if (!ref.mounted) return;
      _page++;
      state = AsyncData(
        OrdersPage(orders: [...current.orders, ...next], hasMore: next.length >= ordersPageSize),
      );
    } on AppFailure {
      if (ref.mounted) state = AsyncData(current);
    }
  }
}

final ordersHistoryProvider = AsyncNotifierProvider.autoDispose<OrdersHistoryController, OrdersPage>(
  OrdersHistoryController.new,
  retry: featureRetry,
);

/// One order of the signed-in customer (C5).
final orderDetailProvider = FutureProvider.autoDispose.family<CustomerOrder, String>(
  (ref, code) => ref.watch(customerApiProvider).order(code),
  retry: featureRetry,
);

/// What a reorder brought back.
@immutable
class ReorderResult {
  const ReorderResult({required this.slug, required this.unavailable});

  /// The storefront to open.
  final String slug;

  /// Items that couldn't come back (sold out, removed, option removed).
  final List<UnavailableItem> unavailable;
}

/// C6 → storefront → cart: rebuilds the cart from order [code] against
/// today's menu, and leaves a [ReorderNotice] for the storefront to open
/// the cart drawer with. [confirmReplace] runs first when the cart already
/// holds something; false cancels (returns null).
Future<ReorderResult?> reorderInto({
  required CustomerApi api,
  required CartController cart,
  required ReorderNoticeController notices,
  required String code,
  PickedLocation? location,
  Future<bool> Function()? confirmReplace,
}) async {
  if (confirmReplace != null && !await confirmReplace()) return null;
  final draft = await api.reorder(code);
  final store = await api.storefront(draft.brandSlug, lat: location?.lat, lng: location?.lng);
  final unavailable = cart.loadReorder(draft, store);
  final slug = draft.brandSlug.isEmpty ? store.brand.slug : draft.brandSlug;
  notices.post(ReorderNotice(slug: slug, unavailable: unavailable));
  return ReorderResult(slug: slug, unavailable: unavailable);
}

/// The one-tap reorder from a screen: rebuilds the cart and opens the
/// brand's storefront with the cart drawer open. Failures show a snackbar.
Future<void> reorderAndOpen(BuildContext context, WidgetRef ref, CustomerOrder order) async {
  final messenger = ScaffoldMessenger.of(context);
  final router = GoRouter.of(context);
  final cart = ref.read(cartControllerProvider);
  final prompt = ref.read(cartSwitchPromptProvider);
  try {
    final result = await reorderInto(
      api: ref.read(customerApiProvider),
      cart: ref.read(cartControllerProvider.notifier),
      notices: ref.read(reorderNoticeProvider.notifier),
      code: order.code,
      location: ref.read(locationControllerProvider),
      confirmReplace: cart.isEmpty ? null : () => prompt(cart.brandName, order.brandName),
    );
    if (result == null) return;
    router.go(AppRoutes.storefrontPath(result.slug));
  } on AppFailure catch (failure) {
    messenger
      ..hideCurrentSnackBar()
      ..showSnackBar(
        SnackBar(content: Text('${'customer.reorder.failed'.tr()} ${failureText(failure)}')),
      );
  }
}
