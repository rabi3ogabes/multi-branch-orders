import 'dart:ui' show Brightness;

import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../bootstrap/core_providers.dart';
import '../network/api_client.dart';
import '../result/result.dart';

/// Where a map's tiles come from (`GET /map-tiles`): Google's while a Maps
/// provider is switched on in the admin, OpenStreetMap otherwise.
@immutable
class MapTileConfig {
  const MapTileConfig({
    required this.provider,
    required this.url,
    required this.attribution,
    required this.maxZoom,
    this.urlDark,
    this.referer,
  });

  factory MapTileConfig.fromJson(Object? body) {
    final data = (body! as Map<String, Object?>)['data']! as Map<String, Object?>;
    final url = data['url'] as String? ?? '';
    if (url.isEmpty) return openStreetMap;
    return MapTileConfig(
      provider: data['provider'] as String? ?? 'osm',
      url: url,
      urlDark: data['url_dark'] as String?,
      attribution: data['attribution'] as String? ?? '',
      maxZoom: (data['max_zoom'] as num?)?.toInt() ?? 19,
      referer: data['referer'] as String?,
    );
  }

  /// What every map falls back on: no key, no server.
  static const openStreetMap = MapTileConfig(
    provider: 'osm',
    url: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
    attribution: '© OpenStreetMap contributors',
    maxZoom: 19,
  );

  /// `osm` or `google`.
  final String provider;

  /// `{z}/{x}/{y}` template.
  final String url;

  /// The night style, when the provider has one.
  final String? urlDark;
  final String attribution;
  final int maxZoom;

  /// The site address a key restricted to the site is checked against.
  final String? referer;

  bool get isGoogle => provider == 'google';

  String urlFor(Brightness brightness) => brightness == Brightness.dark ? (urlDark ?? url) : url;

  /// Sent with every tile request from the phone apps. Browsers send their
  /// own page address and refuse a script setting it.
  Map<String, String> get headers {
    final referer = this.referer;
    return kIsWeb || referer == null || referer.isEmpty ? const {} : {'Referer': referer};
  }
}

class MapTilesApi {
  const MapTilesApi(this._client);
  final ApiClient _client;

  /// The tiles for maps labelled in [language] (`en` or `ar`), or
  /// OpenStreetMap's when the server can't be reached.
  Future<MapTileConfig> forLanguage(String language) async {
    final result = await _client.get(
      'map-tiles',
      auth: false,
      query: {'lang': language == 'ar' ? 'ar' : 'en'},
      decode: MapTileConfig.fromJson,
    );
    return switch (result) {
      Success(:final value) => value,
      _ => MapTileConfig.openStreetMap,
    };
  }
}

final mapTilesApiProvider = Provider<MapTilesApi>((ref) => MapTilesApi(ref.watch(apiClientProvider)));

/// The tiles every map in the app draws, by language. Never fails: a map
/// that can't ask the server draws OpenStreetMap.
final mapTileConfigProvider = FutureProvider.family<MapTileConfig, String>(
  (ref, language) async {
    try {
      return await ref.watch(mapTilesApiProvider).forLanguage(language);
    } on Object {
      return MapTileConfig.openStreetMap;
    }
  },
  retry: (_, _) => null,
);
