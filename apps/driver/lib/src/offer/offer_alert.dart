import 'dart:async';

import 'package:audioplayers/audioplayers.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:vibration/vibration.dart';

/// The attention grabber while an offer is on screen: a looping chime and a
/// repeating vibration pattern. Both stop the moment the driver answers or
/// the offer closes.
abstract interface class OfferAlert {
  bool get isActive;

  /// Starts sound and vibration. Calling it while active does nothing.
  Future<void> start();

  /// Stops both at once. Safe to call when idle.
  Future<void> stop();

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
      final player = _player ??= AudioPlayer(playerId: 'driver_offer_alert');
      await player.setAudioContext(
        AudioContext(
          android: const AudioContextAndroid(
            usageType: AndroidUsageType.alarm,
            audioFocus: AndroidAudioFocus.gainTransient,
            stayAwake: true,
          ),
        ),
      );
      await player.setReleaseMode(ReleaseMode.loop);
      await player.play(AssetSource(asset), volume: 1);
    } on Object catch (error) {
      debugPrint('OfferAlert sound failed: $error');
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
    final player = _player;
    _player = null;
    await player?.dispose();
  }
}

/// [OfferAlert] that only counts calls. For tests and previews.
class SilentOfferAlert implements OfferAlert {
  int starts = 0;
  int stops = 0;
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
  Future<void> dispose() => stop();
}

/// The alert used by the offer screen. Override with [SilentOfferAlert] in tests.
final offerAlertProvider = Provider<OfferAlert>((ref) {
  final alert = DeviceOfferAlert();
  ref.onDispose(() => unawaited(alert.dispose()));
  return alert;
});
