import 'dart:async';
import 'dart:convert';

import 'package:core/core.dart';
import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';

class _FakeSocket implements RealtimeSocket {
  final _incoming = StreamController<Object?>();
  final List<Map<String, Object?>> sent = [];

  void serverSends(Map<String, Object?> frame) => _incoming.add(jsonEncode(frame));

  @override
  Stream<Object?> get stream => _incoming.stream;

  @override
  void send(String frame) => sent.add(jsonDecode(frame) as Map<String, Object?>);

  @override
  Future<void> close() => _incoming.close();
}

Future<void> _flush() => Future<void>.delayed(Duration.zero);

void main() {
  group('PusherMessage', () {
    test('unwraps double-encoded data', () {
      final msg = PusherMessage.decode(
        jsonEncode({
          'event': 'pusher:connection_established',
          'data': jsonEncode({'socket_id': '123.456', 'activity_timeout': 30}),
        }),
      );
      expect(msg!.data['socket_id'], '123.456');
    });

    test('ignores malformed frames', () {
      expect(PusherMessage.decode('not json'), isNull);
      expect(PusherMessage.decode(jsonEncode([1, 2])), isNull);
      expect(PusherMessage.decode(42), isNull);
    });

    test('encodes subscribe frames without null fields', () {
      final frame = jsonDecode(PusherMessage.subscribeTo('orders').encode()) as Map<String, Object?>;
      expect(frame['event'], 'pusher:subscribe');
      expect(frame['data'], {'channel': 'orders'});
      expect(frame.containsKey('channel'), isFalse);
    });
  });

  group('ReverbClient', () {
    late _FakeSocket socket;
    late ReverbClient client;
    final authorised = <String>[];

    /// Thrown in order by the next authorisations; empty = signed.
    final authErrors = <Object>[];

    setUp(() {
      socket = _FakeSocket();
      authorised.clear();
      authErrors.clear();
      client = ReverbClient(
        uri: Uri.parse('ws://localhost:8080/app/key'),
        connector: (_) => socket,
        authRetryDelay: const Duration(milliseconds: 10),
        authorizer: (socketId, channel) async {
          authorised.add('$socketId|$channel');
          if (authErrors.isNotEmpty) throw authErrors.removeAt(0);
          return (auth: 'key:signature', channelData: null);
        },
      );
    });

    tearDown(() => client.dispose());

    void establish() => socket.serverSends({
      'event': 'pusher:connection_established',
      'data': jsonEncode({'socket_id': '1.2', 'activity_timeout': 120}),
    });

    test('connects, subscribes after handshake and delivers events', () async {
      final events = <RealtimeEvent>[];
      client.connect();
      final sub = client.subscribe('orders').listen(events.add);

      expect(client.state.value, RealtimeState.connecting);
      establish();
      await _flush();

      expect(client.state.value, RealtimeState.connected);
      expect(socket.sent.single['data'], {'channel': 'orders'});

      socket.serverSends({
        'event': 'OrderStatusChanged',
        'channel': 'orders',
        'data': jsonEncode({'order_id': 9, 'status': 'ready'}),
      });
      await _flush();

      expect(events.single.name, 'OrderStatusChanged');
      expect(events.single.data['status'], 'ready');
      await sub.cancel();
    });

    test('authorises private channels with the socket id', () async {
      client.connect();
      client.subscribe('private-branch.4');
      establish();
      await _flush();
      await _flush();

      expect(authorised, ['1.2|private-branch.4']);
      final frame = socket.sent.single;
      expect((frame['data']! as Map<String, Object?>)['auth'], 'key:signature');
    });

    test('a failed authorisation is tried again on the same connection', () async {
      authErrors.addAll([StateError('no signal'), StateError('still none')]);
      final errors = <Object>[];
      client.connect();
      final sub = client.subscribe('private-branch.4').listen((_) {}, onError: errors.add);
      establish();
      await _flush();
      await _flush();
      expect(socket.sent, isEmpty);

      await Future<void>.delayed(const Duration(milliseconds: 100));

      expect(authorised, hasLength(3));
      expect(errors, hasLength(2));
      expect((socket.sent.single['data']! as Map<String, Object?>)['channel'], 'private-branch.4');
      await sub.cancel();
    });

    test('a channel left meanwhile, or refused, is not asked for again', () async {
      final request = RequestOptions();
      authErrors.addAll([
        StateError('no signal'),
        DioException(
          requestOptions: request,
          response: Response<Object?>(requestOptions: request, statusCode: 403),
        ),
      ]);
      client.connect();
      final left = client.subscribe('private-branch.4').listen((_) {}, onError: (_) {});
      final refused = client.subscribe('private-branch.5').listen((_) {}, onError: (_) {});
      establish();
      await _flush();
      await _flush();
      await client.unsubscribe('private-branch.4');

      await Future<void>.delayed(const Duration(milliseconds: 60));

      expect(authorised, ['1.2|private-branch.4', '1.2|private-branch.5']);
      expect(socket.sent.where((frame) => frame['event'] == 'pusher:subscribe'), isEmpty);
      await left.cancel();
      await refused.cancel();
    });

    test('keeps a channel while another subscriber still holds it', () async {
      final events = <RealtimeEvent>[];
      client.connect();
      client.subscribe('private-branch.4');
      final second = client.subscribe('private-branch.4').listen(events.add);
      establish();
      await _flush();
      await _flush();

      await client.unsubscribe('private-branch.4');
      expect(socket.sent.where((f) => f['event'] == 'pusher:unsubscribe'), isEmpty);

      socket.serverSends({
        'event': 'OrderStatusChanged',
        'channel': 'private-branch.4',
        'data': jsonEncode({'order_id': 9}),
      });
      await _flush();
      expect(events, hasLength(1));

      await client.unsubscribe('private-branch.4');
      expect(socket.sent.last['event'], 'pusher:unsubscribe');
      await second.cancel();
    });

    test('answers server pings', () async {
      client.connect();
      establish();
      await _flush();
      socket.serverSends({'event': 'pusher:ping', 'data': '{}'});
      await _flush();
      expect(socket.sent.last['event'], 'pusher:pong');
    });

    test('backoff grows and is capped at 30s', () {
      expect(client.backoff(0).inMilliseconds, inInclusiveRange(1000, 1200));
      expect(client.backoff(3).inMilliseconds, inInclusiveRange(8000, 9600));
      expect(client.backoff(50).inMilliseconds, inInclusiveRange(30000, 36000));
    });
  });
}
