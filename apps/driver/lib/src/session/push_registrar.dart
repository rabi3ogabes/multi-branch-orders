import 'dart:async';

import 'package:core/core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

/// Gets this device's push token, keeps it registered, and passes on the
/// pushes the app sees while it runs.
abstract interface class PushRegistrar {
  /// Calls [onToken] with the current token until the server has it, and
  /// again whenever the token rotates.
  /// Never throws: without Firebase the app simply runs without push.
  Future<void> start(Future<Result<void>> Function(String token) onToken);

  Future<void> stop();

  /// The `data` of pushes received while the app is in front, and of the
  /// push whose notification opened it (e.g. `{"type": "driver.offer", …}`).
  Stream<Map<String, Object?>> get messages;
}

/// Firebase Cloud Messaging through core's [PushService].
class FirebasePushRegistrar implements PushRegistrar {
  PushService? _service;
  final StreamController<Map<String, Object?>> _messages =
      StreamController<Map<String, Object?>>.broadcast();
  final List<StreamSubscription<RemoteMessage>> _subscriptions = [];

  @override
  Stream<Map<String, Object?>> get messages => _messages.stream;

  @override
  Future<void> start(Future<Result<void>> Function(String token) onToken) async {
    await stop();
    // Firebase may still be starting from the server's settings.
    await PushSetup.ready;
    try {
      final service = PushService(onToken: onToken);
      _service = service;
      await service.init();
      _subscriptions
        ..add(service.foregroundMessages.listen(_forward))
        ..add(service.openedMessages.listen(_forward));
      final initial = await service.initialMessage();
      if (initial != null) _forward(initial);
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
    await _messages.close();
  }

  void _forward(RemoteMessage message) {
    if (_messages.isClosed) return;
    _messages.add(Map<String, Object?>.of(message.data));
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
  Stream<Map<String, Object?>> get messages => const Stream<Map<String, Object?>>.empty();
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
