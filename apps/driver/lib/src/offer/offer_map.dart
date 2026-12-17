import 'package:flutter/material.dart';
import 'package:flutter_map/flutter_map.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:latlong2/latlong.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/models.dart';

/// Off in widget tests: map tiles need the network.
final offerMapEnabledProvider = Provider<bool>((ref) => true);

/// A small, non-interactive map of the branch and the drop-off areas, so the
/// driver sees at a glance where the trip goes. OSM tiles, no API key.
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
              TileLayer(
                urlTemplate: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
                userAgentPackageName: 'com.multibrand.driver',
              ),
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
