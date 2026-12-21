import 'package:core/core.dart';

import 'json.dart';
import 'models.dart';

/// Every customer endpoint (Phase 5 contract §2), as parsed models.
///
/// Each method throws an [AppFailure] when the call fails, so screens can
/// use `AsyncValue.guard` or `try`/`on AppFailure`. Validation errors come
/// back as [ValidationFailure] with the server's localised field messages.
class CustomerApi {
  const CustomerApi(this._client);

  final ApiClient _client;

  /// C1: brands delivering to the point, open ones first.
  Future<List<FoodCourtEntry>> foodCourt({required double lat, required double lng}) => _run(
    _client.get(
      'foodcourt',
      auth: false,
      query: {'lat': lat, 'lng': lng},
      decode: (body) => [for (final entry in dataList(body)) FoodCourtEntry.fromJson(entry)],
    ),
  );

  /// The store's look right now: an event theme or Sufra's own.
  Future<StoreTheme> appTheme() => _run(
    _client.get(
      'app-theme',
      auth: false,
      decode: (body) => StoreTheme.fromJson(dataObject(body)),
    ),
  );

  /// Every active brand, for the landing page before a location is set.
  Future<List<BrandSummary>> brands() => _run(
    _client.get(
      'brands',
      auth: false,
      decode: (body) => [for (final brand in dataList(body)) BrandSummary.fromJson(brand)],
    ),
  );

  /// The offers HQ shows on the store's home, each with its public code.
  Future<List<StoreOffer>> offers() => _run(
    _client.get(
      'offers',
      auth: false,
      decode: (body) => [for (final offer in dataList(body)) StoreOffer.fromJson(offer)],
    ),
  );

  /// C2: brand theme, serving branch and full menu in one call. Without a
  /// point, delivery is unavailable and the branch is the pickup one.
  /// With [branchId], that branch serves (the customer chose it).
  Future<Storefront> storefront(String slug, {double? lat, double? lng, int? branchId}) => _run(
    _client.get(
      'brands/${Uri.encodeComponent(slug)}/storefront',
      auth: false,
      query: {
        if (lat != null && lng != null) ...{'lat': lat, 'lng': lng},
        'branch_id': ?branchId,
      },
      decode: (body) => Storefront.fromJson(dataObject(body)),
    ),
  );

  /// C3: prices the cart. Points apply only when signed in.
  ///
  /// A coupon the server refuses doesn't fail the quote: it is priced again
  /// without the coupon and the reason comes back in [Quote.couponError].
  Future<Quote> quote({
    required int brandId,
    required OrderType type,
    int? branchId,
    bool branchChosen = false,
    int? addressId,
    double? lat,
    double? lng,
    required List<CartLine> lines,
    String? couponCode,
    int points = 0,
  }) async {
    Future<Result<Quote>> send(String? coupon) => _client.post(
      'orders/quote',
      data: _orderBody(
        brandId: brandId,
        type: type,
        branchId: branchId,
        branchChosen: branchChosen,
        addressId: addressId,
        lat: lat,
        lng: lng,
        lines: lines,
        couponCode: coupon,
        points: points,
      ),
      decode: (body) => Quote.fromJson(dataObject(body)),
    );

    final coupon = couponCode?.trim();
    final hasCoupon = coupon != null && coupon.isNotEmpty;
    final first = await send(hasCoupon ? coupon : null);
    if (first case Failure(failure: final ValidationFailure failure) when hasCoupon) {
      final couponError = failure.errorFor('coupon_code');
      if (couponError != null) {
        final retry = await _run(send(null));
        return retry.withCouponError(couponError);
      }
    }
    return _unwrap(first);
  }

