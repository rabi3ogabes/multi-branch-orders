import 'package:flutter/foundation.dart';

/// What a restaurant push asks the device to do (contract §3).
enum AlarmPushType {
  /// `order.new`: an order waits for acceptance. Ring.
  newOrder('order.new'),

  /// `order.auto_accepted`: the branch accepts by itself and this order is
  /// already in the kitchen. Wake the tablet with one chime; never the
  /// looping alarm.
  autoAccepted('order.auto_accepted'),

  /// `order.escalated`: still not accepted (level 1/2). Ring again.
  escalated('order.escalated'),

  /// `order.cancelled`: stop ringing for this order (cancelled, moved to
  /// another branch, or answered on another device).
  cancelled('order.cancelled'),

  /// `order.customer_arrived`: a drive-thru car is at the window. Wake the
  /// tablet with one chime; never the looping alarm.
  customerArrived('order.customer_arrived'),

  /// `order.start_now`: a held drive-thru order ("start when I set off")
  /// whose car has set off, or a pickup-time order ("at a time I choose")
  /// whose kitchen start came ("Start #K7Q4MZ · pickup at 19:30"). Start
  /// cooking: one chime, never the looping alarm.
  startNow('order.start_now');

  const AlarmPushType(this.wire);

  final String wire;

  /// Starts the looping new-order alarm.
  bool get rings => this == AlarmPushType.newOrder || this == AlarmPushType.escalated;

  /// A drive-thru car the kitchen acts on (at the window, or set off for a
  /// held order): wakes the tablet with one chime. An order accepted
  /// automatically chimes once too, but from the board (`AutoAcceptAlerts`).
  bool get chimes => this == AlarmPushType.customerArrived || this == AlarmPushType.startNow;

  static AlarmPushType? parse(Object? value) {
    for (final t in AlarmPushType.values) {
      if (t.wire == value) return t;
    }
    return null;
  }
}

/// A parsed FCM data message. Pure Dart, so it is unit tested.
@immutable
class AlarmPushEvent {
  const AlarmPushEvent({
    required this.type,
    required this.orderCode,
    this.branchId,
    this.level = 0,
    this.title = '',
    this.body = '',
  });

  final AlarmPushType type;
  final String orderCode;
  final int? branchId;

  /// Escalation level: 0 on arrival, then 1 and 2.
  final int level;
  final String title;
  final String body;

  /// Parses `RemoteMessage.data`. FCM data values are strings; anything else
  /// is stringified. Returns null for pushes that are not order alarms.
  static AlarmPushEvent? tryParse(Map<String, Object?> data) {
    final type = AlarmPushType.parse(data['type']);
    final code = data['order_code']?.toString().trim() ?? '';
    if (type == null || code.isEmpty) return null;
    return AlarmPushEvent(
      type: type,
      orderCode: code,
      branchId: int.tryParse(data['branch_id']?.toString() ?? ''),
      level: int.tryParse(data['level']?.toString() ?? '') ?? 0,
      title: data['title']?.toString() ?? '',
      body: data['body']?.toString() ?? '',
    );
  }
}

/// The notification id of a drive-thru arrival, apart from the order's
/// alarm so cancelling one never clears the other.
int arrivalNotificationId(String orderCode) => alarmNotificationId('$orderCode#arrived');

/// The notification id of a held drive-thru order's "start now", apart
/// from its alarm and its arrival.
int startNowNotificationId(String orderCode) => alarmNotificationId('$orderCode#start');

/// The notification id of an order the branch accepted automatically, apart
/// from its arrival and its "start now".
int autoAcceptedNotificationId(String orderCode) => alarmNotificationId('$orderCode#auto');

/// A stable notification id for an order code (same in every isolate and
/// every app run, unlike `String.hashCode`). FNV-1a, 31 bits.
int alarmNotificationId(String orderCode) {
  var hash = 0x811C9DC5;
  for (final unit in orderCode.codeUnits) {
    hash ^= unit;
    hash = (hash * 0x01000193) & 0xFFFFFFFF;
  }
  // Keep clear of the ids reserved for the keep-alive service (< 1000).
  return 1000 + (hash & 0x3FFFFFFF);
}
