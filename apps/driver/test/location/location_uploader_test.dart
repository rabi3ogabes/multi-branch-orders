import 'dart:async';

import 'package:core/core.dart';
import 'package:driver/src/data/models.dart';
import 'package:driver/src/location/location_service.dart';
import 'package:driver/src/location/location_uploader.dart';
import 'package:driver/src/offline/connectivity_service.dart';
import 'package:flutter_test/flutter_test.dart';

class _FakeSource implements LocationSource {
  final List<Duration> watched = [];
  final List<StreamController<LocationPoint>> _controllers = [];

  StreamController<LocationPoint>? get _controller =>
      _controllers.isEmpty ? null : _controllers.last;

  @override
  Stream<LocationPoint> watch({required Duration interval}) {
    watched.add(interval);
    _controllers.add(StreamController<LocationPoint>());
    return _controllers.last.stream;
  }

  @override
  Future<LocationPoint?> current() async => null;

  void emit(LocationPoint point) => _controller?.add(point);

  /// The first stream still has its listener.
  bool get listening => _controllers.isNotEmpty && _controllers.first.hasListener;

  void fail(Object error) => _controller?.addError(error);

  void close() {
    for (final controller in _controllers) {
      unawaited(controller.close());
    }
  }
}

class _FakeNetwork implements NetworkStatusSource {
  _FakeNetwork({required bool online}) : _online = online;

  bool _online;
  final StreamController<bool> _changes = StreamController<bool>.broadcast();

  @override
  bool get isOnline => _online;

  @override
  Stream<bool> get changes => _changes.stream;

  void set({required bool online}) {
    _online = online;
    _changes.add(online);
  }

  Future<void> close() => _changes.close();
}

class _FakeTimer implements Timer {
  _FakeTimer(this.interval, this.onTick);

  final Duration interval;
  final void Function() onTick;
  bool cancelled = false;

  @override
  void cancel() {
    cancelled = true;
  }

  @override
  bool get isActive => !cancelled;

  @override
  int get tick => 0;
}

Future<void> _settle() async {
  for (var i = 0; i < 5; i++) {
    await Future<void>.delayed(Duration.zero);
  }
}

