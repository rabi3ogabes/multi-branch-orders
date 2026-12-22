import 'package:core/core.dart';
import 'package:dio/dio.dart';

import 'json.dart';
import 'models.dart';

/// Every Phase 4 driver endpoint (see `docs/phase4-driver-contract.md` §3).
///
/// Each method returns the parsed model and throws an [AppFailure] (core) on
/// any error, already localised by the server where it sent a message.
/// Mutations send an `Idempotency-Key` (pass your own to share it with a
/// queued replay); the server also answers a repeated step with `200`.
///
/// Trip steps that must survive going offline go through `ActionRunner`
/// (offline/), which pairs these calls with the queueable path and body
/// from the static helpers below.
class DriverApi {
  const DriverApi(this._client);

  final ApiClient _client;

  // --- Profile and status ------------------------------------------------------

  /// D1: profile, status, open shift, cash, current offer and trip.
  Future<DriverProfile> me() => _get('driver/me', decodeProfile);

  /// D2: online (`available`) or offline. Going offline on a trip throws a
  /// `ConflictFailure` (409 `errors.status`).
  Future<DriverProfile> setStatus({required bool online, String? idempotencyKey}) => _post(
    statusPath,
    body: statusBody(online: online),
    idempotencyKey: idempotencyKey,
    decode: decodeProfile,
  );

  /// D3: uploads 1–50 points and returns `next_interval_s` (0 when the server
  /// didn't say). An offline driver throws a `ConflictFailure`.
  Future<int> sendLocations(List<LocationPoint> points) async {
    if (points.isEmpty) return 0;
    final result = await _client.post<int>(
      locationsPath,
      data: {
        'points': [for (final point in points) point.toJson()],
      },
      decode: (body) => intOr(dataObject(body)['next_interval_s']),
    );
    return _unwrap(result);
  }

  // --- Offers ------------------------------------------------------------------

  /// D4: the pending offer, or null.
  Future<Offer?> currentOffer() => _get('driver/offers/current', (body) {
    final data = jsonObjectOrNull(jsonObject(body)['data']);
    return data == null ? null : Offer.fromJson(data);
  });

  /// D5: accepts and returns the trip. An expired, withdrawn or taken offer
  /// throws a `ConflictFailure` (409 `errors.offer`).
  Future<Trip> acceptOffer(int offerId, {String? idempotencyKey}) => _post(
    'driver/offers/$offerId/accept',
    idempotencyKey: idempotencyKey,
    decode: decodeTrip,
  );

  /// D6: declines; dispatch moves on to the next driver.
  Future<void> declineOffer(int offerId, {String? reason, String? idempotencyKey}) => _post(
    'driver/offers/$offerId/decline',
    body: {'reason': ?reason},
    idempotencyKey: idempotencyKey,
    decode: (_) {},
  );

  // --- Trip steps ------------------------------------------------------------------

  /// D7: the active trip, or null.
  Future<Trip?> currentTrip() => _get('driver/trips/current', (body) {
    final data = jsonObjectOrNull(jsonObject(body)['data']);
    return data == null ? null : Trip.fromJson(data);
  });

  /// D8: at the branch. [at] is where the phone is: the server only takes
  /// the arrival near the restaurant (`errors.location` otherwise).
  Future<Trip> arrivedAtBranch(int tripId, {LocationPoint? at, String? idempotencyKey}) => _post(
    arrivedBranchPath(tripId),
    body: arrivalBody(at),
    idempotencyKey: idempotencyKey,
    decode: decodeTrip,
  );

  /// D9: picked up. [orderCodes] must match the trip's orders exactly.
  Future<Trip> pickup(int tripId, List<String> orderCodes, {String? idempotencyKey}) => _post(
    pickupPath(tripId),
    body: pickupBody(orderCodes),
    idempotencyKey: idempotencyKey,
    decode: decodeTrip,
  );

  /// D10: at the customer. [at] is where the phone is: the server only
  /// takes the arrival near the customer's pin (`errors.location` otherwise).
  Future<Trip> arrivedAtCustomer(String orderCode, {LocationPoint? at, String? idempotencyKey}) =>
      _post(
        arrivedCustomerPath(orderCode),
        body: arrivalBody(at),
        idempotencyKey: idempotencyKey,
        decode: decodeTrip,
      );

