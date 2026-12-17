import 'dart:async';

import 'package:core/core.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../data/data_providers.dart';
import '../shared/listenable_bridge.dart';
import 'action_queue.dart';
import 'action_runner.dart';
import 'connectivity_service.dart';
import 'pending_action.dart';

/// Link + server reachability. Hooks a heartbeat interceptor into the shared
/// API client, so every response keeps it current.
final connectivityServiceProvider = Provider<ConnectivityService>((ref) {
  final api = ref.watch(apiClientProvider);
  final health = ref.watch(healthApiProvider);
  final service = ConnectivityService(probe: () async => (await health.check()).isSuccess);
  api.dio.interceptors.add(service.interceptor);
  service.start();
  ref.onDispose(() {
    api.dio.interceptors.remove(service.interceptor);
    unawaited(service.dispose());
  });
  return service;
});

/// True while API calls can reach the server.
final connectivityProvider = Provider<bool>(
  (ref) => watchListenable(ref, ref.watch(connectivityServiceProvider).online),
);

/// The persisted offline queue. Loads itself on first read.
final actionQueueProvider = Provider<ActionQueue>((ref) {
  final queue = ActionQueue(
    store: ref.watch(keyValueStoreProvider),
    transport: ApiActionTransport(ref.watch(apiClientProvider)),
    network: ref.watch(connectivityServiceProvider),
  );
  unawaited(queue.load());
  ref.onDispose(() => unawaited(queue.dispose()));
  return queue;
});

/// Actions waiting to sync, oldest first (drives the "will sync" chips).
final pendingActionsProvider = Provider<List<PendingAction>>(
  (ref) => watchListenable(ref, ref.watch(actionQueueProvider).pending),
);

/// Synced / dropped / conflicted notifications. Listen with `ref.listen`;
/// on `ActionConflicted` or `ActionDropped` refetch the trip.
final actionQueueEventsProvider = StreamProvider<QueueEvent>(
  (ref) => ref.watch(actionQueueProvider).events,
);

/// Execute-now-or-queue for trip steps and status changes.
final actionRunnerProvider = Provider<ActionRunner>(
  (ref) => ActionRunner(
    queue: ref.watch(actionQueueProvider),
    network: ref.watch(connectivityServiceProvider),
    api: ref.watch(driverApiProvider),
  ),
);
