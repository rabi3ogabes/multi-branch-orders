import 'package:core/core.dart';
import 'package:driver/src/data/driver_api.dart';
import 'package:driver/src/data/models.dart';
import 'package:driver/src/realtime/driver_event.dart';
import 'package:flutter_test/flutter_test.dart';

Map<String, Object?> _branch() => {
  'id': 3,
  'name': 'Olaya',
  'brand': 'Burger House',
  'brand_color': '#C8102E',
  'lat': 24.7,
  'lng': 46.6,
  'address': 'King Fahd Rd',
  'phone': '+966110000000',
};

Map<String, Object?> _trip({String status = 'assigned', String nextAction = 'arrive_branch'}) => {
  'id': 55,
  'status': status,
  'assigned_at': '2026-12-18T10:00:00Z',
  'arrived_branch_at': null,
  'picked_up_at': null,
  'earnings': 1150,
  'currency': 'SAR',
  'distance_km': 5.9,
  'branch': _branch(),
  'next_action': nextAction,
  'stops': [
    {
      'sequence': 2,
      'order_code': 'BH9X1A',
      'status': 'ready',
      'ready': true,
      'customer': {'name': 'Omar', 'phone': '+966500000002'},
      'address': {'line': '840', 'zone': '66', 'apartment': '12', 'lat': 24.69, 'lng': 46.68},
      'payment_method': 'card',
      'total': 3000,
      'cash_to_collect': 0,
      'items_count': 1,
    },
    {
      'sequence': 1,
      'order_code': 'BH7K2Q',
      'status': 'preparing',
      'ready': false,
      'customer': {'name': 'Sara', 'phone': '+966500000001'},
      'address': {
        'line': 'Anas Bin Malik Rd',
        'area': 'Al Malqa',
        'building': '12',
        'floor': '2',
        'notes': 'Gate 3',
        'lat': 24.72,
        'lng': 46.68,
      },
      'payment_method': 'cash',
      'total': 6400,
      'cash_to_collect': 6400,
      'items_count': 3,
      'notes': 'No onions',
      'arrived_at': null,
      'delivered_at': null,
    },
  ],
};

