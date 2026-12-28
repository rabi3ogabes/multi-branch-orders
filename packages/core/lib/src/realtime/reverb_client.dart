import 'dart:async';
import 'dart:math' as math;

import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import 'package:web_socket_channel/web_socket_channel.dart';

import '../auth/token_storage.dart';
import 'pusher_message.dart';

enum RealtimeState { disconnected, connecting, connected }

/// Minimal socket surface, so tests can swap in a fake.
abstract interface class RealtimeSocket {
  Stream<Object?> get stream;
  void send(String frame);
  Future<void> close();
}

typedef SocketConnector = RealtimeSocket Function(Uri uri);

class _WebSocketAdapter implements RealtimeSocket {
  _WebSocketAdapter(Uri uri) : _channel = WebSocketChannel.connect(uri);
  final WebSocketChannel _channel;

  @override
  Stream<Object?> get stream => _channel.stream;

  @override
  void send(String frame) => _channel.sink.add(frame);

  @override
  Future<void> close() async => _channel.sink.close();
}

/// Signs a private/presence channel subscription. Returns the `auth`
/// string (and `channel_data` for presence channels).
typedef ChannelAuthorizer =
    Future<({String auth, String? channelData})> Function(String socketId, String channel);

/// Pusher-protocol client for Laravel Reverb.
///
/// - Reconnects with exponential backoff (1s → 30s, with jitter).
/// - Re-subscribes every channel after a reconnect, so callers subscribe once
///   and keep their stream.
/// - Asks again for a channel whose authorisation failed, so one lost request
///   does not leave a connected app without its events.
/// - Answers server pings and pings back when idle, so a dead socket is
///   detected even behind proxies that drop silent connections.
class ReverbClient {
  ReverbClient({
    required this.uri,
    required ChannelAuthorizer authorizer,
    SocketConnector? connector,
    this.authRetryDelay = const Duration(seconds: 5),
  }) : _authorizer = authorizer,
       _connector = connector ?? _WebSocketAdapter.new;

  /// Authorises private channels against Laravel's `/api/broadcasting/auth`
  /// using the Sanctum token.
  factory ReverbClient.forLaravel({
    required Uri uri,
    required Uri authUri,
    required Dio dio,
    required TokenStorage tokens,
    SocketConnector? connector,
  }) {
    return ReverbClient(
      uri: uri,
      connector: connector,
      authorizer: (socketId, channel) async {
        final token = await tokens.read();
        final response = await dio.postUri<Map<String, Object?>>(
          authUri,
          data: {'socket_id': socketId, 'channel_name': channel},
          options: Options(
            headers: {
              'Accept': 'application/json',
              'Authorization': ?(token == null ? null : 'Bearer $token'),
            },
          ),
        );
        final body = response.data ?? const {};
        return (auth: body['auth']! as String, channelData: body['channel_data'] as String?);
      },
    );
  }

  final Uri uri;

  /// Wait before a failed channel authorisation is tried again; doubles with
  /// each failure, up to a minute.
  final Duration authRetryDelay;
  final ChannelAuthorizer _authorizer;
  final SocketConnector _connector;

  final _state = ValueNotifier<RealtimeState>(RealtimeState.disconnected);
  final Map<String, StreamController<RealtimeEvent>> _channels = {};

  /// How many [subscribe] calls hold each channel: the last [unsubscribe]
  /// leaves it, so two listeners of one channel never cut each other off.
  final Map<String, int> _holders = {};

  /// Channels waiting to ask for their authorisation again.
  final Map<String, Timer> _authRetries = {};

  RealtimeSocket? _socket;
  StreamSubscription<Object?>? _socketSub;
  Timer? _reconnectTimer;
  Timer? _activityTimer;
  Timer? _pongTimer;
  String? _socketId;
  Duration _activityTimeout = const Duration(seconds: 30);
  int _attempt = 0;
  bool _wantConnected = false;
  bool _disposed = false;
  final math.Random _random = math.Random();

  /// Connection state for the UI's connection banner.
  ValueListenable<RealtimeState> get state => _state;

  String? get socketId => _socketId;

  /// Opens the socket. Safe to call repeatedly.
  void connect() {
    if (_disposed) return;
    _wantConnected = true;
    if (_socket != null) return;
    _open();
  }

  /// Closes the socket and stops reconnecting. Channel streams stay open and
  /// resume on the next [connect].
  Future<void> disconnect() async {
    _wantConnected = false;
    _reconnectTimer?.cancel();
    await _teardown();
    _state.value = RealtimeState.disconnected;
  }

  /// Events on [channel]. Private channels start with `private-`, presence
  /// channels with `presence-`. Subscribing twice returns the same stream;
  /// each call needs its own [unsubscribe].
  Stream<RealtimeEvent> subscribe(String channel) {
    _holders[channel] = (_holders[channel] ?? 0) + 1;
    // Closed in unsubscribe() / dispose().
    // ignore: close_sinks
    final existing = _channels[channel];
    if (existing != null) return existing.stream;

    // Closed in unsubscribe() / dispose().
    _channels[channel] = StreamController<RealtimeEvent>.broadcast();
    if (_state.value == RealtimeState.connected) {
      unawaited(_sendSubscribe(channel));
    }
    return _channels[channel]!.stream;
  }

