import 'package:flutter/foundation.dart';

import '../json.dart';

/// Drive-thru "At a time I choose": the pickup times a branch offers
/// (`GET /branches/{id}/pickup-times`). Every quarter hour from half an
/// hour ahead to the end of tomorrow, only while the branch is open; empty
/// when none is left.
@immutable
class PickupTimes {
  const PickupTimes({required this.times, this.timezone, this.stepMinutes = 15});

  factory PickupTimes.fromJson(Json json) => PickupTimes(
    timezone: optText(json['timezone']),
    stepMinutes: intOr(json['step_minutes'], 15),
    times: [
      for (final value in jsonValues(json['times']))
        if (optDateTime(value) case final DateTime at) at,
    ]..sort(),
  );

  /// UTC, earliest first.
  final List<DateTime> times;

  /// The branch's clock, e.g. `Asia/Qatar`.
  final String? timezone;

  /// Minutes between two offered times.
  final int stepMinutes;

  bool get isEmpty => times.isEmpty;
}
