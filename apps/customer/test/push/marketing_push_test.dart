import 'dart:async';

import 'package:customer/src/data/data_providers.dart';
import 'package:customer/src/data/key_value_store.dart';
import 'package:customer/src/push/marketing_push.dart';
import 'package:customer/src/push/order_push.dart';
import 'package:customer/src/push/order_update_banner.dart';
import 'package:customer/src/push/web_push.dart';
import 'package:customer/src/session/session_controller.dart';
import 'package:customer/src/shell/app_routes.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import '../storefront/feature_harness.dart';
import '../support/marketing_fakes.dart';

class _FakeMessageSource implements PushMessageSource {
  final controller = StreamController<PushMessage>.broadcast();

  @override
  Stream<PushMessage> get messages => controller.stream;

  void send(PushMessage message) => controller.add(message);
}

PushMessage _campaign({
  Object? token = 'mc_123',
  Object? link = '/b/burger-house?mc=mc_123',
  String? title = 'Rainy day? Soup is on us',
  String? body = '20% off hot soups until 6 pm.',
  bool opened = false,
}) => PushMessage(
  data: {'type': 'marketing', 'mc': token, 'link': link},
  title: title,
  body: body,
  opened: opened,
);

PushMessage _ratingRequest({bool opened = false}) => PushMessage(
  data: {'type': 'rating.request', 'mc': 'mc_rate', 'link': '/orders/A1B2C3?rate=1'},
  title: 'How was Burger House?',
  body: 'Tap to rate your order.',
  opened: opened,
);

ProviderContainer _container(_FakeMessageSource source, FakeMarketingApi marketing) {
  final container = ProviderContainer(
    overrides: [
      pushMessageSourceProvider.overrideWithValue(source),
      marketingApiProvider.overrideWithValue(marketing),
      customerApiProvider.overrideWithValue(FakeCustomerApi()),
      keyValueStoreProvider.overrideWithValue(InMemoryKeyValueStore()),
      sessionControllerProvider.overrideWith(() => FakeSession(signedInSession())),
    ],
  );
  addTearDown(() async {
    container.dispose();
    await source.controller.close();
  });
  return container;
}

