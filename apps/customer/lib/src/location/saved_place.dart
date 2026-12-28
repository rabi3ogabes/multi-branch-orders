import 'dart:async';
import 'dart:math' as math;

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/data_providers.dart';
import '../data/models.dart';
import 'location_controller.dart';
import 'location_picker_sheet.dart';

/// A pin this close to a saved address is that address.
const sameSpotMetres = 150.0;

/// A phone this far from the saved address is somewhere else: ask.
const awayMetres = 500.0;

/// The distance between two points on the earth, in metres.
double metresBetween(double lat1, double lng1, double lat2, double lng2) {
  const earth = 6371000.0;
  double rad(double degrees) => degrees * math.pi / 180;
  final dLat = rad(lat2 - lat1);
  final dLng = rad(lng2 - lng1);
  final h =
      math.pow(math.sin(dLat / 2), 2) +
      math.cos(rad(lat1)) * math.cos(rad(lat2)) * math.pow(math.sin(dLng / 2), 2);
  return 2 * earth * math.asin(math.min(1, math.sqrt(h)));
}

/// [address] as the point the app delivers to.
PickedLocation placeOf(Address address) =>
    PickedLocation(lat: address.lat, lng: address.lng, label: address.label, addressId: address.id);

/// The saved address the app should use in place of [current], or null to
/// keep [current]:
/// - no point yet: the default address (else the first);
/// - a saved address: the same one as saved now (its name may have changed);
/// - a pin: the saved address it sits on, if any. A pin elsewhere stays.
PickedLocation? savedPlaceFor(PickedLocation? current, List<Address> saved) {
  if (saved.isEmpty) return null;
  if (current == null) {
    return placeOf(saved.firstWhere((address) => address.isDefault, orElse: () => saved.first));
  }
  final id = current.addressId;
  if (id != null) {
    for (final address in saved) {
      if (address.id != id) continue;
      final fresh = placeOf(address);
      return fresh == current ? null : fresh;
    }
  }
  final nearest = _savedAt(current, saved);
  if (nearest == null) return null;
  final adopted = placeOf(nearest);
  return adopted == current ? null : adopted;
}

/// The closest of [saved] that [point] sits on, or null.
Address? _savedAt(PickedLocation point, List<Address> saved) {
  Address? nearest;
  var nearestMetres = sameSpotMetres;
  for (final address in saved) {
    final metres = metresBetween(point.lat, point.lng, address.lat, address.lng);
    if (metres <= nearestMetres) {
      nearest = address;
      nearestMetres = metres;
    }
  }
  return nearest;
}

/// The saved address checkout picks once the customer's addresses arrive:
/// the one [current] already names or sits on. A point somewhere else is
/// where they asked to deliver, so it stays (null), except when they just
/// [signedInHere], on the checkout page with their number: then, as with no
/// point at all, it is their default address, else the first.
Address? checkoutAddressFor(PickedLocation? current, List<Address> saved, {bool signedInHere = false}) {
  if (saved.isEmpty) return null;
  final id = current?.addressId;
  if (id != null) {
    for (final address in saved) {
      if (address.id == id) return address;
    }
  }
  if (current != null) {
    final here = _savedAt(current, saved);
    if (here != null || !signedInHere) return here;
  }
  return saved.firstWhere((address) => address.isDefault, orElse: () => saved.first);
}

/// Whether this launch already confirmed the saved place with the customer.
class PlaceConfirmed extends Notifier<bool> {
  @override
  bool build() => false;

  void mark() => state = true;
}

final placeConfirmedProvider = NotifierProvider<PlaceConfirmed, bool>(PlaceConfirmed.new);

/// Keeps the delivery point on the customer's saved addresses, and once a
/// launch checks it against where the phone is:
/// - signed in with no point yet: the default saved address is used, and
///   the chip shows its name;
/// - a pin that sits on a saved address becomes that address (an order
///   that saved the pin, say);
/// - then the saved place is confirmed: "Delivering to Home", or, with the
///   phone more than [awayMetres] away, a sheet asks which one to use.
class SavedPlaceGuard extends ConsumerStatefulWidget {
  const SavedPlaceGuard({super.key, required this.child});

  final Widget child;

  @override
  ConsumerState<SavedPlaceGuard> createState() => _SavedPlaceGuardState();
}

