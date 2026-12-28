import 'package:core/core.dart';
import 'package:customer/src/shared/site_link.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('in the app, a shared link opens the website, not a file on the phone', () {
    const env = AppEnv(
      flavor: Flavor.prod,
      apiBaseUrl: 'https://order.example.com/api/v1',
      reverbHost: 'ws.example.com',
      reverbPort: 443,
      reverbScheme: 'https',
      reverbAppKey: 'key',
    );

    final link = siteBase(env).replace(path: '/t/K7Q4MZ', queryParameters: {'k': 'abc'});

    expect(link.toString(), 'https://order.example.com/t/K7Q4MZ?k=abc');
  });
}
