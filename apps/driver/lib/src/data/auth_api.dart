import 'package:core/core.dart';

import 'json.dart';
import 'models.dart';

/// Phone OTP sign-in, the current user, sign-out and push registration.
class AuthApi {
  const AuthApi(this._client);

  final ApiClient _client;

  /// The `app` every call sends: the token gets the `app:driver` ability, and
  /// the server only signs in users whose type is `driver`.
  static const appName = 'driver';

  /// Sends a one-time code. The server normalises [phone] and answers the
  /// same way for numbers that can't sign in (no number probing).
  Future<Result<OtpChallenge>> requestOtp({required String phone, String? channel}) =>
      _client.post(
        'auth/otp/request',
        auth: false,
        data: {'phone': phone.trim(), 'app': appName, 'channel': ?channel},
        decode: (body) => OtpChallenge.fromJson(dataObject(body)),
      );

  /// Exchanges the code for a device token. Validation errors come back as
  /// a `ValidationFailure` on `code` or `phone`, already localised.
  Future<Result<AuthResult>> verifyOtp({
    required String phone,
    required String code,
    required String deviceName,
    String? fcmToken,
    String? platform,
    String? appVersion,
  }) => _client.post(
    'auth/otp/verify',
    auth: false,
    data: {
      'phone': phone.trim(),
      'code': code.trim(),
      'app': appName,
      'device_name': deviceName,
      'fcm_token': ?fcmToken,
      'platform': ?(fcmToken == null ? null : platform),
      'app_version': ?appVersion,
    },
    decode: (body) => AuthResult.fromJson(dataObject(body)),
  );

  Future<Result<SessionUser>> me() =>
      _client.get('me', decode: (body) => SessionUser.fromJson(dataObject(body)));

  /// Revokes this device's token on the server and stops its pushes.
  Future<Result<void>> logout() => _client.post('auth/logout', decode: (_) {});

  /// Registers (or refreshes) this device's FCM token for offer pushes.
  Future<Result<void>> registerDevice({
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
    decode: (_) {},
  );
}