  /// C4: places the order. Send the same [idempotencyKey] when retrying one
  /// checkout attempt, so a retry can't place it twice.
  ///
  /// A drive-thru order needs its car: a saved one ([vehicleId]) or one
  /// typed at checkout ([vehicle]), kept for next time when [saveVehicle].
  /// [start] says when the kitchen starts it: right away, held until the
  /// customer sets off ("I'm on my way", a first shared location or "I'm
  /// here"), or in time for [pickupAt], one of [pickupTimes]. A pickup time
  /// the branch no longer offers comes back as a 422 on `pickup_at`.
  Future<CustomerOrder> placeOrder({
    required int brandId,
    required OrderType type,
    int? branchId,
    bool branchChosen = false,
    int? addressId,
    double? lat,
    double? lng,
    Map<String, String?>? addressDetails,
    required List<CartLine> lines,
    required PaymentMethod payment,
    String? couponCode,
    int points = 0,
    String? referralCode,
    String? notes,
    int? vehicleId,
    CarDetails? vehicle,
    bool saveVehicle = false,
    DriveThruStart start = DriveThruStart.now,
    DateTime? pickupAt,
    required String idempotencyKey,
  }) {
    final address = <String, String>{
      for (final entry in (addressDetails ?? const <String, String?>{}).entries)
        if (entry.value?.trim() case final String value when value.isNotEmpty) entry.key: value,
    };
    final referral = referralCode?.trim();
    final note = notes?.trim();
    return _run(
      _client.post(
        'orders',
        idempotencyKey: idempotencyKey,
        data: {
          ..._orderBody(
            brandId: brandId,
            type: type,
            branchId: branchId,
            branchChosen: branchChosen,
            addressId: addressId,
            lat: lat,
            lng: lng,
            lines: lines,
            couponCode: couponCode,
            points: points,
          ),
          'payment_method': payment.apiValue,
          if (type == OrderType.delivery && addressId == null && address.isNotEmpty)
            'address': address,
          // A pinned point is kept in the customer's addresses for next time.
          if (type == OrderType.delivery && addressId == null && lat != null && lng != null)
            'save_address': true,
          if (type == OrderType.driveThru && vehicleId != null)
            'vehicle_id': vehicleId
          else if (type == OrderType.driveThru && vehicle != null) ...{
            'vehicle': vehicle.toJson(),
            if (saveVehicle) 'save_vehicle': true,
          },
          if (type == OrderType.driveThru) ...{
            'start': start.apiValue,
            if (start == DriveThruStart.scheduled && pickupAt != null)
              'pickup_at': isoUtc(pickupAt),
          },
          if (referral != null && referral.isNotEmpty) 'referral_code': referral,
          if (note != null && note.isNotEmpty) 'notes': note,
        },
        decode: (body) => CustomerOrder.fromJson(dataObject(body)),
      ),
    );
  }

  /// Drive-thru "At a time I choose": the pickup times [branchId] offers
  /// right now. A 404 means the branch has no drive-thru.
  Future<PickupTimes> pickupTimes(int branchId) => _run(
    _client.get(
      'branches/$branchId/pickup-times',
      auth: false,
      decode: (body) => PickupTimes.fromJson(dataObject(body)),
    ),
  );

  /// Order history, newest first (20 per page).
  Future<List<CustomerOrder>> orders({int page = 1}) => _run(
    _client.get(
      'orders',
      query: {'page': page},
      decode: (body) => [for (final order in dataList(body)) CustomerOrder.fromJson(order)],
    ),
  );

  Future<CustomerOrder> order(String code) => _run(
    _client.get(
      'orders/${Uri.encodeComponent(code)}',
      decode: (body) => CustomerOrder.fromJson(dataObject(body)),
    ),
  );

  /// Cancels before the branch accepts. A 409 means it's too late.
  Future<CustomerOrder> cancel(String code) => _run(
    _client.post(
      'orders/${Uri.encodeComponent(code)}/cancel',
      decode: (body) => CustomerOrder.fromJson(dataObject(body)),
    ),
  );

  /// Drive-thru: "I'm on my way", so the kitchen can time the bag. A 409
  /// means the order isn't drive-thru or is already closed.
  Future<CustomerOrder> onTheWay(String code) => _run(
    _client.post(
      'orders/${Uri.encodeComponent(code)}/on-the-way',
      decode: (body) => CustomerOrder.fromJson(dataObject(body)),
    ),
  );

