import 'dart:async';

import 'package:core/core.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import '../board/board_controller.dart';
import '../offline/offline_providers.dart';
import '../realtime/branch_feed.dart';

/// What the connection banner shows: offline when the API is unreachable,
/// reconnecting while the live feed is down, otherwise nothing.
final connectionStatusProvider = Provider<ConnectionStatus>((ref) {
  if (!ref.watch(isOnlineProvider)) return ConnectionStatus.offline;
  final hasFeed = ref.watch(branchFeedProvider) != null;
  if (hasFeed && ref.watch(realtimeStateProvider) != RealtimeState.connected) {
    return ConnectionStatus.connecting;
  }
  return ConnectionStatus.online;
});

/// While the banner says "Reconnecting…", the board reloads every
/// [BoardController.fallbackPoll] instead of waiting for its minute's safety
/// poll: orders keep arriving when the live feed cannot connect. Watched by
/// the shell; the timer stops as soon as the feed is back (or offline,
/// where the offline queue takes over).
final boardFallbackPollProvider = Provider<void>((ref) {
  if (ref.watch(connectionStatusProvider) != ConnectionStatus.connecting) return;
  final timer = Timer.periodic(
    BoardController.fallbackPoll,
    (_) => unawaited(ref.read(boardControllerProvider.notifier).refresh()),
  );
  ref.onDispose(timer.cancel);
});
