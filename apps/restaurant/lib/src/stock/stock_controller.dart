import 'dart:async';

import 'package:core/core.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../data/data_providers.dart';
import '../data/models.dart';
import '../data/restaurant_api.dart';
import '../offline/action_queue.dart';
import '../offline/action_runner.dart';
import '../offline/offline_providers.dart';
import '../offline/pending_action.dart';
import '../realtime/branch_event.dart';
import '../realtime/branch_feed.dart';
import '../session/session_controller.dart';
import 'stock_search.dart';

/// Reads the stock menu and toggles items. The live implementation sends
/// toggles through the offline queue; tests override [stockGatewayProvider].
abstract interface class StockGateway {
  Future<Result<StockMenu>> load(int branchId);

  Future<ActionOutcome<StockToggleResult>> setStock(
    int branchId, {
    required StockItemType type,
    required int id,
    required bool available,
    required StockUntil until,
  });
}

class ApiStockGateway implements StockGateway {
  const ApiStockGateway({required RestaurantApi api, required ActionRunner runner})
    : _api = api,
      _runner = runner;

  final RestaurantApi _api;
  final ActionRunner _runner;

  @override
  Future<Result<StockMenu>> load(int branchId) => _api.stock(branchId);

  @override
  Future<ActionOutcome<StockToggleResult>> setStock(
    int branchId, {
    required StockItemType type,
    required int id,
    required bool available,
    required StockUntil until,
  }) => _runner.setStock(branchId, type: type, id: id, available: available, until: until);
}

final stockGatewayProvider = Provider<StockGateway>(
  (ref) => ApiStockGateway(
    api: ref.watch(restaurantApiProvider),
    runner: ref.watch(actionRunnerProvider),
  ),
);

/// The stock screen's state: the menu (with optimistic changes applied),
/// load progress and the toggles still waiting for the server.
@immutable
class StockState {
  const StockState({
    this.menu,
    this.isLoading = false,
    this.failure,
    this.inFlight = const {},
    this.untilChoices = const {},
  });

  /// Null until the first load succeeds.
  final StockMenu? menu;
  final bool isLoading;

  /// The last load failure. Kept next to a stale [menu] after a failed refresh.
  final AppFailure? failure;

  /// Toggles sent but not answered yet, with the availability asked for.
  final Map<StockKey, bool> inFlight;

  /// How each item was switched off on this tablet, until the server
  /// reports the exact time it comes back.
  final Map<StockKey, StockUntil> untilChoices;

  StockState copyWith({
    StockMenu? menu,
    bool? isLoading,
    AppFailure? failure,
    bool clearFailure = false,
    Map<StockKey, bool>? inFlight,
    Map<StockKey, StockUntil>? untilChoices,
  }) => StockState(
    menu: menu ?? this.menu,
    isLoading: isLoading ?? this.isLoading,
    failure: clearFailure ? null : (failure ?? this.failure),
    inFlight: inFlight ?? this.inFlight,
    untilChoices: untilChoices ?? this.untilChoices,
  );
}

/// Loads the menu availability for the current branch, toggles items
/// optimistically and keeps in step with other tablets.
class StockController extends Notifier<StockState> {
  int? _branchId;
  int _loadToken = 0;

  @override
  StockState build() {
    final branchId = ref.watch(currentBranchProvider.select((branch) => branch?.id));
    _branchId = branchId;

    ref.listen<AsyncValue<BranchEvent>>(branchEventsProvider, (_, next) {
      if (next case AsyncData(:final value)) _onBranchEvent(value);
    });
    ref.listen<AsyncValue<QueueEvent>>(actionQueueEventsProvider, (_, next) {
      if (next case AsyncData(:final value)) _onQueueEvent(value);
    });

    if (branchId == null) return const StockState();
    unawaited(Future<void>.microtask(load));
    return const StockState(isLoading: true);
  }

  /// (Re)loads the menu. Returns the failure, if any; a stale menu stays visible.
  Future<AppFailure?> load() async {
    final branchId = _branchId;
    if (branchId == null || !ref.mounted) return null;
    final token = ++_loadToken;
    final gateway = ref.read(stockGatewayProvider);
    state = state.copyWith(isLoading: true);

    final result = await gateway.load(branchId);
    if (!ref.mounted || token != _loadToken) return null;

    switch (result) {
      case Success(value: final menu):
        // Toggles still on their way win over the snapshot.
        var merged = menu;
        for (final entry in state.inFlight.entries) {
          merged = merged.withAvailability(
            type: entry.key.type,
            id: entry.key.id,
            available: entry.value,
          );
        }
        state = state.copyWith(menu: merged, isLoading: false, clearFailure: true);
        return null;
      case Failure(:final failure):
        state = state.copyWith(isLoading: false, failure: failure);
        return failure;
    }
  }

