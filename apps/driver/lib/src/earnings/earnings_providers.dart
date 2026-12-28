import 'dart:async';

import 'package:core/core.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../data/data_providers.dart';
import '../data/models.dart';
import '../session/session_controller.dart';

/// Ties a provider to the signed-in driver, so the next one on this phone
/// never sees the last one's money.
void _forDriver(Ref ref) => ref.watch(currentUserProvider.select((user) => user?.id));

/// The today/week choice on the earnings screen.
class EarningsPeriodController extends Notifier<EarningsPeriod> {
  @override
  EarningsPeriod build() => EarningsPeriod.today;

  void choose(EarningsPeriod period) => state = period;
}

final earningsPeriodProvider = NotifierProvider<EarningsPeriodController, EarningsPeriod>(
  EarningsPeriodController.new,
);

/// D13 for one period. Invalidate it to refresh (pull to refresh, trip done).
final earningsProvider = FutureProvider.family<Earnings, EarningsPeriod>(
  (ref, period) {
    _forDriver(ref);
    return ref.watch(driverApiProvider).earnings(period);
  },
);

/// D15: cash in hand and the latest ledger rows.
final cashSummaryProvider = FutureProvider<CashSummary>(
  (ref) {
    _forDriver(ref);
    return ref.watch(driverApiProvider).cash();
  },
);

/// D14 shift history, loaded a page (20 shifts) at a time.
@immutable
class ShiftHistoryState {
  const ShiftHistoryState({
    this.items = const [],
    this.page = 0,
    this.lastPage = 1,
    this.total = 0,
    this.isLoading = false,
    this.failure,
  });

  final List<ShiftRecord> items;

  /// The last page loaded; 0 before the first load.
  final int page;
  final int lastPage;
  final int total;
  final bool isLoading;
  final AppFailure? failure;

  bool get hasMore => page < lastPage;
  bool get isInitialLoading => isLoading && items.isEmpty;

  ShiftHistoryState copyWith({
    List<ShiftRecord>? items,
    int? page,
    int? lastPage,
    int? total,
    bool? isLoading,
    AppFailure? failure,
    bool clearFailure = false,
  }) => ShiftHistoryState(
    items: items ?? this.items,
    page: page ?? this.page,
    lastPage: lastPage ?? this.lastPage,
    total: total ?? this.total,
    isLoading: isLoading ?? this.isLoading,
    failure: clearFailure ? null : (failure ?? this.failure),
  );
}

class ShiftHistoryController extends Notifier<ShiftHistoryState> {
  bool _busy = false;

  @override
  ShiftHistoryState build() {
    _forDriver(ref);
    _busy = false;
    unawaited(Future.microtask(loadMore));
    return const ShiftHistoryState(isLoading: true);
  }

  /// Loads the next page. Ignored while a load runs or when all are loaded.
  Future<void> loadMore() async {
    if (_busy) return;
    if (state.page > 0 && !state.hasMore) return;
    _busy = true;
    state = state.copyWith(isLoading: true, clearFailure: true);
    try {
      final page = await ref.read(driverApiProvider).shifts(page: state.page + 1);
      if (!ref.mounted) return;
      state = state.copyWith(
        items: [...state.items, ...page.items],
        page: page.currentPage,
        lastPage: page.lastPage,
        total: page.total,
        isLoading: false,
      );
    } on AppFailure catch (failure) {
      if (!ref.mounted) return;
      state = state.copyWith(isLoading: false, failure: failure);
    } finally {
      _busy = false;
    }
  }

  /// Starts again from page one.
  Future<void> reload() async {
    if (_busy) return;
    state = const ShiftHistoryState(isLoading: true);
    await loadMore();
  }
}

final shiftHistoryProvider = NotifierProvider<ShiftHistoryController, ShiftHistoryState>(
  ShiftHistoryController.new,
);
