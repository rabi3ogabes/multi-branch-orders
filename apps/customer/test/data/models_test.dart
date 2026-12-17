import 'package:customer/src/data/models.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/fixtures.dart';

void main() {
  group('C1 food court', () {
    test('parses an entry', () {
      final entry = FoodCourtEntry.fromJson({
        'brand': brandJson(),
        'branch': {'id': 3, 'name': 'Olaya', 'status': 'open', 'distance_km': 2.4},
        'eta_min': 28,
        'delivery_fee': 900,
        'min_order': 3000,
        'currency': 'SAR',
        'open': false,
        'opens_at': '2026-12-18T06:00:00Z',
      });
      expect(entry.brand.slug, 'burger-house');
      expect(entry.brand.primaryColor, '#C8102E');
      expect(entry.brand.coverUrl, isNull);
      expect(entry.branchId, 3);
      expect(entry.branchName, 'Olaya');
      expect(entry.distanceKm, 2.4);
      expect(entry.etaMin, 28);
      expect(entry.deliveryFee, 900);
      expect(entry.minOrder, 3000);
      expect(entry.open, isFalse);
      expect(entry.opensAt, DateTime.utc(2026, 12, 18, 6));
    });
  });

  group('C2 storefront', () {
    test('parses brand, branch, delivery, pickup and the menu', () {
      final store = storefront();
      expect(store.brand.name, 'Burger House');
      expect(store.branch.lat, 24.71);
      expect(store.branch.phone, '+966110000000');
      expect(store.delivery.available, isTrue);
      expect(store.delivery.etaMin, 28);
      expect(store.pickup.prepMin, 15);
      expect(store.currency, 'SAR');

      final burger = store.menu.productById(10)!;
      expect(burger.price, 2500);
      expect(burger.prepMinutes, 12);
      expect(burger.optionGroups, hasLength(2));
      final size = burger.optionGroups.first;
      expect(size.required, isTrue);
      expect(size.isSingle, isTrue);
      expect(size.options.last.priceDelta, 500);
      expect(burger.optionGroups.last.required, isFalse);
      expect(burger.optionById(8)!.available, isFalse);
      expect(store.menu.productById(12)!.available, isFalse);
      expect(store.menu.productById(99), isNull);
    });

    test('a group the server marks required needs a choice', () {
      final group = OptionGroup.fromJson({
        'id': 1,
        'name': 'Bread',
        'min': 0,
        'max': 1,
        'required': true,
        'options': <Object?>[],
      });
      expect(group.minSelect, 1);
      expect(group.required, isTrue);
    });
  });

  group('cart line', () {
    test('prices options and builds the quote item', () {
      final burger = storefront().menu.productById(10)!;
      final line = CartLine(
        product: burger,
        quantity: 2,
        options: [burger.optionById(5)!, burger.optionById(7)!],
        notes: '  no onions ',
      );
      expect(line.unitPrice, 2500 + 500 + 300);
      expect(line.lineTotal, 6600);
      expect(line.toQuoteJson(), {
        'product_id': 10,
        'quantity': 2,
        'option_ids': [5, 7],
        'notes': 'no onions',
      });
    });

    test('leaves notes out when blank and keys ignore option order', () {
      final burger = storefront().menu.productById(10)!;
      final a = CartLine(
        product: burger,
        quantity: 1,
        options: [burger.optionById(5)!, burger.optionById(7)!],
        notes: ' ',
      );
      final b = CartLine(
        product: burger,
        quantity: 3,
        options: [burger.optionById(7)!, burger.optionById(5)!],
      );
      expect(a.toQuoteJson().containsKey('notes'), isFalse);
      expect(a.key, b.key);
    });

    test('survives a JSON round trip', () {
      final burger = storefront().menu.productById(10)!;
      final line = CartLine(product: burger, quantity: 2, options: [burger.optionById(5)!]);
      final back = CartLine.fromJson(line.toJson());
      expect(back.key, line.key);
      expect(back.lineTotal, line.lineTotal);
      expect(back.product.optionGroups, hasLength(2));
    });
  });

  group('C3 quote', () {
    test('parses money, branch and the loyalty block', () {
      final quote = Quote.fromJson({
        'branch': {'id': 3, 'name': 'Olaya', 'status': 'open'},
        'type': 'delivery',
        'distance_km': 2.4,
        'items': <Object?>[],
        'money': {
          'currency': 'SAR',
          'subtotal': 6000,
          'delivery_fee': 900,
          'discount': 3000,
          'total': 3900,
        },
        'coupon': null,
        'prep_minutes': 15,
        'eta_minutes': 28,
        'loyalty': {
          'enabled': true,
          'balance': 1240,
          'point_value': 5,
          'max_points': 600,
          'applied_points': 600,
          'discount': 3000,
        },
      });
      expect(quote.branchId, 3);
      expect(quote.subtotal, 6000);
      expect(quote.total, 3900);
      expect(quote.etaMin, 28);
      expect(quote.loyalty.appliedPoints, 600);
      expect(quote.loyalty.maxDiscount, 3000);
      expect(quote.loyalty.canRedeem, isTrue);
      expect(quote.withCouponError('Expired').couponError, 'Expired');
    });

    test('guests get an empty loyalty block', () {
      final quote = Quote.fromJson({
        'branch': {'id': 3},
        'money': {'subtotal': 100, 'total': 100},
      });
      expect(quote.loyalty.enabled, isFalse);
      expect(quote.loyalty.balance, 0);
    });
  });

  group('C5 order', () {
    Map<String, Object?> orderJson() => {
      'id': 41,
      'code': 'BH7K2Q',
      'brand_id': 1,
      'brand': {'id': 1, 'name': 'Burger House', 'slug': 'burger-house'},
      'branch_id': 3,
      'branch': {
        'id': 3,
        'name': 'Olaya',
        'phone': '+9661',
        'location': {'lat': 24.71, 'lng': 46.67},
      },
      'type': 'delivery',
      'status': 'on_the_way',
      'status_label': 'On the way',
      'is_final': false,
      'can_cancel': false,
      'can_rate': false,
      'money': {
        'currency': 'SAR',
        'subtotal': 5500,
        'delivery_fee': 900,
        'discount': 0,
        'total': 6400,
      },
      'payment': {'method': 'cash', 'status': 'pending'},
      'delivery': {
        'location': {'lat': 24.72, 'lng': 46.68},
        'address': 'Olaya St',
        'distance_km': 2.4,
        'code': '4821',
      },
      'timing': {
        'placed_at': '2026-12-17T10:00:00Z',
        'promised_at': '2026-12-17T10:35:00Z',
        'eta_min': 35,
      },
      'tracking_url': 'https://order.test/t/BH7K2Q?k=abcDEF123',
      'driver': {
        'name': 'Yousef',
        'phone': '+9665',
        'vehicle': 'motorbike',
        'rating': 4.9,
        'location': {'lat': 24.715, 'lng': 46.675, 'updated_at': '2026-12-17T10:20:00Z'},
      },
      'rating': null,
      'points_earned': 0,
      'points_redeemed': 120,
      'items': [
        {
          'product_id': 10,
          'name': 'Classic Burger',
          'quantity': 2,
          'unit_price': 2500,
          'line_total': 5000,
          'notes': null,
          'options': [
            {'group': 'Size', 'name': 'Large', 'price_delta': 500},
          ],
        },
      ],
      'timeline': [
        {'status': 'placed', 'label': 'Placed', 'at': '2026-12-17T10:00:00Z'},
      ],
    };

    test('parses the customer view', () {
      final order = CustomerOrder.fromJson(orderJson());
      expect(order.code, 'BH7K2Q');
      expect(order.type, OrderType.delivery);
      expect(order.total, 6400);
      expect(order.paymentMethod, 'cash');
      expect(order.deliveryCode, '4821');
      expect(order.placedAt, DateTime.utc(2026, 12, 17, 10));
      expect(order.etaMin, 35);
      expect(order.brandName, 'Burger House');
      expect(order.brandId, 1);
      expect(order.branchName, 'Olaya');
      expect(order.items.single.options, ['Large']);
      expect(order.itemsCount, 2);
      expect(order.timeline.single.status, 'placed');
      expect(order.driver!.vehicle, 'motorbike');
      expect(order.driver!.lat, 24.715);
      expect(order.rating, isNull);
      expect(order.pointsRedeemed, 120);
      expect(order.trackingToken, 'abcDEF123');
      expect(order.trackingPath, '/t/BH7K2Q?k=abcDEF123');
    });

    test('reads a rating', () {
      final json = orderJson()
        ..['rating'] = {
          'food_stars': 5,
          'delivery_stars': 4,
          'tags': ['hot'],
          'comment': 'Great',
        };
      final rating = CustomerOrder.fromJson(json).rating!;
      expect(rating.foodStars, 5);
      expect(rating.deliveryStars, 4);
      expect(rating.tags, ['hot']);
      expect(rating.toJson(), {
        'food_stars': 5,
        'delivery_stars': 4,
        'tags': ['hot'],
        'comment': 'Great',
      });
    });
  });

  group('C6 reorder', () {
    test('parses the draft', () {
      final draft = ReorderDraft.fromJson({
        'brand': {'id': 1, 'slug': 'burger-house'},
        'branch_id': 3,
        'type': 'pickup',
        'address_id': null,
        'items': [
          {
            'product_id': 10,
            'quantity': 2,
            'option_ids': [4, 7],
            'notes': null,
          },
        ],
        'unavailable': [
          {'name': 'Truffle Fries', 'reason': 'sold_out'},
        ],
      });
      expect(draft.brandId, 1);
      expect(draft.brandSlug, 'burger-house');
      expect(draft.type, OrderType.pickup);
      expect(draft.addressId, isNull);
      expect(draft.items.single.optionIds, [4, 7]);
      expect(draft.unavailable.single.reason, 'sold_out');
    });
  });

  group('C8 loyalty', () {
    test('parses balance, referral and ledger', () {
      final loyalty = Loyalty.fromJson({
        'balance': 1240,
        'value': 6200,
        'currency': 'SAR',
        'point_value': 5,
        'points_per_unit': 1,
        'referral': {
          'code': 'SARA7K',
          'url': 'https://order.test/?ref=SARA7K',
          'referees': 3,
          'earned_points': 1500,
          'referrer_points': 500,
          'referee_points': 250,
        },
        'ledger': [
          {
            'id': 1,
            'type': 'earn',
            'points': 64,
            'balance_after': 1240,
            'order_code': 'BH7K2Q',
            'created_at': '2026-12-17T10:00:00Z',
          },
        ],
      });
      expect(loyalty.value, 6200);
      expect(loyalty.referralCode, 'SARA7K');
      expect(loyalty.referees, 3);
      expect(loyalty.refereePoints, 250);
      expect(loyalty.ledger.single.orderCode, 'BH7K2Q');
      expect(loyalty.ledger.single.isCredit, isTrue);
    });
  });

  group('C9 tracking', () {
    Tracking tracking() => Tracking.fromJson({
      'code': 'BH7K2Q',
      'status': 'ready',
      'status_label': 'Ready',
      'is_final': false,
      'type': 'delivery',
      'brand': {
        'name': 'Burger House',
        'logo_url': null,
        'colors': {'primary': '#C8102E'},
      },
      'branch': {
        'name': 'Olaya',
        'phone': '+9661',
        'location': {'lat': 24.71, 'lng': 46.67},
      },
      'destination': {'lat': 24.72, 'lng': 46.68},
      'eta': {'promised_at': '2026-12-17T10:35:00Z', 'minutes_left': 12},
      'driver': null,
      'delivery_code': '4821',
      'timeline': [
        {'status': 'placed', 'label': 'Placed', 'at': '2026-12-17T10:00:00Z'},
        {'status': 'ready', 'label': 'Ready', 'at': '2026-12-17T10:15:00Z'},
      ],
      'items_count': 3,
      'total': 6400,
      'currency': 'SAR',
      'realtime': {'channel': 'track.tok123'},
    });

    test('parses the public payload', () {
      final t = tracking();
      expect(t.primaryColor, '#C8102E');
      expect(t.branchLat, 24.71);
      expect(t.destLat, 24.72);
      expect(t.minutesLeft, 12);
      expect(t.driver, isNull);
      expect(t.deliveryCode, '4821');
      expect(t.channel, 'track.tok123');
      expect(t.itemsCount, 3);
    });

    test('copyWithUpdate adds the status, driver and ETA', () {
      final now = DateTime.utc(2026, 12, 17, 10, 20);
      final next = tracking().copyWithUpdate({
        'status': 'driver_assigned',
        'status_label': 'Driver assigned',
        'is_final': false,
        'eta': {'promised_at': '2026-12-17T10:40:00Z', 'minutes_left': 20},
        'driver': {'name': 'Yousef', 'phone': '+9665', 'vehicle': 'motorbike'},
      }, now: now);
      expect(next.status, 'driver_assigned');
      expect(next.statusLabel, 'Driver assigned');
      expect(next.minutesLeft, 20);
      expect(next.promisedAt, DateTime.utc(2026, 12, 17, 10, 40));
      expect(next.driver!.name, 'Yousef');
      expect(next.timeline.last.status, 'driver_assigned');
      expect(next.timeline.last.at, now);
      expect(next.deliveryCode, '4821');
    });

    test('copyWithUpdate keeps the driver without the key and drops the code when final', () {
      final moving = tracking()
          .copyWithUpdate({
            'status': 'on_the_way',
            'driver': {'name': 'Yousef'},
          })
          .copyWithDriver(24.715, 46.675, DateTime.utc(2026, 12, 17, 10, 25));
      final delivered = moving.copyWithUpdate({
        'status': 'delivered',
        'status_label': 'Delivered',
        'is_final': true,
      });
      expect(delivered.driver!.lat, 24.715);
      expect(delivered.isFinal, isTrue);
      expect(delivered.deliveryCode, isNull);
      expect(delivered.timeline.map((e) => e.status), [
        'placed',
        'ready',
        'on_the_way',
        'delivered',
      ]);

      final cleared = delivered.copyWithUpdate({'driver': null});
      expect(cleared.driver, isNull);
      expect(cleared.timeline, hasLength(4));
    });

    test('copyWithDriver moves the marker', () {
      final at = DateTime.utc(2026, 12, 17, 10, 30);
      final moved = tracking().copyWithDriver(24.7, 46.7, at);
      expect(moved.driver!.lat, 24.7);
      expect(moved.driver!.lng, 46.7);
      expect(moved.driver!.updatedAt, at);
      expect(moved.status, 'ready');
    });
  });

  group('profile and addresses', () {
    test('parses /me with customer fields', () {
      final me = Me.fromJson({
        'id': 5,
        'name': 'Sara',
        'phone': '+966500000000',
        'locale': 'ar',
        'push_opt_in': true,
        'orders_count': 0,
      });
      expect(me.pushOptIn, isTrue);
      expect(me.isFirstOrder, isTrue);
      expect(Me.fromJson(me.toJson()).phone, '+966500000000');
    });

    test('parses an address', () {
      final address = Address.fromJson({
        'id': 9,
        'label': 'Home',
        'location': {'lat': 24.7, 'lng': 46.6},
        'street': 'Olaya St',
        'building': '12',
        'floor': null,
        'apartment': null,
        'directions': null,
        'is_default': true,
      });
      expect(address.lat, 24.7);
      expect(address.summary, 'Olaya St, 12');
      expect(address.isDefault, isTrue);
    });
  });
}
