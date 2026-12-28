import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:restaurant/src/data/json.dart';
import 'package:restaurant/src/data/models.dart';

/// A board order exactly as `OrderResource` renders it for staff
/// (Phase 3 adds `customer`, `driver` and `elapsed`).
const _orderJson = '''
{
  "data": {
    "id": 812,
    "code": "K7Q4MZ",
    "brand_id": 1,
    "branch_id": 3,
    "type": "delivery",
    "channel": "whatsapp",
    "status": "pending_acceptance",
    "status_label": "Waiting for the restaurant",
    "is_final": false,
    "can_cancel": false,
    "money": { "currency": "SAR", "subtotal": 5600, "delivery_fee": 900, "discount": 300, "total": 6200 },
    "payment": { "method": "cash", "status": "pending" },
    "delivery": {
      "location": { "lat": 24.7136, "lng": 46.6753 },
      "address": { "label": "Home", "street": "Olaya St", "building": "12", "floor": "3", "apartment": null, "directions": "Blue door" },
      "distance_km": 3.4
    },
    "timing": {
      "placed_at": "2026-12-16T12:00:00Z",
      "accepted_at": null,
      "ready_at": "2026-12-16T12:18:00Z",
      "promised_at": "2026-12-16T12:40:00Z",
      "delivered_at": null,
      "predicted_prep_min": 14,
      "eta_min": 40
    },
    "notes": "  No onions please  ",
    "cancel_reason": null,
    "items": [
      {
        "product_id": 10,
        "name": "Classic burger",
        "quantity": 2,
        "unit_price": 2300,
        "line_total": 4600,
        "notes": null,
        "options": [ { "group": "Extras", "name": "Cheese", "price_delta": 300 } ]
      },
      { "product_id": 22, "name": "Fries", "quantity": 1, "unit_price": 1000, "line_total": 1000, "notes": "Extra crispy", "options": [] }
    ],
    "timeline": [
      { "status": "placed", "label": "Placed", "at": "2026-12-16T12:00:00Z" },
      { "status": "pending_acceptance", "label": "Waiting", "at": "2026-12-16T12:00:01Z" }
    ],
    "customer": { "name": "Sara", "phone_last4": "4821", "orders_count": 7 },
    "driver": null,
    "elapsed": { "since_placed_sec": 312, "late_by_sec": 0 }
  }
}
''';

Order _decode(String body) => Order.fromJson(dataObject(jsonDecode(body)));

