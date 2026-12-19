import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:restaurant/src/board/drive_thru_line.dart';
import 'package:restaurant/src/drive_thru/arrival_alerts.dart';
import 'package:ui_kit/ui_kit.dart';

import '../board/fixtures.dart';
import '../support/translations.dart';

/// What the kitchen reads for a drive-thru order with a pickup time ("at a
/// time I choose"), in the real English strings, with the times filled in.
void main() {
  setUpAll(loadEnglishStrings);

  // Built in local time, so the expected clock reads the same in any zone.
  final pickupAt = DateTime(2026, 12, 16, 19, 30).toUtc();
  final startAt = DateTime(2026, 12, 16, 19, 15).toUtc();
  final planned = testDriveThru(pickupAt: pickupAt, kitchenStartAt: startAt, scheduled: true);
  final started = testDriveThru(pickupAt: pickupAt, kitchenStartAt: startAt);

  group('the board pill', () {
    test('waiting: "Pickup 19:30 · start 19:15", or the pickup time alone', () {
      expect(driveThruHoldLabel(DriveThruHold.scheduled, planned), 'Pickup 19:30 · start 19:15');
      expect(
        driveThruHoldLabel(
          DriveThruHold.scheduled,
          testDriveThru(pickupAt: pickupAt, scheduled: true),
        ),
        'Pickup 19:30',
      );
    });

    test('time to start: the same words on the solid pill, never "car on its way"', () {
      expect(driveThruHoldLabel(DriveThruHold.startNow, started), 'Pickup 19:30 · start 19:15');
    });

    test('"start when I set off" keeps its own words', () {
      final car = testDriveThru(startOnWay: true);
      expect(driveThruHoldLabel(DriveThruHold.held, car), 'Starts when the car sets off');
      expect(driveThruHoldLabel(DriveThruHold.startNow, car), 'Start now · car on its way');
    });
  });

  group('the toast', () {
    const kitchenStart = ArrivalNotice(
      id: 1,
      orderCode: 'DT46KQ',
      kind: ArrivalKind.released,
      scheduled: true,
    );

    test('a kitchen start says the pickup time', () {
      expect(arrivalTitle(kitchenStart, driveThru: started), 'Start #DT46KQ · pickup at 19:30');
    });

    test('the "start now" push for a pickup-time order says it too', () {
      const push = ArrivalNotice(id: 2, orderCode: 'DT46KQ', kind: ArrivalKind.released);
      expect(arrivalTitle(push, driveThru: started), 'Start #DT46KQ · pickup at 19:30');
    });

    test('before the board knows the order, it says start, never that the car set off', () {
      expect(arrivalTitle(kitchenStart), 'Start preparing · #DT46KQ');
    });

    test('a car that set off, a close car and an arrival keep their words', () {
      const setOff = ArrivalNotice(id: 3, orderCode: 'DT42KQ', kind: ArrivalKind.released);
      const close = ArrivalNotice(id: 4, orderCode: 'DT42KQ', kind: ArrivalKind.close);
      const arrived = ArrivalNotice(id: 5, orderCode: 'DT42KQ');
      expect(arrivalTitle(setOff), 'Start #DT42KQ · the car set off');
      expect(arrivalTitle(close), 'Car close · #DT42KQ');
      expect(arrivalTitle(arrived), 'Car at the window · #DT42KQ');
    });

    Widget host(Widget child, {TextDirection direction = TextDirection.ltr}) => MaterialApp(
      theme: AppTheme.dark(BrandColors.company, useGoogleFonts: false),
      home: Directionality(
        textDirection: direction,
        child: Scaffold(body: SizedBox(width: 420, child: child)),
      ),
    );

    for (final direction in [TextDirection.ltr, TextDirection.rtl]) {
      testWidgets('shows the car, but no distance: the car is not why it starts '
          '(${direction.name})', (tester) async {
        final sharing = testDriveThru(
          onTheWayAt: DateTime.utc(2026, 12, 16, 16),
          distanceM: 4200,
          pickupAt: pickupAt,
          kitchenStartAt: startAt,
        );
        await tester.pumpWidget(
          host(
            ArrivalSnackContent(notice: kitchenStart, driveThru: sharing),
            direction: direction,
          ),
        );

        expect(find.text('Start #DT46KQ · pickup at 19:30'), findsOneWidget);
        expect(find.text('White Land Cruiser · 123456'), findsOneWidget);
        expect(find.byIcon(Icons.local_fire_department_rounded), findsOneWidget);
        expect(find.textContaining('km'), findsNothing);
        expect(tester.takeException(), isNull);
      });
    }

    testWidgets('a car that set off still shows how far it is', (tester) async {
      const setOff = ArrivalNotice(id: 6, orderCode: 'DT42KQ', kind: ArrivalKind.released);
      await tester.pumpWidget(
        host(
          ArrivalSnackContent(
            notice: setOff,
            driveThru: testDriveThru(
              onTheWayAt: DateTime.utc(2026, 12, 16, 12),
              distanceM: 4200,
              startOnWay: true,
            ),
          ),
        ),
      );

      expect(find.text('Start #DT42KQ · the car set off'), findsOneWidget);
      expect(find.text('White Land Cruiser · 123456 · 4.2 km'), findsOneWidget);
    });
  });
}
