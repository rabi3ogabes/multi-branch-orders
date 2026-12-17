import 'package:core/core.dart';
import 'package:customer/src/data/models.dart';
import 'package:customer/src/settings/notification_preferences_controller.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import 'notification_fakes.dart';

/// Loads the preferences and keeps the provider alive for the test.
Future<NotificationPreferencesController> _loaded(ProviderContainer container) async {
  container.listen(notificationPreferencesProvider, (_, _) {});
  await container.read(notificationPreferencesProvider.future);
  return container.read(notificationPreferencesProvider.notifier);
}

NotificationPreferences _state(ProviderContainer container) =>
    container.read(notificationPreferencesProvider).requireValue;

void main() {
  group('NotificationPreferences', () {
    test('parses the contract shape', () {
      final prefs = NotificationPreferences.fromJson(preferencesJson());
      expect(prefs.isOn(NotificationSwitch.orderPush), isTrue);
      expect(prefs.isOn(NotificationSwitch.orderWhatsApp), isTrue);
      expect(prefs.isOn(NotificationSwitch.orderEmail), isFalse);
      expect(prefs.isOn(NotificationSwitch.marketingPush), isFalse);
      expect(prefs.isOn(NotificationSwitch.marketingWhatsApp), isTrue);
      expect(prefs.whatsAppOptedOut, isFalse);
      expect(prefs.whatsAppNumber, '+966 50 000 0000');
    });

    test('missing groups read as off, and an empty number as none', () {
      final prefs = NotificationPreferences.fromJson({
        'order_updates': {'push': true},
        'whatsapp': {'display_number': '  '},
      });
      expect(prefs.isOn(NotificationSwitch.orderPush), isTrue);
      expect(prefs.isOn(NotificationSwitch.orderEmail), isFalse);
      expect(prefs.isOn(NotificationSwitch.marketingWhatsApp), isFalse);
      expect(prefs.whatsAppNumber, isNull);
      expect(prefs.whatsAppChatUri(), isNull);
    });

    test('an opt-out (STOP) locks the WhatsApp switches and shows them off', () {
      final prefs = NotificationPreferences.fromJson(preferencesJson(optedOut: true));
      expect(prefs.locked(NotificationSwitch.orderWhatsApp), isTrue);
      expect(prefs.locked(NotificationSwitch.marketingWhatsApp), isTrue);
      expect(prefs.locked(NotificationSwitch.orderPush), isFalse);
      expect(prefs.isOn(NotificationSwitch.orderWhatsApp), isTrue);
      expect(prefs.showsOn(NotificationSwitch.orderWhatsApp), isFalse);
      expect(prefs.showsOn(NotificationSwitch.orderPush), isTrue);
    });

    test('builds wa.me links from the display number', () {
      final prefs = NotificationPreferences.fromJson(preferencesJson());
      expect(prefs.whatsAppChatUri().toString(), 'https://wa.me/966500000000');
      expect(
        prefs.whatsAppChatUri(text: 'START').toString(),
        'https://wa.me/966500000000?text=START',
      );
    });

    test('a patch carries only the changed switch', () {
      expect(NotificationSwitch.marketingWhatsApp.patch(enabled: false), {
        'marketing': {'whatsapp': false},
      });
      expect(NotificationSwitch.orderEmail.patch(enabled: true), {
        'order_updates': {'email': true},
      });
    });

    test('round-trips through JSON', () {
      final prefs = NotificationPreferences.fromJson(preferencesJson(optedOut: true));
      expect(NotificationPreferences.fromJson(prefs.toJson()), prefs);
      expect(prefs.withSwitch(NotificationSwitch.orderEmail, enabled: true), isNot(prefs));
    });
  });

  group('NotificationPreferencesController', () {
    test('flips at once, then keeps what the server saved', () async {
      final api = FakeNotificationPreferencesApi()..holdSaves = true;
      final container = notificationContainer(api);
      final controller = await _loaded(container);

      final saving = controller.setChannel(NotificationSwitch.orderEmail, enabled: true);
      expect(_state(container).isOn(NotificationSwitch.orderEmail), isTrue);
      expect(api.saves.single, {
        'order_updates': {'email': true},
      });

      api.releaseNext();
      expect(await saving, isNull);
      expect(_state(container).isOn(NotificationSwitch.orderEmail), isTrue);
    });

    test('a failed save puts the switch back and returns the failure', () async {
      final api = FakeNotificationPreferencesApi()..saveError = const NetworkFailure();
      final container = notificationContainer(api);
      final controller = await _loaded(container);

      final failure = await controller.setChannel(NotificationSwitch.orderPush, enabled: false);

      expect(failure, isA<NetworkFailure>());
      expect(_state(container).isOn(NotificationSwitch.orderPush), isTrue);
    });

    test('a failed save rolls back only its own switch', () async {
      final api = FakeNotificationPreferencesApi()
        ..holdSaves = true
        ..saveError = const ServerFailure(500);
      final container = notificationContainer(api);
      final controller = await _loaded(container);

      final failing = controller.setChannel(NotificationSwitch.marketingPush, enabled: true);
      api.saveError = null;
      final passing = controller.setChannel(NotificationSwitch.orderEmail, enabled: true);
      expect(_state(container).isOn(NotificationSwitch.marketingPush), isTrue);
      expect(_state(container).isOn(NotificationSwitch.orderEmail), isTrue);

      api.releaseNext();
      expect(await failing, isA<ServerFailure>());
      expect(_state(container).isOn(NotificationSwitch.marketingPush), isFalse);
      expect(_state(container).isOn(NotificationSwitch.orderEmail), isTrue);

      api.releaseNext();
      expect(await passing, isNull);
      expect(_state(container).isOn(NotificationSwitch.marketingPush), isFalse);
      expect(_state(container).isOn(NotificationSwitch.orderEmail), isTrue);
    });

    test('WhatsApp switches stay put while opted out', () async {
      final api = FakeNotificationPreferencesApi(
        NotificationPreferences.fromJson(preferencesJson(optedOut: true)),
      );
      final container = notificationContainer(api);
      final controller = await _loaded(container);

      final failure = await controller.setChannel(
        NotificationSwitch.marketingWhatsApp,
        enabled: false,
      );

      expect(failure, isNull);
      expect(api.saves, isEmpty);
      expect(_state(container).isOn(NotificationSwitch.marketingWhatsApp), isTrue);
    });

    test('setting a switch to its current value sends nothing', () async {
      final api = FakeNotificationPreferencesApi();
      final container = notificationContainer(api);
      final controller = await _loaded(container);

      expect(await controller.setChannel(NotificationSwitch.orderPush, enabled: true), isNull);
      expect(api.saves, isEmpty);
    });
  });
}
