import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:permission_handler/permission_handler.dart';

/// Reads whether this phone lets the app show notifications. Override in tests.
final alertsAllowedProvider = Provider<Future<bool> Function()>(
  (ref) => () async {
    if (kIsWeb) return true;
    try {
      final status = await Permission.notification.status;
      return status.isGranted || status.isProvisional;
    } on Object catch (error) {
      debugPrint('Notification permission check failed: $error');
      return true;
    }
  },
);

/// Whether the phone blocks the app's notifications: with the app closed no
/// offer could reach the driver.
///
/// False until [start], which runs once the driver was asked, so nothing is
/// shown behind the phone's own question. [check] looks again, for when the
/// driver comes back from the settings.
class AlertsBlockedController extends Notifier<bool> {
  bool _started = false;

  @override
  bool build() => false;

  Future<void> start() {
    _started = true;
    return check();
  }

  Future<void> check() async {
    if (!_started) return;
    final allowed = await ref.read(alertsAllowedProvider)();
    if (ref.mounted) state = !allowed;
  }
}

final alertsBlockedProvider = NotifierProvider<AlertsBlockedController, bool>(
  AlertsBlockedController.new,
);
