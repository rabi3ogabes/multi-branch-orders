import 'package:core/core.dart';

import 'json.dart';
import 'models.dart';

/// Phone OTP sign-in, sign-out and push registration for customers.
class AuthApi {
  const AuthApi(this._client);

  final ApiClient _client;

  /// The `app` every call sends: the token gets the `app:customer` ability,
  /// and a new number signs up on the spot.
  static const appName = 'customer';

  /// Sends a one-time code. The server normalises [phone] to E.164.
  Future<Result<OtpChallenge>> requestOtp({required String phone, String? channel}) =>
      _client.post(
        'auth/otp/request',
        auth: false,
        data: {'phone': phone.trim(), 'app': appName, 'channel': ?channel},
        decode: (body) => OtpChallenge.fromJson(dataObject(body)),
      );

  /// Exchanges the code for a device token. A wrong code comes back as a
  /// `ValidationFailure` on `code`, already localised.
  Future<Result<AuthResult>> verifyOtp({
    required String phone,
    required String code,
    required String deviceName,
    String? name,
    String? appVersion,
  }) => _client.post(
    'auth/otp/verify',
    auth: false,
    data: {
      'phone': phone.trim(),
      'code': code.trim(),
      'app': appName,
      'device_name': deviceName,
      'name': ?name,
      'app_version': ?appVersion,
    },
    decode: (body) => AuthResult.fromJson(dataObject(body)),
  );

  /// Exchanges the one-time token of a WhatsApp ordering link
  /// (`/wa/{token}`) for a device token, like [verifyOtp]. A link that was
  /// already used or has expired fails with HTTP 410 (see
  /// [isExpiredLinkFailure]).
  Future<Result<WhatsAppLinkSignIn>> exchangeWhatsAppLink({
    required String token,
    required String deviceName,
    String? fcmToken,
    String? platform,
  }) => _client.post(
    'auth/whatsapp-link',
    auth: false,
    data: {
      'token': token.trim(),
      'device_name': deviceName,
      'fcm_token': ?fcmToken,
      'platform': ?platform,
    },
    decode: (body) => WhatsAppLinkSignIn.fromJson(dataObject(body)),
  );

  /// Revokes this device's token on the server.
  Future<Result<Object?>> logout() => _client.post('auth/logout', decode: (_) => null);

  /// Forgets this device's push token on the server, so its pushes stop.
  Future<Result<Object?>> unregisterDevice(String fcmToken) =>
      _client.delete('devices', data: {'fcm_token': fcmToken}, decode: (_) => null);

  /// Registers (or refreshes) this browser's or phone's push token.
  Future<Result<Object?>> registerDevice({
    required String fcmToken,
    required String platform,
    String? appVersion,
  }) => _client.post(
    'devices',
    data: {
      'fcm_token': fcmToken,
      'platform': platform,
      'app': appName,
      'app_version': ?appVersion,
    },
    decode: (_) => null,
  );
}

/// True when a WhatsApp sign-in link can't sign anyone in: already used or
/// expired (HTTP 410), unknown (404) or malformed (422). Network and server
/// errors are false: retrying those can still work.
bool isExpiredLinkFailure(Object failure) => switch (failure) {
  NotFoundFailure() || ValidationFailure() => true,
  // core maps statuses it has no type for to "Unexpected HTTP <status>: …".
  UnknownFailure(:final error) => '$error'.startsWith('Unexpected HTTP 410'),
  _ => false,
};
