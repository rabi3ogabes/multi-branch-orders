import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:restaurant/src/alarm/platform/alarm_sound.dart';
import 'package:restaurant/src/drive_thru/arrival_alerts.dart';
import 'package:restaurant/src/realtime/branch_event.dart';
import 'package:restaurant/src/realtime/branch_feed.dart';
import 'package:restaurant/src/session/push_registrar.dart';

void main() {
  late SilentChimeSound chime;
  late StreamController<BranchEvent> events;
  late List<ArrivalNotice> notices;

  setUp(() {
    chime = SilentChimeSound();
    events = StreamController<BranchEvent>.broadcast();
    notices = [];
    final container = ProviderContainer.test(
      overrides: [
        arrivalChimeProvider.overrideWithValue(chime),
        branchEventsProvider.overrideWith((ref) => events.stream),
        pushRegistrarProvider.overrideWithValue(const NoopPushRegistrar()),
      ],
    );
    container.listen<ArrivalNotice?>(arrivalAlertsProvider, (_, next) {
      if (next != null) notices.add(next);
    });
    addTearDown(events.close);
  });

  Future<void> send(BranchEvent event) async {
    events.add(event);
    await Future<void>.delayed(Duration.zero);
  }

  test('a location update moves the card silently: no toast, no chime', () async {
    await send(
      const CustomerCheckedIn(code: 'DT42KQ', kind: CheckInKind.located, distanceM: 3150),
    );
    await send(const CustomerCheckedIn(code: 'DT42KQ', kind: CheckInKind.onTheWay));

    expect(notices, isEmpty);
    expect(chime.plays, 0);
  });

  test('a car coming close gets one quiet toast; its arrival still chimes', () async {
    await send(const CustomerCheckedIn(code: 'DT42KQ', kind: CheckInKind.close, distanceM: 1380));

    expect(notices, hasLength(1));
    expect(notices.single.isClose, isTrue);
    expect(notices.single.orderCode, 'DT42KQ');
    expect(notices.single.distanceM, 1380);
    expect(chime.plays, 0);

    // The same "close" again, and the car moving closer: nothing new.
    await send(const CustomerCheckedIn(code: 'DT42KQ', kind: CheckInKind.close, distanceM: 1300));
    await send(const CustomerCheckedIn(code: 'DT42KQ', kind: CheckInKind.located, distanceM: 600));
    expect(notices, hasLength(1));
    expect(chime.plays, 0);

    // An automatic check-in (no lane yet at a branch with two lanes).
    await send(const CustomerCheckedIn(code: 'DT42KQ', kind: CheckInKind.arrived, distanceM: 90));
    expect(notices, hasLength(2));
    expect(notices.last.isClose, isFalse);
    expect(notices.last.lane, isNull);
    expect(chime.plays, 1);
  });

  test('"on my way" that releases a held order chimes once: start it', () async {
    await send(const CustomerCheckedIn(code: 'DT42KQ', kind: CheckInKind.onTheWay, released: true));

    expect(notices, hasLength(1));
    expect(notices.single.isRelease, isTrue);
    expect(notices.single.orderCode, 'DT42KQ');
    expect(chime.plays, 1);

    // The car moving on is only a card update.
    await send(
      const CustomerCheckedIn(code: 'DT42KQ', kind: CheckInKind.located, distanceM: 2600),
    );
    expect(notices, hasLength(1));
    expect(chime.plays, 1);
  });

  test('a first shared location already close releases with one chime, no extra toast', () async {
    await send(
      const CustomerCheckedIn(
        code: 'DT42KQ',
        kind: CheckInKind.close,
        distanceM: 900,
        released: true,
      ),
    );

    expect(notices, hasLength(1));
    expect(notices.single.isRelease, isTrue);
    expect(notices.single.distanceM, 900);
    expect(chime.plays, 1);
  });

  test('an arrival that releases a held order chimes once, as an arrival', () async {
    await send(
      const CustomerCheckedIn(code: 'DT42KQ', kind: CheckInKind.arrived, lane: 1, released: true),
    );

    expect(notices, hasLength(1));
    expect(notices.single.isRelease, isFalse);
    expect(notices.single.isClose, isFalse);
    expect(notices.single.lane, 1);
    expect(chime.plays, 1);
  });

  test('a pickup-time order\'s kitchen start chimes once: start it, never as a car', () async {
    await send(const CustomerCheckedIn(code: 'DT46KQ', kind: CheckInKind.start, released: true));

    expect(notices, hasLength(1));
    expect(notices.single.isRelease, isTrue);
    expect(notices.single.scheduled, isTrue);
    expect(notices.single.isClose, isFalse);
    expect(notices.single.kind, isNot(ArrivalKind.arrived));
    expect(notices.single.orderCode, 'DT46KQ');
    expect(notices.single.distanceM, isNull);
    expect(chime.plays, 1);

    // The same start again (the socket and the push): told once.
    await send(const CustomerCheckedIn(code: 'DT46KQ', kind: CheckInKind.start, released: true));
    expect(notices, hasLength(1));
    expect(chime.plays, 1);

    // Its car arriving later still chimes as an arrival.
    await send(const CustomerCheckedIn(code: 'DT46KQ', kind: CheckInKind.arrived, lane: 2));
    expect(notices, hasLength(2));
    expect(notices.last.isRelease, isFalse);
    expect(notices.last.lane, 2);
    expect(chime.plays, 2);
  });

  test('a car released by setting off is not a pickup-time start', () async {
    await send(const CustomerCheckedIn(code: 'DT42KQ', kind: CheckInKind.onTheWay, released: true));
    expect(notices.single.isRelease, isTrue);
    expect(notices.single.scheduled, isFalse);
  });

  test('a check-in that releases nothing stays quiet', () async {
    await send(const CustomerCheckedIn(code: 'DT42KQ', kind: CheckInKind.onTheWay));
    expect(notices, isEmpty);
    expect(chime.plays, 0);
  });
}
