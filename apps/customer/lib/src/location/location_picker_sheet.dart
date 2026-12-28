import 'dart:async';

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_map/flutter_map.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:latlong2/latlong.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/data_providers.dart';
import '../data/models.dart';
import '../shared/map_tiles.dart';
import 'location_controller.dart';

/// Opens the map pin picker. The customer drags the map under a fixed pin,
/// taps "use my location", or picks a saved address. Completes with the
/// chosen point (also made the current one when [apply] is true), or null
/// when closed.
Future<PickedLocation?> showLocationPicker(BuildContext context, {bool apply = true}) async {
  final container = ProviderScope.containerOf(context, listen: false);
  final picked = await showModalBottomSheet<PickedLocation>(
    context: context,
    isScrollControlled: true,
    useSafeArea: true,
    // Dragging pans the map, not the sheet.
    enableDrag: false,
    constraints: BoxConstraints(
      maxWidth: 720,
      maxHeight: MediaQuery.sizeOf(context).height * 0.92,
    ),
    builder: (_) => const LocationPickerSheet(),
  );
  if (picked != null && apply) {
    await container.read(locationControllerProvider.notifier).choose(picked);
  }
  return picked;
}

/// The picker's content. Pops with a [PickedLocation].
class LocationPickerSheet extends ConsumerStatefulWidget {
  const LocationPickerSheet({super.key});

  @override
  ConsumerState<LocationPickerSheet> createState() => _LocationPickerSheetState();
}

class _LocationPickerSheetState extends ConsumerState<LocationPickerSheet> {
  final MapController _map = MapController();
  late LatLng _center;
  bool _locating = false;
  String? _notice;

  @override
  void initState() {
    super.initState();
    final current = ref.read(locationControllerProvider);
    _center = current == null
        ? const LatLng(defaultMapLat, defaultMapLng)
        : LatLng(current.lat, current.lng);
  }

  @override
  void dispose() {
    _map.dispose();
    super.dispose();
  }

  Future<void> _locate() async {
    if (_locating) return;
    setState(() {
      _locating = true;
      _notice = null;
    });
    try {
      final position = await ref.read(positionSourceProvider).current();
      if (!mounted) return;
      final point = LatLng(position.lat, position.lng);
      setState(() {
        _locating = false;
        _center = point;
      });
      if (ref.read(mapTilesEnabledProvider)) _map.move(point, 16);
    } on LocationIssue catch (issue) {
      if (!mounted) return;
      setState(() {
        _locating = false;
        _notice = issue == LocationIssue.denied
            ? 'customer.location.denied'.tr()
            : 'customer.location.unavailable'.tr();
      });
    } on Object {
      if (!mounted) return;
      setState(() {
        _locating = false;
        _notice = 'customer.location.unavailable'.tr();
      });
    }
  }

  void _confirm() {
    Navigator.of(context).pop(
      PickedLocation(
        lat: _center.latitude,
        lng: _center.longitude,
        label: 'customer.location.pinned'.tr(),
      ),
    );
  }

  void _useAddress(Address address) {
    Navigator.of(context).pop(
      PickedLocation(
        lat: address.lat,
        lng: address.lng,
        label: address.label,
        addressId: address.id,
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final scheme = theme.colorScheme;
    final tiles = ref.watch(mapTilesEnabledProvider);
    final addresses = ref.watch(addressesProvider).value ?? const <Address>[];

    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Padding(
          padding: const EdgeInsetsDirectional.fromSTEB(AppSpace.xl, AppSpace.lg, AppSpace.lg, 0),
          child: Row(
            children: [
              Expanded(
                child: Text(
                  'customer.location.pick_title'.tr(),
                  style: theme.textTheme.titleLarge?.copyWith(
                    fontWeight: FontWeight.w800,
                    letterSpacing: -0.4,
                  ),
                ),
              ),
              RoundIconButton(
                icon: Icons.close_rounded,
                iconSize: 20,
                tooltip: MaterialLocalizations.of(context).closeButtonTooltip,
                onTap: () => Navigator.of(context).pop(),
              ),
            ],
          ),
        ),
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: AppSpace.xl),
          child: Text(
            'customer.location.pick_hint'.tr(),
            style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
          ),
        ),
        if (addresses.isNotEmpty)
          SizedBox(
            height: 56,
            child: ListView.separated(
              scrollDirection: Axis.horizontal,
              padding: const EdgeInsets.symmetric(horizontal: AppSpace.xl, vertical: AppSpace.sm),
              itemCount: addresses.length,
              separatorBuilder: (_, _) => const SizedBox(width: AppSpace.sm),
              itemBuilder: (context, index) {
                final address = addresses[index];
                return ActionChip(
                  avatar: Icon(Icons.bookmark_rounded, size: 18, color: scheme.primary),
                  label: Text(address.label),
                  shape: const StadiumBorder(),
                  side: BorderSide.none,
                  backgroundColor: FreshStyle.of(context).tile,
                  onPressed: () => _useAddress(address),
                );
              },
            ),
          ),
        const SizedBox(height: AppSpace.md),
        Flexible(
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: AppSpace.lg),
            child: ClipRRect(
              borderRadius: FreshStyle.cardRadius,
              child: ConstrainedBox(
                constraints: const BoxConstraints(minHeight: 240, maxHeight: 520),
                child: Stack(
                  fit: StackFit.expand,
                  children: [
                    if (tiles)
                      FlutterMap(
                        mapController: _map,
                        options: MapOptions(
                          initialCenter: _center,
                          initialZoom: 15,
                          minZoom: 4,
                          maxZoom: 19,
                          onPositionChanged: (camera, hasGesture) => _center = camera.center,
                        ),
                        children: const [AppTileLayer()],
                      )
                    else
                      const MapPlaceholder(),
                    // The pin's tip marks the centre of the map.
                    IgnorePointer(
                      child: Center(
                        child: Padding(
                          padding: const EdgeInsets.only(bottom: 44),
                          child: Icon(Icons.location_on_rounded, size: 48, color: scheme.primary),
                        ),
                      ),
                    ),
                    PositionedDirectional(
                      end: AppSpace.md,
                      bottom: AppSpace.md,
                      child: _locating
                          ? Container(
                              width: 44,
                              height: 44,
                              padding: const EdgeInsets.all(13),
                              decoration: BoxDecoration(
                                color: FreshStyle.of(context).card,
                                shape: BoxShape.circle,
                                boxShadow: FreshStyle.of(context).cardShadow,
                              ),
                              child: const CircularProgressIndicator(strokeWidth: 2),
                            )
                          : RoundIconButton(
                              icon: Icons.my_location_rounded,
                              tooltip: 'customer.location.use_mine'.tr(),
                              fill: FreshStyle.of(context).card,
                              color: scheme.primary,
                              shadow: true,
                              onTap: _locate,
                            ),
                    ),
                  ],
                ),
              ),
            ),
          ),
        ),
        if (_notice != null)
          Padding(
            padding: const EdgeInsets.fromLTRB(AppSpace.xl, AppSpace.sm, AppSpace.xl, 0),
            child: Text(
              _notice!,
              style: theme.textTheme.bodySmall?.copyWith(color: tokens.danger),
            ),
          ),
        SafeArea(
          top: false,
          child: Padding(
            padding: const EdgeInsets.all(AppSpace.xl),
            child: AppButton(
              label: 'customer.location.confirm'.tr(),
              icon: Icons.check_rounded,
              size: AppButtonSize.large,
              expand: true,
              onPressed: _confirm,
            ),
          ),
        ),
      ],
    );
  }
}
