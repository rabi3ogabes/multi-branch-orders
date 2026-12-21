import 'package:flutter/foundation.dart';

import '../json.dart';
import 'order.dart';

/// Public, tokenised order tracking (C9). Holds no customer name, address
/// text or phone. Live updates arrive on [channel] and are folded in with
/// [copyWithUpdate] and [copyWithDriver].
@immutable
class Tracking {
  const Tracking({
    required this.code,
    required this.status,
    required this.statusLabel,
    required this.isFinal,
    required this.type,
    required this.brandName,
    required this.branchName,
    required this.branchLat,
    required this.branchLng,
    required this.timeline,
    required this.itemsCount,
    required this.total,
    required this.currency,
    required this.channel,
    this.brandLogoUrl,
    this.primaryColor,
    this.branchPhone,
    this.destLat,
    this.destLng,
    this.promisedAt,
    this.minutesLeft,
    this.driver,
    this.deliveryCode,
    this.customerOnTheWay = false,
    this.customerArrived = false,
    this.apologyCode,
    this.apologyPercent = 0,
  });

  factory Tracking.fromJson(Json json) {
    final brand = jsonObject(json['brand']);
    final branch = jsonObject(json['branch']);
    final branchLocation = jsonObject(branch['location']);
    final destination = jsonObjectOrNull(json['destination']);
    final eta = jsonObject(json['eta']);
    final driver = jsonObjectOrNull(json['driver']);
    final driveThru = jsonObjectOrNull(json['drive_thru']);
    final isFinal = boolOr(json['is_final']);
    final apology = jsonObjectOrNull(json['apology']);
    return Tracking(
      code: reqString(json, 'code'),
      status: stringOr(json['status']),
      statusLabel: stringOr(json['status_label'], stringOr(json['status'])),
      isFinal: isFinal,
      type: OrderType.parse(json['type']),
      brandName: stringOr(brand['name']),
      brandLogoUrl: optText(brand['logo_url']),
      primaryColor: optText(jsonObject(brand['colors'])['primary']),
      branchName: stringOr(branch['name']),
      branchPhone: optText(branch['phone']),
      branchLat: doubleOr(branchLocation['lat']),
      branchLng: doubleOr(branchLocation['lng']),
      destLat: optDouble(destination?['lat']),
      destLng: optDouble(destination?['lng']),
      promisedAt: optDateTime(eta['promised_at']),
      minutesLeft: optInt(eta['minutes_left']),
      driver: driver == null ? null : DriverInfo.fromJson(driver),
      deliveryCode: isFinal ? null : optText(json['delivery_code']),
      timeline: [for (final entry in jsonList(json['timeline'])) TimelineEntry.fromJson(entry)],
      itemsCount: intOr(json['items_count']),
      total: intOr(json['total']),
      currency: stringOr(json['currency'], 'SAR'),
      channel: stringOr(jsonObject(json['realtime'])['channel']),
      customerOnTheWay: boolOr(driveThru?['on_the_way']),
      customerArrived: boolOr(driveThru?['arrived']),
      apologyCode: optText(apology?['code']),
      apologyPercent: intOr(apology?['percent']),
    );
  }

  /// Realtime event names on [channel].
  static const updatedEvent = 'tracking.updated';
  static const driverEvent = 'tracking.driver';

  final String code;
  final String status;
  final String statusLabel;
  final bool isFinal;
  final OrderType type;
  final String brandName;
  final String? brandLogoUrl;
  final String? primaryColor;
  final String branchName;
  final String? branchPhone;
  final double branchLat;
  final double branchLng;
  final double? destLat;
  final double? destLng;
  final DateTime? promisedAt;
  final int? minutesLeft;

  /// Null outside `driver_assigned` … `arrived`.
  final DriverInfo? driver;

  /// Shown only while the order isn't final.
  final String? deliveryCode;
  final List<TimelineEntry> timeline;
  final int itemsCount;
  final int total;
  final String currency;

  /// Public Reverb channel, `track.{token}`.
  final String channel;

