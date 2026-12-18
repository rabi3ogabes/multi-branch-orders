import 'package:flutter/material.dart';
import 'package:flutter_map/flutter_map.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

/// Off in widget tests: map tiles need the network.
final mapTilesEnabledProvider = Provider<bool>((ref) => true);

/// Doha (the Corniche), the default centre before the customer has a point.
const double defaultMapLat = 25.2950;
const double defaultMapLng = 51.5320;

/// OpenStreetMap tiles (no key), shared by the pin picker and tracking.
TileLayer appTileLayer() => TileLayer(
  urlTemplate: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
  userAgentPackageName: 'com.multibrand.customer',
  maxNativeZoom: 19,
);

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
