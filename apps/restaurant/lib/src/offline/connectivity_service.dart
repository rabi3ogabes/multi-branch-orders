import 'dart:async';

import 'package:connectivity_plus/connectivity_plus.dart';
import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';

/// Whether API calls can reach the server right now.
abstract interface class NetworkStatusSource {
  bool get isOnline;

  /// Emits the new value each time [isOnline] changes.
  Stream<bool> get changes;
}

/// Online = the device has a network link **and** the server answered the
/// last request.
///
/// The link comes from connectivity_plus; reachability is a heartbeat fed by
/// every API response through [interceptor] (any HTTP answer proves the server
/// is reachable; a connection error or timeout proves it isn't). While the
/// link is up but the server is unreachable, [probe] runs every
/// [probeInterval] so the app notices recovery even when nobody taps.
class ConnectivityService implements NetworkStatusSource {
  ConnectivityService({
    required Future<bool> Function() probe,
    Connectivity? connectivity,
    this.probeInterval = const Duration(seconds: 10),
  }) : _probe = probe,
       _connectivity = connectivity;

  final Future<bool> Function() _probe;
  final Connectivity? _connectivity;
  final Duration probeInterval;

  final ValueNotifier<bool> _online = ValueNotifier<bool>(true);
  final StreamController<bool> _changes = StreamController<bool>.broadcast();
  StreamSubscription<List<ConnectivityResult>>? _linkSub;
  Timer? _probeTimer;
  bool _linkUp = true;
  bool _reachable = true;
  bool _probing = false;
  bool _disposed = false;

  late final Interceptor interceptor = _ReachabilityInterceptor(this);

  /// For widgets and providers that want a listenable.
  ValueListenable<bool> get online => _online;

  @override
  bool get isOnline => _online.value;

  @override
  Stream<bool> get changes => _changes.stream;

  /// Starts listening to the platform. Safe to call once.
  void start() {
    final connectivity = _connectivity ?? Connectivity();
    _linkSub = connectivity.onConnectivityChanged.listen(_onLink, onError: (Object _) {});
    unawaited(
      connectivity.checkConnectivity().then(_onLink, onError: (Object _) {}),
    );
  }

  /// A request got an HTTP response.
  void reportReachable() {
    _reachable = true;
    _recompute();
  }

  /// A request failed before reaching the server.
  void reportUnreachable() {
    _reachable = false;
    _recompute();
  }

  Future<void> dispose() async {
    _disposed = true;
    _probeTimer?.cancel();
    await _linkSub?.cancel();
    await _changes.close();
    // [_online] is left undisposed on purpose: listeners may still detach later.
  }

  void _onLink(List<ConnectivityResult> results) {
    _linkUp = results.any((r) => r != ConnectivityResult.none);
    // A fresh link: assume the server is reachable until a request says otherwise.
    if (_linkUp) _reachable = true;
    _recompute();
  }

  void _recompute() {
    if (_disposed) return;
    final next = _linkUp && _reachable;
    _scheduleProbe(active: _linkUp && !_reachable);
    if (next == _online.value) return;
    _online.value = next;
    _changes.add(next);
  }

  void _scheduleProbe({required bool active}) {
    if (!active) {
      _probeTimer?.cancel();
      _probeTimer = null;
      return;
    }
    if (_probeTimer?.isActive ?? false) return;
    _probeTimer = Timer.periodic(probeInterval, (_) => unawaited(_runProbe()));
  }

  Future<void> _runProbe() async {
    if (_probing || _disposed) return;
    _probing = true;
    try {
      // The probe's own request also passes through the interceptor.
      if (await _probe()) reportReachable();
    } on Object {
      // Still unreachable; the next tick tries again.
    } finally {
      _probing = false;
    }
  }
}

class _ReachabilityInterceptor extends Interceptor {
  _ReachabilityInterceptor(this._service);

  final ConnectivityService _service;

  @override
  void onResponse(Response<dynamic> response, ResponseInterceptorHandler handler) {
    _service.reportReachable();
    handler.next(response);
  }

  @override
  void onError(DioException err, ErrorInterceptorHandler handler) {
    switch (err.type) {
      case DioExceptionType.connectionError:
      case DioExceptionType.connectionTimeout:
      case DioExceptionType.sendTimeout:
      case DioExceptionType.receiveTimeout:
        _service.reportUnreachable();
      case DioExceptionType.badResponse:
        _service.reportReachable();
      case DioExceptionType.badCertificate:
      case DioExceptionType.cancel:
      case DioExceptionType.transformTimeout:
      case DioExceptionType.unknown:
        break;
    }
    handler.next(err);
  }
}
