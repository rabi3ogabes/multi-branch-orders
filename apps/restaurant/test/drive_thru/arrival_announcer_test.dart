import 'package:flutter_test/flutter_test.dart';
import 'package:restaurant/src/alarm/platform/alarm_sound.dart';
import 'package:restaurant/src/drive_thru/arrival_announcer.dart';

import '../board/fixtures.dart';

void main() {
  late SilentChimeSound chime;
  late DateTime now;
  late ArrivalAnnouncer announcer;

  setUp(() {
    chime = SilentChimeSound();
    now = t0;
    announcer = ArrivalAnnouncer(chime: chime, clock: () => now);
  });

  test('an arrival chimes once and returns the notice to show', () {
    final notice = announcer.announce('DT42KQ', lane: 2);

    expect(notice, isNotNull);
    expect(notice!.orderCode, 'DT42KQ');
    expect(notice.lane, 2);
    expect(notice.opened, isFalse);
    expect(chime.plays, 1);
  });

  test('the socket event and the push for the same car chime once', () {
    expect(announcer.announce('DT42KQ', lane: 2), isNotNull);
    now = now.add(const Duration(seconds: 3));
    expect(announcer.announce('DT42KQ'), isNull);
    expect(chime.plays, 1);
  });

  test('two different cars both chime, as separate notices', () {
    final first = announcer.announce('DT42KQ');
    final second = announcer.announce('DT43KQ');
    expect(chime.plays, 2);
    expect(second!.id, isNot(first!.id));
  });

  test('the same car still waiting minutes later chimes again', () {
    announcer.announce('DT42KQ');
    now = now.add(announcer.repeatAfter);
    expect(announcer.announce('DT42KQ'), isNotNull);
    expect(chime.plays, 2);
  });

  test('a tapped notification opens the board without a chime, and counts', () {
    final opened = announcer.announce('DT42KQ', opened: true);
    expect(opened!.opened, isTrue);
    expect(chime.plays, 0);

    // The socket catching up a moment later stays quiet.
    expect(announcer.announce('DT42KQ', lane: 2), isNull);
    expect(chime.plays, 0);
  });

  group('a car coming close', () {
    test('is told once per order, never with a chime', () {
      final notice = announcer.approach('DT42KQ', distanceM: 1380);

      expect(notice, isNotNull);
      expect(notice!.isClose, isTrue);
      expect(notice.kind, ArrivalKind.close);
      expect(notice.orderCode, 'DT42KQ');
      expect(notice.distanceM, 1380);
      expect(chime.plays, 0);

      now = now.add(const Duration(minutes: 10));
      expect(announcer.approach('DT42KQ', distanceM: 900), isNull);
      expect(chime.plays, 0);
    });

    test('then chimes as usual when the car reaches the window', () {
      final close = announcer.approach('DT42KQ');
      final arrival = announcer.announce('DT42KQ', lane: 1);

      expect(arrival, isNotNull);
      expect(arrival!.kind, ArrivalKind.arrived);
      expect(arrival.isClose, isFalse);
      expect(arrival.id, isNot(close!.id));
      expect(chime.plays, 1);
    });

    test('a late "close" for a car already at the window says nothing', () {
      announcer.announce('DT42KQ', lane: 2);
      expect(announcer.approach('DT42KQ'), isNull);
      expect(chime.plays, 1);
    });

    test('two cars coming close are both told', () {
      expect(announcer.approach('DT42KQ'), isNotNull);
      expect(announcer.approach('DT43KQ'), isNotNull);
      expect(chime.plays, 0);
    });
  });
}