  /// D11: delivered with proof. [otp] for [ProofMethod.otp]; [photoPath] (a
  /// local jpg/png/webp, at most 8 MB) for [ProofMethod.photo].
  /// [cashCollected] is required for cash orders and must be null for card.
  ///
  /// A wrong code throws a `ValidationFailure` on `otp`; five wrong tries
  /// lock it for 10 minutes (`RateLimitedFailure`).
  Future<Trip> deliver(
    String orderCode, {
    required ProofMethod method,
    String? otp,
    String? photoPath,
    int? cashCollected,
    String? idempotencyKey,
  }) async {
    switch (method) {
      case ProofMethod.otp:
        return _post(
          deliverPath(orderCode),
          body: deliverOtpBody(otp: otp ?? '', cashCollected: cashCollected),
          idempotencyKey: idempotencyKey,
          decode: decodeTrip,
        );
      case ProofMethod.handed:
        return _post(
          deliverPath(orderCode),
          body: deliverHandedBody(cashCollected: cashCollected),
          idempotencyKey: idempotencyKey,
          decode: decodeTrip,
        );
      case ProofMethod.photo:
        final path = photoPath;
        if (path == null || path.isEmpty) {
          throw const ValidationFailure(
            fieldErrors: {
              'photo': ['A photo is required.'],
            },
          );
        }
        final FormData form;
        try {
          form = FormData.fromMap({
            'method': ProofMethod.photo.wire,
            'photo': await MultipartFile.fromFile(path, filename: _fileName(orderCode, path)),
            'cash_collected': ?cashCollected?.toString(),
          });
        } on Object catch (error, stack) {
          throw UnknownFailure(error, stack);
        }
        // No idempotency key: a multipart body can't be replayed by the retry
        // interceptor, and photo deliveries are never queued.
        final result = await _client.post<Trip>(
          deliverPath(orderCode),
          data: form,
          decode: decodeTrip,
        );
        return _unwrap(result);
    }
  }

  /// D12: failed delivery.
  Future<Trip> fail(
    String orderCode, {
    required FailReason reason,
    String? note,
    String? idempotencyKey,
  }) => _post(
    failPath(orderCode),
    body: failBody(reason: reason, note: note),
    idempotencyKey: idempotencyKey,
    decode: decodeTrip,
  );

  // --- Earnings, shifts, cash ------------------------------------------------------

  /// D13: totals and trips for [period] (company timezone).
  Future<Earnings> earnings(EarningsPeriod period) => _get(
    'driver/earnings',
    (body) => Earnings.fromJson(dataObject(body)),
    query: {'period': period.wire},
  );

  /// D14: shift history, newest first, 20 per page.
  Future<ShiftPage> shifts({int page = 1}) => _get(
    'driver/shifts',
    (body) => ShiftPage.fromJson(jsonObject(body)),
    query: {'page': page},
  );

  /// D15: cash in hand and the last 50 ledger rows.
  Future<CashSummary> cash() =>
      _get('driver/cash', (body) => CashSummary.fromJson(dataObject(body)));

  // --- Request shapes (shared with the offline queue) ------------------------------

  static const statusPath = 'driver/status';
  static const locationsPath = 'driver/locations';

  static Map<String, Object?> statusBody({required bool online}) => {
    'status': online ? 'online' : 'offline',
  };

  static String arrivedBranchPath(int tripId) => 'driver/trips/$tripId/arrived-branch';

  /// Where the phone is, sent with an arrival; null sends no body.
  static Map<String, Object?>? arrivalBody(LocationPoint? at) => at == null
      ? null
      : {'lat': at.lat, 'lng': at.lng, 'accuracy': ?at.accuracy};

  static String pickupPath(int tripId) => 'driver/trips/$tripId/pickup';

  static Map<String, Object?> pickupBody(List<String> orderCodes) => {
    'order_codes': [...orderCodes],
  };

  static String arrivedCustomerPath(String orderCode) => 'driver/orders/$orderCode/arrived';

  static String deliverPath(String orderCode) => 'driver/orders/$orderCode/deliver';

  static Map<String, Object?> deliverOtpBody({required String otp, int? cashCollected}) => {
    'method': ProofMethod.otp.wire,
    'otp': otp.trim(),
    'cash_collected': ?cashCollected,
  };

  /// Handed over without a code, where the admin turned the code off.
  static Map<String, Object?> deliverHandedBody({int? cashCollected}) => {
    'method': ProofMethod.handed.wire,
    'cash_collected': ?cashCollected,
  };

  static String failPath(String orderCode) => 'driver/orders/$orderCode/fail';

  static Map<String, Object?> failBody({required FailReason reason, String? note}) {
    final text = note?.trim();
    return {'reason': reason.wire, 'note': ?((text == null || text.isEmpty) ? null : text)};
  }

  /// Decodes `{"data": {trip}}`.
  static Trip decodeTrip(Object? body) => Trip.fromJson(dataObject(body));

  /// Decodes `{"data": {driver}}`.
  static DriverProfile decodeProfile(Object? body) => DriverProfile.fromJson(dataObject(body));

  // ---------------------------------------------------------------------------

  Future<T> _get<T>(String path, FromJson<T> decode, {Map<String, Object?>? query}) async =>
      _unwrap(await _client.get<T>(path, query: query, decode: decode));

  Future<T> _post<T>(
    String path, {
    required FromJson<T> decode,
    Map<String, Object?>? body,
    String? idempotencyKey,
  }) async => _unwrap(
    await _client.post<T>(
      path,
      data: body,
      idempotencyKey: idempotencyKey ?? ApiClient.newIdempotencyKey(),
      decode: decode,
    ),
  );

  static T _unwrap<T>(Result<T> result) => switch (result) {
    Success(:final value) => value,
    Failure(:final failure) => throw failure,
  };

  static String _fileName(String orderCode, String path) {
    final dot = path.lastIndexOf('.');
    final extension = dot < 0 ? '' : path.substring(dot).toLowerCase();
    const allowed = {'.jpg', '.jpeg', '.png', '.webp'};
    return '$orderCode${allowed.contains(extension) ? extension : '.jpg'}';
  }
}
