import 'dart:async';

import 'package:flutter/foundation.dart';

import '../alarm/platform/alarm_sound.dart';

/// What the kitchen is told about a drive-thru car.
enum ArrivalKind {
  /// The car is at the window: chime, and someone walks the bag out.
  arrived,

  /// The car came within the branch's approach distance: a quiet heads-up
  /// to start the bag. Never chimes.
  close,

  /// The kitchen was holding the order until the car set off ("start when
  /// I set off"), and it just did, or until its pickup time's kitchen start
  /// ("at a time I choose"), and that came: start cooking. Chimes once.
  released,
}

/// A drive-thru car the kitchen has just been told about.
@immutable
class ArrivalNotice {
  const ArrivalNotice({
    required this.id,
    required this.orderCode,
    this.kind = ArrivalKind.arrived,
    this.lane,
    this.distanceM,
    this.scheduled = false,
    this.opened = false,
  });

  /// Grows with every notice, so the same car announced again later is a
  /// new notice for listeners.
  final int id;
  final String orderCode;
  final ArrivalKind kind;

  /// 1-based lane the car pulled into, when known.
  final int? lane;

  /// Metres from the branch, for a car that is [ArrivalKind.close] (or a
  /// [ArrivalKind.released] one, when it shares its location).
  final int? distanceM;

  /// A [ArrivalKind.released] order started by its pickup time's kitchen
  /// start, not by its car: say the pickup time, never that the car set off.
  final bool scheduled;

  /// Staff tapped the arrival notification to get here: open the board,
  /// no chime (they are already looking).
  final bool opened;

  /// The car is close, not at the window yet.
  bool get isClose => kind == ArrivalKind.close;

  /// A held order's car set off, or a pickup-time order's kitchen start
  /// came: start cooking it now.
  bool get isRelease => kind == ArrivalKind.released;
}

/// Decides when a drive-thru car is announced and plays the chime.
/// Pure logic with an injectable [ChimeSound] and clock, so it is unit
/// tested.
///
/// The socket event and the push usually both report the same car: it
/// chimes once. The same car announced again after [repeatAfter] (the
/// customer tapped "I'm here" a second time, still waiting) chimes again.
/// A car coming close is told once per order, silently. A held order
/// released by its car setting off, or a pickup-time order whose kitchen
/// start came, is told once per order, with one chime (the socket event and
/// the `order.start_now` push chime once together).
class ArrivalAnnouncer {
  ArrivalAnnouncer({
    required ChimeSound chime,
    DateTime Function()? clock,
    this.repeatAfter = const Duration(minutes: 2),
  }) : _chime = chime,
       _clock = clock ?? DateTime.now;

  /// How many order codes [approach] and [release] each remember. Far more
  /// than a branch has cars on the road at once; the oldest are forgotten
  /// first.
  static const int _approachMemory = 200;

  final ChimeSound _chime;
  final DateTime Function() _clock;
  final Duration repeatAfter;

  /// When each car was last announced, by order code.
  final Map<String, DateTime> _announced = {};

  /// Cars already told as close (or already at the window), oldest first.
  final Set<String> _approached = {};

  /// Held orders already told to start (or whose car is already at the
  /// window), oldest first.
  final Set<String> _released = {};
  int _count = 0;

  /// Announces the car for [orderCode]: chimes once and returns the notice
  /// to show. Returns null for a repeat within [repeatAfter]. An [opened]
  /// notification never chimes (staff already know) but always returns a
  /// notice, and counts as the announcement.
  ArrivalNotice? announce(String orderCode, {int? lane, bool opened = false}) {
    final now = _clock();
    _announced.removeWhere((_, at) => now.difference(at) >= repeatAfter);
    final repeat = _announced.containsKey(orderCode);
    _announced.putIfAbsent(orderCode, () => now);
    // At the window: a late "close" or "start now" for this car has nothing
    // left to say.
    _remember(_approached, orderCode);
    _remember(_released, orderCode);
    if (opened) {
      return ArrivalNotice(id: ++_count, orderCode: orderCode, lane: lane, opened: true);
    }
    if (repeat) return null;
    unawaited(_chime.play());
    return ArrivalNotice(id: ++_count, orderCode: orderCode, lane: lane);
  }

  /// The car for [orderCode] came close: returns the notice to show, once
  /// per order and never with a chime. Null when this car was already told
  /// as close or at the window.
  ArrivalNotice? approach(String orderCode, {int? distanceM}) {
    if (_approached.contains(orderCode)) return null;
    _remember(_approached, orderCode);
    return ArrivalNotice(
      id: ++_count,
      orderCode: orderCode,
      kind: ArrivalKind.close,
      distanceM: distanceM,
    );
  }

  /// The held order [orderCode] was released (its car set off, or, when
  /// [scheduled], its pickup time's kitchen start came): chimes once and
  /// returns the notice to show, once per order. Null when this order was
  /// already told to start, or its car is already at the window (the
  /// arrival chimed). An [opened] notification never chimes but returns a
  /// notice, and counts.
  ArrivalNotice? release(
    String orderCode, {
    int? distanceM,
    bool scheduled = false,
    bool opened = false,
  }) {
    final repeat = _released.contains(orderCode);
    _remember(_released, orderCode);
    if (opened) {
      return ArrivalNotice(
        id: ++_count,
        orderCode: orderCode,
        kind: ArrivalKind.released,
        scheduled: scheduled,
        opened: true,
      );
    }
    if (repeat) return null;
    unawaited(_chime.play());
    return ArrivalNotice(
      id: ++_count,
      orderCode: orderCode,
      kind: ArrivalKind.released,
      distanceM: distanceM,
      scheduled: scheduled,
    );
  }

  void _remember(Set<String> memory, String orderCode) {
    memory.add(orderCode);
    if (memory.length > _approachMemory) memory.remove(memory.first);
  }
}
