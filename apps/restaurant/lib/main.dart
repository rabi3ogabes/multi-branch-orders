import 'package:core/core.dart';
import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';

import 'src/alarm/platform/alarm_notifications.dart';
import 'src/app.dart';

const _identity = AppIdentity(name: 'restaurant', version: '0.1.0');

/// Rings the kitchen alarm for pushes that arrive while the app is in the
/// background, killed, or the screen is off.
@pragma('vm:entry-point')
Future<void> onBackgroundPush(RemoteMessage message) => handleBackgroundPush(message.data);

Future<void> main() async {
  // Firebase starts from the push settings saved in the admin.
  await bootstrap(identity: _identity, app: () => const RestaurantApp(), remotePush: true);
  await PushSetup.ready;
  // Only when Firebase started.
  if (!kIsWeb && Firebase.apps.isNotEmpty) {
    FirebaseMessaging.onBackgroundMessage(onBackgroundPush);
  }
}
