import 'package:core/core.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import '../offline/offline_providers.dart';
import '../realtime/driver_feed.dart';

/// What the connection banner shows: offline when the API is unreachable,
/// reconnecting while the live feed is down, otherwise nothing.
final connectionStatusProvider = Provider<ConnectionStatus>((ref) {
  if (!ref.watch(connectivityProvider)) return ConnectionStatus.offline;
  final hasFeed = ref.watch(driverFeedProvider) != null;
  if (hasFeed && ref.watch(realtimeStateProvider) != RealtimeState.connected) {
    return ConnectionStatus.connecting;
  }
  return ConnectionStatus.online;
});
