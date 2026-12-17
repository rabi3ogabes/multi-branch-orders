import 'package:customer/src/checkout/checkout_screen.dart';
import 'package:customer/src/data/models.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/translations.dart';

Quote _quote({Object? coupon = 'FREEDEL', String? type, int points = 0, String? free}) =>
    Quote.fromJson({
      'money': {'subtotal': 5000, 'delivery_fee': 0, 'discount': 900, 'total': 4100},
      'coupon': coupon,
      'coupon_type': type,
      'free_delivery': free,
      'loyalty': {'enabled': true, 'applied_points': points},
    });

void main() {
  setUp(loadEnglishStrings);

  test('the coupon note says what the code does', () {
    expect(couponAppliedText(null), 'Code applied');
    expect(couponAppliedText(CouponType.percent), 'Code applied');
    expect(couponAppliedText(CouponType.freeDelivery), 'Code applied: free delivery');
    expect(couponAppliedText(CouponType.bogo), 'Code applied: buy one, get one free');
  });

  test('the discount line is named after a free-delivery or BOGO coupon', () {
    expect(discountLabel(_quote(type: 'free_delivery')), 'Free delivery');
    expect(discountLabel(_quote(type: 'bogo')), 'Buy one, get one free');
    expect(discountLabel(_quote(type: 'percent')), 'Discount');
    expect(discountLabel(_quote()), 'Discount');
  });

  test('points on top of the coupon keep the plain label', () {
    expect(discountLabel(_quote(type: 'free_delivery', points: 100)), 'Discount');
    expect(discountLabel(_quote(coupon: null, type: 'bogo')), 'Discount');
  });

  test('a fee the server waived says why', () {
    final byCode = _quote(free: 'coupon');
    expect(byCode.couponType, CouponType.freeDelivery);
    expect(deliveryFeeLabel(byCode), 'Delivery · free with your code');
    expect(couponAppliedText(byCode.couponType), 'Code applied: free delivery');
    // The fee is already zero, so any discount left is something else.
    expect(discountLabel(byCode), 'Discount');

    expect(deliveryFeeLabel(_quote(coupon: null, free: 'perk')), 'Delivery · free with your tier');
    expect(deliveryFeeLabel(_quote()), 'Delivery fee');
    expect(deliveryFeeLabel(null), 'Delivery fee');
  });
}
