/// Off the web: no page to signal, no Web Share API.
library;

void notifyAppReady() {}

bool get canShare => false;

/// True when shared, null when the customer dismissed the sheet, false when
/// sharing failed.
Future<bool?> share({required String url, required String title}) async => false;

bool get isStandalonePwa => false;

String? get browserLocale => null;
