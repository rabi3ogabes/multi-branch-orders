import 'package:core/core.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_web_plugins/url_strategy.dart';

import 'src/app.dart';
import 'src/push/web_push.dart';

const _identity = AppIdentity(name: 'customer', version: '0.1.0');

Future<void> main() async {
  // Clean links (/b/burger-house), matching the server's SEO pages.
  usePathUrlStrategy();
  await bootstrap(
    identity: _identity,
    app: () => const CustomerApp(),
    // Web push from FIREBASE_WEB_* when the build defines them, else from
    // the settings saved in the admin.
    firebaseOptions: webFirebaseOptions(),
    remotePush: kIsWeb,
  );
}
