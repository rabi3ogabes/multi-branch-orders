import 'package:flutter/foundation.dart';

import '../json.dart';

/// The signed-in customer (`GET /me`, `PATCH /me`).
@immutable
class Me {
  const Me({
    required this.id,
    required this.name,
    required this.phone,
    required this.locale,
    this.pushOptIn = false,
    this.ordersCount = 0,
    this.waOptIn = false,
    this.email,
  });

  factory Me.fromJson(Json json) {
    // Customer fields may sit at the top level or under `customer`.
    final customer = jsonObject(json['customer']);
    Object? read(String key) => json[key] ?? customer[key];
    return Me(
      id: reqInt(json, 'id'),
      name: stringOr(json['name']),
      phone: stringOr(json['phone']),
      locale: stringOr(json['locale'], 'ar'),
      pushOptIn: boolOr(read('push_opt_in')),
      ordersCount: intOr(read('orders_count')),
      waOptIn: boolOr(read('wa_opt_in')),
      email: optText(json['email']),
    );
  }

  final int id;
  final String name;

  /// E.164, e.g. `+966501234567`.
  final String phone;

  /// `ar` or `en`.
  final String locale;
  final bool pushOptIn;

  /// Orders placed so far; 0 means the next one is the first (referral).
  final int ordersCount;
  final bool waOptIn;
  final String? email;

  /// Name, or the phone number when the name is blank.
  String get displayName => name.trim().isEmpty ? phone : name;

  bool get isFirstOrder => ordersCount == 0;

  Json toJson() => {
    'id': id,
    'name': name,
    'phone': phone,
    'locale': locale,
    'push_opt_in': pushOptIn,
    'orders_count': ordersCount,
    'wa_opt_in': waOptIn,
    'email': email,
  };
}

/// `POST /auth/otp/request` answer.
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
  const AuthResult({required this.token, required this.user, this.isNew = false});

  factory AuthResult.fromJson(Json json) => AuthResult(
    token: reqString(json, 'token'),
    user: Me.fromJson(jsonObject(json['user'])),
    isNew: boolOr(json['is_new']),
  );

  final String token;
  final Me user;

  /// True when this sign-in created the account.
  final bool isNew;
}

/// `POST /auth/whatsapp-link` answer: the same as [AuthResult], plus where
/// the WhatsApp link points.
@immutable
class WhatsAppLinkSignIn {
  const WhatsAppLinkSignIn({required this.auth, this.redirect});

  factory WhatsAppLinkSignIn.fromJson(Json json) =>
      WhatsAppLinkSignIn(auth: AuthResult.fromJson(json), redirect: optText(json['redirect']));

  final AuthResult auth;

  /// A path in this app, e.g. `/b/burger-house` or `/`. Check it with
  /// `appPathOrNull` before navigating.
  final String? redirect;
}
