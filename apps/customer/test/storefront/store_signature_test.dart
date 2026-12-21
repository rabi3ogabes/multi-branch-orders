import 'dart:io';

import 'package:customer/src/data/models.dart';
import 'package:customer/src/storefront/signature_photos.dart';
import 'package:customer/src/storefront/store_signature.dart';
import 'package:customer/src/storefront/storefront_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:ui_kit/ui_kit.dart';

import 'feature_harness.dart';

// One theme of each kind for the whole file: a new ThemeData on every pump
// would make MaterialApp cross-fade between them, and that fade is an
// animation of its own.
final _light = AppTheme.light(BrandColors.company, useGoogleFonts: false, fresh: true);
final _dark = AppTheme.dark(BrandColors.company, useGoogleFonts: false, fresh: true);

Future<void> _pumpPiece(
  WidgetTester tester,
  SignatureKind kind, {
  bool dark = false,
  bool still = false,
  TextDirection direction = TextDirection.ltr,
}) {
  return tester.pumpWidget(
    MaterialApp(
      theme: dark ? _dark : _light,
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

  test('every photographed piece ships each of its cut-outs, and names a real piece', () {
    for (final MapEntry(key: piece, value: names) in SignaturePhotos.sets.entries) {
      expect(SignatureKind.parse(piece), isNotNull, reason: piece);
      for (final name in names) {
        expect(File('assets/signature/$piece/$name.webp').existsSync(), isTrue, reason: '$piece/$name');
      }
    }
    expect(SignaturePhotos.has('bowl'), isTrue);
    expect(SignaturePhotos.has('cloche'), isFalse);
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
      // Past any one-off framework settle; a loop of the piece would still run.
      await tester.pump(const Duration(milliseconds: 500));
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