  /// Drive-thru: the customer said they're on their way.
  final bool customerOnTheWay;

  /// Drive-thru: the customer said they're at the window.
  final bool customerArrived;

  /// The voucher given when the restaurant didn't confirm in time.
  final String? apologyCode;
  final int apologyPercent;

  bool get hasDestination => destLat != null && destLng != null;

  bool get isDelivered => status == 'delivered';

  /// Folds a `tracking.updated` event in:
  /// `{status, status_label, is_final, eta: {promised_at, minutes_left}, driver?}`.
  ///
  /// A new status is appended to the timeline (stamped [now]). A `driver`
  /// key replaces the driver (null clears it); without the key the driver
  /// stays. The delivery code is dropped once the order is final.
  Tracking copyWithUpdate(Map<String, Object?> event, {DateTime? now}) {
    final nextStatus = optText(event['status']) ?? status;
    final nextLabel = optText(event['status_label']) ?? (nextStatus == status ? statusLabel : nextStatus);
    final nextFinal = event.containsKey('is_final') ? boolOr(event['is_final']) : isFinal;

    final eta = jsonObjectOrNull(event['eta']);
    final nextPromised = eta == null ? promisedAt : optDateTime(eta['promised_at']);
    final nextMinutes = eta == null ? minutesLeft : optInt(eta['minutes_left']);

    var nextDriver = driver;
    if (event.containsKey('driver')) {
      final raw = jsonObjectOrNull(event['driver']);
      if (raw == null) {
        nextDriver = null;
      } else {
        final parsed = DriverInfo.fromJson(raw);
        // Keep the last position when the update carries none.
        final previous = driver;
        nextDriver = !parsed.hasLocation && previous != null && previous.hasLocation
            ? parsed.withLocation(previous.lat!, previous.lng!, previous.updatedAt ?? DateTime.now())
            : parsed;
      }
    }

    final seen = timeline.any((entry) => entry.status == nextStatus);
    final nextTimeline = seen
        ? timeline
        : [
            ...timeline,
            TimelineEntry(status: nextStatus, label: nextLabel, at: (now ?? DateTime.now()).toUtc()),
          ];

    return _copy(
      status: nextStatus,
      statusLabel: nextLabel,
      isFinal: nextFinal,
      promisedAt: nextPromised,
      minutesLeft: nextMinutes,
      driver: nextDriver,
      deliveryCode: nextFinal ? null : deliveryCode,
      timeline: nextTimeline,
    );
  }

  /// Moves the driver marker (a `tracking.driver` event).
  Tracking copyWithDriver(double lat, double lng, DateTime at) {
    final current = driver ?? const DriverInfo(name: '');
    return _copy(
      status: status,
      statusLabel: statusLabel,
      isFinal: isFinal,
      promisedAt: promisedAt,
      minutesLeft: minutesLeft,
      driver: current.withLocation(lat, lng, at.toUtc()),
      deliveryCode: deliveryCode,
      timeline: timeline,
    );
  }

  Tracking _copy({
    required String status,
    required String statusLabel,
    required bool isFinal,
    required DateTime? promisedAt,
    required int? minutesLeft,
    required DriverInfo? driver,
    required String? deliveryCode,
    required List<TimelineEntry> timeline,
  }) => Tracking(
    code: code,
    status: status,
    statusLabel: statusLabel,
    isFinal: isFinal,
    type: type,
    brandName: brandName,
    brandLogoUrl: brandLogoUrl,
    primaryColor: primaryColor,
    branchName: branchName,
    branchPhone: branchPhone,
    branchLat: branchLat,
    branchLng: branchLng,
    destLat: destLat,
    destLng: destLng,
    promisedAt: promisedAt,
    minutesLeft: minutesLeft,
    driver: driver,
    deliveryCode: deliveryCode,
    timeline: timeline,
    itemsCount: itemsCount,
    total: total,
    currency: currency,
    channel: channel,
    customerOnTheWay: customerOnTheWay,
    customerArrived: customerArrived,
    apologyCode: apologyCode,
    apologyPercent: apologyPercent,
  );
}
