import 'package:flutter/foundation.dart';

import '../json.dart';

/// The signed-in person (`UserResource`). Serialisable for the offline
/// session cache.
@immutable
class SessionUser {
  const SessionUser({
    required this.id,
    required this.name,
    required this.phone,
    this.email,
    this.locale,
    this.roles = const [],
  });

  factory SessionUser.fromJson(Json json) => SessionUser(
    id: reqInt(json, 'id'),
    name: stringOr(json['name']),
    phone: stringOr(json['phone']),
    email: optText(json['email']),
    locale: optText(json['locale']),
    roles: [
      for (final role in jsonValues(json['roles']))
        if (role is String) role,
    ],
  );

  final int id;
  final String name;

  /// E.164, e.g. `+966501234567`.
  final String phone;
  final String? email;
  final String? locale;

  /// Global role names, e.g. `branch_staff`.
  final List<String> roles;

  /// Name, or the phone number when the name is blank.
  String get displayName => name.trim().isEmpty ? phone : name;

  Json toJson() => {
    'id': id,
    'name': name,
    'phone': phone,
    'email': email,
    'locale': locale,
    'roles': roles,
  };
}

/// E `POST /auth/otp/request` answer.
@immutable
class OtpChallenge {
  const OtpChallenge({
    required this.phone,
    required this.channel,
    required this.expiresIn,
    required this.resendIn,
  });

  factory OtpChallenge.fromJson(Json json) => OtpChallenge(
    phone: stringOr(json['phone']),
    channel: stringOr(json['channel'], 'sms'),
    expiresIn: Duration(seconds: intOr(json['expires_in'], 300)),
    resendIn: Duration(seconds: intOr(json['resend_in'], 60)),
  );

  /// Normalised by the server (E.164). Send this one to verify.
  final String phone;

  /// `sms` or `whatsapp`.
  final String channel;
  final Duration expiresIn;
  final Duration resendIn;
}

/// `POST /auth/otp/verify` answer.
@immutable
class AuthResult {
  const AuthResult({required this.token, required this.user});

  factory AuthResult.fromJson(Json json) => AuthResult(
    token: reqString(json, 'token'),
    user: SessionUser.fromJson(jsonObject(json['user'])),
  );

  final String token;
  final SessionUser user;
}
