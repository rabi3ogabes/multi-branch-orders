import 'dart:async';
import 'dart:math' as math;

import 'package:core/core.dart';
import 'package:flutter/foundation.dart';

import '../data/models.dart';
import '../offline/action_queue.dart';
import '../offline/connectivity_service.dart';
import 'location_service.dart';

/// Uploads a batch (D3) and returns the server's `next_interval_s` (0 = keep).
typedef SendLocations = Future<int> Function(List<LocationPoint> points);

/// Battery percent, or null when unknown.
typedef BatteryLevelReader = Future<int?> Function();

/// Starts a repeating timer. Tests pass a fake.
typedef PeriodicTimerFactory = Timer Function(Duration interval, void Function() onTick);

/// Buffers GPS fixes and uploads them in batches, once per interval.
///
/// - [start] begins listening to the [LocationSource] and arms the flush
///   timer; [setInterval] changes the upload rate (idle vs on a trip) and
///   leaves the GPS stream alone; [stop] sends what is left and stops.
/// - Fixes closer together than a third of the interval replace each other,
///   so a chatty GPS never floods the buffer; the freshest one wins.
/// - While offline (or when a send fails without reaching the server) the
///   points stay buffered, at most [maxBuffered], dropping the oldest. They
///   go out in batches of [maxBatch] once the server is reachable again.
/// - A standing-still driver still sends a heartbeat (the last fix, stamped
///   now) every interval, so dispatch keeps seeing them. Not while the
///   source reports an error (location off, permission revoked): an old
///   position must not pass for a live one, so the phone goes silent and
///   dispatch's silent-phone rule takes over.
/// - The server may answer with `next_interval_s`: the uploader adopts it.
class LocationUploader {
  LocationUploader({
    required LocationSource source,
    required SendLocations send,
    BatteryLevelReader? batteryLevel,
    NetworkStatusSource? network,
    DateTime Function()? clock,
    PeriodicTimerFactory? timer,
    this.maxBuffered = 200,
    this.maxBatch = 50,
  }) : _source = source,
       _send = send,
       _batteryLevel = batteryLevel,
       _network = network,
       _now = clock ?? DateTime.now,
       _timer = timer ?? _periodic;

  /// Shortest and longest accepted interval.
  static const minInterval = Duration(seconds: 2);
  static const maxInterval = Duration(minutes: 5);

  /// How often the GPS reports while online, whatever the upload interval
  /// (a shorter upload interval at start lowers it). The stream is opened
  /// once per online period and never restarted to change its rate: on
  /// Android a restart stops the location foreground service, which cannot
  /// be started again while the app is in the background. Android then
  /// freezes the app and the driver goes silent.
  static const fixInterval = Duration(seconds: 4);

  final LocationSource _source;
  final SendLocations _send;
  final BatteryLevelReader? _batteryLevel;
  final NetworkStatusSource? _network;
  final DateTime Function() _now;
  final PeriodicTimerFactory _timer;

  /// Unsent points kept while offline (the oldest are dropped beyond this).
  final int maxBuffered;

  /// Points per request (the API accepts 1–50).
  final int maxBatch;

  final List<LocationPoint> _buffer = [];
  final ValueNotifier<bool> _running = ValueNotifier<bool>(false);
  final ValueNotifier<Object?> _sourceError = ValueNotifier<Object?>(null);
  final ValueNotifier<LocationPoint?> _lastFix = ValueNotifier<LocationPoint?>(null);
  final ValueNotifier<int> _refusals = ValueNotifier<int>(0);
  StreamSubscription<LocationPoint>? _positions;
  StreamSubscription<bool>? _networkSub;
  Timer? _tick;
  Future<void>? _flushing;
  Future<void> _resubscribing = Future<void>.value();
  Duration _interval = const Duration(seconds: 45);
  Duration _fixRate = fixInterval;
  LocationPoint? _last;
  int? _battery;
  DateTime? _lastUploadAt;
  bool _disposed = false;

  /// True between [start] and [stop].
  ValueListenable<bool> get running => _running;

  /// The latest fix, as it arrives (the trip screen measures the distance to
  /// the next stop with it).
  ValueListenable<LocationPoint?> get lastFix => _lastFix;

  bool get isRunning => _running.value;

  /// Counts batches the server refused because it has this driver offline
  /// (409). A rise means the toggle on screen is out of date.
  ValueListenable<int> get refusals => _refusals;

  /// The last error from the location source (permission revoked, location
  /// services off); null once fixes flow again.
  ValueListenable<Object?> get sourceError => _sourceError;

  /// The current upload interval.
  Duration get interval => _interval;

  /// Points waiting to be sent, oldest first.
  List<LocationPoint> get buffered => List.unmodifiable(_buffer);

  /// The latest fix received (sent or not).
  LocationPoint? get lastPoint => _last;

  /// When a batch last reached the server.
  DateTime? get lastUploadAt => _lastUploadAt;

  /// Starts tracking and uploading every [interval]. Calling it again while
  /// running only changes the interval.
  Future<void> start({required Duration interval}) async {
    if (_disposed) return;
    if (_running.value) {
      setInterval(interval);
      return;
    }
    _interval = _clamp(interval);
    _fixRate = _interval < fixInterval ? _interval : fixInterval;
    _running.value = true;
    _networkSub ??= _network?.changes.listen((online) {
      if (online && _running.value && _buffer.isNotEmpty) unawaited(flush());
    });
    _arm();
    await _readBattery();
    await _resubscribe();
  }

