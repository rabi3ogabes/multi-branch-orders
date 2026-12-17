/// Browser implementation, compiled only for the web (see web_bridge.dart).
library;

import 'dart:js_interop';
import 'dart:js_interop_unsafe';

import 'package:web/web.dart' as web;

/// Calls `window.__appReady?.()`, set by the server-rendered shell.
void notifyAppReady() {
  try {
    final callback = globalContext.getProperty<JSAny?>('__appReady'.toJS);
    if (callback != null && callback.typeofEquals('function')) {
      globalContext.callMethod<JSAny?>('__appReady'.toJS);
    }
  } on Object {
    // The page has no hook (dev server): nothing to hide.
  }
}

bool get canShare {
  try {
    return web.window.navigator.has('share');
  } on Object {
    return false;
  }
}

/// True when shared, null when the customer dismissed the sheet, false when
/// sharing failed.
Future<bool?> share({required String url, required String title}) async {
  try {
    await web.window.navigator.share(web.ShareData(url: url, title: title)).toDart;
    return true;
  } on Object catch (error) {
    // AbortError: the customer closed the sheet.
    return error.toString().contains('AbortError') ? null : false;
  }
}

bool get isStandalonePwa {
  try {
    return web.window.matchMedia('(display-mode: standalone)').matches;
  } on Object {
    return false;
  }
}

String? get browserLocale {
  try {
    return web.window.navigator.language;
  } on Object {
    return null;
  }
}
