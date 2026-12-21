import 'package:core/core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_map/flutter_map.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:latlong2/latlong.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/models.dart';

/// Off in widget tests: map tiles need the network.
final offerMapEnabledProvider = Provider<bool>((ref) => true);

/// A small, non-interactive map of the branch and the drop-off areas, so the
/// driver sees at a glance where the trip goes. Google's tiles while a Maps
/// provider is on in the admin, OpenStreetMap otherwise.
class OfferMiniMap extends ConsumerWidget {
  const OfferMiniMap({super.key, required this.offer, required this.brand, this.height = 180});

  final Offer offer;
  final Color brand;
  final double height;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tokens = AppTokens.of(context);
    final branch = LatLng(offer.branch.lat, offer.branch.lng);
    final stops = [for (final stop in offer.stops) LatLng(stop.lat, stop.lng)];
    final points = [branch, ...stops];
    final distinct = points.toSet().length > 1;

    final Widget map = ref.watch(offerMapEnabledProvider)
        ? FlutterMap(
            options: MapOptions(
              initialCenter: branch,
              initialZoom: 14,
              initialCameraFit: distinct
                  ? CameraFit.coordinates(
                      coordinates: points,
                      padding: const EdgeInsets.all(AppSpace.xxl),
                      maxZoom: 16,
                    )
                  : null,
              interactionOptions: const InteractionOptions(flags: InteractiveFlag.none),
            ),
            children: [
              const _OfferTiles(),
              MarkerLayer(
                markers: [
                  for (final (index, stop) in stops.indexed)
                    Marker(
                      point: stop,
                      width: 30,
                      height: 30,
                      child: _Pin(label: '${index + 1}', color: tokens.info),
                    ),
                  Marker(
                    point: branch,
                    width: 36,
                    height: 36,
                    child: _Pin(icon: Icons.storefront_rounded, color: brand),
                  ),
                ],
              ),
            ],
          )
        : ColoredBox(
            color: tokens.surfaceSunken,
            child: Center(child: Icon(Icons.map_rounded, size: 40, color: tokens.textMuted)),
          );

    return ExcludeSemantics(
      child: ClipRRect(
        borderRadius: AppRadius.lgAll,
        child: SizedBox(height: height, width: double.infinity, child: map),
      ),
    );
  }
}

/// The map's tiles, labelled in the app's language, with their source in the
/// bottom-start corner. Nothing until the server answers.
class _OfferTiles extends ConsumerWidget {
  const _OfferTiles();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final language = Localizations.localeOf(context).languageCode;
    final config = switch (ref.watch(mapTileConfigProvider(language))) {
      AsyncData(:final value) => value,
      _ => null,
    };
    if (config == null) return const SizedBox.shrink();
    final tokens = AppTokens.of(context);
    return Stack(
      fit: StackFit.expand,
      children: [
        _OwnTileLayer(config: config, dark: Theme.of(context).brightness == Brightness.dark),
        if (config.attribution.isNotEmpty)
          Align(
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
                    config.attribution,
                    textDirection: TextDirection.ltr,
                    style: TextStyle(fontSize: 10, height: 1.3, color: tokens.textMuted),
                  ),
                ),
              ),
            ),
          ),
      ],
    );
  }
}

/// A [TileLayer] with a tile provider of its own. flutter_map closes a
/// layer's provider (and its HTTP client) when the layer goes away, so a
/// provider shared between maps leaves every later map an empty grid; this
/// one lives and dies with its map, and survives its rebuilds.
class _OwnTileLayer extends StatefulWidget {
  const _OwnTileLayer({required this.config, required this.dark});

  final MapTileConfig config;
  final bool dark;

  @override
  State<_OwnTileLayer> createState() => _OwnTileLayerState();
}

class _OwnTileLayerState extends State<_OwnTileLayer> {
  late TileProvider _provider = _providerFor(widget.config);

  static TileProvider _providerFor(MapTileConfig config) => NetworkTileProvider(headers: {...config.headers});

  @override
  void didUpdateWidget(_OwnTileLayer oldWidget) {
    super.didUpdateWidget(oldWidget);
    // The old provider goes with the layer it was given to.
    if (oldWidget.config != widget.config) _provider = _providerFor(widget.config);
  }

  @override
  Widget build(BuildContext context) => TileLayer(
    // A new provider means a new layer, which closes the old one's.
    key: ObjectKey(_provider),
    urlTemplate: widget.config.urlFor(dark: widget.dark),
    userAgentPackageName: 'com.multibrand.driver',
    maxNativeZoom: widget.config.maxZoom,
    tileProvider: _provider,
  );
}

class _Pin extends StatelessWidget {
  const _Pin({required this.color, this.label, this.icon});

  final Color color;
  final String? label;
  final IconData? icon;

  @override
  Widget build(BuildContext context) {
    final onColor = AppTheme.onColor(color);
    return DecoratedBox(
      decoration: BoxDecoration(
        color: color,
        shape: BoxShape.circle,
        border: Border.all(color: onColor, width: 2),
        boxShadow: AppShadows.md,
      ),
      child: Center(
        child: icon != null
            ? Icon(icon, size: 18, color: onColor)
            : Text(
                label ?? '',
                style: Theme.of(context).textTheme.labelMedium?.copyWith(color: onColor),
              ),
      ),
    );
  }
}