  /// Drive-thru: "I'm here", in [lane] (1-based). The lane is required when
  /// the branch has more than one ([DriveThruInfo.needsLane]); a 422 on
  /// `lane` otherwise. Saying it again only moves the lane.
  Future<CustomerOrder> arrived(String code, {int? lane}) => _run(
    _client.post(
      'orders/${Uri.encodeComponent(code)}/arrived',
      data: {'lane': ?lane},
      decode: (body) => CustomerOrder.fromJson(dataObject(body)),
    ),
  );

  /// Drive-thru: the customer's position while they share it. The server
  /// keeps only the distance to the branch, marks them on the way inside the
  /// branch's approach distance and checks them in inside its arrival
  /// distance. It ignores pings under 10 s apart (send one every 20 s at
  /// most); a 409 means the order isn't drive-thru or is closed.
  Future<CustomerOrder> shareLocation(
    String code, {
    required double lat,
    required double lng,
  }) => _run(
    _client.post(
      'orders/${Uri.encodeComponent(code)}/location',
      data: {'lat': lat, 'lng': lng},
      decode: (body) => CustomerOrder.fromJson(dataObject(body)),
    ),
  );

  /// C6: rebuilds the cart from a past order against today's menu.
  Future<ReorderDraft> reorder(String code) => _run(
    _client.post(
      'orders/${Uri.encodeComponent(code)}/reorder',
      decode: (body) => ReorderDraft.fromJson(dataObject(body)),
    ),
  );

  /// C7: rates the order once. 409 when already rated, 422 when too late.
  Future<OrderRating> rate(
    String code, {
    required int foodStars,
    int? deliveryStars,
    List<String> tags = const [],
    String? comment,
  }) {
    final text = comment?.trim();
    final rating = OrderRating(
      foodStars: foodStars,
      deliveryStars: deliveryStars,
      tags: tags,
      comment: (text == null || text.isEmpty) ? null : text,
    );
    return _run(
      _client.post(
        'orders/${Uri.encodeComponent(code)}/rating',
        data: rating.toJson(),
        decode: (body) => OrderRating.fromJson(dataObject(body)),
      ),
    );
  }

  /// C9: public tracking. A wrong token reads as [NotFoundFailure].
  Future<Tracking> track(String code, String token) => _run(
    _client.get(
      'track/${Uri.encodeComponent(code)}',
      auth: false,
      query: {'k': token},
      decode: (body) => Tracking.fromJson(dataObject(body)),
    ),
  );

  /// The road from the branch to the door for the tracking map; null when
  /// none was found or the order isn't delivered.
  Future<TrackingRoute?> trackRoute(String code, String token) => _run(
    _client.get(
      'track/${Uri.encodeComponent(code)}/route',
      auth: false,
      query: {'k': token},
      decode: (body) => TrackingRoute.fromJson(dataObject(body)),
    ),
  );

  /// C8: points balance, ledger and referral programme.
  Future<Loyalty> loyalty() =>
      _run(_client.get('me/loyalty', decode: (body) => Loyalty.fromJson(dataObject(body))));

  /// C8b: the rewards wallet.
  Future<RewardsWallet> rewards() =>
      _run(_client.get('me/rewards', decode: (body) => RewardsWallet.fromJson(dataObject(body))));

  /// The customer's own vouchers that still work (the birthday treat, an
  /// apology, a campaign reward…), soonest to end first.
  Future<List<PersonalCoupon>> myCoupons() => _run(
    _client.get(
      'me/coupons',
      decode: (body) => [for (final coupon in dataList(body)) PersonalCoupon.fromJson(coupon)],
    ),
  );

  /// Stamp cards: progress on each card and the codes filled cards gave.
  Future<StampWallet> stamps() =>
      _run(_client.get('me/stamps', decode: (body) => StampWallet.fromJson(dataObject(body))));

  /// Every badge of the customer's company, earned or not, with progress.
  Future<BadgeBoard> badges() =>
      _run(_client.get('me/badges', decode: (body) => BadgeBoard.fromJson(dataObject(body))));

  /// C8b: swaps points for a reward. A 422 explains why not (sold out,
  /// limit reached, points short).
  Future<RewardCode> claimReward(int id) => _run(
    _client.post(
      'me/rewards/$id/claim',
      decode: (body) => RewardCode.fromJson(dataObject(body)),
    ),
  );

