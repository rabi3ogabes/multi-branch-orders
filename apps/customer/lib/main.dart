import 'package:core/core.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_web_plugins/url_strategy.dart';

import 'src/app.dart';
import 'src/push/web_push.dart';
import 'src/shell/link_language.dart';

const _identity = AppIdentity(name: 'customer', version: '0.1.0');

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  // Clean links (/b/burger-house), matching the server's SEO pages.
  usePathUrlStrategy();
  if (kIsWeb) await saveLinkLanguage(Uri.base);
  await bootstrap(
    identity: _identity,
    app: () => const CustomerApp(),
    // Push from FIREBASE_WEB_* when a web build defines them, else from the
    // settings saved in the admin (browser and Android).
    firebaseOptions: webFirebaseOptions(),
    remotePush: true,
  );
}
