import 'dart:async';

import 'package:flutter_test/flutter_test.dart';
import 'package:restaurant/src/alarm/alarm_controller.dart';
import 'package:restaurant/src/alarm/platform/alarm_sound.dart';
import 'package:restaurant/src/data/models.dart';

import '../board/fixtures.dart';

class _FakeTimer implements Timer {
  _FakeTimer(this.delay, this.callback);

  final Duration delay;
  final void Function() callback;
  bool cancelled = false;
  bool fired = false;

  void fire() {
    if (cancelled || fired) return;
    fired = true;
    callback();
  }

  @override
  void cancel() => cancelled = true;

  @override
  bool get isActive => !cancelled && !fired;

  @override
  int get tick => fired ? 1 : 0;
}

class _Rig {
  _Rig() {
    alarm = AlarmController(
      sound: sound,
      clock: () => now,
      timer: (delay, callback) {
        final timer = _FakeTimer(delay, callback);
        timers.add(timer);
        return timer;
      },
      onStopped: stopped.add,
    );
  }

  final sound = SilentAlarmSound();
  final List<_FakeTimer> timers = [];
  final List<String> stopped = [];
  DateTime now = t0;
  late final AlarmController alarm;

  AlarmSnapshot get state => alarm.snapshot;
  List<String> get ringing => [for (final o in state.ringing) o.code];
}

Order _new(String code, int minute) =>
    testOrder(code, placedAt: t0.add(Duration(minutes: minute)));

