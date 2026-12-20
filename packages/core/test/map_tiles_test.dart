import 'dart:ui' show Brightness;

import 'package:core/core.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('reads Google tiles with a night style and the site address', () {
    final config = MapTileConfig.fromJson({
      'data': {
        'provider': 'google',
        'url': 'https://tile.googleapis.com/v1/2dtiles/{z}/{x}/{y}?session=a&key=k',
        'url_dark': 'https://tile.googleapis.com/v1/2dtiles/{z}/{x}/{y}?session=b&key=k',
        'attribution': 'Map data © 2026 Google',
        'max_zoom': 20,
        'referer': 'https://multi.athardesign.qa/',
      },
    });

    expect(config.isGoogle, isTrue);
    expect(config.maxZoom, 20);
    expect(config.urlFor(Brightness.light), contains('session=a'));
    expect(config.urlFor(Brightness.dark), contains('session=b'));
    expect(config.headers, {'Referer': 'https://multi.athardesign.qa/'});
  });

  test('keeps OpenStreetMap light in the dark and sends no address', () {
    final config = MapTileConfig.fromJson({
      'data': {
        'provider': 'osm',
        'url': 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
        'url_dark': null,
        'attribution': '© OpenStreetMap contributors',
        'max_zoom': 19,
        'referer': '',
      },
    });

    expect(config.isGoogle, isFalse);
    expect(config.urlFor(Brightness.dark), 'https://tile.openstreetmap.org/{z}/{x}/{y}.png');
    expect(config.headers, isEmpty);
  });

  test('falls back to OpenStreetMap on an empty answer', () {
    expect(MapTileConfig.fromJson({'data': <String, Object?>{}}), same(MapTileConfig.openStreetMap));
  });
}