void main() {
  group('Order.fromJson', () {
    test('reads a full board order', () {
      final order = _decode(_orderJson);

      expect(order.id, 812);
      expect(order.code, 'K7Q4MZ');
      expect(order.branchId, 3);
      expect(order.type, OrderType.delivery);
      expect(order.channel, OrderChannel.whatsapp);
      expect(order.status, OrderStatus.pendingAcceptance);
      expect(order.status.awaitsAcceptance, isTrue);
      expect(order.isFinal, isFalse);
      expect(order.notes, 'No onions please');

      expect(order.money.total, 6200);
      expect(order.money.deliveryFee, 900);
      expect(order.payment.method, PaymentMethod.cash);
      expect(order.payment.isCash, isTrue);

      expect(order.delivery!.distanceKm, 3.4);
      expect(order.delivery!.location!.lat, closeTo(24.7136, 1e-9));
      expect(order.delivery!.address!.street, 'Olaya St');
      expect(order.delivery!.address!.building, '12');
      expect(order.delivery!.address!.directions, 'Blue door');

      expect(order.timing.placedAt, DateTime.utc(2026, 12, 16, 12));
      expect(order.timing.placedAt.isUtc, isTrue);
      expect(order.timing.acceptedAt, isNull);
      expect(order.timing.predictedPrepMin, 14);

      expect(order.items, hasLength(2));
      expect(order.itemCount, 3);
      expect(order.items.first.options.single.name, 'Cheese');
      expect(order.items.first.options.single.priceDelta, 300);
      expect(order.items.last.notes, 'Extra crispy');

      expect(order.timeline.map((e) => e.status).toList(), [
        OrderStatus.placed,
        OrderStatus.pendingAcceptance,
      ]);

      expect(order.customer!.name, 'Sara');
      expect(order.customer!.phoneLast4, '4821');
      expect(order.customer!.isFirstOrder, isFalse);
      expect(order.driver, isNull);
      expect(order.elapsed!.sincePlacedSec, 312);
      expect(order.elapsed!.isLate, isFalse);
    });

    test('tolerates a pickup order with missing optional blocks', () {
      final order = Order.fromJson({
        'id': 1,
        'code': 'ABC123',
        'type': 'pickup',
        'status': 'ready',
        'money': {'currency': 'SAR', 'total': 1500},
        'payment': {'method': 'card', 'status': 'paid'},
        'delivery': null,
        'timing': {'placed_at': '2026-12-16T09:30:00Z'},
        // PHP encodes an empty map as a list.
        'customer': <Object?>[],
      });
      expect(order.isPickup, isTrue);
      expect(order.delivery, isNull);
      expect(order.items, isEmpty);
      expect(order.timeline, isEmpty);
      expect(order.customer, isNull);
      expect(order.elapsed, isNull);
      expect(order.payment.isPaid, isTrue);
      expect(order.statusLabel, 'ready');
    });

    test('a status this build does not know becomes unknown', () {
      final order = Order.fromJson({'id': 2, 'code': 'X', 'status': 'teleported'});
      expect(order.status, OrderStatus.unknown);
      expect(order.status.isFinal, isFalse);
    });

    test('missing required fields fail loudly (the API layer maps it to UnknownFailure)', () {
      expect(() => Order.fromJson({'code': 'NOID'}), throwsFormatException);
    });

    test('withStatus keeps everything else', () {
      final order = _decode(_orderJson).withStatus(OrderStatus.accepted);
      expect(order.status, OrderStatus.accepted);
      expect(order.code, 'K7Q4MZ');
      expect(order.items, hasLength(2));
    });

    test('reads a drive-thru order: car, lane, lanes and check-ins', () {
      final order = Order.fromJson({
        'id': 9,
        'code': 'DT42KQ',
        'type': 'drive_thru',
        'status': 'ready',
        'delivery': null,
        'drive_thru': {
          'vehicle': {'plate': '123456', 'color': 'White', 'make': 'Land Cruiser'},
          'lane': 2,
          'lane_name': 'Lane 2',
          'lanes': ['Lane 1', 'Lane 2'],
          'on_the_way_at': '2026-12-16T12:05:00Z',
          'arrived_at': '2026-12-16T12:14:00+03:00',
        },
        'timing': {'placed_at': '2026-12-16T12:00:00Z'},
      });

      expect(order.type, OrderType.driveThru);
      expect(order.isDriveThru, isTrue);
      expect(order.isCollected, isTrue);
      expect(order.isPickup, isFalse);
      expect(order.isCarAtWindow, isTrue);
      expect(order.delivery, isNull);

      final driveThru = order.driveThru!;
      expect(driveThru.vehicle!.plate, '123456');
      expect(driveThru.vehicle!.color, 'White');
      expect(driveThru.vehicle!.colorKey, 'white');
      expect(driveThru.vehicle!.make, 'Land Cruiser');
      expect(driveThru.lane, 2);
      expect(driveThru.laneLabel, 'Lane 2');
      expect(driveThru.lanes, ['Lane 1', 'Lane 2']);
      expect(driveThru.onTheWayAt, DateTime.utc(2026, 12, 16, 12, 5));
      expect(driveThru.arrivedAt, DateTime.utc(2026, 12, 16, 9, 14));
      expect(driveThru.arrivedAt!.isUtc, isTrue);
      expect(driveThru.hasArrived, isTrue);
      expect(driveThru.isOnTheWay, isFalse);

      // Survives the optimistic "handed over" update.
      expect(order.withStatus(OrderStatus.delivered).driveThru, same(driveThru));
    });

    test('a drive-thru car on the way, with no lane or make yet', () {
      final order = Order.fromJson({
        'id': 10,
        'code': 'DT43KQ',
        'type': 'drive_thru',
        'status': 'preparing',
        'drive_thru': {
          'vehicle': {'plate': '778899', 'color': 'Maroon', 'make': null},
          'lane': null,
          'lane_name': null,
          'lanes': <Object?>[],
          'on_the_way_at': '2026-12-16T12:05:00Z',
          'arrived_at': null,
        },
      });
      final driveThru = order.driveThru!;
      expect(order.isCarAtWindow, isFalse);
      expect(driveThru.isOnTheWay, isTrue);
      expect(driveThru.laneLabel, isNull);
      expect(driveThru.vehicle!.make, isNull);
      expect(driveThru.vehicle!.colorKey, isNull, reason: 'free text stays as typed');
      // Older backends send no location fields.
      expect(driveThru.distanceM, isNull);
      expect(driveThru.locatedAt, isNull);
      expect(driveThru.approachM, isNull);
      expect(driveThru.arrivalM, isNull);
      expect(driveThru.hasDistance, isFalse);
      expect(driveThru.isClose, isFalse);
    });

    test('a car sharing its location: distance, fix time and the branch distances', () {
      DriveThru decode(Map<String, Object?> location) => Order.fromJson({
        'id': 11,
        'code': 'DT44KQ',
        'type': 'drive_thru',
        'status': 'preparing',
        'drive_thru': {
          'vehicle': {'plate': '445566', 'color': 'Black'},
          'on_the_way_at': '2026-12-16T12:05:00Z',
          'arrived_at': null,
          'approach_m': 1500,
          'arrival_m': 120,
          ...location,
        },
      }).driveThru!;

      final far = decode({'distance_m': 4200, 'located_at': '2026-12-16T15:10:00+03:00'});
      expect(far.distanceM, 4200);
      expect(far.locatedAt, DateTime.utc(2026, 12, 16, 12, 10));
      expect(far.approachM, 1500);
      expect(far.arrivalM, 120);
      expect(far.hasDistance, isTrue);
      expect(far.isClose, isFalse);

      final close = decode({'distance_m': 1500, 'located_at': '2026-12-16T12:12:00Z'});
      expect(close.isClose, isTrue, reason: 'the approach distance itself counts as close');

      final stale = decode({'distance_m': null, 'located_at': null});
      expect(stale.distanceM, isNull);
      expect(stale.locatedAt, isNull);
      expect(stale.hasDistance, isFalse);
      expect(stale.isClose, isFalse);

      // A distance sent as a string still reads.
      expect(decode({'distance_m': '640'}).distanceM, 640);
    });

    test('a car at the window is never close, whatever its last distance', () {
      final driveThru = DriveThru(
        onTheWayAt: DateTime.utc(2026, 12, 16, 12, 5),
        arrivedAt: DateTime.utc(2026, 12, 16, 12, 14),
        distanceM: 40,
        approachM: 1500,
      );
      expect(driveThru.isClose, isFalse);
      expect(driveThru.hasDistance, isFalse);
      expect(const DriveThru(distanceM: 300).isClose, isFalse, reason: 'no approach distance');
    });

    test('drive_thru is null for other order types', () {
      final body = _orderJson.replaceFirst(
        '"driver": null,',
        '"driver": null, "drive_thru": null,',
      );
      final order = _decode(body);
      expect(order.driveThru, isNull);
      expect(order.isDriveThru, isFalse);
      expect(order.isCollected, isFalse);
      expect(order.isCarAtWindow, isFalse);
      expect(_decode(_orderJson).driveThru, isNull, reason: 'older backends omit the key');
    });

    test('the lane name falls back to the branch lanes', () {
      const driveThru = DriveThru(lane: 1, lanes: ['North', 'South']);
      expect(driveThru.laneLabel, 'North');
      expect(const DriveThru(lane: 3, lanes: ['North']).laneLabel, isNull);
    });

    group('"start when I set off"', () {
      Order decode(Map<String, Object?> hold, {String status = 'accepted'}) => Order.fromJson({
        'id': 12,
        'code': 'DT45KQ',
        'type': 'drive_thru',
        'status': status,
        'drive_thru': {
          'vehicle': {'plate': '112233', 'color': 'Silver'},
          'on_the_way_at': null,
          'arrived_at': null,
          ...hold,
        },
      });

      test('a held order: accepted, but the kitchen waits for the car', () {
        final order = decode({'start_on_way': true, 'held': true});
        final driveThru = order.driveThru!;
        expect(driveThru.startOnWay, isTrue);
        expect(driveThru.held, isTrue);
        expect(driveThru.isReleased, isFalse);
        expect(order.isHeldForCar, isTrue);
        expect(order.startsNow, isFalse);
        final waiting = decode({'start_on_way': true, 'held': true}, status: 'pending_acceptance');
        expect(waiting.isHeldForCar, isTrue);
      });

      test('released by the car setting off: start it now, until it is cooking', () {
        final order = decode({'start_on_way': true, 'held': false});
        expect(order.driveThru!.isReleased, isTrue);
        expect(order.isHeldForCar, isFalse);
        expect(order.startsNow, isTrue);
        expect(order.withStatus(OrderStatus.preparing).startsNow, isFalse);
      });

      test('an optimistic "start preparing" ends the hold', () {
        final order = decode({'start_on_way': true, 'held': true});
        expect(order.withStatus(OrderStatus.preparing).isHeldForCar, isFalse);
      });

      test('older backends and "right away" orders are never held', () {
        final old = decode(const {});
        expect(old.driveThru!.startOnWay, isFalse);
        expect(old.driveThru!.held, isFalse);
        expect(old.isHeldForCar, isFalse);
        expect(old.startsNow, isFalse);
        expect(decode({'start_on_way': false, 'held': false}).startsNow, isFalse);
        expect(const DriveThru().held, isFalse);
        expect(const DriveThru().startOnWay, isFalse);
      });
    });

    group('"at a time I choose"', () {
      Order decode(Map<String, Object?> schedule, {String status = 'accepted'}) => Order.fromJson({
        'id': 13,
        'code': 'DT46KQ',
        'type': 'drive_thru',
        'status': status,
        'drive_thru': {
          'vehicle': {'plate': '445566', 'color': 'Black'},
          'start_on_way': false,
          'held': false,
          'on_the_way_at': null,
          'arrived_at': null,
          ...schedule,
        },
      });

      test('reads the pickup time and the planned kitchen start (UTC)', () {
        final order = decode({
          'pickup_at': '2026-12-16T16:30:00Z',
          'kitchen_start_at': '2026-12-16T19:15:00+03:00',
          'scheduled': true,
        });
        final driveThru = order.driveThru!;
        expect(driveThru.pickupAt, DateTime.utc(2026, 12, 16, 16, 30));
        expect(driveThru.kitchenStartAt, DateTime.utc(2026, 12, 16, 16, 15));
        expect(driveThru.scheduled, isTrue);
        expect(driveThru.hasPickupTime, isTrue);
        expect(driveThru.isReleased, isFalse);
        expect(driveThru.held, isFalse, reason: '"held" stays for "when the car sets off"');
      });

      test('waiting for its kitchen start: accepted, but nothing to cook yet', () {
        final order = decode({
          'pickup_at': '2026-12-16T16:30:00Z',
          'kitchen_start_at': '2026-12-16T16:15:00Z',
          'scheduled': true,
        });
        expect(order.isWaitingForPickupTime, isTrue);
        expect(order.isOnHold, isTrue);
        expect(order.isHeldForCar, isFalse);
        expect(order.startsNow, isFalse);

        // Before accepting, the kitchen start isn't planned yet.
        final pending = decode({
          'pickup_at': '2026-12-16T16:30:00Z',
          'kitchen_start_at': null,
          'scheduled': true,
        }, status: 'pending_acceptance');
        expect(pending.driveThru!.kitchenStartAt, isNull);
        expect(pending.isWaitingForPickupTime, isTrue);
        expect(pending.isOnHold, isTrue);
      });

      test('its kitchen start came: start it now, until it is cooking', () {
        final order = decode({
          'pickup_at': '2026-12-16T16:30:00Z',
          'kitchen_start_at': '2026-12-16T16:15:00Z',
          'scheduled': false,
        });
        expect(order.driveThru!.isReleased, isTrue);
        expect(order.isWaitingForPickupTime, isFalse);
        expect(order.isOnHold, isFalse);
        expect(order.startsNow, isTrue);
        expect(order.withStatus(OrderStatus.preparing).startsNow, isFalse);
      });

      test('an optimistic "start preparing" or a closed order ends the wait', () {
        final order = decode({'pickup_at': '2026-12-16T16:30:00Z', 'scheduled': true});
        expect(order.withStatus(OrderStatus.preparing).isWaitingForPickupTime, isFalse);
        expect(order.withStatus(OrderStatus.preparing).isOnHold, isFalse);
        expect(order.withStatus(OrderStatus.cancelledByBranch).isWaitingForPickupTime, isFalse);
      });

      test('older backends and other orders have no pickup time', () {
        final old = decode(const {});
        expect(old.driveThru!.pickupAt, isNull);
        expect(old.driveThru!.kitchenStartAt, isNull);
        expect(old.driveThru!.scheduled, isFalse);
        expect(old.driveThru!.hasPickupTime, isFalse);
        expect(old.isWaitingForPickupTime, isFalse);
        expect(old.isOnHold, isFalse);
        expect(old.startsNow, isFalse);
        expect(const DriveThru().scheduled, isFalse);
        expect(const DriveThru().pickupAt, isNull);
      });
    });
  });

  group('OrderStatus', () {
    test('knows all 16 backend values', () {
      const wire = [
        'placed',
        'pending_acceptance',
        'accepted',
        'preparing',
        'ready',
        'driver_assigned',
        'driver_at_branch',
        'picked_up',
        'on_the_way',
        'arrived',
        'delivered',
        'rejected',
        'cancelled_by_customer',
        'cancelled_by_branch',
        'failed_delivery',
        'refunded',
      ];
      for (final value in wire) {
        expect(OrderStatus.fromJson(value).wire, value);
      }
      expect(OrderStatus.values.where((s) => s != OrderStatus.unknown), hasLength(16));
      expect(OrderStatus.delivered.isFinal, isTrue);
      expect(OrderStatus.preparing.isKitchenLoad, isTrue);
    });
  });

  group('StaffBranch', () {
    const json = {
      'id': 3,
      'name': 'Olaya',
      'brand': {'id': 1, 'name': 'Burger House', 'primary_color': '#C8102E', 'logo_url': null},
      'status': 'busy',
      'busy_extra_minutes': 20,
      'paused_until': null,
      'auto_accept': false,
      'timezone': 'Asia/Riyadh',
      'role': 'branch_manager',
      'open_orders': 4,
    };

    test('parses E1 and round-trips through toJson', () {
      final branch = StaffBranch.fromJson(json);
      expect(branch.status, BranchStatus.busy);
      expect(branch.busyExtraMinutes, 20);
      expect(branch.role, StaffRole.branchManager);
      expect(branch.isManager, isTrue);
      expect(branch.brand.primaryColor, '#C8102E');
      expect(StaffBranch.fromJson(jsonDecode(jsonEncode(branch.toJson())) as Json), branch);
    });

    test('staff is not a manager; unknown roles get no manager rights', () {
      expect(StaffRole.branchStaff.isManager, isFalse);
      expect(StaffRole.fromJson('pope').isManager, isFalse);
      expect(StaffRole.companyAdmin.isManager, isTrue);
    });
  });

  group('Stock, KPIs, cash, history', () {
    test('stock menu parses and toggles immutably', () {
      final menu = StockMenu.fromJson({
        'categories': [
          {
            'id': 1,
            'name': 'Burgers',
            'products': [
              {
                'id': 10,
                'name': 'Classic',
                'image_url': null,
                'is_available': true,
                'out_of_stock_until': null,
                'option_groups': [
                  {
                    'id': 5,
                    'name': 'Extras',
                    'options': [
                      {
                        'id': 51,
                        'name': 'Cheese',
                        'is_available': false,
                        'out_of_stock_until': '2026-12-17T07:00:00Z',
                      },
                    ],
                  },
                ],
              },
            ],
          },
        ],
      });
      final product = menu.categories.single.products.single;
      final cheese = product.optionGroups.single.options.single;
      expect(product.isAvailable, isTrue);
      expect(cheese.isAvailable, isFalse);
      expect(cheese.outOfStockUntil, DateTime.utc(2026, 12, 17, 7));

      final toggled = menu.withAvailability(type: StockItemType.option, id: 51, available: true);
      final after = toggled.categories.single.products.single.optionGroups.single.options.single;
      expect(after.isAvailable, isTrue);
      expect(after.outOfStockUntil, isNull);
      expect(cheese.isAvailable, isFalse, reason: 'the original is unchanged');

      final off = menu.withAvailability(type: StockItemType.product, id: 10, available: false);
      expect(off.categories.single.products.single.isAvailable, isFalse);
    });

    test('KPIs and cash summary parse', () {
      final kpis = Kpis.fromJson({
        'date': '2026-12-16',
        'orders': 42,
        'completed': 38,
        'cancelled': 2,
        'revenue': 184500,
        'avg_ticket': 4855,
        'avg_prep_min': 13.4,
        'late_percent': 7.9,
        'rating': null,
        'by_hour': [
          {'hour': 12, 'orders': 6, 'revenue': 26100},
        ],
        'currency': 'SAR',
      });
      expect(kpis.orders, 42);
      expect(kpis.avgPrepMin, 13.4);
      expect(kpis.rating, isNull);
      expect(kpis.byHour.single.revenue, 26100);

      final cash = CashSummary.fromJson({
        'date': '2026-12-16',
        'currency': 'SAR',
        'cash': {'orders': 20, 'amount': 90500},
        'card': {'orders': 18, 'amount': 94000},
        'refunds': {'orders': 1, 'amount': 4200},
        'pickup_cash_to_collect': 3500,
      });
      expect(cash.cash.amount, 90500);
      expect(cash.refunds.orders, 1);
      expect(cash.pickupCashToCollect, 3500);
    });

    test('history page reads Laravel pagination meta', () {
      final page = OrderHistoryPage.fromJson({
        'data': [
          {'id': 9, 'code': 'OLD001', 'status': 'delivered'},
        ],
        'links': {'next': null},
        'meta': {'current_page': 1, 'last_page': 3, 'per_page': 25, 'total': 61},
      });
      expect(page.orders.single.status, OrderStatus.delivered);
      expect(page.meta.total, 61);
      expect(page.hasMore, isTrue);
    });

    test('dates for query parameters are YYYY-MM-DD', () {
      expect(formatApiDate(DateTime(2026, 3, 7)), '2026-03-07');
    });
  });

  group('driver assignment', () {
    test('a delivery without a driver can be assigned until it leaves', () {
      final order = _decode(_orderJson);
      expect(order.canAssignDriver, isFalse, reason: 'not accepted yet');
      expect(order.withStatus(OrderStatus.accepted).canAssignDriver, isTrue);
      expect(order.withStatus(OrderStatus.ready).canAssignDriver, isTrue);
      expect(order.withStatus(OrderStatus.pickedUp).canAssignDriver, isFalse);

      final assigned = _decode(
        _orderJson
            .replaceFirst('"driver": null', '"driver": {"id": 4, "name": "Yousef Al-Naimi", "phone": "+97455000005"}')
            .replaceFirst('"status": "pending_acceptance"', '"status": "ready"'),
      );
      expect(assigned.driver?.name, 'Yousef Al-Naimi');
      expect(assigned.canAssignDriver, isFalse);
    });

    test('BranchDriver reads what the driver carries and why they are busy', () {
      final driver = BranchDriver.fromJson({
        'id': 2,
        'name': 'Majed',
        'phone': '+97455000006',
        'vehicle': 'car',
        'distance_km': 3.9,
        'active_orders': 2,
        'live': true,
        'last_seen_at': '2026-12-22T04:08:47Z',
        'here': false,
        'assignable': false,
        'busy': 'elsewhere',
      });
      expect(driver.activeOrders, 2);
      expect(driver.distanceKm, 3.9);
      expect(driver.busy, DriverBusy.elsewhere);
      expect(driver.assignable, isFalse);
      expect(BranchDriver.fromJson({'id': 1, 'name': 'Y'}).busy, isNull);
      expect(
        BranchDriver.fromJson({'id': 2, 'name': 'M', 'busy': 'not_reporting'}).busy,
        DriverBusy.notReporting,
      );
    });
  });
}
