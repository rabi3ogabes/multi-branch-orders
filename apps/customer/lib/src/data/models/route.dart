import 'package:flutter/foundation.dart';

import '../json.dart';

/// The road a courier drives from the branch to the door
/// (`GET /track/{code}/route`), as [lat, lng] points along the streets.
@immutable
class TrackingRoute {
  const TrackingRoute({required this.points, this.metres = 0, this.seconds = 0});

  /// Null when the server found no road (the map then draws a straight line).
  static TrackingRoute? fromJson(Json json) {
    final points = <(double, double)>[];
    for (final point in jsonValues(json['points'])) {
      final pair = jsonValues(point);
      if (pair.length < 2) continue;
      final lat = optDouble(pair[0]);
      final lng = optDouble(pair[1]);
      if (lat == null || lng == null) continue;
      points.add((lat, lng));
    }
    if (points.length < 2) return null;
    return TrackingRoute(
      points: List.unmodifiable(points),
      metres: intOr(json['metres']),
      seconds: intOr(json['seconds']),
    );
  }

  /// (lat, lng) pairs, branch first, door last.
  final List<(double, double)> points;
  final int metres;
  final int seconds;
}