void main() {
  group('DriverProfile (D1)', () {
    test('parses the contract example', () {
      final profile = DriverProfile.fromJson({
        'id': 7,
        'user_id': 12,
        'name': 'Yousef Al-Dosari',
        'phone': '+966500000005',
        'status': 'available',
        'vehicle': 'motorbike',
        'rating': 4.9,
        'cash_in_hand': 8500,
        'cash_limit': 50000,
        'currency': 'SAR',
        'shift': {
          'id': 31,
          'started_at': '2026-12-18T08:00:00Z',
          'orders_count': 3,
          'earnings': 2700,
          'cash_collected': 8500,
        },
        'current_offer_id': null,
        'current_trip_id': 55,
        'location_interval': {'on_trip_s': 4, 'idle_s': 45},
      });

      expect(profile.id, 7);
      expect(profile.userId, 12);
      expect(profile.status, DriverStatus.available);
      expect(profile.isOnline, isTrue);
      // The example carries current_trip_id 55, which counts as being on a trip.
      expect(profile.isOnTrip, isTrue);
      expect(profile.rating, 4.9);
      expect(profile.cashLimit, 50000);
      expect(profile.shift?.ordersCount, 3);
      expect(profile.shift?.startedAt, DateTime.utc(2026, 12, 18, 8));
      expect(profile.currentOfferId, isNull);
      expect(profile.currentTripId, 55);
      expect(profile.onTripIntervalS, 4);
      expect(profile.idleIntervalS, 45);
    });

    test('status wire values round-trip; unknown falls back to offline', () {
      for (final status in DriverStatus.values) {
        expect(DriverStatus.fromJson(status.wire), status);
      }
      expect(DriverStatus.onTrip.wire, 'on_trip');
      expect(DriverStatus.fromJson('teleporting'), DriverStatus.offline);
      expect(DriverStatus.fromJson(null), DriverStatus.offline);
    });

    test('a profile survives the offline cache (toJson → fromJson)', () {
      final profile = DriverProfile.fromJson({
        'id': 7,
        'name': 'Yousef',
        'phone': '+966500000005',
        'status': 'on_trip',
        'cash_in_hand': 100,
        'current_trip_id': 55,
        'location_interval': {'on_trip_s': 5, 'idle_s': 60},
      });
      final copy = DriverProfile.fromJson(profile.toJson());
      expect(copy.status, DriverStatus.onTrip);
      expect(copy.currentTripId, 55);
      expect(copy.onTripIntervalS, 5);
      expect(copy.idleIntervalS, 60);
      expect(copy.cashInHand, 100);
    });
  });

  group('Offer (D4)', () {
    test('parses the contract example', () {
      final offer = Offer.fromJson({
        'id': 901,
        'trip_id': 55,
        'expires_at': '2026-12-18T10:00:30Z',
        'timeout_s': 30,
        'earnings': 1150,
        'currency': 'SAR',
        'eta_to_branch_min': 6,
        'pickup_to_drop_km': 4.2,
        'total_km': 5.9,
        'orders_count': 2,
        'cash_to_collect': 6400,
        'branch': _branch(),
        'stops': [
          {'sequence': 1, 'lat': 24.72, 'lng': 46.68, 'area': 'Al Malqa'},
        ],
      });

      expect(offer.id, 901);
      expect(offer.tripId, 55);
      expect(offer.expiresAt, DateTime.utc(2026, 12, 18, 10, 0, 30));
      expect(offer.etaToBranchMin, 6);
      expect(offer.pickupToDropKm, 4.2);
      expect(offer.totalKm, 5.9);
      expect(offer.ordersCount, 2);
      expect(offer.cashToCollect, 6400);
      expect(offer.branch.brandColor, '#C8102E');
      expect(offer.stops.single.area, 'Al Malqa');
      expect(offer.remaining(DateTime.utc(2026, 12, 18, 10, 0, 10)), const Duration(seconds: 20));
      expect(offer.isExpired(DateTime.utc(2026, 12, 18, 10, 0, 10)), isFalse);
      expect(offer.isExpired(DateTime.utc(2026, 12, 18, 10, 0, 31)), isTrue);
    });
  });

  test('an offer lasts as long as the server says, whatever this phone\'s clock shows', () {
    Offer offer(Map<String, Object?> json) =>
        Offer.fromJson({'id': 901, 'trip_id': 55, 'timeout_s': 30, 'branch': _branch(), ...json});

    // By this phone's clock the offer ended long ago.
    final counted = offer({'expires_at': '2020-01-01T00:00:00Z', 'expires_in_s': 27.4});
    expect(counted.remaining().inSeconds, inInclusiveRange(20, 27));
    expect(offer({'expires_in_s': 0}).isExpired(), isTrue);

    // An older server sends only the moment.
    expect(offer({'expires_at': '2020-01-01T00:00:00Z'}).isExpired(), isTrue);
    expect(offer({}).remaining().inSeconds, inInclusiveRange(20, 30));
  });

  group('Trip (D5, D7–D12)', () {
    test('parses the contract example, sorting stops by sequence', () {
      final trip = Trip.fromJson(_trip());

      expect(trip.id, 55);
      expect(trip.status, TripStatus.assigned);
      expect(trip.nextAction, NextAction.arriveBranch);
      expect(trip.branch.phone, '+966110000000');
      expect(trip.distanceKm, 5.9);
      expect(trip.stops.map((s) => s.orderCode), ['BH7K2Q', 'BH9X1A']);
      expect(trip.isBatch, isTrue);
      expect(trip.isActive, isTrue);
      expect(trip.cashToCollect, 6400);
      expect(trip.orderCodes, ['BH7K2Q', 'BH9X1A']);

      final first = trip.stops.first;
      expect(first.customerName, 'Sara');
      expect(first.customerPhone, '+966500000001');
      expect(first.address.building, '12');
      expect(first.address.notes, 'Gate 3');
      expect(first.isCash, isTrue);
      expect(first.ready, isFalse);
      expect(first.itemsCount, 3);
      expect(first.address.zone, isNull);
      expect(trip.stops.last.address.zone, '66');
      expect(trip.stops.last.address.apartment, '12');
      expect(trip.currentStop?.orderCode, 'BH7K2Q');
    });

    test('next_action and status wire values map to enums', () {
      expect(NextAction.fromJson('wait_ready'), NextAction.waitReady);
      expect(NextAction.fromJson('pickup'), NextAction.pickup);
      expect(NextAction.fromJson('arrive_customer'), NextAction.arriveCustomer);
      expect(NextAction.fromJson('deliver'), NextAction.deliver);
      expect(NextAction.fromJson('done'), NextAction.done);
      expect(TripStatus.fromJson('at_branch'), TripStatus.atBranch);
      expect(TripStatus.fromJson('picked_up'), TripStatus.pickedUp);
      expect(TripStatus.completed.isFinal, isTrue);
      expect(TripStatus.pickedUp.isFinal, isFalse);
      expect(FailReason.fromJson('customer_unreachable'), FailReason.customerUnreachable);
      expect(ProofMethod.fromJson('photo'), ProofMethod.photo);
    });

    test('a stop asks for the code unless the admin turned it off', () {
      final stop = {
        'sequence': 1,
        'order_code': 'K7Q4MZ',
        'status': 'on_the_way',
        'address': <String, Object?>{},
      };
      expect(TripStop.fromJson(stop).requiresCode, isTrue);
      expect(TripStop.fromJson({...stop, 'requires_code': false}).requiresCode, isFalse);
      expect(
        TripStop.fromJson({...stop, 'requires_code': false}).copyWith(status: 'arrived').requiresCode,
        isFalse,
      );
      expect(ProofMethod.fromJson('handed'), ProofMethod.handed);
      expect(DriverApi.deliverHandedBody(cashCollected: 6400), {
        'method': 'handed',
        'cash_collected': 6400,
      });
      expect(DriverApi.deliverHandedBody(), {'method': 'handed'});
    });

    test('a completed trip is no longer active', () {
      final trip = Trip.fromJson(_trip(status: 'completed', nextAction: 'done'));
      expect(trip.isActive, isFalse);
      expect(trip.nextAction, NextAction.done);
    });
  });

  group('Earnings, shifts and cash (D13–D15)', () {
    test('earnings parse with the type breakdown and trips', () {
      final earnings = Earnings.fromJson({
        'period': 'today',
        'from': '2026-12-18T00:00:00Z',
        'to': '2026-12-18T23:59:59Z',
        'currency': 'SAR',
        'total': 5400,
        'trips_count': 4,
        'orders_count': 5,
        'distance_km': 21.3,
        'online_minutes': 312,
        'by_type': {
          'base': 2000,
          'distance': 2100,
          'per_order': 300,
          'peak_bonus': 1000,
          'adjustment': 0,
        },
        'trips': [
          {
            'trip_id': 55,
            'completed_at': '2026-12-18T11:00:00Z',
            'branch': 'Olaya',
            'orders_count': 2,
            'distance_km': 5.9,
            'earnings': 1150,
          },
        ],
      });

      expect(earnings.period, EarningsPeriod.today);
      expect(earnings.total, 5400);
      expect(earnings.onlineMinutes, 312);
      expect(earnings.distanceKm, 21.3);
      expect(earnings.byType['peak_bonus'], 1000);
      expect(earnings.trips.single.branch, 'Olaya');
      expect(earnings.trips.single.earnings, 1150);
    });

    test('a shift page reads data and meta', () {
      final page = ShiftPage.fromJson({
        'data': [
          {
            'id': 31,
            'started_at': '2026-12-17T08:00:00Z',
            'ended_at': '2026-12-17T16:00:00Z',
            'orders_count': 9,
            'distance_km': 41.0,
            'earnings': 11200,
            'cash_collected': 23000,
            'cash_handed_in': 23000,
            'reconciled': true,
          },
        ],
        'meta': {'current_page': 1, 'last_page': 3, 'total': 41},
      });

      final shift = page.items.single;
      expect(shift.isOpen, isFalse);
      expect(shift.duration(), const Duration(hours: 8));
      expect(shift.reconciled, isTrue);
      expect(page.hasMore, isTrue);
      expect(page.total, 41);
    });

    test('cash summary and ledger', () {
      final cash = CashSummary.fromJson({
        'cash_in_hand': 8500,
        'cash_limit': 50000,
        'currency': 'SAR',
        'ledger': [
          {
            'id': 1,
            'type': 'cod_collected',
            'amount': 6400,
            'balance_after': 8500,
            'order_code': 'BH7K2Q',
            'created_at': '2026-12-18T11:00:00Z',
          },
        ],
      });

      expect(cash.cashInHand, 8500);
      expect(cash.overLimit, isFalse);
      expect(cash.limitUsage, closeTo(0.17, 0.001));
      expect(cash.ledger.single.type, CashEntry.codCollected);
      expect(cash.ledger.single.orderCode, 'BH7K2Q');
    });
  });

  group('LocationPoint (D3)', () {
    test('serialises the wire shape, omitting unknown fields', () {
      final point = LocationPoint(
        lat: 24.71,
        lng: 46.67,
        accuracy: 8.5,
        speed: 32,
        heading: 90,
        battery: 64,
        recordedAt: DateTime.utc(2026, 12, 18, 10),
      );
      expect(point.toJson(), {
        'lat': 24.71,
        'lng': 46.67,
        'accuracy': 8.5,
        'speed': 32.0,
        'heading': 90,
        'battery': 64,
        'recorded_at': '2026-12-18T10:00:00.000Z',
      });

      final bare = LocationPoint(lat: 1, lng: 2, recordedAt: DateTime.utc(2026));
      expect(bare.toJson().keys, ['lat', 'lng', 'recorded_at']);
      expect(LocationPoint.fromJson(point.toJson()).heading, 90);
    });
  });

  group('DriverApi bodies', () {
    test('status, pickup, OTP delivery and failure bodies match the contract', () {
      expect(DriverApi.statusBody(online: true), {'status': 'online'});
      expect(DriverApi.statusBody(online: false), {'status': 'offline'});
      expect(DriverApi.pickupBody(['BH7K2Q', 'BH9X1A']), {
        'order_codes': ['BH7K2Q', 'BH9X1A'],
      });
      expect(DriverApi.deliverOtpBody(otp: '4821', cashCollected: 6400), {
        'method': 'otp',
        'otp': '4821',
        'cash_collected': 6400,
      });
      expect(DriverApi.deliverOtpBody(otp: '4821'), {'method': 'otp', 'otp': '4821'});
      expect(DriverApi.failBody(reason: FailReason.refused, note: 'Not home')['reason'], 'refused');
      expect(DriverApi.pickupPath(55), 'driver/trips/55/pickup');
      expect(DriverApi.deliverPath('BH7K2Q'), 'driver/orders/BH7K2Q/deliver');
    });
  });

  group('DriverEvent', () {
    RealtimeEvent event(String name, Map<String, Object?> data) =>
        RealtimeEvent(channel: 'private-driver.12', name: name, data: data);

    test('maps the four driver events, with or without the leading dot', () {
      final offer = DriverEvent.parse(
        event('.offer.new', {
          'offer': {
            'id': 901,
            'trip_id': 55,
            'expires_at': '2026-12-18T10:00:30Z',
            'branch': _branch(),
          },
        }),
      );
      expect(offer, isA<OfferNew>().having((e) => e.offer.id, 'offer id', 901));

      expect(
        DriverEvent.parse(event('offer.withdrawn', {'offer_id': 901, 'reason': 'taken'})),
        isA<OfferWithdrawn>().having((e) => e.reason, 'reason', 'taken'),
      );
      expect(
        DriverEvent.parse(event('trip.updated', {'trip': _trip()})),
        isA<TripUpdated>().having((e) => e.trip.id, 'trip id', 55),
      );
      expect(
        DriverEvent.parse(event('trip.withdrawn', {'trip_id': 55, 'reason': 'driver_stalled'})),
        isA<TripWithdrawn>().having((e) => e.tripId, 'trip id', 55),
      );
    });

    test('unknown or malformed events are ignored', () {
      expect(DriverEvent.parse(event('order.updated', const {})), isNull);
      expect(DriverEvent.parse(event('offer.withdrawn', const {'reason': 'taken'})), isNull);
    });
  });
}
