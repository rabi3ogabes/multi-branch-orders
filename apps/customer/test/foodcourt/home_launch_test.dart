import 'package:customer/src/foodcourt/home_launch.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

/// A [LaunchLine] starting at 0.84 s, at [seconds] into the launch.
Future<void> _pumpLine(WidgetTester tester, double seconds) {
  return tester.pumpWidget(
    Directionality(
      textDirection: TextDirection.ltr,
      child: Center(
        child: LaunchLine(
          intro: AlwaysStoppedAnimation<double>(seconds / HomeLaunch.seconds),
          start: 0.84,
          child: const Text('hungry?'),
        ),
      ),
    ),
  );
}

void main() {
  testWidgets('a headline line rises blurred, then rests sharp in its slot', (tester) async {
    await _pumpLine(tester, 0.94);
    expect(tester.widget<ImageFiltered>(find.byType(ImageFiltered)).enabled, isTrue);
    expect(tester.widget<FractionalTranslation>(find.byType(FractionalTranslation)).translation.dy, greaterThan(0));

    // The launch over (or skipped for reduced motion): no live filter, no
    // offset, no clip.
    await _pumpLine(tester, HomeLaunch.seconds);
    expect(tester.widget<ImageFiltered>(find.byType(ImageFiltered)).enabled, isFalse);
    expect(tester.widget<FractionalTranslation>(find.byType(FractionalTranslation)).translation, Offset.zero);
    expect(tester.widget<ClipRect>(find.byType(ClipRect)).clipBehavior, Clip.none);
    expect(find.text('hungry?'), findsOneWidget);
  });
}
