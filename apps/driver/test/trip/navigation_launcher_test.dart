import 'package:driver/src/trip/navigation_launcher.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  group('NavigationLauncher', () {
    test('builds navigation, Waze and tel links', () {
      expect(
        NavigationLauncher.googleNavigationUri(24.72, 46.68).toString(),
        'google.navigation:q=24.720000,46.680000',
      );
      final web = NavigationLauncher.googleWebUri(24.72, 46.68);
      expect(web.host, 'www.google.com');
      expect(web.queryParameters['destination'], '24.720000,46.680000');
      final waze = NavigationLauncher.wazeUri(24.72, 46.68);
      expect(waze.queryParameters, {'ll': '24.720000,46.680000', 'navigate': 'yes'});
      expect(NavigationLauncher.telUri('+966 50-000 (0001)').toString(), 'tel:+966500000001');
    });

    test('falls back to the web planner when the Maps app is missing', () async {
      final opened = <Uri>[];
      final launcher = NavigationLauncher(
        opener: (uri) async {
          opened.add(uri);
          return uri.scheme == 'https';
        },
      );

      expect(await launcher.googleMaps(24.72, 46.68), isTrue);
      expect(opened.map((uri) => uri.scheme), ['google.navigation', 'https']);
    });

    test('Waze falls back to Google Maps', () async {
      final opened = <Uri>[];
      final launcher = NavigationLauncher(
        opener: (uri) async {
          opened.add(uri);
          return uri.scheme == 'google.navigation';
        },
      );

      expect(await launcher.waze(24.72, 46.68), isTrue);
      expect(opened.first.host, 'waze.com');
      expect(opened.last.scheme, 'google.navigation');
    });

    test('reports when nothing can open the link', () async {
      final launcher = NavigationLauncher(opener: (_) async => false);
      expect(await launcher.call('+966500000001'), isFalse);
      expect(await launcher.googleMaps(1, 2), isFalse);
    });
  });
}
