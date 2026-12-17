import 'dart:async';

import 'package:core/core.dart';
import 'package:customer/src/data/models.dart';
import 'package:customer/src/settings/notification_preferences_card.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import '../storefront/feature_harness.dart';
import 'notification_fakes.dart';

const _screen = Scaffold(
  body: SingleChildScrollView(
    padding: EdgeInsets.all(16),
    child: NotificationPreferencesCard(),
  ),
);

SwitchListTile _switch(WidgetTester tester, NotificationSwitch key) =>
    tester.widget<SwitchListTile>(find.byKey(NotificationPreferencesKeys.switchFor(key)));

void main() {
  for (final width in [360.0, 1280.0]) {
    testWidgets('shows every switch with its saved value at $width', (tester) async {
      final api = FakeNotificationPreferencesApi();
      final container = notificationContainer(api);
      await pumpFeature(tester, container, _screen, width: width);
      await settle(tester);

      expect(find.text('Order updates'), findsOneWidget);
      expect(find.text('Offers & rewards'), findsOneWidget);
      expect(find.text('WhatsApp'), findsNWidgets(2));
      expect(_switch(tester, NotificationSwitch.orderPush).value, isTrue);
      expect(_switch(tester, NotificationSwitch.orderWhatsApp).value, isTrue);
      expect(_switch(tester, NotificationSwitch.orderEmail).value, isFalse);
      expect(_switch(tester, NotificationSwitch.marketingPush).value, isFalse);
      expect(_switch(tester, NotificationSwitch.marketingWhatsApp).value, isTrue);
      expect(find.byKey(NotificationPreferencesKeys.chat), findsOneWidget);
      expect(find.byKey(NotificationPreferencesKeys.optedOut), findsNothing);
      expect(tester.takeException(), isNull);
    });

    testWidgets('explains a WhatsApp opt-out at $width', (tester) async {
      final opened = <Uri>[];
      final api = FakeNotificationPreferencesApi(
        NotificationPreferences.fromJson(preferencesJson(optedOut: true)),
      );
      final container = notificationContainer(api, opened: opened);
      await pumpFeature(tester, container, _screen, width: width);
      await settle(tester);

      expect(find.byKey(NotificationPreferencesKeys.optedOut), findsOneWidget);
      expect(find.text('WhatsApp messages are paused'), findsOneWidget);
      final whatsApp = _switch(tester, NotificationSwitch.orderWhatsApp);
      expect(whatsApp.value, isFalse);
      expect(whatsApp.onChanged, isNull);
      expect(_switch(tester, NotificationSwitch.orderPush).onChanged, isNotNull);

      await tester.tap(find.byKey(NotificationPreferencesKeys.replyStart));
      await settle(tester);
      expect(opened.single.toString(), 'https://wa.me/966500000000?text=START');
      expect(tester.takeException(), isNull);
    });
  }

  testWidgets('shows a skeleton while loading', (tester) async {
    final api = FakeNotificationPreferencesApi()
      ..loadGate = Completer<NotificationPreferences>();
    final container = notificationContainer(api);
    await pumpFeature(tester, container, _screen);
    await settle(tester, frames: 2);

    expect(find.byKey(NotificationPreferencesKeys.skeleton), findsOneWidget);
    expect(find.byType(SwitchListTile), findsNothing);

    api.loadGate!.complete(api.current);
    await settle(tester);
    expect(find.byKey(NotificationPreferencesKeys.skeleton), findsNothing);
    expect(find.byType(SwitchListTile), findsNWidgets(5));
    expect(tester.takeException(), isNull);
  });

  testWidgets('a tap flips the switch at once and saves only that switch', (tester) async {
    final api = FakeNotificationPreferencesApi()..holdSaves = true;
    final container = notificationContainer(api);
    await pumpFeature(tester, container, _screen);
    await settle(tester);

    await tester.tap(
      find.byKey(NotificationPreferencesKeys.switchFor(NotificationSwitch.orderEmail)),
    );
    await tester.pump();

    expect(_switch(tester, NotificationSwitch.orderEmail).value, isTrue);
    expect(api.saves.single, {
      'order_updates': {'email': true},
    });

    api.releaseNext();
    await settle(tester);
    expect(_switch(tester, NotificationSwitch.orderEmail).value, isTrue);
    expect(find.byType(SnackBar), findsNothing);
    expect(tester.takeException(), isNull);
  });

  testWidgets('a failed save flips the switch back and says so', (tester) async {
    final api = FakeNotificationPreferencesApi()
      ..holdSaves = true
      ..saveError = const NetworkFailure();
    final container = notificationContainer(api);
    await pumpFeature(tester, container, _screen);
    await settle(tester);

    await tester.tap(
      find.byKey(NotificationPreferencesKeys.switchFor(NotificationSwitch.marketingWhatsApp)),
    );
    await tester.pump();
    expect(_switch(tester, NotificationSwitch.marketingWhatsApp).value, isFalse);

    api.releaseNext();
    await settle(tester);
    expect(_switch(tester, NotificationSwitch.marketingWhatsApp).value, isTrue);
    expect(find.textContaining("Couldn't save that change."), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('a failed load explains it and retries', (tester) async {
    final api = FakeNotificationPreferencesApi()..loadError = const ServerFailure(500);
    final container = notificationContainer(api);
    await pumpFeature(tester, container, _screen);
    await settle(tester);

    expect(find.byKey(NotificationPreferencesKeys.error), findsOneWidget);
    expect(find.text("We couldn't load your notification settings"), findsOneWidget);

    api.loadError = null;
    await tester.tap(find.byKey(NotificationPreferencesKeys.retry));
    await settle(tester);

    expect(api.loads, 2);
    expect(find.byKey(NotificationPreferencesKeys.error), findsNothing);
    expect(find.byType(SwitchListTile), findsNWidgets(5));
    expect(tester.takeException(), isNull);
  });

  testWidgets('"Chat with us" opens the business on WhatsApp', (tester) async {
    final opened = <Uri>[];
    final container = notificationContainer(FakeNotificationPreferencesApi(), opened: opened);
    await pumpFeature(tester, container, _screen);
    await settle(tester);

    await tester.tap(find.byKey(NotificationPreferencesKeys.chat));
    await settle(tester);

    expect(opened.single.toString(), 'https://wa.me/966500000000');
    expect(tester.takeException(), isNull);
  });

  testWidgets('without a business number there is no chat action', (tester) async {
    final api = FakeNotificationPreferencesApi(
      NotificationPreferences.fromJson(preferencesJson(number: null)),
    );
    final container = notificationContainer(api);
    await pumpFeature(tester, container, _screen);
    await settle(tester);

    expect(find.byKey(NotificationPreferencesKeys.chat), findsNothing);
    expect(tester.takeException(), isNull);
  });
}