  /// Gives up one [subscribe] of [channel]; the channel is left when no
  /// subscriber holds it any more.
  Future<void> unsubscribe(String channel) async {
    final holders = (_holders[channel] ?? 1) - 1;
    if (holders > 0) {
      _holders[channel] = holders;
      return;
    }
    _holders.remove(channel);
    _authRetries.remove(channel)?.cancel();
    final controller = _channels.remove(channel);
    if (controller == null) return;
    if (_state.value == RealtimeState.connected) {
      _socket?.send(PusherMessage.unsubscribeFrom(channel).encode());
    }
    await controller.close();
  }

  Future<void> dispose() async {
    _disposed = true;
    await disconnect();
    for (final c in _channels.values) {
      await c.close();
    }
    _channels.clear();
    _holders.clear();
    _state.dispose();
  }

  // ---------------------------------------------------------------------------

  void _open() {
    _state.value = RealtimeState.connecting;
    try {
      final socket = _connector(uri);
      _socket = socket;
      _socketSub = socket.stream.listen(
        _onFrame,
        onError: (Object _) => _onClosed(),
        onDone: _onClosed,
        cancelOnError: true,
      );
    } on Object {
      _onClosed();
    }
  }

  void _onFrame(Object? raw) {
    _armActivityTimer();
    final message = PusherMessage.decode(raw);
    if (message == null) return;

    switch (message.event) {
      case PusherMessage.connectionEstablished:
        _socketId = message.data['socket_id'] as String?;
        final timeout = message.data['activity_timeout'];
        if (timeout is int && timeout > 0) {
          _activityTimeout = Duration(seconds: timeout);
        }
        _attempt = 0;
        _state.value = RealtimeState.connected;
        _armActivityTimer();
        for (final channel in _channels.keys.toList()) {
          unawaited(_sendSubscribe(channel));
        }
      case PusherMessage.ping:
        _socket?.send(PusherMessage.pongFrame.encode());
      case PusherMessage.pong:
        _pongTimer?.cancel();
      case PusherMessage.error:
        final code = message.data['code'];
        // 4000–4099: fatal (bad app key, etc.): don't hammer the server.
        if (code is int && code >= 4000 && code < 4100) {
          _wantConnected = false;
          debugPrint('Reverb fatal error $code: ${message.data['message']}');
        }
      case PusherMessage.subscriptionError:
        debugPrint('Reverb subscription error on ${message.channel}: ${message.data}');
      default:
        final channel = message.channel;
        if (channel == null || message.isInternal) return;
        _channels[channel]?.add(
          RealtimeEvent(channel: channel, name: message.event, data: message.data),
        );
    }
  }

  Future<void> _sendSubscribe(String channel, {int failures = 0}) async {
    _authRetries.remove(channel)?.cancel();
    final socket = _socket;
    final socketId = _socketId;
    if (socket == null || socketId == null) return;

    final needsAuth = channel.startsWith('private-') || channel.startsWith('presence-');
    if (!needsAuth) {
      socket.send(PusherMessage.subscribeTo(channel).encode());
      return;
    }
    try {
      final signed = await _authorizer(socketId, channel);
      // The socket may have been replaced, or the channel left, meanwhile.
      if (!identical(socket, _socket) || !_channels.containsKey(channel)) return;
      socket.send(
        PusherMessage.subscribeTo(channel, auth: signed.auth, channelData: signed.channelData)
            .encode(),
      );
    } on Object catch (error) {
      _channels[channel]?.addError(error);
      if (_isRefusal(error)) return;
      if (!identical(socket, _socket) || !_channels.containsKey(channel)) return;
      final wait = authRetryDelay * math.pow(2, math.min(failures, 10)).toInt();
      _authRetries.remove(channel)?.cancel();
      _authRetries[channel] = Timer(
        wait > _maxAuthRetryDelay ? _maxAuthRetryDelay : wait,
        () => unawaited(_sendSubscribe(channel, failures: failures + 1)),
      );
    }
  }

  static const _maxAuthRetryDelay = Duration(minutes: 1);

  /// Signed out, or not this user's channel: asking again gives the same
  /// answer. Everything else (no signal, a busy server) passes.
  static bool _isRefusal(Object error) =>
      error is DioException &&
      (error.response?.statusCode == 401 || error.response?.statusCode == 403);

  void _armActivityTimer() {
    _activityTimer?.cancel();
    _activityTimer = Timer(_activityTimeout, () {
      _socket?.send(PusherMessage.pingFrame.encode());
      _pongTimer?.cancel();
      _pongTimer = Timer(const Duration(seconds: 30), _forceReconnect);
    });
  }

  void _forceReconnect() {
    unawaited(_teardown().then((_) => _onClosed()));
  }

  void _onClosed() {
    unawaited(_teardown());
    if (_disposed) return;
    if (!_wantConnected) {
      _state.value = RealtimeState.disconnected;
      return;
    }
    _state.value = RealtimeState.connecting;
    _reconnectTimer?.cancel();
    _reconnectTimer = Timer(backoff(_attempt++), _open);
  }

  /// 1s, 2s, 4s… capped at 30s, plus up to 20% jitter.
  @visibleForTesting
  Duration backoff(int attempt) {
    final seconds = math.min(30, math.pow(2, math.min(attempt, 5)).toInt());
    final jitterMs = (seconds * 1000 * 0.2 * _random.nextDouble()).round();
    return Duration(milliseconds: seconds * 1000 + jitterMs);
  }

  Future<void> _teardown() async {
    _activityTimer?.cancel();
    _pongTimer?.cancel();
    for (final retry in _authRetries.values) {
      retry.cancel();
    }
    _authRetries.clear();
    final socket = _socket;
    final cancelling = _socketSub?.cancel();
    _socketSub = null;
    _socket = null;
    _socketId = null;
    await cancelling;
    await socket?.close();
  }
}
