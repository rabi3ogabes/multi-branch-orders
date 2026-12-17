import 'package:core/core.dart';
import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart';
import 'package:flutter/widgets.dart';

import 'src/app.dart';
import 'src/session/background_push.dart';

const _identity = AppIdentity(name: 'driver', version: '0.1.0');

/// Shows a delivery offer that arrives while the app is in the background,
/// killed, or the screen is off.
@pragma('vm:entry-point')
Future<void> onBackgroundPush(RemoteMessage message) => handleBackgroundPush(message.data);

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  // Drivers use the phone one-handed in portrait.
  await SystemChrome.setPreferredOrientations(const [DeviceOrientation.portraitUp]);
  await bootstrap(identity: _identity, app: () => const DriverApp());
  // Only when bootstrap managed to start Firebase (it needs firebaseOptions).
  if (!kIsWeb && Firebase.apps.isNotEmpty) {
    FirebaseMessaging.onBackgroundMessage(onBackgroundPush);
  }
}
