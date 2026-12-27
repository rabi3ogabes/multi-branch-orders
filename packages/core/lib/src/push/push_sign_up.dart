import 'dart:async';

import 'package:flutter/foundation.dart';

import '../errors/app_failure.dart';
import '../result/result.dart';

/// Gets this device's push token to the server, and keeps trying until it is
/// there.
///
/// Asking once isn't enough. An app that starts without a signal can't get
/// a token, or can't send it, and nothing on the screen shows that: the
/// board works, but the device gets no pushes while it is locked or closed.
class PushSignUp {
  PushSignUp({
    required Future<String?> Function() getToken,
    required Future<Result<void>> Function(String token) register,
    this.waits = defaultWaits,
  }) : _getToken = getToken,
       _register = register,
       assert(waits.isNotEmpty, 'There must be a wait before trying again');

  /// Quick at first (a signal often comes back in seconds), then once a
  /// minute, for as long as it takes.
  static const List<Duration> defaultWaits = [
    Duration(seconds: 5),
    Duration(seconds: 15),
    Duration(seconds: 30),
    Duration(minutes: 1),
  ];

  final Future<String?> Function() _getToken;
  final Future<Result<void>> Function(String token) _register;

  /// The pause after each failure in a row; the last one repeats.
  final List<Duration> waits;

  Timer? _retry;
  int _failures = 0;

  /// The token on its way to the server, and the one the server has.
  String? _sending;
  String? _registered;

  /// Goes up whenever the work in hand is out of date (a new token, a stop),
  /// so an answer that arrives late is ignored.
  int _run = 0;
  bool _stopped = false;

  /// Signs up now. Completes after the first try; later tries go on by
  /// themselves until one works or [stop] is called.
  Future<void> start() => _begin(null);

  /// Firebase replaced this device's token: the server needs the new one.
  Future<void> tokenChanged(String token) async {
    if (token.isEmpty || token == _sending || token == _registered) return;
    await _begin(token);
  }

  /// Gives up for good, e.g. on sign-out.
  void stop() {
    _stopped = true;
    _run++;
    _retry?.cancel();
    _retry = null;
  }

  Future<void> _begin(String? token) async {
    if (_stopped) return;
    _run++;
    _failures = 0;
    _registered = null;
    await _try(_run, token);
  }

  Future<void> _try(int run, String? known) async {
    _retry?.cancel();
    _retry = null;
    _sending = known;
    try {
      final token = known ?? await _getToken();
      if (run != _run) return;
      if (token == null || token.isEmpty) {
        _tryLater(run, 'no token yet');
        return;
      }

      _sending = token;
      final result = await _register(token);
      if (run != _run) return;
      switch (result) {
        case Success():
          _sending = null;
          _registered = token;
        case Failure(:final failure) when _canPass(failure):
          _tryLater(run, failure);
        case Failure(:final failure):
          _sending = null;
          debugPrint('Push: the server refused this device: $failure');
      }
    } on Object catch (error) {
      // Firebase without a signal, or without Play Services.
      if (run == _run) _tryLater(run, error);
    }
  }

  void _tryLater(int run, Object reason) {
    _sending = null;
    final wait = waits[_failures < waits.length ? _failures : waits.length - 1];
    _failures++;
    debugPrint('Push: not signed up ($reason), trying again in ${wait.inSeconds} s');
    _retry = Timer(wait, () => unawaited(_try(run, null)));
  }

  /// Whether the same request can work later. A refusal stays a refusal;
  /// a lost signal or a server in trouble doesn't.
  static bool _canPass(AppFailure failure) => switch (failure) {
    NetworkFailure() ||
    TimeoutFailure() ||
    CancelledFailure() ||
    RateLimitedFailure() ||
    ServerFailure() ||
    UnknownFailure() => true,
    UnauthorizedFailure() ||
    ForbiddenFailure() ||
    NotFoundFailure() ||
    ConflictFailure() ||
    ValidationFailure() => false,
  };
}