  /// Switches [key] on or off. Off takes [until]; on is immediate.
  ///
  /// Updates the list at once, keeps the change if it was sent or queued,
  /// and rolls it back if the server refused it (returning the failure).
  Future<AppFailure?> setAvailability(
    StockKey key, {
    required bool available,
    StockUntil until = StockUntil.manual,
  }) async {
    final branchId = _branchId;
    final menu = state.menu;
    if (branchId == null || menu == null || state.inFlight.containsKey(key)) return null;
    final previous = stockItemState(menu, key);
    if (previous == null || previous.available == available) return null;
    final previousChoice = state.untilChoices[key];

    final choices = Map<StockKey, StockUntil>.of(state.untilChoices);
    if (available) {
      choices.remove(key);
    } else {
      choices[key] = until;
    }
    state = state.copyWith(
      menu: menu.withAvailability(type: key.type, id: key.id, available: available),
      inFlight: {...state.inFlight, key: available},
      untilChoices: choices,
    );

    final outcome = await ref
        .read(stockGatewayProvider)
        .setStock(branchId, type: key.type, id: key.id, available: available, until: until);
    if (!ref.mounted) return null;

    final inFlight = Map<StockKey, bool>.of(state.inFlight)..remove(key);
    final current = state.menu ?? menu;
    switch (outcome) {
      case ActionDone(:final value):
        state = state.copyWith(
          menu: current.withAvailability(
            type: key.type,
            id: key.id,
            available: value.isAvailable,
            outOfStockUntil: value.outOfStockUntil,
          ),
          inFlight: inFlight,
        );
        return null;
      case ActionQueued():
        // Stays as the user set it; the shell shows the sync count.
        state = state.copyWith(inFlight: inFlight);
        return null;
      case ActionFailed(:final failure):
        final restored = Map<StockKey, StockUntil>.of(state.untilChoices);
        if (previousChoice == null) {
          restored.remove(key);
        } else {
          restored[key] = previousChoice;
        }
        state = state.copyWith(
          menu: current.withAvailability(
            type: key.type,
            id: key.id,
            available: previous.available,
            outOfStockUntil: previous.until,
          ),
          inFlight: inFlight,
          untilChoices: restored,
        );
        return failure;
    }
  }

  void _onBranchEvent(BranchEvent event) {
    if (event is FeedConnected) {
      // Events may have been missed while the socket was down.
      if (event.isReconnect) unawaited(load());
      return;
    }
    if (event is! MenuStockChanged) return;
    final menu = state.menu;
    if (menu == null) return;
    final key = (type: event.type, id: event.id);
    // Our own request is still deciding this item.
    if (state.inFlight.containsKey(key)) return;
    state = state.copyWith(
      menu: menu.withAvailability(
        type: event.type,
        id: event.id,
        available: event.available,
        outOfStockUntil: event.outOfStockUntil,
      ),
      untilChoices: Map<StockKey, StockUntil>.of(state.untilChoices)..remove(key),
    );
  }

  void _onQueueEvent(QueueEvent event) {
    if (event.action.kind != ActionKinds.stockToggle) return;
    // A queued toggle was refused later: show the server's truth again.
    if (event is ActionDropped || event is ActionConflicted) unawaited(load());
  }
}

final stockControllerProvider = NotifierProvider.autoDispose<StockController, StockState>(
  StockController.new,
);

/// Items with a toggle waiting in the offline queue (from the queue's meta).
Set<StockKey> queuedStockKeys(List<PendingAction> pending) => {
  for (final action in pending)
    if (action.kind == ActionKinds.stockToggle)
      if ((StockItemType.fromJson(action.meta['type']), _intOf(action.meta['id']))
          case (final StockItemType type, final int id))
        (type: type, id: id),
};

int? _intOf(Object? value) => switch (value) {
  final int v => v,
  final num v => v.toInt(),
  final String v => int.tryParse(v),
  _ => null,
};
