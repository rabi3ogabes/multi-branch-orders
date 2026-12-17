import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:ui_kit/ui_kit.dart';

import 'helpers.dart';

void main() {
  testWidgets('InAppBanner shows its text and reports taps and dismissals', (tester) async {
    var taps = 0;
    var dismissals = 0;
    await tester.pumpWidget(
      wrap(
        InAppBanner(
          title: 'Your order is on its way',
          message: 'Sami is heading to you.',
          dismissLabel: 'Dismiss',
          onTap: () => taps++,
          onDismiss: () => dismissals++,
        ),
      ),
    );

    expect(find.text('Your order is on its way'), findsOneWidget);
    expect(find.text('Sami is heading to you.'), findsOneWidget);
    expect(
      find.byWidgetPredicate((w) => w is Semantics && w.properties.label == 'Dismiss'),
      findsOneWidget,
    );

    await tester.tap(find.text('Your order is on its way'));
    await tester.tap(find.byIcon(Icons.close_rounded));
    expect(taps, 1);
    expect(dismissals, 1);
  });

  testWidgets('InAppBanner has no close button without onDismiss', (tester) async {
    await tester.pumpWidget(
      wrap(const InAppBanner(title: 'Order update', dismissLabel: 'Dismiss')),
    );

    expect(find.byIcon(Icons.close_rounded), findsNothing);
  });

  testWidgets('InAppBanner keeps long text inside a phone-width screen', (tester) async {
    tester.view
      ..devicePixelRatio = 1
      ..physicalSize = const Size(320, 640);
    addTearDown(tester.view.reset);

    await tester.pumpWidget(
      wrap(
        InAppBanner(
          title: 'A very long order update title that keeps going and going ' * 3,
          message: 'And a message that is long enough to wrap more than twice ' * 3,
          dismissLabel: 'Dismiss',
          onDismiss: () {},
        ),
      ),
    );

    expect(tester.takeException(), isNull);
  });

  testWidgets('InAppBannerSlot swaps banners with a transition', (tester) async {
    Widget slot(Widget? banner) => MaterialApp(
      theme: AppTheme.light(BrandColors.company, useGoogleFonts: false),
      home: Scaffold(body: InAppBannerSlot(banner: banner)),
    );

    await tester.pumpWidget(slot(null));
    expect(find.byType(InAppBanner), findsNothing);

    await tester.pumpWidget(
      slot(
        const InAppBanner(key: ValueKey<String>('one'), title: 'First', dismissLabel: 'Dismiss'),
      ),
    );
    await tester.pumpAndSettle();
    expect(find.text('First'), findsOneWidget);

    await tester.pumpWidget(slot(null));
    await tester.pump(const Duration(milliseconds: 50));
    expect(find.text('First'), findsOneWidget);
    await tester.pumpAndSettle();
    expect(find.text('First'), findsNothing);
  });
}
