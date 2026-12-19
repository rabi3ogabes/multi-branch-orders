import 'package:audioplayers/audioplayers.dart';
import 'package:flutter/foundation.dart';

/// The looping new-order chime while the app is in the foreground.
///
/// The background / screen-off case is covered by `AlarmNotifications`
/// (insistent full-screen notification with the same sound).
abstract interface class AlarmSound {
  bool get isPlaying;

  /// Starts looping. Calling it while already playing does nothing.
  Future<void> start();

  /// Stops at once. Safe to call when not playing.
  Future<void> stop();

  Future<void> dispose();
}

/// [AlarmSound] with audioplayers: loops `assets/sounds/new_order.wav` at
/// full player volume on the Android alarm stream (so it is not muted with
/// media volume and keeps the CPU awake while ringing).
class AudioPlayersAlarmSound implements AlarmSound {
  AudioPlayersAlarmSound({this.asset = 'sounds/new_order.wav'});

  /// Path under `assets/`, as `AssetSource` expects.
  final String asset;

  AudioPlayer? _player;
  bool _playing = false;

  @override
  bool get isPlaying => _playing;

  @override
  Future<void> start() async {
    if (_playing) return;
    _playing = true;
    try {
      final player = _player ??= AudioPlayer(playerId: 'new_order_alarm');
      await player.setAudioContext(
        AudioContext(
          android: const AudioContextAndroid(
            usageType: AndroidUsageType.alarm,
            audioFocus: AndroidAudioFocus.gain,
            stayAwake: true,
          ),
        ),
      );
      await player.setReleaseMode(ReleaseMode.loop);
      await player.setVolume(1);
      await player.play(AssetSource(asset), volume: 1);
    } on Object catch (e) {
      _playing = false;
      debugPrint('AlarmSound.start failed: $e');
    }
  }

  @override
  Future<void> stop() async {
    _playing = false;
    try {
      await _player?.stop();
    } on Object catch (e) {
      debugPrint('AlarmSound.stop failed: $e');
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

/// [AlarmSound] that only records calls. For tests and widget previews.
class SilentAlarmSound implements AlarmSound {
  int starts = 0;
  int stops = 0;
  bool _playing = false;

  @override
  bool get isPlaying => _playing;

  @override
  Future<void> start() async {
    if (_playing) return;
    _playing = true;
    starts++;
  }

  @override
  Future<void> stop() async {
    if (_playing) stops++;
    _playing = false;
  }

  @override
  Future<void> dispose() => stop();
}

/// A single chime that never loops: a drive-thru car at the window.
abstract interface class ChimeSound {
  /// Plays the chime once from the start. Never throws.
  Future<void> play();

  Future<void> dispose();
}

/// [ChimeSound] with audioplayers: plays `assets/sounds/new_order.wav` once
/// on its own player, so it never stops (or is stopped by) the looping
/// new-order alarm. Alarm audio usage, like the alarm, so a tablet with
/// media muted still hears it.
class AudioPlayersChimeSound implements ChimeSound {
  AudioPlayersChimeSound({this.asset = 'sounds/new_order.wav'});

  /// Path under `assets/`, as `AssetSource` expects.
  final String asset;

  AudioPlayer? _player;

  @override
  Future<void> play() async {
    try {
      final player = _player ??= AudioPlayer(playerId: 'arrival_chime');
      await player.setAudioContext(
        AudioContext(
          android: const AudioContextAndroid(
            usageType: AndroidUsageType.alarm,
            audioFocus: AndroidAudioFocus.gainTransientMayDuck,
          ),
        ),
      );
      await player.setReleaseMode(ReleaseMode.stop);
      await player.stop();
      await player.play(AssetSource(asset), volume: 1);
    } on Object catch (e) {
      debugPrint('ChimeSound.play failed: $e');
    }
  }

  @override
  Future<void> dispose() async {
    final player = _player;
    _player = null;
    try {
      await player?.dispose();
    } on Object catch (e) {
      debugPrint('ChimeSound.dispose failed: $e');
    }
  }
}

/// [ChimeSound] that only counts plays. For tests and widget previews.
class SilentChimeSound implements ChimeSound {
  int plays = 0;

  @override
  Future<void> play() async {
    plays++;
  }

  @override
  Future<void> dispose() async {}
}