  Future<List<Address>> addresses() => _run(
    _client.get(
      'me/addresses',
      decode: (body) => [for (final address in dataList(body)) Address.fromJson(address)],
    ),
  );

  /// Saves a new address: `{label, lat, lng, street?, building?, floor?,
  /// apartment?, directions?, is_default?}`.
  Future<Address> saveAddress(Map<String, Object?> body) => _run(
    _client.post(
      'me/addresses',
      data: body,
      decode: (response) => Address.fromJson(dataObject(response)),
    ),
  );

  /// The customer's cars for drive-thru, the default one first.
  Future<List<Vehicle>> vehicles() => _run(
    _client.get(
      'me/vehicles',
      decode: (body) => [for (final vehicle in dataList(body)) Vehicle.fromJson(vehicle)],
    ),
  );

  /// Saves a car. Their first car becomes the default, or this one when
  /// [makeDefault]. A plate already saved is a 422 on `plate`.
  Future<Vehicle> addVehicle(CarDetails car, {bool makeDefault = false}) => _run(
    _client.post(
      'me/vehicles',
      data: {...car.toJson(), if (makeDefault) 'is_default': true},
      decode: (body) => Vehicle.fromJson(dataObject(body)),
    ),
  );

  /// Removes a saved car; the next one becomes the default. Past orders
  /// keep their own copy of the car.
  Future<void> deleteVehicle(int id) async {
    final result = await _client.delete<Object?>('me/vehicles/$id', decode: (_) => null);
    if (result case Failure(:final failure)) throw failure;
  }

  /// DELETE /me: deletes the signed-in customer's account. A 409 means an
  /// order is still in progress (the message says so).
  Future<void> deleteAccount() async {
    final result = await _client.delete<Object?>('me', decode: (_) => null);
    if (result case Failure(:final failure)) throw failure;
  }

  Future<void> deleteAddress(int id) async {
    final result = await _client.delete<Object?>('me/addresses/$id', decode: (_) => null);
    if (result case Failure(:final failure)) throw failure;
  }

  Future<Me> me() => _run(_client.get('me', decode: (body) => Me.fromJson(dataObject(body))));

  /// C10: updates the profile and returns it.
  Future<Me> updateMe({String? name, String? locale, bool? pushOptIn, DateTime? birthday}) => _run(
    _client.patch(
      'me',
      data: {
        if (name != null) 'name': name.trim(),
        'locale': ?locale,
        'push_opt_in': ?pushOptIn,
        if (birthday != null) 'birthday': formatApiDate(birthday),
      },
      decode: (body) => Me.fromJson(dataObject(body)),
    ),
  );

  // ---------------------------------------------------------------------------

  /// Fields shared by the quote and the checkout. Pickup and drive-thru go
  /// to the storefront's branch. A delivery names it only when the customer
  /// picked it ([branchChosen]): the server cooks it there when that branch
  /// delivers to the address, and routing picks otherwise.
  static Json _orderBody({
    required int brandId,
    required OrderType type,
    required int? branchId,
    required bool branchChosen,
    required int? addressId,
    required double? lat,
    required double? lng,
    required List<CartLine> lines,
    required String? couponCode,
    required int points,
  }) {
    final coupon = couponCode?.trim();
    final delivery = type == OrderType.delivery;
    return {
      'brand_id': brandId,
      'type': type.apiValue,
      if (branchId != null && (!delivery || branchChosen)) 'branch_id': branchId,
      if (delivery && addressId != null) 'address_id': addressId,
      if (delivery && addressId == null && lat != null && lng != null) ...{'lat': lat, 'lng': lng},
      'items': [for (final line in lines) line.toQuoteJson()],
      if (coupon != null && coupon.isNotEmpty) 'coupon_code': coupon,
      if (points > 0) 'points': points,
    };
  }

  static Future<T> _run<T>(Future<Result<T>> call) async => _unwrap(await call);

  static T _unwrap<T>(Result<T> result) => switch (result) {
    Success(:final value) => value,
    Failure(:final failure) => throw failure,
  };
}
