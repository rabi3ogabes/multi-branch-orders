import 'package:core/core.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../data/data_providers.dart';
import '../data/models.dart';
import '../session/session_controller.dart';
import '../storefront/feature_kit.dart';

/// The signed-in customer's notification preferences, changed optimistically.
///
/// A switch flips the moment it is tapped and the change is saved in the
/// background. If saving fails, only that switch goes back, so other
/// changes made meanwhile stay. Reloads on sign-in and sign-out.
class NotificationPreferencesController extends AsyncNotifier<NotificationPreferences> {
  /// Saves still on their way. The server's answer is applied only when the
  /// last one lands, so an earlier answer can't undo a later tap.
  int _saving = 0;

  @override
  Future<NotificationPreferences> build() {
    final signedIn = ref.watch(sessionControllerProvider.select((s) => s.signedIn));
    if (!signedIn) throw const UnauthorizedFailure();
    return ref.watch(notificationPreferencesApiProvider).load();
  }

  /// Turns [key] on or off. Returns null once saved, or the failure after
  /// putting the switch back. WhatsApp switches don't change while the
  /// customer has opted out (STOP).
  Future<AppFailure?> setChannel(NotificationSwitch key, {required bool enabled}) async {
    final current = state.value;
    if (current == null || current.locked(key) || current.isOn(key) == enabled) return null;

    final api = ref.read(notificationPreferencesApiProvider);
    state = AsyncData(current.withSwitch(key, enabled: enabled));
    _saving++;
    NotificationPreferences? saved;
    AppFailure? failure;
    try {
      saved = await api.save(key.patch(enabled: enabled));
    } on AppFailure catch (error) {
      failure = error;
    } finally {
      _saving--;
    }
    if (!ref.mounted) return failure;

    final latest = state.value ?? current;
    if (failure != null) {
      state = AsyncData(latest.withSwitch(key, enabled: !enabled));
    } else if (saved != null && _saving == 0) {
      state = AsyncData(saved);
    }
    return failure;
  }
}

final notificationPreferencesProvider =
    AsyncNotifierProvider.autoDispose<NotificationPreferencesController, NotificationPreferences>(
      NotificationPreferencesController.new,
      retry: featureRetry,
    );
