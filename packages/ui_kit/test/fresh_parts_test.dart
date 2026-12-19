import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:ui_kit/ui_kit.dart';

Widget _fresh(Widget child, {TextDirection dir = TextDirection.ltr, Brightness brightness = Brightness.light}) {
  final theme = brightness == Brightness.dark
      ? AppTheme.dark(BrandColors.company, useGoogleFonts: false, fresh: true)
      : AppTheme.light(BrandColors.company, useGoogleFonts: false, fresh: true);
  return MaterialApp(
    theme: theme,
    home: Directionality(textDirection: dir, child: Scaffold(body: Center(child: child))),
  );
}

void main() {
  setUp(() => AppHaptics.enabled = false);

  test('the fresh theme carries its style; the classic theme does not', () {
    final fresh = AppTheme.light(BrandColors.company, useGoogleFonts: false, fresh: true);
    final classic = AppTheme.light(BrandColors.company, useGoogleFonts: false);
    expect(fresh.extension<FreshStyle>(), FreshStyle.light);
    expect(fresh.scaffoldBackgroundColor, FreshStyle.light.page);
    expect(fresh.colorScheme.primary, AppPalette.maroon);
    expect(classic.extension<FreshStyle>(), isNull);
    expect(AppTheme.dark(BrandColors.company, useGoogleFonts: false, fresh: true).extension<FreshStyle>(), FreshStyle.dark);
  });

  testWidgets('AppButton is a pill in the fresh look', (tester) async {
    await tester.pumpWidget(_fresh(AppButton(label: 'Order', onPressed: () {})));
    final button = tester.widget<TextButton>(find.byType(TextButton));
    expect(button.style?.shape?.resolve({}), isA<StadiumBorder>());
  });

  testWidgets('Pressable taps once and shrinks while held', (tester) async {
    var taps = 0;
    await tester.pumpWidget(_fresh(Pressable(onTap: () => taps++, child: const SizedBox(width: 120, height: 60, child: Text('Card')))));
    final gesture = await tester.startGesture(tester.getCenter(find.text('Card')));
    // The tap-down fires after the press timeout; the shrink runs over the
    // frames after it.
    await tester.pump(const Duration(milliseconds: 150));
    await tester.pump(const Duration(milliseconds: 60));
    await tester.pump(const Duration(milliseconds: 60));
    final scale = tester.widget<Transform>(find.descendant(of: find.byType(Pressable), matching: find.byType(Transform))).transform.storage[0]; // the x scale
    expect(scale, lessThan(1));
    await gesture.up();
    await tester.pumpAndSettle();
    expect(taps, 1);
  });

  testWidgets('round and plus buttons are labelled 44 pt targets', (tester) async {
    var taps = 0;
    await tester.pumpWidget(_fresh(Row(mainAxisSize: MainAxisSize.min, children: [
      RoundIconButton(icon: Icons.arrow_back, tooltip: 'Back', onTap: () => taps++),
      PlusButton(tooltip: 'Add fries', onTap: () => taps++),
    ])));
    expect(find.bySemanticsLabel('Back'), findsOneWidget);
    expect(find.bySemanticsLabel('Add fries'), findsOneWidget);
    expect(tester.getSize(find.byType(PlusButton)).height, greaterThanOrEqualTo(44));
    await tester.tap(find.byType(RoundIconButton));
    await tester.tap(find.byType(PlusButton));
    await tester.pumpAndSettle();
    expect(taps, 2);
  });

  testWidgets('the total bar reads as one button and points the reading way', (tester) async {
    for (final dir in TextDirection.values) {
      await tester.pumpWidget(_fresh(
        SizedBox(width: 340, child: FloatingTotalBar(label: 'Checkout', total: 'QAR 48.00', count: 3, onTap: () {})),
        dir: dir,
      ));
      expect(find.bySemanticsLabel('Checkout QAR 48.00'), findsOneWidget);
      // Always the forward arrow: Material mirrors it in right-to-left text,
      // so a back arrow there would point the wrong way.
      final arrow = find.byIcon(Icons.arrow_forward_rounded);
      expect(arrow, findsOneWidget);
      expect(find.byIcon(Icons.arrow_back_rounded), findsNothing);
      expect(Icons.arrow_forward_rounded.matchTextDirection, isTrue);
      expect(Directionality.of(tester.element(arrow)), dir);
      expect(tester.takeException(), isNull);
    }
  });

  testWidgets('cards, ratings, headers and tiles lay out in both themes', (tester) async {
    for (final brightness in Brightness.values) {
      await tester.pumpWidget(_fresh(
        SizedBox(
          width: 360,
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            SectionHeader(title: 'Popular near you', action: 'See all', onAction: () {}),
            SoftCard(onTap: () {}, child: const RatingLine(rating: '4.8', count: '1.2k', details: ['25–35 min', 'Free delivery'])),
            Row(children: [
              CategoryTile(label: 'Burgers', selected: true, onTap: () {}, child: const Icon(Icons.lunch_dining)),
              CategoryTile(label: 'Pizza', onTap: () {}, child: const Icon(Icons.local_pizza)),
            ]),
          ]),
        ),
        brightness: brightness,
      ));
      expect(find.text('Popular near you'), findsOneWidget);
      expect(find.textContaining('4.8'), findsOneWidget);
      expect(tester.takeException(), isNull);
    }
  });
}
