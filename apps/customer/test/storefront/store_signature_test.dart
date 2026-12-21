import 'package:customer/src/data/models.dart';
import 'package:customer/src/storefront/store_signature.dart';
import 'package:customer/src/storefront/storefront_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:ui_kit/ui_kit.dart';

import 'feature_harness.dart';

Future<void> _pumpPiece(
  WidgetTester tester,
  SignatureKind kind, {
  bool dark = false,
  bool still = false,
  TextDirection direction = TextDirection.ltr,
}) {
  return tester.pumpWidget(
    MaterialApp(
      theme: dark
          ? AppTheme.dark(BrandColors.company, useGoogleFonts: false, fresh: true)
          : AppTheme.light(BrandColors.company, useGoogleFonts: false, fresh: true),
      home: MediaQuery(
        data: MediaQueryData(disableAnimations: still),
        child: Directionality(
          textDirection: direction,
          child: Scaffold(body: Center(child: StoreSignature(kind: kind, size: 140))),
        ),
      ),
    ),
  );
}

Storefront _storeWithMotion(String? motion) {
  final json = storefrontJson();
  return Storefront.fromJson({
    ...json,
    'brand': {...(json['brand']! as Map<String, Object?>), 'hero_motion': motion},
  });
}

void main() {
  test('reads the brand setting, and nothing it does not know', () {
    expect(SignatureKind.parse('burger'), SignatureKind.burger);
    expect(SignatureKind.parse('cloche'), SignatureKind.cloche);
    expect(SignatureKind.parse('none'), isNull);
    expect(SignatureKind.parse('ramen'), isNull);
    expect(SignatureKind.parse(null), isNull);
  });

  test('the brand keeps its piece through JSON', () {
    final brand = BrandSummary.fromJson({...brandJson(), 'hero_motion': 'pizza'});
    expect(brand.heroMotion, 'pizza');
    expect(BrandSummary.fromJson(brand.toJson()), brand);
    expect(BrandSummary.fromJson(brandJson()).heroMotion, isNull);
  });

  for (final kind in SignatureKind.values) {
    for (final (dark, direction) in [(false, TextDirection.ltr), (true, TextDirection.rtl)]) {
      testWidgets('the ${kind.name} piece plays through and idles (${dark ? 'dark, RTL' : 'light, LTR'})', (tester) async {
        await _pumpPiece(tester, kind, dark: dark, direction: direction);
        // Every beat of the entrance, then into the idle loop.
        for (var i = 0; i < 30; i++) {
          await tester.pump(const Duration(milliseconds: 100));
          expect(tester.takeException(), isNull);
        }
        expect(find.byType(StoreSignature), findsOneWidget);
        expect(tester.hasRunningAnimations, isTrue, reason: 'the idle loop runs while the piece is on screen');
        await tester.pump(const Duration(seconds: 7));
        expect(tester.takeException(), isNull);
      });
    }
  }

  testWidgets('under reduced motion the piece is its last frame, and stands still', (tester) async {
    for (final kind in SignatureKind.values) {
      await _pumpPiece(tester, kind, still: true);
      await tester.pump();
      expect(tester.takeException(), isNull);
      expect(tester.hasRunningAnimations, isFalse);
    }
  });

  testWidgets('a store shows its brand piece at the cover, and none when it has none', (tester) async {
    final api = FakeCustomerApi()..storefronts = {'burger-house': _storeWithMotion('burger')};
    final container = featureContainer(api: api);
    await pumpFeature(tester, container, const StorefrontScreen(slug: 'burger-house'));
    await settle(tester);
    final piece = tester.widget<StoreSignature>(find.byKey(StorefrontKeys.signature));
    expect(piece.kind, SignatureKind.burger);
    expect(tester.takeException(), isNull);
  });

  testWidgets('a store whose brand chose no piece keeps its cover alone', (tester) async {
    final api = FakeCustomerApi()..storefronts = {'burger-house': _storeWithMotion(null)};
    final container = featureContainer(api: api);
    await pumpFeature(tester, container, const StorefrontScreen(slug: 'burger-house'));
    await settle(tester);
    expect(find.byKey(StorefrontKeys.signature), findsNothing);
    expect(find.byKey(StorefrontKeys.header), findsOneWidget);
  });
}
