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

  /// Revokes this device's token on the server.
  Future<Result<Object?>> logout() => _client.post('auth/logout', decode: (_) => null);

  /// Registers (or refreshes) this browser's push token.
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
