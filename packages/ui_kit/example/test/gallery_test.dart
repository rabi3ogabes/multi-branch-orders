import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:ui_kit/ui_kit.dart';
import 'package:ui_kit_gallery/main.dart';

void main() {
  setUp(() => AppHaptics.enabled = false);

  testWidgets('gallery renders and switches to Arabic RTL', (tester) async {
    await tester.pumpWidget(const GalleryApp(useGoogleFonts: false));
    await tester.pump();
    expect(find.text('Design system'), findsWidgets);

    await tester.tap(find.byIcon(Icons.translate_rounded));
    await tester.pump(const Duration(milliseconds: 500));

    expect(find.text('نظام التصميم'), findsWidgets);
    final context = tester.element(find.byType(GalleryPage));
    expect(Directionality.of(context), TextDirection.rtl);
  });
}
