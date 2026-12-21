import 'dart:async';

import 'package:core/core.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../board/board_scope.dart';
import '../session/session_controller.dart';
import '../shared/listenable_bridge.dart';
import 'branch_event.dart';

/// Live events for one branch over Reverb (`private-branch.{id}`).
///
/// Uses the app-wide [ReverbClient]: it reconnects with backoff and
/// re-subscribes by itself. Each time the socket comes back the feed emits
/// [FeedConnected] so screens resync from REST.
class BranchFeed {
  BranchFeed({required ReverbClient client, required this.branchId}) : _client = client;

  final ReverbClient _client;
  final int branchId;

  final StreamController<BranchEvent> _events = StreamController<BranchEvent>.broadcast();
  StreamSubscription<RealtimeEvent>? _sub;
  bool _hasConnected = false;
  bool _started = false;

  String get channel => 'private-branch.$branchId';

  /// Typed events, including [FeedConnected] after every (re)connection.
  Stream<BranchEvent> get events => _events.stream;

  /// Subscribes and opens the socket. Called by [branchFeedProvider].
  void start() {
    if (_started) return;
    _started = true;
    _sub = _client
        .subscribe(channel)
        .listen(
          (event) => _emit(BranchEvent.parse(event)),
          // Authorisation errors surface here; the client keeps retrying.
          onError: (Object error) => debugPrint('BranchFeed $channel: $error'),
        );
    _client.state.addListener(_onState);
    _client.connect();
    if (_client.state.value == RealtimeState.connected) _onState();
  }

  Future<void> dispose() async {
    _client.state.removeListener(_onState);
    await _sub?.cancel();
    await _client.unsubscribe(channel);
    await _events.close();
  }

  void _onState() {
    if (_client.state.value != RealtimeState.connected) return;
    _emit(FeedConnected(isReconnect: _hasConnected));
    _hasConnected = true;
  }

  void _emit(BranchEvent event) {
    if (!_events.isClosed) _events.add(event);
  }
}

/// The feed for the selected branch; null while signed out. Rebuilt when the
/// branch changes. Prefer [branchEventsProvider] or `feed.events` directly.
final branchFeedProvider = Provider<BranchFeed?>((ref) {
  final branchId = ref.watch(currentBranchProvider.select((branch) => branch?.id));
  if (branchId == null) return null;
  final feed = BranchFeed(client: ref.watch(realtimeClientProvider), branchId: branchId)..start();
  ref.onDispose(() => unawaited(feed.dispose()));
  return feed;
});

/// Branch events as a provider. Use `ref.listen(branchEventsProvider, ...)`
/// to react to each one (riverpod pauses it while nobody listens).
final branchEventsProvider = StreamProvider<BranchEvent>((ref) {
  final feed = ref.watch(branchFeedProvider);
  return feed?.events ?? const Stream<BranchEvent>.empty();
});

/// Live events for the board: the signed-in branch's feed, plus one feed for
/// every other branch while the board shows "All branches". The socket
/// counts subscribers per channel, so these never cut off [branchFeedProvider].
final boardEventsProvider = StreamProvider<BranchEvent>((ref) {
  final current = ref.watch(branchFeedProvider);
  final otherIds = [
    for (final id in ref.watch(boardBranchIdsProvider))
      if (id != current?.branchId) id,
  ];
  if (otherIds.isEmpty) return current?.events ?? const Stream<BranchEvent>.empty();

  final client = ref.watch(realtimeClientProvider);
  final others = [for (final id in otherIds) BranchFeed(client: client, branchId: id)..start()];
  final feeds = [?current, ...others];

  final merged = StreamController<BranchEvent>();
  final subscriptions = [for (final feed in feeds) feed.events.listen(merged.add)];
  ref.onDispose(() {
    for (final subscription in subscriptions) {
      unawaited(subscription.cancel());
    }
    for (final feed in others) {
      unawaited(feed.dispose());
    }
    unawaited(merged.close());
  });
  return merged.stream;
});

/// Socket state for the connection banner.
final realtimeStateProvider = Provider<RealtimeState>(
  (ref) => watchListenable(ref, ref.watch(realtimeClientProvider).state),
);
