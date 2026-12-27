import 'dart:ui';

import 'package:core/core.dart';
import 'package:customer/src/shell/link_language.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// Words for any language, without reading asset files.
class _NoWords extends AssetLoader {
  const _NoWords();

  @override
  Future<Map<String, dynamic>> load(String path, Locale locale) async => const {};
}

/// The language the first screen is built in, after opening [link] in a
/// browser that last used [saved].
Future<Locale?> _firstLanguage(WidgetTester tester, String link, {String? saved}) async {
  SharedPreferences.setMockInitialValues({'locale': ?saved});
  Locale? first;
  await tester.runAsync(() async {
    await saveLinkLanguage(Uri.parse(link));
    await EasyLocalization.ensureInitialized();
  });
  await tester.pumpWidget(
    EasyLocalization(
      supportedLocales: AppLocales.supported,
      path: AppLocales.assetPath,
      fallbackLocale: AppLocales.fallback,
      assetLoader: const _NoWords(),
      child: Builder(
        builder: (context) {
          first ??= context.locale;
          return const SizedBox.shrink();
        },
      ),
    ),
  );
  await tester.pumpAndSettle();
  return first;
}

void main() {
  testWidgets('a link opens in its language from the first screen', (tester) async {
    expect(await _firstLanguage(tester, '/b/burger-house?lang=en', saved: 'ar'), AppLocales.en);
  });

  testWidgets('a link without a language keeps the last one used', (tester) async {
    expect(await _firstLanguage(tester, '/b/burger-house', saved: 'ar'), AppLocales.ar);
  });

  testWidgets('an unknown language is ignored', (tester) async {
    expect(await _firstLanguage(tester, '/?lang=fr', saved: 'ar'), AppLocales.ar);
  });
}
