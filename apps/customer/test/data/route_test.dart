import 'package:customer/src/data/models.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('a route reads its points, length and time', () {
    final route = TrackingRoute.fromJson({
      'points': [
        [25.28, 51.52],
        [25.29, 51.53],
        [25.3, 51.535],
      ],
      'metres': 4121,
      'seconds': 512,
      'provider': 'osm',
    });

    expect(route?.points, [(25.28, 51.52), (25.29, 51.53), (25.3, 51.535)]);
    expect(route?.metres, 4121);
    expect(route?.seconds, 512);
  });

  test('no road, or fewer than two points, reads as none', () {
    expect(TrackingRoute.fromJson(const {}), isNull);
    expect(
      TrackingRoute.fromJson({
        'points': [
          [25.28, 51.52],
        ],
      }),
      isNull,
    );
  });
}
