import 'package:core/core.dart';
import 'package:flutter/foundation.dart';

/// Where the website lives, for the links customers send each other. On the
/// web that is the page's own address; in the app [Uri.base] is a file on
/// the phone, so it is the server the app talks to.
Uri siteBase(AppEnv env) => kIsWeb ? Uri.base : Uri.parse(env.apiBaseUrl);
