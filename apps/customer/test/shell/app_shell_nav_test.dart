import 'package:core/core.dart';
import 'package:customer/src/data/data_providers.dart';
import 'package:customer/src/data/key_value_store.dart';
import 'package:customer/src/shell/app_shell.dart';
import 'package:customer/src/shell/back_to_exit.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:ui_kit/ui_kit.dart';

const _env = AppEnv(
  flavor: Flavor.dev,
  apiBaseUrl: 'http://localhost:8000/api/v1',
  reverbHost: 'localhost',
  reverbPort: 8080,
  reverbScheme: 'http',
  reverbAppKey: 'test',
);

/// The shell over stub screens, at [width], starting on [location].
Future<GoRouter> _pumpShell(
  WidgetTester tester, {
  required double width,
  String location = '/',
}) async {
  AppHaptics.enabled = false;
  tester.view
    ..devicePixelRatio = 1
    ..physicalSize = Size(width, 1600);
  addTearDown(tester.view.reset);

  GoRoute stub(String path) => GoRoute(
    path: path,
    builder: (context, state) => Text('screen:${state.uri.path}'),
  );

  final router = GoRouter(
    initialLocation: location,
    routes: [
      ShellRoute(
        builder: (context, state, child) => AppShell(location: state.uri.path, child: child),
        routes: [
          stub('/'),
          stub('/b/:slug'),
          stub('/orders'),
          stub('/orders/:code'),
          stub('/wallet'),
          stub('/account'),
          stub('/checkout'),
          stub('/t/:code'),
        ],
      ),
    ],
  );
  addTearDown(router.dispose);

  await tester.pumpWidget(
    ProviderScope(
      overrides: [
        envProvider.overrideWithValue(_env),
        appIdentityProvider.overrideWithValue(const AppIdentity(name: 'customer', version: 'test')),
        tokenStorageProvider.overrideWithValue(InMemoryTokenStorage()),
        keyValueStoreProvider.overrideWithValue(InMemoryKeyValueStore()),
      ],
      child: MaterialApp.router(
        theme: AppTheme.light(BrandColors.company, useGoogleFonts: false, fresh: true),
        routerConfig: router,
      ),
    ),
  );
  // Let the session restore (no token: a guest).
  await tester.pump();
  await tester.pump();
  return router;
}

/// Android's back button, as the platform sends it.
Future<void> _pressBack(WidgetTester tester) async {
  final message = const JSONMethodCodec().encodeMethodCall(const MethodCall('popRoute'));
  await tester.binding.defaultBinaryMessenger.handlePlatformMessage(
    'flutter/navigation',
    message,
    (_) {},
  );
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 300));
}

String _path(GoRouter router) => router.routerDelegate.currentConfiguration.uri.path;