void main() {
  group('MarketingPush', () {
    test('reads a campaign push', () {
      final push = MarketingPush.tryParse(_campaign())!;
      expect(push.isRatingRequest, isFalse);
      expect(push.token, 'mc_123');
      expect(push.link, '/b/burger-house?mc=mc_123');
      expect(push.title, 'Rainy day? Soup is on us');
    });

    test('reads a rating request', () {
      final push = MarketingPush.tryParse(_ratingRequest())!;
      expect(push.isRatingRequest, isTrue);
      expect(push.token, 'mc_rate');
      expect(push.link, '/orders/A1B2C3?rate=1');
    });

    test('takes the token from the link when the data has none', () {
      expect(MarketingPush.tryParse(_campaign(token: null))!.token, 'mc_123');
      expect(MarketingPush.tryParse(_campaign(token: ' ', link: '/'))!.token, isNull);
    });

    test('outside or missing links fall back inside the app', () {
      expect(MarketingPush.tryParse(_campaign(link: 'https://evil.test'))!.link, '/');
      expect(
        MarketingPush.tryParse(
          const PushMessage(data: {'type': 'rating.request', 'mc': 'x'}),
        )!.link,
        '/orders',
      );
    });

    test('ignores other pushes', () {
      expect(MarketingPush.tryParse(const PushMessage(data: {'type': 'order.status'})), isNull);
      expect(MarketingPush.tryParse(const PushMessage(data: {})), isNull);
    });
  });

  group('MarketingTracker', () {
    test('sends each token once', () async {
      final api = FakeMarketingApi();
      final tracker = MarketingTracker(api);
      await tracker.opened('mc_1');
      await tracker.opened(' mc_1 ');
      await tracker.opened('mc_2');
      await tracker.opened(null);
      await tracker.opened('   ');
      expect(api.calls, ['open:mc_1', 'open:mc_2']);
    });

    test('never throws', () async {
      final api = FakeMarketingApi()..error = StateError('offline');
      await MarketingTracker(api).opened('mc_1');
      expect(api.calls, ['open:mc_1']);
    });
  });

  test('links drop ?mc= and keep the rest', () {
    final params = readLinkParams(Uri.parse('/orders/A1B2C3?rate=1&mc=tok9'));
    expect(params.marketingToken, 'tok9');
    expect(params.isEmpty, isFalse);
    expect(params.cleanLocation, '/orders/A1B2C3?rate=1');

    final plain = readLinkParams(Uri.parse('/orders/A1B2C3?rate=1'));
    expect(plain.isEmpty, isTrue);
    expect(plain.cleanLocation, isNull);
  });

  group('PushInbox', () {
    test('a tapped campaign push records the open once', () async {
      final source = _FakeMessageSource();
      final marketing = FakeMarketingApi();
      final container = _container(source, marketing);
      final notices = <PushNotice?>[];
      container.listen(pushInboxProvider, (_, next) => notices.add(next));

      source
        ..send(_campaign(opened: true))
        ..send(_campaign(opened: true));
      await Future<void>.delayed(Duration.zero);

      expect(notices, hasLength(2));
      expect(notices.first, isA<MarketingPushNotice>());
      expect(notices.first!.link, '/b/burger-house?mc=mc_123');
      expect(marketing.calls, ['open:mc_123']);
    });

    test('a campaign push in the foreground is not an open yet', () async {
      final source = _FakeMessageSource();
      final marketing = FakeMarketingApi();
      final container = _container(source, marketing);
      final notices = <PushNotice?>[];
      container.listen(pushInboxProvider, (_, next) => notices.add(next));

      source.send(_campaign());
      await Future<void>.delayed(Duration.zero);

      expect(notices.single!.opened, isFalse);
      expect(marketing.calls, isEmpty);
    });
  });

  group('banner', () {
    for (final width in [360.0, 1280.0]) {
      testWidgets('a campaign banner records the open and follows the link at $width', (
        tester,
      ) async {
        final source = _FakeMessageSource();
        final marketing = FakeMarketingApi();
        final container = _container(source, marketing);
        final opened = <String>[];
        await pumpFeature(
          tester,
          container,
          OrderUpdateBannerHost(onOpen: opened.add, child: const Center(child: Text('page'))),
          width: width,
        );

        source.send(_campaign());
        await settle(tester, frames: 4);

        expect(find.byKey(OrderUpdateBannerKeys.banner), findsOneWidget);
        expect(find.text('Rainy day? Soup is on us'), findsOneWidget);
        expect(marketing.calls, isEmpty);

        await tester.tap(find.byKey(OrderUpdateBannerKeys.banner));
        await settle(tester, frames: 4);

        expect(opened, ['/b/burger-house?mc=mc_123']);
        expect(marketing.calls, ['open:mc_123']);
        expect(tester.takeException(), isNull);
      });
    }

    testWidgets('a rating request without text uses the app wording', (tester) async {
      final source = _FakeMessageSource();
      final container = _container(source, FakeMarketingApi());
      final opened = <String>[];
      await pumpFeature(
        tester,
        container,
        OrderUpdateBannerHost(onOpen: opened.add, child: const Center(child: Text('page'))),
      );

      source.send(
        const PushMessage(
          data: {'type': 'rating.request', 'mc': 'r1', 'link': '/orders/A1B2C3?rate=1'},
        ),
      );
      await settle(tester, frames: 4);

      expect(find.text('How was your order?'), findsOneWidget);
      expect(find.byIcon(Icons.star_rounded), findsOneWidget);

      // The banner leaves on its own.
      await tester.pump(const Duration(seconds: 7));
      await settle(tester, frames: 4);
      expect(find.byKey(OrderUpdateBannerKeys.banner), findsNothing);
      expect(tester.takeException(), isNull);
    });

    testWidgets('a tapped rating notification opens the order at once', (tester) async {
      final source = _FakeMessageSource();
      final marketing = FakeMarketingApi();
      final container = _container(source, marketing);
      final opened = <String>[];
      await pumpFeature(
        tester,
        container,
        OrderUpdateBannerHost(onOpen: opened.add, child: const Center(child: Text('page'))),
      );

      source.send(_ratingRequest(opened: true));
      await settle(tester, frames: 4);

      expect(opened, ['/orders/A1B2C3?rate=1']);
      expect(marketing.calls, ['open:mc_rate']);
      expect(find.byKey(OrderUpdateBannerKeys.banner), findsNothing);
      expect(tester.takeException(), isNull);
    });
  });
}
