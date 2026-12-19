import 'package:core/core.dart';
import 'package:customer/src/data/data_providers.dart';
import 'package:customer/src/data/key_value_store.dart';
import 'package:customer/src/shell/app_shell.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:ui_kit/ui_kit.dart';

const _env = AppEnv(
  flavor: Flavor.dev,
  apiBaseUrl: 'http://localhost:8000/api/v1',
  reverbHost: 'localhost',
  reverbPort: 8080,
  reverbScheme: 'http',
  reverbAppKey: 'test',
);

Widget _app({required String location, required Widget child}) => ProviderScope(
  overrides: [
    envProvider.overrideWithValue(_env),
    appIdentityProvider.overrideWithValue(const AppIdentity(name: 'customer', version: 'test')),
    tokenStorageProvider.overrideWithValue(InMemoryTokenStorage()),
    keyValueStoreProvider.overrideWithValue(InMemoryKeyValueStore()),
  ],
  child: MaterialApp(
    theme: AppTheme.light(BrandColors.company, useGoogleFonts: false, fresh: true),
    home: AppShell(location: location, child: child),
  ),
);

Future<void> _setWidth(WidgetTester tester, double width) async {
  // Translations aren't loaded in tests, so keys render long: keep the
  // surface tall enough and the pixel ratio at 1.
  tester.view
    ..devicePixelRatio = 1
    ..physicalSize = Size(width, 1600);
  addTearDown(tester.view.reset);
}

void main() {
  setUp(() => AppHaptics.enabled = false);

  for (final width in [360.0, 1280.0]) {
    testWidgets('shell shows the screen, with the top bar on wide screens, at $width px', (tester) async {
      await _setWidth(tester, width);
      await tester.pumpWidget(_app(location: '/', child: const Text('food court body')));
      await tester.pump();

      // On phones the food court draws its own header in place of the bar.
      final wide = width >= 720;
      expect(find.byType(AppTopBar), wide ? findsOneWidget : findsNothing);
      expect(find.byType(LocationChip), wide ? findsOneWidget : findsNothing);
      expect(find.byType(CartButton), wide ? findsOneWidget : findsNothing);
      // Phones keep the account in the bottom bar.
      expect(find.byType(AccountButton), wide ? findsOneWidget : findsNothing);
      expect(find.text('food court body'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });
  }

  testWidgets('guests see a sign-in prompt on account screens', (tester) async {
    await _setWidth(tester, 1280);
    await tester.pumpWidget(_app(location: '/wallet', child: const Text('wallet body')));
    // Let the session restore (no token: guest).
    await tester.pump();
    await tester.pump();

    expect(find.byType(SignInPrompt), findsOneWidget);
    expect(find.text('wallet body'), findsNothing);
    expect(find.byType(LocationChip), findsNothing);
  });

  testWidgets('tracking hides the cart and location', (tester) async {
    await _setWidth(tester, 360);
    await tester.pumpWidget(_app(location: '/t/BH7K2Q', child: const Text('tracking body')));
    await tester.pump();

    expect(find.byType(CartButton), findsNothing);
    expect(find.byType(LocationChip), findsNothing);
    expect(find.text('tracking body'), findsOneWidget);
  });
}
