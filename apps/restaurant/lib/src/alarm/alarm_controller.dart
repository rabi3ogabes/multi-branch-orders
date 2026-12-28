import 'dart:async';

import 'package:flutter/foundation.dart';

import '../data/models.dart';
import 'platform/alarm_sound.dart';

/// Creates the re-ring timer. Injected so tests control time.
typedef AlarmTimerFactory = Timer Function(Duration delay, void Function() callback);

/// What the alarm looks like right now. Immutable.
@immutable
class AlarmSnapshot {
  const AlarmSnapshot({
    this.ringing = const [],
    this.focusedCode,
    this.levels = const {},
    this.mutedUntil,
  });

  /// Orders waiting for acceptance that nobody has handled yet, oldest
  /// first: the one closest to going to another branch comes first.
  final List<Order> ringing;

  /// The order to show large: the one staff asked to see (tapped
  /// notification, "next" button), else the one already on screen.
  final String? focusedCode;

  /// Escalation level per code (0 when absent).
  final Map<String, int> levels;

  /// Sound is paused until then. Null when not muted.
  final DateTime? mutedUntil;

  bool get isRinging => ringing.isNotEmpty;
  bool get isMuted => mutedUntil != null;

  /// The order shown large on the takeover: the focused one, else the oldest.
  Order? get featured {
    if (ringing.isEmpty) return null;
    for (final order in ringing) {
      if (order.code == focusedCode) return order;
    }
    return ringing.first;
  }

  /// Ringing orders besides [featured].
  int get othersWaiting => ringing.isEmpty ? 0 : ringing.length - 1;

  int levelOf(String code) => levels[code] ?? 0;

  /// Highest escalation among ringing orders.
  int get level {
    var max = 0;
    for (final order in ringing) {
      final l = levelOf(order.code);
      if (l > max) max = l;
    }
    return max;
  }

  /// Level 2: the backend has alerted the branch manager.
  bool get managerAlerted => level >= 2;

  Set<String> get ringingCodes => {for (final order in ringing) order.code};
}

/// Decides which orders ring and drives the looping sound. Pure logic with
/// an injectable [AlarmSound], clock and timer, so it is unit tested.
///
/// - Orders ring while they wait for acceptance ([sync] with the board's New
///   column) and nobody has handled them locally ([acknowledge]).
/// - The sound loops while at least one order rings.
/// - The order on screen stays there while it rings, so a tap never lands on
///   another order that has just come in. Then the oldest comes up.
/// - [mute] pauses the sound for [muteDuration], then it rings again by
///   itself. A new order or a higher escalation ends the mute at once: the
///   alarm is never silenced for good while an order waits.
/// - [clear] stops everything when nobody works at a branch here any more.
/// - [onStopped] fires for each order that stops ringing, and for each muted
///   one: cancel its system notification, which has a sound of its own.
class AlarmController {
  AlarmController({
    required AlarmSound sound,
    DateTime Function()? clock,
    AlarmTimerFactory? timer,
    this.onStopped,
    this.muteDuration = const Duration(seconds: 30),
  }) : _sound = sound,
       _clock = clock ?? DateTime.now,
       _timer = timer ?? Timer.new;

  final AlarmSound _sound;
  final DateTime Function() _clock;
  final AlarmTimerFactory _timer;
  final void Function(String code)? onStopped;
  final Duration muteDuration;

  final ValueNotifier<AlarmSnapshot> _state = ValueNotifier<AlarmSnapshot>(const AlarmSnapshot());

  /// Orders currently waiting for acceptance, by code.
  final Map<String, Order> _waiting = {};

  /// Handled on this device (accept/reject tapped), waiting for the server.
  final Set<String> _acknowledged = {};
  final Map<String, int> _levels = {};
  String? _focused;
  DateTime? _mutedUntil;
  Timer? _muteTimer;
  bool _disposed = false;

  ValueListenable<AlarmSnapshot> get state => _state;
  AlarmSnapshot get snapshot => _state.value;

  Set<String> get _ringingCodes => {
    for (final code in _waiting.keys)
      if (!_acknowledged.contains(code)) code,
  };