class _SavedPlaceGuardState extends ConsumerState<SavedPlaceGuard> {
  @override
  void initState() {
    super.initState();
    ref.listenManual<AsyncValue<List<Address>>>(addressesProvider, (_, next) {
      final saved = next.value;
      if (saved != null && saved.isNotEmpty) unawaited(_sync(saved));
    }, fireImmediately: true);
  }

  Future<void> _sync(List<Address> saved) async {
    final location = ref.read(locationControllerProvider.notifier);
    await location.ready;
    if (!mounted) return;
    final next = savedPlaceFor(ref.read(locationControllerProvider), saved);
    if (next != null) await location.set(next);
    if (!mounted) return;
    await _confirmOnce();
  }

  Future<void> _confirmOnce() async {
    if (ref.read(placeConfirmedProvider)) return;
    final place = ref.read(locationControllerProvider);
    if (place == null || place.addressId == null) return;
    ref.read(placeConfirmedProvider.notifier).mark();

    GeoPoint? here;
    try {
      here = await ref.read(positionSourceProvider).current();
    } on Object {
      // Refused or off: the saved place is still confirmed, unchecked.
      here = null;
    }
    // The customer changed the point meanwhile: theirs stands.
    if (!mounted || ref.read(locationControllerProvider) != place) return;

    final away = here == null ? 0.0 : metresBetween(place.lat, place.lng, here.lat, here.lng);
    if (here != null && away > awayMetres) {
      final useHere = await showModalBottomSheet<bool>(
        context: context,
        useSafeArea: true,
        constraints: const BoxConstraints(maxWidth: 560),
        builder: (_) => PlaceCheckSheet(place: place, metres: away),
      );
      if (!mounted) return;
      if (useHere ?? false) {
        await ref.read(locationControllerProvider.notifier).choose(PickedLocation(lat: here.lat, lng: here.lng));
      }
      return;
    }
    if (!mounted) return;
    ScaffoldMessenger.maybeOf(context)?.showSnackBar(
      SnackBar(
        behavior: SnackBarBehavior.floating,
        duration: const Duration(seconds: 4),
        // With a button it would stay until someone taps it.
        persist: false,
        content: Text('customer.location.confirm_saved'.tr(args: [place.label])),
        action: SnackBarAction(
          label: 'customer.location.change_short'.tr(),
          onPressed: () => unawaited(showLocationPicker(context)),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) => widget.child;
}

/// Asks whether to deliver to the saved [place] or to where the phone is,
/// [metres] away. Pops true for "where I am now".
class PlaceCheckSheet extends StatelessWidget {
  const PlaceCheckSheet({super.key, required this.place, required this.metres});

  final PickedLocation place;
  final double metres;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final scheme = theme.colorScheme;
    final distance = metres >= 1000
        ? 'customer.location.away_km'.tr(args: [(metres / 1000).toStringAsFixed(1)])
        : 'customer.location.away_m'.tr(args: ['${(metres / 10).round() * 10}']);

    return SafeArea(
      top: false,
      child: Padding(
        padding: const EdgeInsets.fromLTRB(AppSpace.xl, AppSpace.lg, AppSpace.xl, AppSpace.xl),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Center(
              child: Container(
                width: 56,
                height: 56,
                decoration: BoxDecoration(
                  color: scheme.primary.withValues(alpha: 0.1),
                  shape: BoxShape.circle,
                ),
                child: Icon(Icons.share_location_rounded, size: 28, color: scheme.primary),
              ),
            ),
            const SizedBox(height: AppSpace.md),
            Text(
              'customer.location.away_title'.tr(args: [place.label]),
              textAlign: TextAlign.center,
              style: theme.textTheme.titleLarge?.copyWith(color: fresh.ink, fontWeight: FontWeight.w800),
            ),
            const SizedBox(height: AppSpace.xs),
            Text(
              distance,
              textAlign: TextAlign.center,
              style: theme.textTheme.bodyMedium?.copyWith(color: fresh.sub),
            ),
            const SizedBox(height: AppSpace.xl),
            AppButton(
              label: 'customer.location.deliver_here'.tr(),
              icon: Icons.my_location_rounded,
              size: AppButtonSize.large,
              expand: true,
              onPressed: () => Navigator.of(context).pop(true),
            ),
            const SizedBox(height: AppSpace.sm),
            AppButton(
              label: 'customer.location.keep_saved'.tr(args: [place.label]),
              icon: Icons.home_rounded,
              variant: AppButtonVariant.secondary,
              size: AppButtonSize.large,
              expand: true,
              onPressed: () => Navigator.of(context).pop(false),
            ),
          ],
        ),
      ),
    );
  }
}
