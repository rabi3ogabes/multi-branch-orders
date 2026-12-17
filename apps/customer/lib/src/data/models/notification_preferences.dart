import 'package:flutter/foundation.dart';

import '../json.dart';

/// One on/off switch of the notification preferences: a topic (`group`)
/// on a channel (`GET/PUT /me/notification-preferences`).
enum NotificationSwitch {
  orderPush('order_updates', 'push'),
  orderWhatsApp('order_updates', 'whatsapp'),
  orderEmail('order_updates', 'email'),
  marketingPush('marketing', 'push'),
  marketingWhatsApp('marketing', 'whatsapp');

  const NotificationSwitch(this.group, this.channel);

  /// `order_updates` or `marketing`.
  final String group;

  /// `push`, `whatsapp` or `email`.
  final String channel;

  /// Order updates (accepted, on its way, delivered), in display order.
  static const orderUpdates = [orderPush, orderWhatsApp, orderEmail];

  /// Offers and rewards, in display order.
  static const marketing = [marketingPush, marketingWhatsApp];

  bool get isWhatsApp => channel == 'whatsapp';

  /// The partial `PUT` body that changes only this switch, e.g.
  /// `{"marketing": {"whatsapp": false}}`.
  Json patch({required bool enabled}) => {
    group: {channel: enabled},
  };
}

/// How the customer wants to hear from us, and the state of their WhatsApp
/// conversation (`GET /me/notification-preferences`).
@immutable
class NotificationPreferences {
  const NotificationPreferences({
    this.switches = const {},
    this.whatsAppOptedOut = false,
    this.whatsAppNumber,
  });

  /// Reads the contract shape: `{order_updates: {push, whatsapp, email},
  /// marketing: {push, whatsapp}, whatsapp: {opted_out, display_number}}`.
  /// A missing switch reads as off.
  factory NotificationPreferences.fromJson(Json json) {
    final whatsApp = jsonObject(json['whatsapp']);
    return NotificationPreferences(
      switches: Map.unmodifiable({
        for (final key in NotificationSwitch.values)
          key: boolOr(jsonObject(json[key.group])[key.channel]),
      }),
      whatsAppOptedOut: boolOr(whatsApp['opted_out']),
      whatsAppNumber: optText(whatsApp['display_number']),
    );
  }

  final Map<NotificationSwitch, bool> switches;

  /// The customer replied STOP on WhatsApp. Nothing is sent there until
  /// they reply START, whatever the WhatsApp switches say.
  final bool whatsAppOptedOut;

  /// The business WhatsApp number to chat with (as the server formats it),
  /// or null when WhatsApp isn't set up.
  final String? whatsAppNumber;

  /// The stored value of [key].
  bool isOn(NotificationSwitch key) => switches[key] ?? false;

  /// What the switch shows: WhatsApp switches read off while the customer
  /// has opted out, because nothing is sent there.
  bool showsOn(NotificationSwitch key) => isOn(key) && !locked(key);

  /// WhatsApp switches can't change while the customer has opted out
  /// (only replying START in the chat turns WhatsApp back on).
  bool locked(NotificationSwitch key) => key.isWhatsApp && whatsAppOptedOut;

  NotificationPreferences withSwitch(NotificationSwitch key, {required bool enabled}) =>
      NotificationPreferences(
        switches: Map.unmodifiable({...switches, key: enabled}),
        whatsAppOptedOut: whatsAppOptedOut,
        whatsAppNumber: whatsAppNumber,
      );

  /// `https://wa.me/966500000000` (optionally with a pre-filled [text]),
  /// or null without a usable number.
  Uri? whatsAppChatUri({String? text}) {
    final digits = whatsAppNumber?.replaceAll(RegExp(r'[^0-9]'), '') ?? '';
    if (digits.length < 6) return null;
    return Uri.https('wa.me', '/$digits', text == null ? null : {'text': text});
  }

  Json toJson() => {
    for (final group in {for (final key in NotificationSwitch.values) key.group})
      group: {
        for (final key in NotificationSwitch.values)
          if (key.group == group) key.channel: isOn(key),
      },
    'whatsapp': {'opted_out': whatsAppOptedOut, 'display_number': whatsAppNumber},
  };

  @override
  bool operator ==(Object other) =>
      other is NotificationPreferences &&
      mapEquals(other.switches, switches) &&
      other.whatsAppOptedOut == whatsAppOptedOut &&
      other.whatsAppNumber == whatsAppNumber;

  @override
  int get hashCode => Object.hash(
    Object.hashAllUnordered([
      for (final entry in switches.entries) Object.hash(entry.key, entry.value),
    ]),
    whatsAppOptedOut,
    whatsAppNumber,
  );
}
