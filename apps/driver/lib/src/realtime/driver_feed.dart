import 'dart:async';

import 'package:core/core.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../data/data_providers.dart';
import '../data/driver_api.dart';
import '../data/json.dart';
import '../session/push_registrar.dart';
import '../session/session_controller.dart';
import '../shared/listenable_bridge.dart';
import 'driver_event.dart';

/// Push `type` values (FCM data messages; every value is a string).
abstract final class DriverPushTypes {
  static const offer = 'driver.offer';
  static const tripWithdrawn = 'driver.trip_withdrawn';
  static const tripUpdated = 'driver.trip_updated';
}

/// Live events for one driver: Reverb (`private-driver.{userId}`) merged
/// with the pushes the app sees while it runs.
///
/// - Uses the app-wide [ReverbClient], which reconnects with backoff and
///   re-subscribes by itself. Every (re)connection is reported on
///   [connections] so screens resync from REST.
/// - A push only carries ids, so an offer or trip push is resolved through
///   D4 / D7 before it becomes an [OfferNew] / [TripUpdated].
/// - The same offer arriving twice (socket and push) is emitted once.
class DriverFeed {
  DriverFeed({
    required ReverbClient client,
    required this.userId,
    required DriverApi api,
    Stream<Map<String, Object?>>? pushes,
  }) : _client = client,
       _api = api,
       _pushes = pushes;

  final ReverbClient _client;
  final DriverApi _api;
  final Stream<Map<String, Object?>>? _pushes;

  /// The user id (not the driver id): it authorises the private channel.
  final int userId;

  final StreamController<DriverEvent> _events = StreamController<DriverEvent>.broadcast();
  final StreamController<int> _connections = StreamController<int>.broadcast();

  /// Recent offer ids, oldest first (a set literal keeps insertion order).
  final Set<int> _seenOffers = <int>{};
  StreamSubscription<RealtimeEvent>? _socketSub;
  StreamSubscription<Map<String, Object?>>? _pushSub;
  int _reconnects = -1;
  bool _started = false;
  bool _disposed = false;

  String get channel => 'private-driver.$userId';

  /// Typed events: [OfferNew], [OfferWithdrawn], [TripUpdated], [TripWithdrawn].
  Stream<DriverEvent> get events => _events.stream;

  /// Emits after every socket (re)connection how many times it came back: 0
  /// for the first one, then 1, 2… (events may have been missed: refetch). A
  /// count, because a provider drops a value equal to the last one.
  Stream<int> get connections => _connections.stream;

  /// Subscribes and opens the socket. Called by [driverFeedProvider].
  void start() {
    if (_started) return;
    _started = true;
    _socketSub = _client
        .subscribe(channel)
        .listen(
          (event) {
            final parsed = DriverEvent.parse(event);
            if (parsed != null) _emit(parsed);
          },
          // Authorisation errors surface here; the client keeps retrying.
          onError: (Object error) => debugPrint('DriverFeed $channel: $error'),
        );
    _pushSub = _pushes?.listen((data) => unawaited(onPush(data)));
    _client.state.addListener(_onState);
    _client.connect();
    if (_client.state.value == RealtimeState.connected) _onState();
  }

  /// Turns a push's `data` into an event. Public for tests.
  Future<void> onPush(Map<String, Object?> data) async {
    try {
      switch (optString(data['type'])) {
        case DriverPushTypes.offer:
          final offer = await _api.currentOffer();
          if (offer != null) _emit(OfferNew(offer));
        case DriverPushTypes.tripUpdated:
          final trip = await _api.currentTrip();
          if (trip != null) _emit(TripUpdated(trip));
        case DriverPushTypes.tripWithdrawn:
          final tripId = optInt(data['trip_id']);
          if (tripId != null) {
            _emit(TripWithdrawn(tripId: tripId, reason: stringOr(data['reason'], 'manual')));
          }
      }
    } on AppFailure catch (failure) {
      // Polling and the socket catch up; nothing to show.
      debugPrint('DriverFeed: push lookup failed: $failure');
    }
  }

  Future<void> dispose() async {
    _disposed = true;
    _client.state.removeListener(_onState);
    await _socketSub?.cancel();
    await _pushSub?.cancel();
    await _client.unsubscribe(channel);
    await _events.close();
    await _connections.close();
  }

  void _onState() {
    if (_client.state.value != RealtimeState.connected || _connections.isClosed) return;
    _connections.add(++_reconnects);
  }

  void _emit(DriverEvent event) {
    if (_disposed || _events.isClosed) return;
    switch (event) {
      case OfferNew(:final offer):
        // Shown once, even when the socket and a push both deliver it.
        if (!_remember(offer.id)) return;
      case OfferWithdrawn(:final offerId):
        // A late push for a withdrawn offer must not reopen it.
        _remember(offerId);
      case TripUpdated():
      case TripWithdrawn():
        break;
    }
    _events.add(event);
  }

  /// Records [offerId]; false when it was already seen.
  bool _remember(int offerId) {
    if (_seenOffers.contains(offerId)) return false;
    _seenOffers.add(offerId);
    while (_seenOffers.length > 32) {
      _seenOffers.remove(_seenOffers.first);
    }
    return true;
  }
}

/// The feed for the signed-in driver; null while signed out. Prefer
/// [driverEventsProvider].
final driverFeedProvider = Provider<DriverFeed?>((ref) {
  final userId = ref.watch(currentUserProvider.select((user) => user?.id));
  if (userId == null) return null;
  final feed = DriverFeed(
    client: ref.watch(realtimeClientProvider),
    userId: userId,
    api: ref.watch(driverApiProvider),
    pushes: ref.watch(pushRegistrarProvider).messages,
  )..start();
  ref.onDispose(() => unawaited(feed.dispose()));
  return feed;
});

/// Driver events as a provider. `ref.listen(driverEventsProvider, …)` to
/// react to each one.
final driverEventsProvider = StreamProvider<DriverEvent>((ref) {
  final feed = ref.watch(driverFeedProvider);
  return feed?.events ?? const Stream<DriverEvent>.empty();
});

/// Socket (re)connections: above 0 for a reconnect. Refetch on it.
final feedConnectionsProvider = StreamProvider<int>((ref) {
  final feed = ref.watch(driverFeedProvider);
  return feed?.connections ?? const Stream<int>.empty();
});

/// Socket state for the connection banner.
final realtimeStateProvider = Provider<RealtimeState>(
  (ref) => watchListenable(ref, ref.watch(realtimeClientProvider).state),
);
