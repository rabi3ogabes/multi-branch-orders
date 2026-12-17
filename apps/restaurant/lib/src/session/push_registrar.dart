import 'dart:async';

import 'package:core/core.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

/// Gets this device's push token and keeps it registered.
abstract interface class PushRegistrar {
  /// Calls [onToken] with the current token and again whenever it rotates.
  /// Never throws: without Firebase the app simply runs without push.
  Future<void> start(Future<void> Function(String token) onToken);

  Future<void> stop();
}

/// Firebase Cloud Messaging through core's [PushService].
class FirebasePushRegistrar implements PushRegistrar {
  PushService? _service;

  @override
  Future<void> start(Future<void> Function(String token) onToken) async {
    await stop();
    try {
      final service = PushService(onToken: onToken);
      _service = service;
      // Critical alerts (iOS) let the order alarm sound through silent mode.
      await service.init(criticalAlert: true);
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
    try {
      await service?.dispose();
    } on Object {
      // Nothing to clean up.
    }
  }
}

/// No-op registrar for tests and previews.
class NoopPushRegistrar implements PushRegistrar {
  const NoopPushRegistrar();

  @override
  Future<void> start(Future<void> Function(String token) onToken) async {}

  @override
  Future<void> stop() async {}
}

final pushRegistrarProvider = Provider<PushRegistrar>((ref) {
  final registrar = FirebasePushRegistrar();
  ref.onDispose(() => unawaited(registrar.stop()));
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
