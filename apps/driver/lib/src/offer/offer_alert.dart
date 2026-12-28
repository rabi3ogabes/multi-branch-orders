import 'dart:async';

import 'package:audioplayers/audioplayers.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:vibration/vibration.dart';

/// The attention grabber while an offer is on screen: a looping chime and a
/// repeating vibration pattern. Both stop the moment the driver answers or
/// the offer closes. [chime] plays it once, for other news about a trip.
abstract interface class OfferAlert {
  bool get isActive;

  /// Starts sound and vibration. Calling it while active does nothing.
  Future<void> start();

  /// Stops both at once. Safe to call when idle.
  Future<void> stop();

  /// One chime and one buzz: a trip was given to the driver, or the food is
  /// ready. Silent while an offer already rings.
  Future<void> chime();

  Future<void> dispose();
}

/// [OfferAlert] for the device: loops `assets/sounds/offer.wav` on the
/// Android alarm stream (so media volume can't silence it) and vibrates in
/// a long-short-short rhythm.
class DeviceOfferAlert implements OfferAlert {
  DeviceOfferAlert({this.asset = 'sounds/offer.wav'});

  /// Path under `assets/`, as `AssetSource` expects.
  final String asset;

  /// Milliseconds: wait, buzz, pause, buzz, pause, buzz, rest.
  static const List<int> pattern = [0, 600, 180, 220, 180, 220, 900];

  AudioPlayer? _player;
  AudioPlayer? _chimePlayer;
  Timer? _hapticLoop;
  bool _active = false;

  @override
  bool get isActive => _active;

  @override
  Future<void> start() async {
    if (_active) return;
    _active = true;
    await Future.wait([_startSound(), _startVibration()]);
  }

  Future<void> _startSound() async {
    try {
      await _play(
        _player ??= AudioPlayer(playerId: 'driver_offer_alert'),
        ReleaseMode.loop,
      );
    } on Object catch (error) {
      debugPrint('OfferAlert sound failed: $error');
    }
  }

  Future<void> _play(AudioPlayer player, ReleaseMode mode) async {
    await player.setAudioContext(
      AudioContext(
        android: const AudioContextAndroid(
          usageType: AndroidUsageType.alarm,
          audioFocus: AndroidAudioFocus.gainTransient,
          stayAwake: true,
        ),
      ),
    );
    await player.setReleaseMode(mode);
    await player.play(AssetSource(asset), volume: 1);
  }

  @override
  Future<void> chime() async {
    if (_active) return;
    try {
      // Its own player: an offer that arrives now starts and stops apart.
      await _play(
        _chimePlayer ??= AudioPlayer(playerId: 'driver_trip_chime'),
        ReleaseMode.stop,
      );
    } on Object catch (error) {
      debugPrint('OfferAlert chime failed: $error');
    }
    // An offer started ringing meanwhile: its vibration must go on.
    if (_active) return;
    try {
      await Vibration.vibrate(pattern: pattern);
    } on Object {
      unawaited(HapticFeedback.heavyImpact());
    }
  }

  Future<void> _startVibration() async {
    try {
      // repeat: 1 loops the pattern from its first buzz until cancel().
      await Vibration.vibrate(pattern: pattern, repeat: 1);
    } on Object catch (error) {
      // No vibrator plugin (desktop, tests): fall back to haptic pulses.
      debugPrint('OfferAlert vibration failed: $error');
      _hapticLoop?.cancel();
      _hapticLoop = Timer.periodic(const Duration(milliseconds: 1200), (_) {
        unawaited(HapticFeedback.heavyImpact());
      });
    }
  }

  @override
  Future<void> stop() async {
    _active = false;
    _hapticLoop?.cancel();
    _hapticLoop = null;
    try {
      await _player?.stop();
    } on Object catch (error) {
      debugPrint('OfferAlert stop sound failed: $error');
    }
    try {
      await Vibration.cancel();
    } on Object catch (error) {
      debugPrint('OfferAlert stop vibration failed: $error');
    }
  }

  @override
  Future<void> dispose() async {
    await stop();
    final players = [_player, _chimePlayer];
    _player = null;
    _chimePlayer = null;
    for (final player in players) {
      await player?.dispose();
    }
  }
}

/// [OfferAlert] that only counts calls. For tests and previews.
class SilentOfferAlert implements OfferAlert {
  int starts = 0;
  int stops = 0;
  int chimes = 0;
  bool _active = false;

  @override
  bool get isActive => _active;

  @override
  Future<void> start() async {
    if (_active) return;
    _active = true;
    starts++;
  }

  @override
  Future<void> stop() async {
    if (_active) stops++;
    _active = false;
  }

  @override
  Future<void> chime() async {
    chimes++;
  }

  @override
  Future<void> dispose() => stop();
}

/// The alert used by the offer screen. Override with [SilentOfferAlert] in tests.
final offerAlertProvider = Provider<OfferAlert>((ref) {
  final alert = DeviceOfferAlert();
  ref.onDispose(() => unawaited(alert.dispose()));
  return alert;
});
