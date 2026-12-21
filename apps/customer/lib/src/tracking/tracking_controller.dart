import 'dart:async';

import 'package:core/core.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../data/data_providers.dart';
import '../data/json.dart';
import '../data/models.dart';
import '../storefront/feature_kit.dart';

/// Which order a tracking page follows: the code and its public token.
typedef TrackingKey = ({String code, String token});

/// How often the page re-reads C9 when no live event arrived recently.
const trackingPollInterval = Duration(seconds: 20);

/// The live side of tracking: the public `track.{token}` channel.
///
/// An interface so tests can push events without a socket.
abstract interface class TrackingFeed {
  /// Events of [channel]. The stream stays open across reconnects.
  Stream<RealtimeEvent> open(String channel);

  /// Stops listening to [channel].
  Future<void> close(String channel);
}

/// [TrackingFeed] over the app's Reverb client (public channels need no auth).
class ReverbTrackingFeed implements TrackingFeed {
  ReverbTrackingFeed(this._client);

  final ReverbClient _client;

  @override
  Stream<RealtimeEvent> open(String channel) {
    _client.connect();
    return _client.subscribe(channel);
  }

  @override
  Future<void> close(String channel) => _client.unsubscribe(channel);
}

final trackingFeedProvider = Provider<TrackingFeed>(
  (ref) => ReverbTrackingFeed(ref.watch(realtimeProvider)),
);

/// Folds one realtime event into [current]:
/// - `tracking.updated` carries status, ETA and the driver;
/// - `tracking.driver` moves the driver marker.
///
/// Unknown events leave the state as it is.
Tracking applyTrackingEvent(Tracking current, RealtimeEvent event, {DateTime? now}) {
  final name = event.name.startsWith('.') ? event.name.substring(1) : event.name;
  if (name == Tracking.updatedEvent) {
    return current.copyWithUpdate(event.data, now: now);
  }
  if (name == Tracking.driverEvent) {
    final lat = optDouble(event.data['lat']);
    final lng = optDouble(event.data['lng']);
    if (lat == null || lng == null) return current;
    final at = optDateTime(event.data['updated_at']) ?? (now ?? DateTime.now()).toUtc();
    return current.copyWithDriver(lat, lng, at);
  }
  return current;
}

/// One public tracking page (C9): loads the order, listens on its channel
/// and polls every 20 s as a fallback. Both stop once the order is final.
class TrackingController extends AsyncNotifier<Tracking> {
  TrackingController(this.key);

  final TrackingKey key;

  TrackingFeed? _feed;
  String? _channel;
  StreamSubscription<RealtimeEvent>? _events;
  Timer? _poll;
  DateTime? _lastEventAt;

  @override
  Future<Tracking> build() async {
    ref.onDispose(_stop);
    final tracking = await ref.watch(customerApiProvider).track(key.code, key.token);
    if (!tracking.isFinal) _start(tracking.channel);
    return tracking;
  }

  /// Whether the live updates are still running (false once final).
  bool get isFollowing => _poll != null;

  /// Re-reads the order now (pull to refresh, back online).
  Future<void> refresh() => _fetch(force: true);

  void _start(String channel) {
    _stop();
    final feed = ref.read(trackingFeedProvider);
    _feed = feed;
    if (channel.isNotEmpty) {
      _channel = channel;
      _events = feed.open(channel).listen(_onEvent, onError: (Object _) {});
    }
    _poll = Timer.periodic(trackingPollInterval, (_) => unawaited(_fetch(force: false)));
  }

  void _onEvent(RealtimeEvent event) {
    final current = state.value;
    if (current == null) return;
    _lastEventAt = DateTime.now();
    final next = applyTrackingEvent(current, event);
    state = AsyncData(next);
    if (next.isFinal) _stop();
  }

  Future<void> _fetch({required bool force}) async {
    final last = _lastEventAt;
    if (!force && last != null && DateTime.now().difference(last) < trackingPollInterval) {
      return;
    }
    try {
      final fresh = await ref.read(customerApiProvider).track(key.code, key.token);
      if (!ref.mounted) return;
      state = AsyncData(fresh);
      if (fresh.isFinal) {
        _stop();
      } else if (_poll == null) {
        _start(fresh.channel);
      }
    } on AppFailure {
      // Keep showing the last known state; the next tick tries again.
    }
  }

  void _stop() {
    _poll?.cancel();
    _poll = null;
    unawaited(_events?.cancel());
    _events = null;
    final channel = _channel;
    final feed = _feed;
    _channel = null;
    if (channel != null && feed != null) unawaited(feed.close(channel));
  }
}

/// The road from the branch to the door, asked once per page. Any failure
/// reads as null: the map then draws the straight line.
final trackingRouteProvider = FutureProvider.autoDispose.family<TrackingRoute?, TrackingKey>((
  ref,
  key,
) async {
  try {
    return await ref.watch(customerApiProvider).trackRoute(key.code, key.token);
  } on Object {
    return null;
  }
});

final trackingControllerProvider = AsyncNotifierProvider.autoDispose
    .family<TrackingController, Tracking, TrackingKey>(TrackingController.new, retry: featureRetry);

/// The milestones the tracking page draws, in order.
enum TrackingStep { placed, accepted, preparing, ready, onTheWay, delivered }

/// The milestones of a [type] order.
List<TrackingStep> trackingSteps(OrderType type) => type == OrderType.delivery
    ? const [
        TrackingStep.placed,
        TrackingStep.accepted,
        TrackingStep.preparing,
        TrackingStep.onTheWay,
        TrackingStep.delivered,
      ]
    : const [
        TrackingStep.placed,
        TrackingStep.accepted,
        TrackingStep.preparing,
        TrackingStep.ready,
        TrackingStep.delivered,
      ];

/// Statuses that end an order without delivering it.
const failedStatuses = {
  'rejected',
  'cancelled_by_customer',
  'cancelled_by_branch',
  'failed_delivery',
  'refunded',
};

/// Index into [trackingSteps] reached by [status]; -1 for failed or
/// unknown statuses.
int trackingStepIndex(String status, OrderType type) {
  final delivery = type == OrderType.delivery;
  return switch (status) {
    'placed' || 'pending_acceptance' => 0,
    'accepted' => 1,
    'preparing' => 2,
    'ready' || 'driver_assigned' || 'driver_at_branch' => delivery ? 2 : 3,
    'picked_up' || 'on_the_way' || 'arrived' => 3,
    'delivered' => 4,
    _ => -1,
  };
}
