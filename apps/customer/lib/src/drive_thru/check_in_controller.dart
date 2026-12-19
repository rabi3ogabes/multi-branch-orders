import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../data/data_providers.dart';
import '../data/models.dart';
import '../orders/orders_providers.dart';

/// A drive-thru order as its owner sees it (the car, the lanes, the
/// check-ins, the distance while they share their location), kept current by
/// the check-ins and the shared location.
class CheckInController extends AsyncNotifier<CustomerOrder> {
  CheckInController(this.code);

  final String code;

  @override
  Future<CustomerOrder> build() => ref.watch(orderDetailProvider(code).future);

  /// "I'm on my way": the kitchen times the bag to it.
  Future<void> onTheWay() async {
    final order = await ref.read(customerApiProvider).onTheWay(code);
    if (ref.mounted) state = AsyncData(order);
  }

  /// "I'm here", in [lane] (1-based) when the branch has several.
  Future<void> arrived({int? lane}) async {
    final order = await ref.read(customerApiProvider).arrived(code, lane: lane);
    if (ref.mounted) state = AsyncData(order);
  }

  /// Shows [order] as the server returned it elsewhere (a shared location).
  void apply(CustomerOrder order) {
    if (ref.mounted) state = AsyncData(order);
  }
}

final checkInProvider = AsyncNotifierProvider.autoDispose
    .family<CheckInController, CustomerOrder, String>(CheckInController.new);
