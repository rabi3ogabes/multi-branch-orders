import 'dart:async';

import 'package:core/core.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../data/data_providers.dart';
import '../data/models.dart';
import '../session/session_controller.dart';
import 'manager_logic.dart';

/// The day the manager overview shows (device-local midnight). Today by default.
class ManagerDateController extends Notifier<DateTime> {
  @override
  DateTime build() => dateOnly(DateTime.now());

  void select(DateTime day) => state = dateOnly(day);
}

final managerDateProvider = NotifierProvider.autoDispose<ManagerDateController, DateTime>(
  ManagerDateController.new,
);

/// KPIs and the cash summary for one day.
@immutable
class ManagerReport {
  const ManagerReport({required this.kpis, required this.cash});

  final Kpis kpis;
  final CashSummary cash;
}

/// E8 + E9 for the selected day, fetched together. Failures come back as a
/// [Failure] (not thrown), so riverpod doesn't retry them on its own.
final managerReportProvider = FutureProvider.autoDispose<Result<ManagerReport>>((ref) async {
  final branchId = ref.watch(currentBranchProvider.select((branch) => branch?.id));
  final date = ref.watch(managerDateProvider);
  if (branchId == null) return const Failure<ManagerReport>(NotFoundFailure());

  final api = ref.watch(restaurantApiProvider);
  final kpisCall = api.kpis(branchId, date: date);
  final cashCall = api.cashSummary(branchId, date: date);
  final kpis = await kpisCall;
  final cash = await cashCall;

  final failure = kpis.failureOrNull ?? cash.failureOrNull;
  if (failure != null) return Failure<ManagerReport>(failure);
  return Success<ManagerReport>(ManagerReport(kpis: kpis.valueOrNull!, cash: cash.valueOrNull!));
});

/// Finished orders with filters and infinite scroll (E3).
class OrderHistoryController extends Notifier<HistoryState> {
  int _token = 0;

  @override
  HistoryState build() {
    ref.watch(currentBranchProvider.select((branch) => branch?.id));
    unawaited(Future<void>.microtask(refresh));
    return HistoryState(range: HistoryRange.lastWeek(DateTime.now()), isLoading: true);
  }

  void setRange(HistoryRange range) {
    if (range == state.range) return;
    state = state.restart(range: range);
    unawaited(refresh());
  }

  void setStatus(HistoryFilter status) {
    if (status == state.status) return;
    state = state.restart(status: status);
    unawaited(refresh());
  }

  void setCode(String code) {
    final trimmed = code.trim();
    if (trimmed == state.code) return;
    state = state.restart(code: trimmed);
    unawaited(refresh());
  }

  /// Reloads the first page with the current filters.
  Future<void> refresh() async {
    if (!ref.mounted) return;
    final token = ++_token;
    state = state.copyWith(isLoading: true, failure: null);
    final result = await _fetch(page: 1);
    if (!ref.mounted || token != _token || result == null) return;
    switch (result) {
      case Success(value: final page):
        state = state.withPage(page, pageNumber: 1);
      case Failure(:final failure):
        state = state.copyWith(isLoading: false, failure: failure);
    }
  }

  /// Loads the next page, if there is one and nothing else is loading.
  Future<void> loadMore() async {
    final current = state;
    if (current.isLoading || current.isLoadingMore || !current.hasMore) return;
    final token = _token;
    final next = current.page + 1;
    state = current.copyWith(isLoadingMore: true, loadMoreFailed: false);
    final result = await _fetch(page: next);
    // A filter change since then makes this page meaningless.
    if (!ref.mounted || token != _token || result == null) return;
    switch (result) {
      case Success(value: final page):
        state = state.withPage(page, pageNumber: next);
      case Failure():
        state = state.copyWith(isLoadingMore: false, loadMoreFailed: true);
    }
  }

  Future<Result<OrderHistoryPage>?> _fetch({required int page}) async {
    final branchId = ref.read(currentBranchProvider)?.id;
    if (branchId == null) return null;
    final filters = state;
    return ref
        .read(restaurantApiProvider)
        .orderHistory(
          branchId,
          from: filters.range.from,
          to: filters.range.to,
          status: filters.status,
          query: filters.code.isEmpty ? null : filters.code,
          page: page,
        );
  }
}

final orderHistoryProvider = NotifierProvider.autoDispose<OrderHistoryController, HistoryState>(
  OrderHistoryController.new,
);

/// One order with items and timeline (E10), for the read-only detail sheet.
final orderDetailProvider = FutureProvider.autoDispose.family<Result<Order>, String>(
  (ref, code) => ref.watch(restaurantApiProvider).order(code),
);