void main() {
  test('each main screen has its tab; the rest have none', () {
    expect(shellTabFor('/'), ShellTab.home);
    expect(shellTabFor('/orders'), ShellTab.orders);
    expect(shellTabFor('/wallet'), ShellTab.wallet);
    expect(shellTabFor('/account'), ShellTab.account);
    expect(shellTabFor('/orders/A1B2C3'), isNull);
    expect(shellTabFor('/b/burger-house'), isNull);
    expect(shellTabFor('/checkout'), isNull);
    // Tracking keeps the bar, with Orders lit.
    expect(shellTabFor('/t/A1B2C3'), ShellTab.orders);
    for (final tab in ShellTab.values) {
      expect(shellTabFor(shellTabPath(tab)), tab);
    }
  });

  testWidgets('phones get the floating bottom bar with four tabs', (tester) async {
    await _pumpShell(tester, width: 360);

    expect(find.byKey(AppNavKeys.bar), findsOneWidget);
    for (final tab in ShellTab.values) {
      expect(find.byKey(AppNavKeys.item(tab)), findsOneWidget);
    }
    expect(tester.widget<AppBottomNav>(find.byType(AppBottomNav)).current, ShellTab.home);
    // The account lives in the bar on phones, not in the top bar.
    expect(find.byType(AccountButton), findsNothing);
    // The food court draws its own header (wordmark, basket, account and
    // location) on phones, so the shell adds no top bar there.
    expect(find.byType(AppTopBar), findsNothing);
    expect(find.byType(LocationChip), findsNothing);
    expect(find.byType(CartButton), findsNothing);
    expect(find.text('screen:/'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('a tab opens its screen; guests meet the sign-in prompt there', (tester) async {
    final router = await _pumpShell(tester, width: 360);

    await tester.tap(find.byKey(AppNavKeys.item(ShellTab.orders)));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 300));

    expect(router.routerDelegate.currentConfiguration.uri.path, '/orders');
    expect(tester.widget<AppBottomNav>(find.byType(AppBottomNav)).current, ShellTab.orders);
    expect(find.byType(SignInPrompt), findsOneWidget);
    expect(find.text('screen:/orders'), findsNothing);
    // Phones never get the shell's top bar.
    expect(find.byType(AppTopBar), findsNothing);
    expect(tester.takeException(), isNull);
  });

  testWidgets('screens with their own way back hide the bar', (tester) async {
    await _pumpShell(tester, width: 360, location: '/orders/A1B2C3');
    expect(find.byType(AppBottomNav), findsNothing);
  });

  testWidgets('wide screens keep the top bar with the account menu', (tester) async {
    await _pumpShell(tester, width: 1280);

    expect(find.byType(AppBottomNav), findsNothing);
    expect(find.byType(AppTopBar), findsOneWidget);
    expect(find.byType(AccountButton), findsOneWidget);
    expect(find.byType(CartButton), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('tracking an order keeps the bar, with Orders lit', (tester) async {
    await _pumpShell(tester, width: 360, location: '/t/A1B2C3');

    expect(find.byKey(AppNavKeys.bar), findsOneWidget);
    expect(tester.widget<AppBottomNav>(find.byType(AppBottomNav)).current, ShellTab.orders);
    expect(find.text('screen:/t/A1B2C3'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  test('back goes to the orders list from an order, else home', () {
    expect(backFallback('/'), isNull);
    expect(backFallback('/t/A1B2C3'), '/orders');
    expect(backFallback('/orders/A1B2C3'), '/orders');
    expect(backFallback('/orders'), '/');
    expect(backFallback('/b/burger-house'), '/');
  });

  group('Android back', () {
    var exits = 0;
    setUp(() {
      exits = 0;
      BackToExit.exitApp = () async => exits++;
    });
    tearDown(() => BackToExit.exitApp = SystemNavigator.pop);

    testWidgets('on home, the first press asks; a second press exits', (tester) async {
      final router = await _pumpShell(tester, width: 360);

      await _pressBack(tester);
      expect(exits, 0);
      expect(find.text('customer.shell.back_again'), findsOneWidget);
      expect(_path(router), '/');

      await _pressBack(tester);
      expect(exits, 1);
    });

    testWidgets('a second press after the window asks again', (tester) async {
      await _pumpShell(tester, width: 360);

      await _pressBack(tester);
      await tester.pump(BackToExit.window + const Duration(milliseconds: 200));
      await _pressBack(tester);
      expect(exits, 0);
      // The first message may still be sliding away under the new one.
      expect(find.text('customer.shell.back_again'), findsWidgets);
    });

    // Other screens go back inside the app, never out of it. One app per
    // test: a router swapped mid-test confuses the back button dispatcher.
    const cases = {
      '/t/A1B2C3': '/orders',
      '/wallet': '/',
      '/checkout': '/',
      '/b/burger-house': '/',
      '/orders/A1B2C3': '/orders',
      // A guest sees the sign-in prompt here; back still goes home.
      '/account': '/',
    };
    for (final MapEntry(key: from, value: to) in cases.entries) {
      testWidgets('back from $from goes to $to', (tester) async {
        final router = await _pumpShell(tester, width: 360, location: from);
        await _pressBack(tester);
        expect(_path(router), to);
        expect(exits, 0);
        expect(find.text('customer.shell.back_again'), findsNothing);
      });
    }
  });
}
