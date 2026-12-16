import 'package:core/core.dart';
import 'package:flutter/services.dart';
import 'package:flutter/widgets.dart';

import 'src/app.dart';

const _identity = AppIdentity(name: 'driver', version: '0.1.0');

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  // Drivers use the phone one-handed in portrait.
  await SystemChrome.setPreferredOrientations(const [DeviceOrientation.portraitUp]);
  await bootstrap(identity: _identity, app: () => const DriverApp());
}
