import 'package:core/core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:restaurant/src/shell/app_update_bar.dart';
import 'package:ui_kit/ui_kit.dart';

final _download = Uri.https('example.test', '/sufra-restaurant-1.0.95.apk');

class _Api implements AppReleaseApi {
  @override
  Future<Result<AppRelease?>> forApp(String app) async =>
      Success(AppRelease(version: '1.0.95', url: _download));
}

// Without the EasyLocalization widget `.tr()` shows the keys.
void main() {
  setUp(() => AppHaptics.enabled = false);

  Future<List<Uri>> pumpBar(
    WidgetTester tester, {
    String version = '1.0.94',
    bool opens = true,
  }) async {
    final opened = <Uri>[];
    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          appIdentityProvider.overrideWithValue(AppIdentity(name: 'restaurant', version: version)),
          appReleaseApiProvider.overrideWithValue(_Api()),
          linkOpenerProvider.overrideWithValue((link) async {
            opened.add(link);
            return opens;
          }),
        ],
        child: MaterialApp(
          theme: AppTheme.light(BrandColors.company, useGoogleFonts: false),
          home: const Scaffold(body: Column(children: [AppUpdateBar()])),
        ),
      ),
    );
    await tester.pumpAndSettle();
    return opened;
  }

  testWidgets('an older app opens the download and says what to do next', (tester) async {
    final opened = await pumpBar(tester);

    await tester.tap(find.text('update.action'));
    await tester.pumpAndSettle();
    expect(opened, [_download]);
    expect(find.text('update.opened'), findsOneWidget);
  });

  testWidgets('says so when the download did not open', (tester) async {
    await pumpBar(tester, opens: false);

    await tester.tap(find.text('update.action'));
    await tester.pumpAndSettle();
    expect(find.text('update.failed'), findsOneWidget);
  });

  testWidgets('"Later" takes the bar away', (tester) async {
    await pumpBar(tester);

    await tester.tap(find.byIcon(Icons.close_rounded));
    await tester.pumpAndSettle();
    expect(find.text('update.action'), findsNothing);
  });

  testWidgets('an app that is up to date shows nothing', (tester) async {
    await pumpBar(tester, version: '1.0.95');
    expect(find.text('update.action'), findsNothing);
  });
}
