import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../data/data_providers.dart';
import '../data/key_value_store.dart';
import '../session/session_controller.dart';

/// What the board shows: the branch the tablet is signed in to, or every
/// branch the staff member works at, side by side on one board.
enum BoardScope {
  branch,
  all;

  static BoardScope fromWire(String? value) => value == all.name ? all : branch;
}

/// The board scope the staff member picked, kept across restarts.
class BoardScopeController extends Notifier<BoardScope> {
  @override
  BoardScope build() {
    unawaited(_load());
    return BoardScope.branch;
  }

  Future<void> set(BoardScope scope) async {
    state = scope;
    try {
      await ref.read(keyValueStoreProvider).write(StoreKeys.boardScope, scope.name);
    } on Object catch (error) {
      debugPrint('Board scope: could not save: $error');
    }
  }

  Future<void> _load() async {
    try {
      final saved = await ref.read(keyValueStoreProvider).read(StoreKeys.boardScope);
      if (ref.mounted && saved != null) state = BoardScope.fromWire(saved);
    } on Object catch (error) {
      debugPrint('Board scope: ignoring unreadable value: $error');
    }
  }
}

final boardScopeProvider = NotifierProvider<BoardScopeController, BoardScope>(
  BoardScopeController.new,
);

/// The branches the staff member works at, by id, while signed in.
final staffBranchNamesProvider = Provider<Map<int, String>>((ref) {
  final session = ref.watch(sessionControllerProvider);
  if (session is! SessionSignedIn) return const {};
  return {for (final branch in session.branches) branch.id: branch.name};
});

/// "All branches" is only offered to staff of more than one branch.
final canShowAllBranchesProvider = Provider<bool>(
  (ref) => ref.watch(staffBranchNamesProvider.select((names) => names.length > 1)),
);

/// The scope in effect: [BoardScope.all] only when it is offered.
final effectiveBoardScopeProvider = Provider<BoardScope>(
  (ref) => ref.watch(canShowAllBranchesProvider) ? ref.watch(boardScopeProvider) : BoardScope.branch,
);

/// The branch ids the board covers, as a stable key ("1,2,7"): the signed-in
/// branch alone, or every branch of the staff member on "All branches".
final boardBranchIdsProvider = Provider<List<int>>((ref) {
  final current = ref.watch(currentBranchProvider.select((branch) => branch?.id));
  if (current == null) return const [];
  if (ref.watch(effectiveBoardScopeProvider) == BoardScope.branch) return [current];
  final key = ref.watch(staffBranchNamesProvider.select((names) => (names.keys.toList()..sort()).join(',')));
  return [for (final id in key.split(',')) ?int.tryParse(id)];
});