  /// Listens to the GPS again when it was failing: location was off, or not
  /// allowed yet. Call it when the app comes back to the front, the only
  /// moment Android lets the location service start.
  Future<void> restartIfFailed() async {
    if (_disposed || !_running.value || _sourceError.value == null) return;
    await _resubscribe();
  }

  /// Uploads every [interval] from now on (e.g. `onTripIntervalS` while on a
  /// trip). Only the upload timer changes: the GPS stream keeps running as
  /// it is (see [fixInterval]), so a trip that arrives while the app is in
  /// the background never stops background tracking.
  void setInterval(Duration interval) {
    final next = _clamp(interval);
    if (next == _interval) return;
    _interval = next;
    if (!_running.value) return;
    _arm();
  }

  /// Stops tracking. With [flush] the buffered points are sent first
  /// (best effort); anything left over is discarded.
  Future<void> stop({bool flush = true}) async {
    if (!_running.value) return;
    _running.value = false;
    _tick?.cancel();
    _tick = null;
    await _positions?.cancel();
    _positions = null;
    if (flush) await _flushOnce(heartbeat: false);
    _buffer.clear();
    _sourceError.value = null;
  }

  /// Sends what is buffered now. Calls made while a flush runs join it.
  Future<void> flush() => _flushOnce(heartbeat: true);

  Future<void> dispose() async {
    await stop(flush: false);
    _disposed = true;
    await _networkSub?.cancel();
    _networkSub = null;
    // The notifiers stay undisposed on purpose: provider listeners may still detach later.
  }

  // ---------------------------------------------------------------------------

  /// (Re)subscribes to the source at [_fixRate]. The previous stream is
  /// cancelled first: geolocator keeps one platform stream. Only [start] and
  /// [restartIfFailed] call this, while the app is in front. Calls run one
  /// after another.
  Future<void> _resubscribe() {
    final next = _resubscribing.then((_) async {
      await _positions?.cancel();
      _positions = null;
      if (!_running.value || _disposed) return;
      _positions = _source
          .watch(interval: _fixRate)
          .listen(
            _onPoint,
            onError: (Object error) {
              debugPrint('LocationUploader: source error: $error');
              _sourceError.value = error;
            },
          );
    });
    _resubscribing = next;
    return next;
  }

  void _arm() {
    _tick?.cancel();
    _tick = _timer(_interval, () => unawaited(flush()));
  }

  void _onPoint(LocationPoint point) {
    _sourceError.value = null;
    final withBattery = point.battery == null ? point.copyWith(battery: _battery) : point;
    _last = withBattery;
    _lastFix.value = withBattery;
    // Points closer together than this replace the previous one.
    final spacing = Duration(
      milliseconds: math.max(1000, math.min(15000, _interval.inMilliseconds ~/ 3)),
    );
    if (_buffer.isNotEmpty &&
        withBattery.recordedAt.difference(_buffer.last.recordedAt).abs() < spacing) {
      _buffer[_buffer.length - 1] = withBattery;
    } else {
      _buffer.add(withBattery);
    }
    if (_buffer.length > maxBuffered) _buffer.removeRange(0, _buffer.length - maxBuffered);
  }

  Future<void> _flushOnce({required bool heartbeat}) {
    final running = _flushing;
    if (running != null) return running;
    final run = _drain(heartbeat: heartbeat).whenComplete(() => _flushing = null);
    _flushing = run;
    return run;
  }

  Future<void> _drain({required bool heartbeat}) async {
    await _readBattery();
    final network = _network;
    if (network != null && !network.isOnline) return;

    if (_buffer.isEmpty) {
      final last = _last;
      if (!heartbeat || last == null || !_running.value) return;
      // The GPS is failing: the last fix is no longer where the driver is.
      if (_sourceError.value != null) return;
      // Standing still: resend the last fix, stamped now, as a heartbeat.
      _buffer.add(last.copyWith(recordedAt: _now().toUtc(), battery: _battery));
    }

    while (_buffer.isNotEmpty) {
      final batch = _buffer.take(maxBatch).toList(growable: false);
      final int next;
      try {
        next = await _send(batch);
      } on AppFailure catch (failure) {
        final handling = classifyActionFailure(failure);
        if (handling == FailureHandling.drop || handling == FailureHandling.conflict) {
          // It can never be accepted (e.g. the driver is offline on the server).
          debugPrint('LocationUploader: dropped ${batch.length} points: $failure');
          _remove(batch);
          if (handling == FailureHandling.conflict) _refusals.value++;
        }
        return;
      } on Object catch (error) {
        debugPrint('LocationUploader: send failed: $error');
        return;
      }
      _remove(batch);
      _lastUploadAt = _now();
      if (next > 0 && _running.value) setInterval(Duration(seconds: next));
    }
  }

  void _remove(List<LocationPoint> sent) {
    _buffer.removeWhere((point) => sent.any((s) => identical(s, point)));
  }

  Future<void> _readBattery() async {
    final read = _batteryLevel;
    if (read == null) return;
    try {
      final level = await read();
      if (level != null && level >= 0 && level <= 100) _battery = level;
    } on Object {
      // Unknown battery: points go without it.
    }
  }

  static Timer _periodic(Duration interval, void Function() onTick) =>
      Timer.periodic(interval, (_) => onTick());

  static Duration _clamp(Duration interval) {
    if (interval < minInterval) return minInterval;
    if (interval > maxInterval) return maxInterval;
    return interval;
  }
}
