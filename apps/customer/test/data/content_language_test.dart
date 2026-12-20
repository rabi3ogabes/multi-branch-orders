import 'package:core/core.dart';
import 'package:customer/src/data/data_providers.dart';
import 'package:customer/src/shared/formatters.dart';
import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('a new content language gives a fresh customer API, so screens load again', () {
    final client = ApiClient(Dio(BaseOptions(baseUrl: 'https://api.test/api/v1/')));
    final container = ProviderContainer(overrides: [apiClientProvider.overrideWithValue(client)]);
    addTearDown(container.dispose);

    final first = container.read(customerApiProvider);
    expect(container.read(contentLanguageProvider), 'en');

    // The same language changes nothing.
    container.read(contentLanguageProvider.notifier).set('en');
    expect(identical(container.read(customerApiProvider), first), isTrue);

    client.language = 'ar';
    container.read(contentLanguageProvider.notifier).set('ar');
    expect(container.read(contentLanguageProvider), 'ar');
    expect(identical(container.read(customerApiProvider), first), isFalse);
  });

  test('listOf joins with the comma of the language', () {
    expect(listOf(['Large', 'Cheese'], 'en'), 'Large, Cheese');
    expect(listOf(['كبير', 'جبنة'], 'ar'), 'كبير، جبنة');
  });

  test('isolated keeps a name as its own direction run', () {
    expect(isolated('West Bay'), '\u2068West Bay\u2069');
  });
}
