import 'dart:convert';

/// One frame of the Pusher protocol (v7), which Laravel Reverb speaks.
///
/// Pusher double-encodes `data`: it is usually a JSON *string* holding JSON.
/// [decode] unwraps that, so callers always get a map.
class PusherMessage {
  const PusherMessage({required this.event, this.channel, this.data = const {}});

  final String event;
  final String? channel;
  final Map<String, Object?> data;

  static const connectionEstablished = 'pusher:connection_established';
  static const error = 'pusher:error';
  static const ping = 'pusher:ping';
  static const pong = 'pusher:pong';
  static const subscribe = 'pusher:subscribe';
  static const unsubscribe = 'pusher:unsubscribe';
  static const subscriptionSucceeded = 'pusher_internal:subscription_succeeded';
  static const subscriptionError = 'pusher:subscription_error';

  bool get isInternal => event.startsWith('pusher:') || event.startsWith('pusher_internal:');

  /// Returns null for frames that are not valid JSON objects (ignored).
  static PusherMessage? decode(Object? raw) {
    if (raw is! String) return null;
    final Object? json;
    try {
      json = jsonDecode(raw);
    } on FormatException {
      return null;
    }
    if (json is! Map<String, Object?>) return null;
    final event = json['event'];
    if (event is! String) return null;

    return PusherMessage(
      event: event,
      channel: json['channel'] as String?,
      data: _decodeData(json['data']),
    );
  }

  static Map<String, Object?> _decodeData(Object? data) {
    if (data is Map<String, Object?>) return data;
    if (data is String && data.isNotEmpty) {
      try {
        final inner = jsonDecode(data);
        if (inner is Map<String, Object?>) return inner;
        return {'value': inner};
      } on FormatException {
        return {'value': data};
      }
    }
    return const {};
  }

  String encode() => jsonEncode({
    'event': event,
    'channel': ?channel,
    'data': data,
  });

  static PusherMessage subscribeTo(String channel, {String? auth, String? channelData}) =>
      PusherMessage(
        event: subscribe,
        data: {'channel': channel, 'auth': ?auth, 'channel_data': ?channelData},
      );

  static PusherMessage unsubscribeFrom(String channel) =>
      PusherMessage(event: unsubscribe, data: {'channel': channel});

  static const PusherMessage pongFrame = PusherMessage(event: pong);
  static const PusherMessage pingFrame = PusherMessage(event: ping);
}

/// An application event delivered on a channel, e.g. `OrderStatusChanged`.
class RealtimeEvent {
  const RealtimeEvent({required this.channel, required this.name, required this.data});

  final String channel;

  /// Laravel sends the broadcastAs() name, or the class name with a leading dot.
  final String name;
  final Map<String, Object?> data;

  @override
  String toString() => 'RealtimeEvent($channel, $name)';
}
