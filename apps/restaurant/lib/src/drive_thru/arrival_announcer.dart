import 'dart:async';

import 'package:flutter/foundation.dart';

import '../alarm/platform/alarm_sound.dart';

/// A drive-thru car the kitchen has just been told about.
@immutable
class ArrivalNotice {
  const ArrivalNotice({
    required this.id,
    required this.orderCode,
    this.lane,
    this.opened = false,
  });

  /// Grows with every notice, so the same car announced again later is a
  /// new notice for listeners.
  final int id;
  final String orderCode;

  /// 1-based lane the car pulled into, when known.
  final int? lane;

  /// Staff tapped the arrival notification to get here: open the board,
  /// no chime (they are already looking).
  final bool opened;
}

/// Decides when a drive-thru arrival is announced and plays the chime.
/// Pure logic with an injectable [ChimeSound] and clock, so it is unit
/// tested.
///
/// The socket event and the push usually both report the same car: it
/// chimes once. The same car announced again after [repeatAfter] (the
/// customer tapped "I'm here" a second time, still waiting) chimes again.
class ArrivalAnnouncer {
  ArrivalAnnouncer({
    required ChimeSound chime,
    DateTime Function()? clock,
    this.repeatAfter = const Duration(minutes: 2),
  }) : _chime = chime,
       _clock = clock ?? DateTime.now;

  final ChimeSound _chime;
  final DateTime Function() _clock;
  final Duration repeatAfter;

  /// When each car was last announced, by order code.
  final Map<String, DateTime> _announced = {};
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
    if (opened) {
      return ArrivalNotice(id: ++_count, orderCode: orderCode, lane: lane, opened: true);
    }
    if (repeat) return null;
    unawaited(_chime.play());
    return ArrivalNotice(id: ++_count, orderCode: orderCode, lane: lane);
  }
}
