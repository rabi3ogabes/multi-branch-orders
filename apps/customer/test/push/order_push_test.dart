import 'dart:async';

import 'package:customer/src/data/data_providers.dart';
import 'package:customer/src/data/key_value_store.dart';
import 'package:customer/src/orders/orders_providers.dart';
import 'package:customer/src/push/order_push.dart';
import 'package:customer/src/push/order_update_banner.dart';
import 'package:customer/src/push/web_push.dart';
import 'package:customer/src/session/session_controller.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import '../storefront/feature_harness.dart';

/// Pushes the test sends by hand.
class _FakeMessageSource implements PushMessageSource {
  final controller = StreamController<PushMessage>.broadcast();

  @override
  Stream<PushMessage> get messages => controller.stream;

  void send(PushMessage message) => controller.add(message);
}

PushMessage _orderPush({
  String code = 'A1B2C3',
  String status = 'on_the_way',
  Object? link = '/orders/A1B2C3',
  String? title = 'Your order is on its way',
  String? body = 'Sami is heading to you.',
  bool opened = false,
}) => PushMessage(
  data: {
    'type': 'order.status',
    'order_id': '41',
    'order_code': code,
    'status': status,
    'link': link,
  },
  title: title,
  body: body,
  opened: opened,
);

ProviderContainer _container(_FakeMessageSource source, FakeCustomerApi api) {
  final container = ProviderContainer(
    overrides: [
      pushMessageSourceProvider.overrideWithValue(source),
      customerApiProvider.overrideWithValue(api),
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

Widget _host(List<String> opened, {String? location}) => OrderUpdateBannerHost(
  onOpen: opened.add,
  currentLocation: location,
  child: const Center(child: Text('page')),
);

void main() {
  group('OrderStatusPush', () {
    test('reads the contract payload', () {
      final update = OrderStatusPush.tryParse(_orderPush())!;
      expect(update.orderCode, 'A1B2C3');
      expect(update.orderId, 41);
      expect(update.status, 'on_the_way');
      expect(update.link, '/orders/A1B2C3');
      expect(update.title, 'Your order is on its way');
      expect(update.body, 'Sami is heading to you.');
    });

    test('ignores other pushes and pushes without an order', () {
      expect(OrderStatusPush.tryParse(const PushMessage(data: {'type': 'promo'})), isNull);
      expect(OrderStatusPush.tryParse(_orderPush(code: ' ')), isNull);
    });

    test('a missing or outside link opens the order page instead', () {
      expect(OrderStatusPush.tryParse(_orderPush(link: null))!.link, '/orders/A1B2C3');
      expect(
        OrderStatusPush.tryParse(_orderPush(link: 'https://evil.test/x'))!.link,
        '/orders/A1B2C3',
      );
    });

    test('blank titles fall back to null', () {
      final update = OrderStatusPush.tryParse(_orderPush(title: ' ', body: ''))!;
      expect(update.title, isNull);
      expect(update.body, isNull);
    });
  });

  group('PushInbox', () {
    test('turns order pushes into notices and refreshes that order', () async {
      final source = _FakeMessageSource();
      final api = FakeCustomerApi();
      final container = _container(source, api);
      final notices = <PushNotice?>[];
      container
        ..listen(pushInboxProvider, (_, next) => notices.add(next))
        ..listen(orderDetailProvider('A1B2C3'), (_, _) {});
      await container.read(orderDetailProvider('A1B2C3').future);
      expect(api.calls.where((c) => c == 'order:A1B2C3'), hasLength(1));

      source
        ..send(const PushMessage(data: {'type': 'promo'}))
        ..send(_orderPush());
      await Future<void>.delayed(Duration.zero);

      expect(notices, hasLength(1));
      final notice = notices.single! as OrderPushNotice;
      expect(notice.update.orderCode, 'A1B2C3');
      expect(notice.opened, isFalse);

      await container.read(orderDetailProvider('A1B2C3').future);
      expect(api.calls.where((c) => c == 'order:A1B2C3'), hasLength(2));
    });

    test('the same push twice is two notices', () async {
      final source = _FakeMessageSource();
      final container = _container(source, FakeCustomerApi());
      final notices = <PushNotice?>[];
      container.listen(pushInboxProvider, (_, next) => notices.add(next));

      source
        ..send(_orderPush())
        ..send(_orderPush());
      await Future<void>.delayed(Duration.zero);

      expect(notices, hasLength(2));
      expect(notices.first!.id, isNot(notices.last!.id));
    });
  });

  group('OrderUpdateBannerHost', () {
    for (final width in [360.0, 1280.0]) {
      testWidgets('shows a tappable banner that opens the order at $width', (tester) async {
        final source = _FakeMessageSource();
        final container = _container(source, FakeCustomerApi());
        final opened = <String>[];
        await pumpFeature(tester, container, _host(opened), width: width);
        await settle(tester, frames: 2);
        expect(find.byKey(OrderUpdateBannerKeys.banner), findsNothing);

        source.send(_orderPush());
        await settle(tester, frames: 4);

        expect(find.byKey(OrderUpdateBannerKeys.banner), findsOneWidget);
        expect(find.text('Your order is on its way'), findsOneWidget);
        expect(find.text('Sami is heading to you.'), findsOneWidget);

        await tester.tap(find.byKey(OrderUpdateBannerKeys.banner));
        await settle(tester, frames: 4);

        expect(opened, ['/orders/A1B2C3']);
        expect(find.byKey(OrderUpdateBannerKeys.banner), findsNothing);
        expect(tester.takeException(), isNull);
      });
    }

    testWidgets('leaves on its own after a few seconds', (tester) async {
      final source = _FakeMessageSource();
      final container = _container(source, FakeCustomerApi());
      final opened = <String>[];
      await pumpFeature(tester, container, _host(opened));

      source.send(_orderPush(title: null, body: null));
      await settle(tester, frames: 4);
      expect(find.text('Order #A1B2C3 update'), findsOneWidget);
      expect(find.text('Tap to see the latest on your order.'), findsOneWidget);

      await tester.pump(const Duration(seconds: 7));
      await settle(tester, frames: 4);

      expect(find.byKey(OrderUpdateBannerKeys.banner), findsNothing);
      expect(opened, isEmpty);
      expect(tester.takeException(), isNull);
    });

    testWidgets('the close button dismisses it', (tester) async {
      final source = _FakeMessageSource();
      final container = _container(source, FakeCustomerApi());
      final opened = <String>[];
      await pumpFeature(tester, container, _host(opened));

      source.send(_orderPush());
      await settle(tester, frames: 4);
      await tester.tap(find.byIcon(Icons.close_rounded));
      await settle(tester, frames: 4);

      expect(find.byKey(OrderUpdateBannerKeys.banner), findsNothing);
      expect(opened, isEmpty);
      expect(tester.takeException(), isNull);
    });

    testWidgets('a tapped notification opens its link without a banner', (tester) async {
      final source = _FakeMessageSource();
      final container = _container(source, FakeCustomerApi());
      final opened = <String>[];
      await pumpFeature(tester, container, _host(opened));

      source.send(_orderPush(opened: true));
      await settle(tester, frames: 4);

      expect(opened, ['/orders/A1B2C3']);
      expect(find.byKey(OrderUpdateBannerKeys.banner), findsNothing);
      expect(tester.takeException(), isNull);
    });

    testWidgets('no banner for the order already on screen', (tester) async {
      final source = _FakeMessageSource();
      final container = _container(source, FakeCustomerApi());
      final opened = <String>[];
      await pumpFeature(tester, container, _host(opened, location: '/orders/A1B2C3'));

      source.send(_orderPush());
      await settle(tester, frames: 4);

      expect(find.byKey(OrderUpdateBannerKeys.banner), findsNothing);
      expect(opened, isEmpty);
      expect(tester.takeException(), isNull);
    });
  });
}