void main() {
  late _Rig rig;

  setUp(() => rig = _Rig());
  tearDown(() => rig.alarm.dispose());

  test('rings and loops the sound while an order waits', () {
    rig.alarm.sync([_new('A', 0)]);

    expect(rig.state.isRinging, isTrue);
    expect(rig.state.featured?.code, 'A');
    expect(rig.sound.isPlaying, isTrue);
    expect(rig.sound.starts, 1);
  });

  test('only orders awaiting acceptance ring', () {
    rig.alarm.sync([testOrder('COOK', status: OrderStatus.preparing)]);
    expect(rig.state.isRinging, isFalse);
    expect(rig.sound.isPlaying, isFalse);
  });

  test('stops when the order leaves New (accepted elsewhere, cancelled, rerouted)', () {
    rig.alarm.sync([_new('A', 0)]);
    rig.alarm.sync(const []);

    expect(rig.state.isRinging, isFalse);
    expect(rig.sound.isPlaying, isFalse);
    expect(rig.sound.stops, 1);
    expect(rig.stopped, ['A'], reason: 'its system notification is cancelled');
  });

  test('stops locally right after accept, and rings again if it failed', () {
    final order = _new('A', 0);
    rig.alarm.sync([order]);

    rig.alarm.acknowledge('A');
    expect(rig.state.isRinging, isFalse);
    expect(rig.sound.isPlaying, isFalse);
    expect(rig.stopped, ['A']);

    // The board still lists it until the server confirms: stays quiet.
    rig.alarm.sync([order]);
    expect(rig.state.isRinging, isFalse);

    rig.alarm.release('A');
    expect(rig.state.isRinging, isTrue);
    expect(rig.sound.isPlaying, isTrue);
  });

  test('mute pauses for 30 s, then rings again by itself', () {
    rig.alarm.sync([_new('A', 0)]);
    rig.alarm.mute();

    expect(rig.sound.isPlaying, isFalse);
    expect(rig.stopped, ['A'], reason: 'its notification may be ringing too');
    expect(rig.state.isMuted, isTrue);
    expect(rig.state.isRinging, isTrue, reason: 'the order still waits');
    expect(rig.state.mutedUntil, t0.add(const Duration(seconds: 30)));
    expect(rig.timers.single.delay, const Duration(seconds: 30));

    rig.now = t0.add(const Duration(seconds: 30));
    rig.timers.single.fire();

    expect(rig.state.isMuted, isFalse);
    expect(rig.sound.isPlaying, isTrue);
    expect(rig.sound.starts, 2);
  });

  test('a new order ends the mute at once', () {
    rig.alarm.sync([_new('A', 0)]);
    rig.alarm.mute();
    rig.alarm.sync([_new('A', 0), _new('B', 1)]);

    expect(rig.state.isMuted, isFalse);
    expect(rig.sound.isPlaying, isTrue);
    expect(rig.timers.single.isActive, isFalse);
    expect(rig.state.featured?.code, 'A', reason: 'it waited longest');
  });

  test('mute does nothing when nothing rings', () {
    rig.alarm.mute();
    expect(rig.state.isMuted, isFalse);
    expect(rig.timers, isEmpty);
  });

  test('the mute ends when the last order is handled', () {
    rig.alarm.sync([_new('A', 0)]);
    rig.alarm.mute();
    rig.alarm.acknowledge('A');

    expect(rig.state.isMuted, isFalse);
    expect(rig.timers.single.isActive, isFalse);
  });

  test('escalation raises urgency; level 2 means the manager was alerted', () {
    rig.alarm.sync([_new('A', 0)]);
    expect(rig.state.level, 0);

    rig.alarm.escalate('A', 1);
    expect(rig.state.level, 1);
    expect(rig.state.managerAlerted, isFalse);

    rig.alarm.mute();
    rig.alarm.escalate('A', 2);
    expect(rig.state.managerAlerted, isTrue);
    expect(rig.state.isMuted, isFalse, reason: 'escalation cuts through a mute');
    expect(rig.sound.isPlaying, isTrue);

    // Levels never go down.
    rig.alarm.escalate('A', 1);
    expect(rig.state.level, 2);
  });

  test('focus follows a tapped notification, even before the board loaded', () {
    rig.alarm.focus('B');
    rig.alarm.sync([_new('A', 0), _new('B', 1), _new('C', 2)]);
    expect(rig.state.featured?.code, 'B');

    rig.alarm.focusNext();
    expect(rig.state.featured?.code, 'C');
    rig.alarm.focusNext();
    expect(rig.state.featured?.code, 'A');
  });

  test('the order on screen stays under the finger when others arrive', () {
    final b = _new('B', 5);
    rig.alarm.sync([b]);
    expect(rig.state.featured?.code, 'B');

    // One moved here from another branch was placed earlier.
    rig.alarm.sync([_new('A', 0), b, _new('C', 6)]);
    expect(rig.ringing, ['A', 'B', 'C']);
    expect(rig.state.featured?.code, 'B');
    expect(rig.state.othersWaiting, 2);

    // Handled: now the one that waited longest.
    rig.alarm.acknowledge('B');
    expect(rig.state.featured?.code, 'A');

    // Its accept failed: it rings again, without taking the screen back.
    rig.alarm.release('B');
    expect(rig.ringing, ['A', 'B', 'C']);
    expect(rig.state.featured?.code, 'A');
  });

  test('leaving the branch silences everything at once', () {
    rig.alarm.sync([_new('A', 0), _new('B', 1)]);
    rig.alarm.acknowledge('A');
    rig.alarm.focus('LATER');
    rig.stopped.clear();

    rig.alarm.clear();
    expect(rig.state.isRinging, isFalse);
    expect(rig.sound.isPlaying, isFalse);
    expect(rig.stopped, ['B']);

    // Back at work: the same order rings again if it still waits.
    rig.alarm.sync([_new('A', 0), _new('LATER', 1)]);
    expect(rig.ringing, ['A', 'LATER']);
    expect(rig.state.featured?.code, 'A');
  });

  test('3 simultaneous orders, accepted one by one', () {
    final a = _new('A', 0);
    final b = _new('B', 0);
    final c = _new('C', 1);
    rig.alarm.sync([a, b, c]);

    expect(rig.ringing, ['A', 'B', 'C'], reason: 'oldest first, then by code');
    expect(rig.state.featured?.code, 'A');
    expect(rig.state.othersWaiting, 2);
    expect(rig.sound.starts, 1, reason: 'one loop for all of them');

    // Kitchen accepts the featured order; the board then drops it.
    rig.alarm.acknowledge('A');
    expect(rig.state.featured?.code, 'B');
    expect(rig.state.othersWaiting, 1);
    expect(rig.sound.isPlaying, isTrue, reason: 'others still wait');
    rig.alarm.sync([b, c]);

    rig.alarm.acknowledge('B');
    rig.alarm.sync([c]);
    expect(rig.ringing, ['C']);
    expect(rig.state.othersWaiting, 0);
    expect(rig.sound.isPlaying, isTrue);

    rig.alarm.acknowledge('C');
    rig.alarm.sync(const []);
    expect(rig.state.isRinging, isFalse);
    expect(rig.sound.isPlaying, isFalse);
    expect(rig.sound.starts, 1);
    expect(rig.sound.stops, 1);
    expect(rig.stopped, ['A', 'B', 'C']);
  });

  test('never silent while an order waits: every path back to ringing', () {
    rig.alarm.sync([_new('A', 0)]);
    for (var i = 0; i < 3; i++) {
      rig.alarm.mute();
      expect(rig.sound.isPlaying, isFalse);
      rig.timers.last.fire();
      expect(rig.sound.isPlaying, isTrue, reason: 'round $i');
    }
  });
}
