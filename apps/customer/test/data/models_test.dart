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

  group('Phase 7', () {
    test('a rating without a follow-up (older server)', () {
      final rating = OrderRating.fromJson({'food_stars': 4, 'tags': <Object?>[]});
      expect(rating.foodStars, 4);
      expect(rating.reviewUrl, isNull);
      expect(rating.apologyCoupon, isNull);
      expect(rating.hasFollowUp, isFalse);
    });

    test('a five-star rating invites a Google review', () {
      final rating = OrderRating.fromJson({
        'food_stars': 5,
        'review_url': 'https://g.page/r/burger-house-olaya/review',
        'apology_coupon': null,
      });
      expect(rating.reviewUrl, 'https://g.page/r/burger-house-olaya/review');
      expect(rating.hasFollowUp, isTrue);
    });

    test('only web links are review links', () {
      expect(OrderRating.fromJson({'review_url': 'javascript:alert(1)'}).reviewUrl, isNull);
      expect(OrderRating.fromJson({'review_url': '/relative'}).reviewUrl, isNull);
      expect(OrderRating.fromJson({'review_url': ''}).reviewUrl, isNull);
    });

    test('a low rating carries an apology coupon', () {
      final rating = OrderRating.fromJson({
        'food_stars': 2,
        'review_url': null,
        'apology_coupon': {
          'code': 'SORRY-7K2',
          'type': 'free_delivery',
          'value': 0,
          'expires_at': '2026-12-31T20:59:59Z',
        },
      });
      final coupon = rating.apologyCoupon!;
      expect(coupon.code, 'SORRY-7K2');
      expect(coupon.type, CouponType.freeDelivery);
      expect(coupon.expiresAt, DateTime.utc(2026, 12, 31, 20, 59, 59));
      expect(rating.hasFollowUp, isTrue);
    });

    test('coupon types, known and new', () {
      expect(CouponType.parse('percent'), CouponType.percent);
      expect(CouponType.parse('fixed'), CouponType.fixed);
      expect(CouponType.parse('bogo'), CouponType.bogo);
      expect(CouponType.parse('cashback'), CouponType.other);
      expect(RewardCoupon.tryParse({'type': 'percent'}), isNull);
      expect(RewardCoupon.tryParse(<Object?>[]), isNull);
    });

    test('a quote names the coupon type when the server does', () {
      final plain = Quote.fromJson({'coupon': 'WELCOME'});
      expect(plain.couponCode, 'WELCOME');
      expect(plain.couponType, isNull);

      final typed = Quote.fromJson({'coupon': 'FREEDEL', 'coupon_type': 'free_delivery'});
      expect(typed.couponType, CouponType.freeDelivery);

      final nested = Quote.fromJson({
        'coupon': {'code': 'TWOFORONE', 'type': 'bogo'},
      });
      expect(nested.couponCode, 'TWOFORONE');
      expect(nested.couponType, CouponType.bogo);
      expect(nested.withCouponError('x').couponType, CouponType.bogo);
    });

    test('loyalty without tiers or expiry (older server)', () {
      final loyalty = Loyalty.fromJson({'balance': 10});
      expect(loyalty.tier, isNull);
      expect(loyalty.expiring, isNull);
    });

    test('loyalty with a tier, the next one and expiring points', () {
      final loyalty = Loyalty.fromJson({
        'balance': 600,
        'tier': {
          'key': 'Silver',
          'name': 'Silver',
          'multiplier': 1.5,
          'perks': ['Free delivery on Fridays', '', 'Birthday dessert'],
          'min_points': 500,
          'next': {'key': 'gold', 'name': 'Gold', 'points_needed': 400, 'min_points': 1500},
        },
        'expiring': {'points': 120, 'at': '2026-12-31T20:59:59Z'},
      });
      final tier = loyalty.tier!;
      expect(tier.key, 'silver');
      expect(tier.multiplier, 1.5);
      expect(tier.multiplierLabel, '1.5');
      expect(tier.perks, ['Free delivery on Fridays', 'Birthday dessert']);
      expect(tier.isTop, isFalse);
      expect(tier.next!.name, 'Gold');
      expect(tier.next!.pointsNeeded, 400);
      expect(tier.progress, closeTo(0.6, 0.0001));
      expect(loyalty.expiring!.points, 120);
      expect(loyalty.expiring!.at, DateTime.utc(2026, 12, 31, 20, 59, 59));
    });

    test('tier progress: from the server, unknown, or complete at the top', () {
      final given = LoyaltyTier.tryParse({
        'key': 'bronze',
        'name': 'Bronze',
        'next': {'key': 'silver', 'name': 'Silver', 'points_needed': 50, 'progress': 0.8},
      })!;
      expect(given.progress, 0.8);
      expect(given.multiplierLabel, '1');

      final unknown = LoyaltyTier.tryParse({
        'key': 'bronze',
        'name': 'Bronze',
        'next': {'key': 'silver', 'name': 'Silver', 'points_needed': 50},
      })!;
      expect(unknown.progress, isNull);

      final top = LoyaltyTier.tryParse({'key': 'gold', 'name': 'Gold', 'multiplier': 2})!;
      expect(top.isTop, isTrue);
      expect(top.progress, 1);
      expect(top.multiplierLabel, '2');
      expect(LoyaltyTier.tryParse({'name': 'No key'}), isNull);
    });

    test('nothing expiring reads as null', () {
      expect(ExpiringPoints.tryParse({'points': 0, 'at': '2026-12-31T00:00:00Z'}), isNull);
      expect(ExpiringPoints.tryParse({'points': 10}), isNull);
    });
  });

  group('drive-thru', () {
    test('order types: drive_thru parses; missing is delivery, unknown is collected', () {
      expect(OrderType.parse('drive_thru'), OrderType.driveThru);
      expect(OrderType.driveThru.apiValue, 'drive_thru');
      expect(OrderType.parse('pickup'), OrderType.pickup);
      expect(OrderType.parse('delivery'), OrderType.delivery);
      expect(OrderType.parse(null), OrderType.delivery);
      expect(OrderType.parse('curbside'), OrderType.pickup);
      expect(OrderType.driveThru.isCollected, isTrue);
      expect(OrderType.delivery.isCollected, isFalse);
    });

    test('an order carries its car, lane and check-ins', () {
      final order = CustomerOrder.fromJson({
        'code': 'DT1234',
        'type': 'drive_thru',
        'drive_thru': {
          'vehicle': {'plate': '123456', 'color': 'White', 'make': 'Land Cruiser'},
          'lane': 2,
          'lane_name': 'Lane 2',
          'lanes': ['Lane 1', 'Lane 2'],
          'on_the_way_at': '2026-12-19T10:00:00Z',
          'arrived_at': null,
        },
      });
      expect(order.type, OrderType.driveThru);
      final info = order.driveThru!;
      expect(info.vehicle, const CarDetails(plate: '123456', color: 'White', make: 'Land Cruiser'));
      expect(info.lane, 2);
      expect(info.laneName, 'Lane 2');
      expect(info.lanes, ['Lane 1', 'Lane 2']);
      expect(info.needsLane, isTrue);
      expect(info.onTheWayAt, DateTime.utc(2026, 12, 19, 10));
      expect(info.isOnTheWay, isTrue);
      expect(info.hasArrived, isFalse);
    });

    test('a shared location brings the distance and the branch distances', () {
      final info = DriveThruInfo.fromJson({
        'lanes': ['Lane 1'],
        'distance_m': 840,
        'located_at': '2026-12-19T10:04:30Z',
        'approach_m': 1500,
        'arrival_m': 120,
      });
      expect(info.distanceM, 840);
      expect(info.locatedAt, DateTime.utc(2026, 12, 19, 10, 4, 30));
      expect(info.approachM, 1500);
      expect(info.arrivalM, 120);
      expect(info.isClose, isTrue);

      final far = DriveThruInfo.fromJson({'distance_m': '2400', 'approach_m': 1500});
      expect(far.distanceM, 2400);
      expect(far.isClose, isFalse);
    });

    test('without a recent location the distance is unknown and never close', () {
      final stale = DriveThruInfo.fromJson({
        'distance_m': null,
        'located_at': null,
        'approach_m': 1500,
        'arrival_m': 120,
      });
      expect(stale.distanceM, isNull);
      expect(stale.locatedAt, isNull);
      expect(stale.isClose, isFalse);

      final bare = DriveThruInfo.fromJson(const {});
      expect(bare.distanceM, isNull);
      expect(bare.locatedAt, isNull);
      expect(bare.approachM, isNull);
      expect(bare.arrivalM, isNull);
      expect(bare.isClose, isFalse);
    });

    test('"When I set off" orders say whether the kitchen is still holding them', () {
      final held = DriveThruInfo.fromJson({'start_on_way': true, 'held': true});
      expect(held.startOnWay, isTrue);
      expect(held.held, isTrue);

      final released = DriveThruInfo.fromJson({
        'start_on_way': true,
        'held': false,
        'on_the_way_at': '2026-12-19T10:00:00Z',
      });
      expect(released.startOnWay, isTrue);
      expect(released.held, isFalse);
      expect(released.isOnTheWay, isTrue);

      final bare = DriveThruInfo.fromJson(const {});
      expect(bare.startOnWay, isFalse);
      expect(bare.held, isFalse);
    });

    test('"At a time I choose" orders carry the pickup time and the kitchen start', () {
      final pending = DriveThruInfo.fromJson({
        'pickup_at': '2026-12-20T16:30:00Z',
        'kitchen_start_at': null,
        'scheduled': true,
        'held': false,
      });
      expect(pending.pickupAt, DateTime.utc(2026, 12, 20, 16, 30));
      expect(pending.pickupAt!.isUtc, isTrue);
      expect(pending.kitchenStartAt, isNull);
      expect(pending.scheduled, isTrue);
      expect(pending.isWaiting, isTrue);

      final accepted = DriveThruInfo.fromJson({
        'pickup_at': '2026-12-20T19:30:00+03:00',
        'kitchen_start_at': '2026-12-20T16:15:00Z',
        'scheduled': true,
      });
      expect(accepted.pickupAt, DateTime.utc(2026, 12, 20, 16, 30));
      expect(accepted.kitchenStartAt, DateTime.utc(2026, 12, 20, 16, 15));

      final started = DriveThruInfo.fromJson({
        'pickup_at': '2026-12-20T16:30:00Z',
        'kitchen_start_at': '2026-12-20T16:15:00Z',
        'scheduled': false,
      });
      expect(started.scheduled, isFalse);
      expect(started.isWaiting, isFalse);

      final bare = DriveThruInfo.fromJson(const {});
      expect(bare.pickupAt, isNull);
      expect(bare.kitchenStartAt, isNull);
      expect(bare.scheduled, isFalse);
      expect(bare.isWaiting, isFalse);
      expect(DriveThruInfo.fromJson(const {'held': true}).isWaiting, isTrue);
    });

    test('pickup times parse as UTC, earliest first; none is empty', () {
      final times = PickupTimes.fromJson({
        'timezone': 'Asia/Qatar',
        'step_minutes': 15,
        'times': ['2026-12-20T12:45:00Z', '2026-12-20T12:30:00Z', 'soon', null],
      });
      expect(times.timezone, 'Asia/Qatar');
      expect(times.stepMinutes, 15);
      expect(times.times, [
        DateTime.utc(2026, 12, 20, 12, 30),
        DateTime.utc(2026, 12, 20, 12, 45),
      ]);
      expect(times.isEmpty, isFalse);

      final none = PickupTimes.fromJson(const {'timezone': 'Asia/Qatar', 'times': []});
      expect(none.isEmpty, isTrue);
      expect(none.stepMinutes, 15);
    });

    test('"Start cooking" goes out as the API names it', () {
      expect(DriveThruStart.now.apiValue, 'now');
      expect(DriveThruStart.onTheWay.apiValue, 'on_the_way');
      expect(DriveThruStart.scheduled.apiValue, 'scheduled');
    });

    test('other orders have no drive-thru block', () {
      expect(CustomerOrder.fromJson({'code': 'X', 'drive_thru': null}).driveThru, isNull);
      expect(CustomerOrder.fromJson({'code': 'X'}).driveThru, isNull);
    });

    test('a car without a make leaves it out of the body', () {
      final vehicle = Vehicle.fromJson({
        'id': 5,
        'plate': '777',
        'color': 'Black',
        'make': null,
        'is_default': true,
      });
      expect(vehicle.id, 5);
      expect(vehicle.isDefault, isTrue);
      expect(vehicle.car.make, isNull);
      expect(vehicle.car.toJson(), {'plate': '777', 'color': 'Black'});
    });

    test('the storefront says whether the branch has a drive-thru', () {
      final store = Storefront.fromJson({
        ...storefrontJson(),
        'drive_thru': {'available': true, 'prep_min': 8, 'lanes': ['Lane 1', 'Lane 2']},
      });
      expect(store.driveThru.available, isTrue);
      expect(store.driveThru.prepMin, 8);
      expect(store.driveThru.lanes, ['Lane 1', 'Lane 2']);
      expect(storefront().driveThru.available, isFalse);
    });

    test('public tracking carries the two check-ins', () {
      final tracking = Tracking.fromJson({
        'code': 'DT1234',
        'type': 'drive_thru',
        'drive_thru': {'on_the_way': true, 'arrived': false},
      });
      expect(tracking.type, OrderType.driveThru);
      expect(tracking.customerOnTheWay, isTrue);
      expect(tracking.customerArrived, isFalse);
      // Kept through live updates.
      expect(tracking.copyWithUpdate({'status': 'ready'}).customerOnTheWay, isTrue);
      expect(Tracking.fromJson({'code': 'X'}).customerArrived, isFalse);
    });
  });
}