  /// Replaces the set of waiting orders (the board's New column).
  void sync(Iterable<Order> awaiting) {
    if (_disposed) return;
    final before = _ringingCodes;
    final next = <String, Order>{
      for (final order in awaiting)
        if (order.status.awaitsAcceptance) order.code: order,
    };
    final arrived = next.keys.where((code) => !_waiting.containsKey(code)).toList();
    final left = _waiting.keys.where((code) => !next.containsKey(code)).toList();

    _waiting
      ..clear()
      ..addAll(next);
    for (final code in left) {
      _acknowledged.remove(code);
      _levels.remove(code);
    }
    // A new order always rings, even during a mute.
    if (arrived.any((code) => !_acknowledged.contains(code))) _clearMute();
    _apply(before);
  }

  /// Signed out, or back at the branch picker: nothing rings here any more.
  void clear() {
    _focused = null;
    sync(const []);
  }

  /// `order.escalated`: raises urgency, and ends a mute.
  void escalate(String code, int level) {
    if (_disposed) return;
    final before = _ringingCodes;
    if (level <= (_levels[code] ?? 0)) return;
    _levels[code] = level;
    if (before.contains(code)) _clearMute();
    _apply(before);
  }

  /// Stops ringing for [code] right away (staff tapped accept or reject).
  void acknowledge(String code) {
    if (_disposed) return;
    final before = _ringingCodes;
    _acknowledged.add(code);
    _apply(before);
  }

  /// Rings for [code] again (the accept or reject didn't go through).
  void release(String code) {
    if (_disposed) return;
    final before = _ringingCodes;
    if (!_acknowledged.remove(code)) return;
    if (_waiting.containsKey(code)) _clearMute();
    _apply(before);
  }

  /// Pauses the sound for [muteDuration]. The takeover stays available.
  void mute() {
    if (_disposed) return;
    final before = _ringingCodes;
    if (before.isEmpty) return;
    _muteTimer?.cancel();
    _mutedUntil = _clock().add(muteDuration);
    _muteTimer = _timer(muteDuration, _onMuteElapsed);
    // An order that came in while the tablet was locked also rings through
    // its notification.
    for (final code in before) {
      onStopped?.call(code);
    }
    _apply(before);
  }

  /// Ends a mute now.
  void unmute() {
    if (_disposed) return;
    final before = _ringingCodes;
    _clearMute();
    _apply(before);
  }

  /// Shows [code] on the takeover (it may arrive later, e.g. when a
  /// notification opened the app before the board loaded).
  void focus(String? code) {
    if (_disposed) return;
    _focused = code;
    _apply(_ringingCodes);
  }

  /// Focuses the next ringing order after the featured one.
  void focusNext() {
    final ringing = snapshot.ringing;
    if (ringing.length < 2) return;
    final current = snapshot.featured;
    final index = ringing.indexWhere((o) => o.code == current?.code);
    focus(ringing[(index + 1) % ringing.length].code);
  }

  Future<void> dispose() async {
    if (_disposed) return;
    _disposed = true;
    _muteTimer?.cancel();
    // _state is left alone: provider listeners may still detach from it.
    await _sound.stop();
  }

  void _onMuteElapsed() {
    if (_disposed) return;
    final before = _ringingCodes;
    _muteTimer = null;
    _mutedUntil = null;
    _apply(before);
  }

  void _clearMute() {
    _muteTimer?.cancel();
    _muteTimer = null;
    _mutedUntil = null;
  }

  void _apply(Set<String> before) {
    final now = _ringingCodes;
    for (final code in before) {
      if (!now.contains(code)) onStopped?.call(code);
    }
    if (now.isEmpty) _clearMute();
    if (_focused != null && before.contains(_focused) && !now.contains(_focused)) {
      _focused = null;
    }

    final shouldPlay = now.isNotEmpty && _mutedUntil == null;
    if (shouldPlay && !_sound.isPlaying) {
      unawaited(_sound.start());
    } else if (!shouldPlay && _sound.isPlaying) {
      unawaited(_sound.stop());
    }

    final ringing = [for (final code in now) _waiting[code]!]..sort(_oldestFirst);
    final onScreen = snapshot.featured?.code;
    _state.value = AlarmSnapshot(
      ringing: List.unmodifiable(ringing),
      focusedCode: now.contains(_focused) ? _focused : onScreen,
      levels: Map.unmodifiable(_levels),
      mutedUntil: _mutedUntil,
    );
  }

  static int _oldestFirst(Order a, Order b) {
    final byTime = a.timing.placedAt.compareTo(b.timing.placedAt);
    return byTime != 0 ? byTime : a.code.compareTo(b.code);
  }
}
