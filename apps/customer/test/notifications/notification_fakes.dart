/// A fake notification preferences API and a container wired to it, shared
/// by the notification tests.
library;

import 'dart:async';

import 'package:core/core.dart';
import 'package:customer/src/data/data_providers.dart';
import 'package:customer/src/data/json.dart';
import 'package:customer/src/data/key_value_store.dart';
import 'package:customer/src/data/models.dart';
import 'package:customer/src/data/notification_preferences_api.dart';
import 'package:customer/src/session/session_controller.dart';
import 'package:customer/src/shared/url_opener.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import '../storefront/feature_harness.dart';

/// The contract's `data` object.
Map<String, Object?> preferencesJson({
  bool orderPush = true,
  bool orderWhatsApp = true,
  bool orderEmail = false,
  bool marketingPush = false,
  bool marketingWhatsApp = true,
  bool optedOut = false,
  String? number = '+966 50 000 0000',
}) => {
  'order_updates': {'push': orderPush, 'whatsapp': orderWhatsApp, 'email': orderEmail},
  'marketing': {'push': marketingPush, 'whatsapp': marketingWhatsApp},
  'whatsapp': {'opted_out': optedOut, 'display_number': number},
};

/// Answers from [current]. Saves wait on [holdSaves] when set, and fail
/// with [saveError] when set. Every patch is recorded in [saves].
class FakeNotificationPreferencesApi implements NotificationPreferencesApi {
  FakeNotificationPreferencesApi([NotificationPreferences? initial])
    : current = initial ?? NotificationPreferences.fromJson(preferencesJson());

  NotificationPreferences current;
  Object? loadError;
  Completer<NotificationPreferences>? loadGate;
  AppFailure? saveError;
  bool holdSaves = false;
  int loads = 0;
  final saves = <Json>[];
  final _held = <Completer<void>>[];

  /// Lets the oldest held save answer.
  void releaseNext() => _held.removeAt(0).complete();

  @override
  Future<NotificationPreferences> load() async {
    loads++;
    final gate = loadGate;
    if (gate != null) return gate.future;
    final error = loadError;
    if (error != null) throw error;
    return current;
  }

  @override
  Future<NotificationPreferences?> save(Json patch) async {
    saves.add(patch);
    final error = saveError;
    if (holdSaves) {
      final hold = Completer<void>();
      _held.add(hold);
      await hold.future;
    }
    if (error != null) throw error;
    for (final key in NotificationSwitch.values) {
      final group = patch[key.group];
      final value = group is Map<String, Object?> ? group[key.channel] : null;
      if (value is bool) current = current.withSwitch(key, enabled: value);
    }
    return current;
  }

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

/// A signed-in container using [api]. Links "opened" land in [opened].
ProviderContainer notificationContainer(
  FakeNotificationPreferencesApi api, {
  List<Uri>? opened,
}) {
  final container = ProviderContainer(
    overrides: [
      notificationPreferencesApiProvider.overrideWithValue(api),
      keyValueStoreProvider.overrideWithValue(InMemoryKeyValueStore()),
      sessionControllerProvider.overrideWith(() => FakeSession(signedInSession())),
      urlOpenerProvider.overrideWithValue((uri) async {
        opened?.add(uri);
        return true;
      }),
    ],
  );
  addTearDown(container.dispose);
  return container;
}
