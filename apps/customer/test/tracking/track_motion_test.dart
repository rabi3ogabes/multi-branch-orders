import 'package:customer/src/tracking/track_motion.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:ui_kit/ui_kit.dart';

void main() {
  testWidgets('the ETA counts down from six minutes more and rests on the real one', (tester) async {
    final at = DateTime.now().add(const Duration(minutes: 10, seconds: 30));
    Widget eta(double intro) => Directionality(
      textDirection: TextDirection.ltr,
      child: IntroScope(
        intro: AlwaysStoppedAnimation<double>(intro),
        seconds: TrackIntro.seconds,
        child: EtaCountdown(at: at, minutesLabel: (m) => '$m min', dueLabel: 'Any moment'),
      ),
    );

    await tester.pumpWidget(eta(0));
    expect(find.text('17 min'), findsOneWidget);

    await tester.pumpWidget(eta(1));
    await tester.pump(const Duration(milliseconds: 600));
    expect(find.text('11 min'), findsOneWidget);

    // Without an opening (or once it has run) it is simply the time left.
    await tester.pumpWidget(
      Directionality(
        textDirection: TextDirection.ltr,
        child: EtaCountdown(at: at, minutesLabel: (m) => '$m min', dueLabel: 'Any moment'),
      ),
    );
    expect(find.text('11 min'), findsOneWidget);

    // Its 15 s refresh stops with it.
    await tester.pumpWidget(const SizedBox());
  });

  testWidgets('beats rest in place and mirror their slide in Arabic', (tester) async {
    Future<Offset> shiftAt(double intro, TextDirection direction) async {
      await tester.pumpWidget(
        Directionality(
          textDirection: direction,
          child: IntroScope(
            intro: AlwaysStoppedAnimation<double>(intro),
            seconds: TrackIntro.seconds,
            child: const Center(
              child: IntroBeat(start: 0.46, end: 0.8, dx: -16, child: SizedBox(width: 10, height: 10)),
            ),
          ),
        ),
      );
      final t = tester.widget<Transform>(find.byType(Transform)).transform.getTranslation();
      return Offset(t.x, t.y);
    }

    expect((await shiftAt(0, TextDirection.ltr)).dx, closeTo(-16, 0.01));
    expect((await shiftAt(0, TextDirection.rtl)).dx, closeTo(16, 0.01));
    expect(await shiftAt(1, TextDirection.rtl), Offset.zero);
  });
}
