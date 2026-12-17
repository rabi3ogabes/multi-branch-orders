/// The only door to browser APIs. Mobile builds get the stub, so the app
/// still compiles where `package:web` and `dart:js_interop` don't exist.
library;

import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'web_bridge_stub.dart' if (dart.library.js_interop) 'web_bridge_web.dart' as platform;

/// What [shareOrCopy] did.
enum ShareOutcome {
  /// The system share sheet (Web Share API) took it.
  shared,

  /// The link is on the clipboard; tell the customer.
  copied,

  /// The customer closed the share sheet.
  dismissed,

  /// Neither worked.
  failed,
}

/// Tells the web shell the app has painted (`window.__appReady?.()`), so
/// it removes the server-rendered SEO block. A no-op off the web.
void notifyAppReady() => platform.notifyAppReady();

/// Opens the browser's share sheet for [url]; where there is none (or it
/// fails) the link is copied instead.
Future<ShareOutcome> shareOrCopy(String url, String title) async {
  if (platform.canShare) {
    final shared = await platform.share(url: url, title: title);
    if (shared == true) return ShareOutcome.shared;
    // Null: the customer closed the sheet on purpose; nothing else to do.
    if (shared == null) return ShareOutcome.dismissed;
  }
  try {
    await Clipboard.setData(ClipboardData(text: url));
    return ShareOutcome.copied;
  } on Object {
    return ShareOutcome.failed;
  }
}

/// Running as an installed PWA (`display-mode: standalone`).
bool get isStandalonePwa => platform.isStandalonePwa;

/// The browser's preferred language code (`ar`, `en`…), or null off the web.
String? get browserLanguage {
  final tag = platform.browserLocale;
  if (tag == null || tag.isEmpty) return null;
  return tag.split(RegExp('[-_]')).first.toLowerCase();
}

/// Calls `window.__appReady` once per app run.
class AppReadySignal {
  bool _sent = false;

  bool get sent => _sent;

  /// Safe to call on every frame: only the first call reaches the page.
  void signal() {
    if (_sent) return;
    _sent = true;
    notifyAppReady();
  }
}

/// The app calls `ref.read(appReadyProvider).signal()` after its first frame.
final appReadyProvider = Provider<AppReadySignal>((ref) => AppReadySignal());
