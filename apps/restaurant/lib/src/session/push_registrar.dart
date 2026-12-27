import 'dart:async';

import 'package:core/core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../push/manager_push.dart';

/// Gets this device's push token, keeps it registered, and passes on the
/// pushes the app sees while it runs.
abstract interface class PushRegistrar {
  /// Calls [onToken] with the current token until the server has it, and
  /// again whenever the token rotates.
  /// Never throws: without Firebase the app simply runs without push.
  Future<void> start(Future<Result<void>> Function(String token) onToken);

  Future<void> stop();

  /// Pushes received while the app is in front, and taps on notifications
  /// (e.g. `{"type": "manager.alert", …}`). The tap that launched the app
  /// is kept for the first listener.
  Stream<PushMessage> get messages;
}

/// Firebase Cloud Messaging through core's [PushService].
class FirebasePushRegistrar implements PushRegistrar {
  PushService? _service;
  final PushMessageRelay _relay = PushMessageRelay();
  final List<StreamSubscription<RemoteMessage>> _subscriptions = [];

  @override
  Stream<PushMessage> get messages => _relay.stream;

  @override
  Future<void> start(Future<Result<void>> Function(String token) onToken) async {
    await stop();
    // Firebase may still be starting from the server's settings.
    await PushSetup.ready;
    try {
      final service = PushService(onToken: onToken);
      _service = service;
      // Critical alerts (iOS) let the order alarm sound through silent mode.
      await service.init(criticalAlert: true);
      _subscriptions
        ..add(service.foregroundMessages.listen((m) => _relay.add(_toMessage(m, opened: false))))
        ..add(service.openedMessages.listen((m) => _relay.add(_toMessage(m, opened: true))));
      final initial = await service.initialMessage();
      if (initial != null) _relay.add(_toMessage(initial, opened: true));
    } on Object catch (error) {
      // No Firebase config (dev builds, tests) or no Play Services.
      debugPrint('Push unavailable: $error');
      _service = null;
    }
  }

  @override
  Future<void> stop() async {
    final service = _service;
    _service = null;
    for (final subscription in _subscriptions) {
      await subscription.cancel();
    }
    _subscriptions.clear();
    try {
      await service?.dispose();
    } on Object {
      // Nothing to clean up.
    }
  }

  /// Stops and closes [messages]. Called when the provider is disposed.
  Future<void> dispose() async {
    await stop();
    await _relay.close();
  }

  static PushMessage _toMessage(RemoteMessage message, {required bool opened}) {
    final data = Map<String, Object?>.of(message.data);
    return PushMessage(
      data: data,
      title: message.notification?.title ?? data['title']?.toString(),
      body: message.notification?.body ?? data['body']?.toString(),
      opened: opened,
    );
  }
}

/// No-op registrar for tests and previews.
class NoopPushRegistrar implements PushRegistrar {
  const NoopPushRegistrar();

  @override
  Future<void> start(Future<Result<void>> Function(String token) onToken) async {}

  @override
  Future<void> stop() async {}

  @override
  Stream<PushMessage> get messages => const Stream<PushMessage>.empty();
}

final pushRegistrarProvider = Provider<PushRegistrar>((ref) {
  final registrar = FirebasePushRegistrar();
  ref.onDispose(() => unawaited(registrar.dispose()));
  return registrar;
});

/// The `platform` value the devices API accepts, or null where push isn't supported.
String? pushPlatform() {
  if (kIsWeb) return 'web';
  return switch (defaultTargetPlatform) {
    TargetPlatform.android => 'android',
    TargetPlatform.iOS => 'ios',
    _ => null,
  };
}
