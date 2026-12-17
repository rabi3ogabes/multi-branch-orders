import 'dart:async';

import 'package:core/core.dart';
import 'package:customer/src/data/auth_api.dart';
import 'package:customer/src/data/data_providers.dart';
import 'package:customer/src/data/key_value_store.dart';
import 'package:customer/src/data/models.dart';
import 'package:customer/src/session/session_controller.dart';
import 'package:customer/src/session/whatsapp_link_screen.dart';
import 'package:customer/src/shell/app_routes.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import '../storefront/feature_harness.dart';

/// Answers the link exchange with [answer]; records the tokens it got.
class _FakeAuthApi implements AuthApi {
  _FakeAuthApi(this.answer);

  Future<Result<WhatsAppLinkSignIn>> Function() answer;
  final tokens = <String>[];

  @override
  Future<Result<WhatsAppLinkSignIn>> exchangeWhatsAppLink({
    required String token,
    required String deviceName,
    String? fcmToken,
    String? platform,
  }) {
    tokens.add(token);
    return answer();
  }

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

Result<WhatsAppLinkSignIn> _signedIn({String? redirect = '/b/burger-house'}) => Success(
  WhatsAppLinkSignIn.fromJson({
    'token': 'device-token',
    'user': meJson(ordersCount: 2),
    'is_new': false,
    'redirect': redirect,
  }),
);

Result<WhatsAppLinkSignIn> _gone() =>
    const Failure(UnknownFailure('Unexpected HTTP 410: This link has expired.'));

ProviderContainer _container(
  _FakeAuthApi auth, {
  required InMemoryTokenStorage tokens,
  SessionState session = const SessionState.signedOut(),
}) {
  final container = ProviderContainer(
    overrides: [
      authApiProvider.overrideWithValue(auth),
      tokenStorageProvider.overrideWithValue(tokens),
      keyValueStoreProvider.overrideWithValue(InMemoryKeyValueStore()),
      sessionControllerProvider.overrideWith(() => FakeSession(session)),
    ],
  );
  addTearDown(container.dispose);
  return container;
}

void main() {
  group('link targets', () {
    test('only paths inside the app are followed', () {
      expect(appPathOrNull('/b/burger-house'), '/b/burger-house');
      expect(appPathOrNull('/orders/BH7K2Q'), '/orders/BH7K2Q');
      expect(appPathOrNull('https://evil.test/b/x'), isNull);
      expect(appPathOrNull('//evil.test'), isNull);
      expect(appPathOrNull(r'/\evil.test'), isNull);
      expect(appPathOrNull('javascript:alert(1)'), isNull);
      expect(appPathOrNull(''), isNull);
      expect(appPathOrNull(null), isNull);
    });

    test('the server redirect wins, then the brand, then the food court', () {
      expect(whatsAppLinkTarget(redirect: '/orders/X1', brandSlug: 'burger-house'), '/orders/X1');
      expect(whatsAppLinkTarget(redirect: '/', brandSlug: 'burger-house'), '/');
      expect(
        whatsAppLinkTarget(redirect: 'https://evil.test', brandSlug: 'burger-house'),
        '/b/burger-house',
      );
      expect(
        whatsAppLinkTarget(redirect: '/wa/again', brandSlug: 'burger-house'),
        '/b/burger-house',
      );
      expect(whatsAppLinkTarget(), AppRoutes.foodCourt);
      expect(whatsAppLinkTarget(brandSlug: '  '), AppRoutes.foodCourt);
    });

    test('used, expired, unknown and malformed links read as expired', () {
      expect(isExpiredLinkFailure(const UnknownFailure('Unexpected HTTP 410: Gone')), isTrue);
      expect(isExpiredLinkFailure(const NotFoundFailure()), isTrue);
      expect(isExpiredLinkFailure(const ValidationFailure()), isTrue);
      expect(isExpiredLinkFailure(const NetworkFailure()), isFalse);
      expect(isExpiredLinkFailure(const ServerFailure(500)), isFalse);
      expect(isExpiredLinkFailure(const UnknownFailure('Unexpected HTTP 400: ')), isFalse);
    });
  });

  for (final width in [360.0, 1280.0]) {
    testWidgets('signs in and goes where the link points at $width', (tester) async {
      final gate = Completer<Result<WhatsAppLinkSignIn>>();
      final auth = _FakeAuthApi(() => gate.future);
      final tokens = InMemoryTokenStorage();
      final container = _container(auth, tokens: tokens);
      final router = await pumpFeature(
        tester,
        container,
        const WhatsAppLinkScreen(token: 'tok-123', brandSlug: 'burger-house'),
        width: width,
      );
      await tester.pump();

      expect(find.byKey(WhatsAppLinkKeys.signingIn), findsOneWidget);
      expect(find.text('Signing you in…'), findsOneWidget);
      expect(auth.tokens, ['tok-123']);

      gate.complete(_signedIn(redirect: '/orders/A1B2C3'));
      await settle(tester, frames: 10);

      expect(locationOf(router), '/orders/A1B2C3');
      expect(await tokens.read(), 'device-token');
      expect(container.read(sessionControllerProvider).signedIn, isTrue);
      expect(find.textContaining('Welcome back, Noura'), findsWidgets);
      expect(tester.takeException(), isNull);
    });

    testWidgets('an expired link offers the menu and a code sign-in at $width', (tester) async {
      final auth = _FakeAuthApi(() async => _gone());
      final tokens = InMemoryTokenStorage();
      final container = _container(auth, tokens: tokens);
      final router = await pumpFeature(
        tester,
        container,
        const WhatsAppLinkScreen(token: 'used', brandSlug: 'burger-house'),
        width: width,
      );
      await settle(tester);

      expect(find.byKey(WhatsAppLinkKeys.expired), findsOneWidget);
      expect(find.text('This link has expired'), findsOneWidget);
      expect(find.byKey(WhatsAppLinkKeys.signInWithCode), findsOneWidget);
      expect(await tokens.read(), isNull);
      expect(container.read(sessionControllerProvider).signedIn, isFalse);

      await tester.tap(find.byKey(WhatsAppLinkKeys.continueAsGuest));
      await settle(tester);
      expect(locationOf(router), '/b/burger-house');
      expect(tester.takeException(), isNull);
    });
  }

  testWidgets('without a redirect it opens the brand from the link', (tester) async {
    final auth = _FakeAuthApi(() async => _signedIn(redirect: null));
    final container = _container(auth, tokens: InMemoryTokenStorage());
    final router = await pumpFeature(
      tester,
      container,
      const WhatsAppLinkScreen(token: 'tok', brandSlug: 'burger-house'),
    );
    await settle(tester, frames: 10);

    expect(locationOf(router), '/b/burger-house');
    expect(tester.takeException(), isNull);
  });

  testWidgets('an expired link for a customer already signed in just continues', (tester) async {
    final auth = _FakeAuthApi(() async => _gone());
    final container = _container(
      auth,
      tokens: InMemoryTokenStorage('existing'),
      session: signedInSession(),
    );
    final router = await pumpFeature(
      tester,
      container,
      const WhatsAppLinkScreen(token: 'used', brandSlug: 'burger-house'),
    );
    await settle(tester, frames: 10);

    expect(locationOf(router), '/b/burger-house');
    expect(find.byKey(WhatsAppLinkKeys.expired), findsNothing);
    expect(tester.takeException(), isNull);
  });

  testWidgets('a network problem can be retried', (tester) async {
    var calls = 0;
    final auth = _FakeAuthApi(() async {
      calls++;
      return calls == 1 ? const Failure(NetworkFailure()) : _signedIn();
    });
    final container = _container(auth, tokens: InMemoryTokenStorage());
    final router = await pumpFeature(
      tester,
      container,
      const WhatsAppLinkScreen(token: 'tok', brandSlug: 'burger-house'),
    );
    await settle(tester);

    expect(find.byKey(WhatsAppLinkKeys.failed), findsOneWidget);
    await tester.tap(find.byKey(WhatsAppLinkKeys.retry));
    await settle(tester, frames: 10);

    expect(calls, 2);
    expect(locationOf(router), '/b/burger-house');
    expect(tester.takeException(), isNull);
  });
}