void main() {
  late _FakeSource source;
  late _FakeNetwork network;
  late List<_FakeTimer> timers;
  late List<List<LocationPoint>> sent;
  late List<Object> sendResults;
  late DateTime now;
  late LocationUploader uploader;

  LocationPoint at(int seconds, {double lat = 24.7}) => LocationPoint(
    lat: lat,
    lng: 46.6,
    recordedAt: DateTime.utc(2026, 12, 18, 10).add(Duration(seconds: seconds)),
  );

  LocationUploader build({int maxBuffered = 200, int maxBatch = 50}) => LocationUploader(
    source: source,
    network: network,
    batteryLevel: () async => 64,
    clock: () => now,
    timer: (interval, onTick) {
      final timer = _FakeTimer(interval, onTick);
      timers.add(timer);
      return timer;
    },
    maxBuffered: maxBuffered,
    maxBatch: maxBatch,
    send: (points) async {
      sent.add(points);
      if (sendResults.isEmpty) return 0;
      final result = sendResults.removeAt(0);
      if (result is AppFailure) throw result;
      return result as int;
    },
  );

  setUp(() {
    source = _FakeSource();
    network = _FakeNetwork(online: true);
    timers = [];
    sent = [];
    sendResults = [];
    now = DateTime.utc(2026, 12, 18, 10, 5);
    uploader = build();
  });

  tearDown(() async {
    await uploader.dispose();
    source.close();
    await network.close();
  });

  test('buffers fixes and sends them in one batch per interval, with battery', () async {
    await uploader.start(interval: const Duration(seconds: 4));
    expect(uploader.isRunning, isTrue);
    expect(source.watched, [const Duration(seconds: 4)]);
    expect(timers.last.interval, const Duration(seconds: 4));

    source
      ..emit(at(0))
      ..emit(at(4))
      ..emit(at(8));
    await _settle();
    expect(sent, isEmpty);
    expect(uploader.buffered, hasLength(3));

    timers.last.onTick();
    await _settle();

    expect(sent.single, hasLength(3));
    expect(sent.single.every((p) => p.battery == 64), isTrue);
    expect(uploader.buffered, isEmpty);
    expect(uploader.lastUploadAt, now);
  });

  test('fixes closer than a third of the interval replace each other', () async {
    await uploader.start(interval: const Duration(seconds: 45));
    source
      ..emit(at(0, lat: 1))
      ..emit(at(3, lat: 2))
      ..emit(at(6, lat: 3))
      ..emit(at(30, lat: 4));
    await _settle();

    expect(uploader.buffered.map((p) => p.lat), [3, 4]);
  });

  test('keeps points while offline and sends them when back online', () async {
    network = _FakeNetwork(online: false);
    uploader = build();
    await uploader.start(interval: const Duration(seconds: 4));
    source
      ..emit(at(0))
      ..emit(at(4));
    await _settle();

    await uploader.flush();
    expect(sent, isEmpty);
    expect(uploader.buffered, hasLength(2));

    network.set(online: true);
    await _settle();

    expect(sent.single, hasLength(2));
    expect(uploader.buffered, isEmpty);
  });

  test('keeps the batch on a network failure and drops it on a 4xx', () async {
    await uploader.start(interval: const Duration(seconds: 4));
    source.emit(at(0));
    await _settle();

    sendResults.add(const NetworkFailure());
    await uploader.flush();
    expect(sent, hasLength(1));
    expect(uploader.buffered, hasLength(1));

    expect(uploader.refusals.value, 0);

    sendResults.add(const ConflictFailure('Driver is offline'));
    await uploader.flush();
    expect(sent, hasLength(2));
    expect(uploader.buffered, isEmpty);
    expect(uploader.refusals.value, 1, reason: 'a 409 means the server has the driver offline');
  });

  test('caps the offline buffer, dropping the oldest, and sends in batches', () async {
    network = _FakeNetwork(online: false);
    uploader = build(maxBuffered: 5, maxBatch: 2);
    await uploader.start(interval: const Duration(seconds: 2));
    for (var i = 0; i < 8; i++) {
      source.emit(at(i * 10));
    }
    await _settle();

    expect(uploader.buffered, hasLength(5));
    expect(uploader.buffered.first.recordedAt, at(30).recordedAt);

    network.set(online: true);
    await _settle();

    expect(sent.map((batch) => batch.length), [2, 2, 1]);
    expect(uploader.buffered, isEmpty);
  });

  test('adopts next_interval_s from the server', () async {
    await uploader.start(interval: const Duration(seconds: 45));
    source.emit(at(0));
    await _settle();

    sendResults.add(4);
    await uploader.flush();
    await _settle();

    expect(uploader.interval, const Duration(seconds: 4));
    expect(timers.last.interval, const Duration(seconds: 4));
    expect(timers.first.cancelled, isTrue);
    expect(source.watched, [LocationUploader.fixInterval], reason: 'the GPS stream is kept');
  });

  test('a new interval keeps the one GPS stream running', () async {
    // On Android, restarting the stream stops the location foreground
    // service, which cannot start again while the app is in the background.
    await uploader.start(interval: const Duration(seconds: 45));
    expect(source.watched, [LocationUploader.fixInterval]);

    uploader.setInterval(const Duration(seconds: 4)); // a trip arrives
    uploader.setInterval(const Duration(seconds: 45)); // it ends
    uploader.setInterval(const Duration(seconds: 4));
    await _settle();

    expect(source.watched, hasLength(1));
    expect(source.listening, isTrue);
    expect(timers.last.interval, const Duration(seconds: 4));

    source.emit(at(0));
    await _settle();
    await uploader.flush();
    expect(sent.single, hasLength(1), reason: 'fixes still flow from the first stream');
  });

  test('sends the last fix as a heartbeat when standing still', () async {
    await uploader.start(interval: const Duration(seconds: 45));
    source.emit(at(0));
    await _settle();
    await uploader.flush();
    expect(sent, hasLength(1));

    now = now.add(const Duration(seconds: 45));
    await uploader.flush();

    expect(sent, hasLength(2));
    expect(sent.last.single.recordedAt, now);
  });

  test('no heartbeat while the location source reports an error', () async {
    await uploader.start(interval: const Duration(seconds: 45));
    source.emit(at(0));
    await _settle();
    await uploader.flush();
    expect(sent, hasLength(1));

    // Location switched off: the old fix must not pass for a live one.
    source.fail(StateError('location services off'));
    await _settle();
    now = now.add(const Duration(seconds: 45));
    await uploader.flush();
    expect(sent, hasLength(1));

    // Fixes again: uploads and heartbeats resume.
    source.emit(at(50));
    await _settle();
    await uploader.flush();
    expect(sent, hasLength(2));
    now = now.add(const Duration(seconds: 45));
    await uploader.flush();
    expect(sent, hasLength(3));
  });

  test('stop sends what is left, then stops listening and ticking', () async {
    await uploader.start(interval: const Duration(seconds: 4));
    source.emit(at(0));
    await _settle();

    await uploader.stop();

    expect(sent.single, hasLength(1));
    expect(uploader.isRunning, isFalse);
    expect(timers.last.cancelled, isTrue);

    source.emit(at(10));
    await _settle();
    await uploader.flush();
    expect(sent, hasLength(1));
  });

  test('source errors are exposed and clear with the next fix', () async {
    await uploader.start(interval: const Duration(seconds: 4));
    source.fail(StateError('location services off'));
    await _settle();
    expect(uploader.sourceError.value, isA<StateError>());

    source.emit(at(0));
    await _settle();
    expect(uploader.sourceError.value, isNull);
  });

  test('a GPS that failed to start is asked again, a working one is left alone', () async {
    await uploader.start(interval: const Duration(seconds: 4));
    await uploader.restartIfFailed();
    expect(source.watched, hasLength(1));

    source.fail(StateError('location services off'));
    await _settle();
    await uploader.restartIfFailed();
    expect(source.watched, hasLength(2));

    source.emit(at(0));
    await _settle();
    expect(uploader.sourceError.value, isNull);
    expect(uploader.lastPoint, isNotNull);

    await uploader.stop();
    await uploader.restartIfFailed();
    expect(source.watched, hasLength(2));
  });

  test('intervals are clamped to 2 s – 5 min', () async {
    await uploader.start(interval: Duration.zero);
    expect(uploader.interval, LocationUploader.minInterval);
    uploader.setInterval(const Duration(hours: 1));
    expect(uploader.interval, LocationUploader.maxInterval);
  });
}
