import 'package:customer/src/data/data_providers.dart';
import 'package:customer/src/shared/formatters.dart';
import 'package:customer/src/shell/app_routes.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  group('readLinkParams', () {
    test('leaves plain links alone', () {
      final params = readLinkParams(Uri.parse('/b/burger-house'));
      expect(params.isEmpty, isTrue);
      expect(params.cleanLocation, isNull);
    });

    test('takes ?ref and ?lang and cleans the address', () {
      final params = readLinkParams(Uri.parse('/?ref=sara7k&lang=EN'));
      expect(params.referralCode, 'sara7k');
      expect(params.language, 'en');
      expect(params.cleanLocation, '/');
    });

    test('keeps the tracking token', () {
      final params = readLinkParams(Uri.parse('/t/BH7K2Q?k=tok123&lang=ar'));
      expect(params.language, 'ar');
      expect(params.referralCode, isNull);
      expect(params.cleanLocation, '/t/BH7K2Q?k=tok123');
    });

    test('ignores unknown languages and empty codes but still cleans', () {
      final params = readLinkParams(Uri.parse('/b/x?lang=fr&ref='));
      expect(params.language, isNull);
      expect(params.referralCode, isNull);
      expect(params.cleanLocation, '/b/x');
    });
  });

  test('referral codes are normalised', () {
    expect(normalizeReferralCode(' sara7k '), 'SARA7K');
    expect(normalizeReferralCode(''), isNull);
    expect(normalizeReferralCode('TOO-LONG-CODE-123'), isNull);
    expect(normalizeReferralCode('bad code'), isNull);
  });

  group('routes', () {
    test('build paths', () {
      expect(AppRoutes.storefrontPath('burger-house'), '/b/burger-house');
      expect(AppRoutes.trackingPath('BH7K2Q', 'tok'), '/t/BH7K2Q?k=tok');
      expect(AppRoutes.orderPath('BH7K2Q'), '/orders/BH7K2Q');
    });

    test('know which screens need an account', () {
      expect(AppRoutes.requiresAccount('/orders'), isTrue);
      expect(AppRoutes.requiresAccount('/orders/BH7K2Q'), isTrue);
      expect(AppRoutes.requiresAccount('/wallet'), isTrue);
      expect(AppRoutes.requiresAccount('/account'), isTrue);
      expect(AppRoutes.requiresAccount('/t/BH7K2Q'), isFalse);
      expect(AppRoutes.requiresAccount('/checkout'), isFalse);
      expect(AppRoutes.requiresAccount('/b/x'), isFalse);
    });
  });

  group('search normalisation', () {
    test('ignores Arabic diacritics, tatweel and letter forms', () {
      expect(normalizeForSearch('بُرْجَر'), 'برجر');
      expect(normalizeForSearch('بـرجـر'), 'برجر');
      expect(normalizeForSearch('أرز'), normalizeForSearch('ارز'));
      expect(normalizeForSearch('سلطة'), normalizeForSearch('سلطه'));
      expect(normalizeForSearch('حلوى'), normalizeForSearch('حلوي'));
    });

    test('folds case, digits and spaces', () {
      expect(normalizeForSearch('  Classic   BURGER '), 'classic burger');
      expect(normalizeForSearch('٣ قطع'), '3 قطع');
      expect(matchesSearch('Classic Burger', 'burg'), isTrue);
      expect(matchesSearch('برجر لحم', 'بُرجر'), isTrue);
      expect(matchesSearch('Fries', 'burger'), isFalse);
      expect(matchesSearch('Fries', '  '), isTrue);
    });
  });
}
