import 'package:core/core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_map/flutter_map.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

/// Off in widget tests: map tiles need the network.
final mapTilesEnabledProvider = Provider<bool>((ref) => true);

/// Doha (the Corniche), the default centre before the customer has a point.
const double defaultMapLat = 25.2950;
const double defaultMapLng = 51.5320;

/// The map tiles the pin picker and tracking draw: Google's while a Maps
/// provider is on in the admin (labels in the app's language), else
/// OpenStreetMap. Goes first in a FlutterMap's children; carries its own
/// attribution in the bottom-start corner.
class AppTileLayer extends ConsumerWidget {
  const AppTileLayer({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final language = Localizations.localeOf(context).languageCode;
    return switch (ref.watch(mapTileConfigProvider(language))) {
      AsyncData(:final value) => _tiles(context, value),
      // Nothing until the server answers, so the map never redraws from
      // one provider's tiles to another's.
      _ => const SizedBox.shrink(),
    };
  }

  Widget _tiles(BuildContext context, MapTileConfig config) => Stack(
    fit: StackFit.expand,
    children: [
      TileLayer(
        urlTemplate: config.urlFor(dark: Theme.of(context).brightness == Brightness.dark),
        userAgentPackageName: 'com.multibrand.customer',
        maxNativeZoom: config.maxZoom,
        tileProvider: _tileProviders[config] ??= NetworkTileProvider(headers: config.headers),
      ),
      if (config.attribution.isNotEmpty) MapAttribution(text: config.attribution),
    ],
  );
}

/// One tile provider per configuration, so a rebuild keeps the tiles it has.
final _tileProviders = Expando<TileProvider>('tileProviders');

/// The map's source, small, in the bottom-start corner.
class MapAttribution extends StatelessWidget {
  const MapAttribution({super.key, required this.text});

  final String text;

  @override
  Widget build(BuildContext context) {
    final tokens = AppTokens.of(context);
    return IgnorePointer(
      child: Align(
        alignment: AlignmentDirectional.bottomStart,
        child: Padding(
          padding: const EdgeInsets.all(AppSpace.xs),
          child: DecoratedBox(
            decoration: BoxDecoration(
              color: tokens.surfaceRaised.withValues(alpha: 0.8),
              borderRadius: BorderRadius.circular(4),
            ),
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: 5, vertical: 1),
              child: Text(
                text,
                textDirection: TextDirection.ltr,
                style: TextStyle(fontSize: 10, height: 1.3, color: tokens.textMuted),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// What a map shows when tiles are off (tests) or still loading.
class MapPlaceholder extends StatelessWidget {
  const MapPlaceholder({super.key});

  @override
  Widget build(BuildContext context) {
    final tokens = AppTokens.of(context);
    return ColoredBox(
      color: tokens.surfaceSunken,
      child: Center(child: Icon(Icons.map_rounded, size: 40, color: tokens.textMuted)),
    );
  }
}

/// A round map marker with an icon, in [color].
class MapPin extends StatelessWidget {
  const MapPin({super.key, required this.color, required this.icon, this.size = 36});

  final Color color;
  final IconData icon;
  final double size;

  @override
  Widget build(BuildContext context) {
    final onColor = AppTheme.onColor(color);
    return SizedBox.square(
      dimension: size,
      child: DecoratedBox(
        decoration: BoxDecoration(
          color: color,
          shape: BoxShape.circle,
          border: Border.all(color: onColor, width: 2),
          boxShadow: AppShadows.md,
        ),
        child: Center(child: Icon(icon, size: size * 0.5, color: onColor)),
      ),
    );
  }
}
