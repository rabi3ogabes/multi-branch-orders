import 'dart:async';
import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:geolocator/geolocator.dart';

import '../cart/cart_controller.dart';
import '../data/data_providers.dart';
import '../data/json.dart';
import '../data/key_value_store.dart';

/// The point the food court and delivery quotes use.
@immutable
class PickedLocation {
  const PickedLocation({required this.lat, required this.lng, this.label = '', this.addressId});

  factory PickedLocation.fromJson(Json json) => PickedLocation(
    lat: doubleOr(json['lat']),
    lng: doubleOr(json['lng']),
    label: stringOr(json['label']),
    addressId: optInt(json['address_id']),
  );

  final double lat;
  final double lng;

  /// What the location chip shows: a saved address label ("Home") or a
  /// short description. Empty for the detected current position; show
  /// `customer.location.set` ("Location set") then.
  final String label;

  /// Set when the point is a saved address, so checkout can send it.
  final int? addressId;

  /// The detected position rather than a chosen place.
  bool get isCurrent => label.isEmpty && addressId == null;

  Json toJson() => {'lat': lat, 'lng': lng, 'label': label, 'address_id': addressId};

  @override
  bool operator ==(Object other) =>
      other is PickedLocation &&
      other.lat == lat &&
      other.lng == lng &&
      other.label == label &&
      other.addressId == addressId;

  @override
  int get hashCode => Object.hash(lat, lng, label, addressId);
}

/// Why [LocationController.detect] found nothing.
enum LocationIssue {
  /// The customer refused, or the browser blocks location for this site.
  denied,

  /// Location services are off, or the position timed out.
  unavailable,
}

/// A device position.
typedef GeoPoint = ({double lat, double lng});

/// Reads the device position. Swapped for a fake in tests.
abstract interface class PositionSource {
  /// The current position, or throws a [LocationIssue].
  Future<GeoPoint> current();

  /// The position as the device moves, starting with the current one. The
  /// stream fails with a [LocationIssue] when location is refused or off;
  /// cancel the subscription to stop following.
  Stream<GeoPoint> watch();
}

/// Geolocator: browser geolocation on web, platform services on mobile.
class GeolocatorPositionSource implements PositionSource {
  const GeolocatorPositionSource();

  /// A new point once the device moved this far, in metres.
  static const watchDistanceFilter = 25;

  @override
  Future<GeoPoint> current() async {
    await _ensureAllowed();
    final position = await Geolocator.getCurrentPosition(
      locationSettings: const LocationSettings(
        accuracy: LocationAccuracy.high,
        timeLimit: Duration(seconds: 20),
      ),
    );
    return (lat: position.latitude, lng: position.longitude);
  }

  @override
  Stream<GeoPoint> watch() async* {
    await _ensureAllowed();
    yield* Geolocator.getPositionStream(
      locationSettings: const LocationSettings(
        accuracy: LocationAccuracy.high,
        distanceFilter: watchDistanceFilter,
      ),
    ).transform(
      StreamTransformer<Position, GeoPoint>.fromHandlers(
        handleData: (position, sink) => sink.add((lat: position.latitude, lng: position.longitude)),
        handleError: (error, stackTrace, sink) => sink.addError(
          error is PermissionDeniedException ? LocationIssue.denied : LocationIssue.unavailable,
          stackTrace,
        ),
      ),
    );
  }

  /// Throws a [LocationIssue] unless location is on and allowed, asking for
  /// permission the first time.
  static Future<void> _ensureAllowed() async {
    final enabled = await Geolocator.isLocationServiceEnabled();
    if (!enabled) throw LocationIssue.unavailable;
    var permission = await Geolocator.checkPermission();
    if (permission == LocationPermission.denied) {
      permission = await Geolocator.requestPermission();
    }
    if (permission == LocationPermission.denied ||
        permission == LocationPermission.deniedForever) {
      throw LocationIssue.denied;
    }
  }
}

final positionSourceProvider = Provider<PositionSource>((ref) => const GeolocatorPositionSource());

/// The customer's current point: detected (`detect()`) or chosen on the map
/// (`set(...)`), remembered on this device.
///
/// Starts null and restores the saved point right after; await [ready]
/// before deciding that the customer has never picked one.
class LocationController extends Notifier<PickedLocation?> {
  final Completer<void> _ready = Completer<void>();

  /// The last reason [detect] returned null.
  LocationIssue? lastIssue;

  @override
  PickedLocation? build() {
    unawaited(_load());
    return null;
  }

  /// Completes once the saved point (if any) is loaded.
  Future<void> get ready => _ready.future;

  KeyValueStore get _store => ref.read(keyValueStoreProvider);

  /// Asks for the current position and uses it. Returns null when it can't
  /// (see [lastIssue]); the current point stays as it was.
  Future<PickedLocation?> detect() async {
    final source = ref.read(positionSourceProvider);
    try {
      final position = await source.current();
      lastIssue = null;
      final picked = PickedLocation(lat: position.lat, lng: position.lng);
      if (!ref.mounted) return picked;
      await choose(picked);
      return picked;
    } on LocationIssue catch (issue) {
      lastIssue = issue;
      return null;
    } on Object catch (error) {
      debugPrint('Location: detect failed: $error');
      lastIssue = LocationIssue.unavailable;
      return null;
    }
  }

  /// The customer says to deliver to [location]: like [set], and the cart
  /// follows, so an order never goes to an address picked before.
  Future<void> choose(PickedLocation location) async {
    final cart = ref.read(cartControllerProvider.notifier);
    await set(location);
    await cart.deliverTo(location.addressId);
  }

  /// Uses [location] from now on and remembers it.
  Future<void> set(PickedLocation location) async {
    state = location;
    try {
      await _store.write(StoreKeys.location, jsonEncode(location.toJson()));
    } on Object catch (error) {
      debugPrint('Location: could not save: $error');
    }
  }

  /// Forgets the point (the food court asks again).
  Future<void> clear() async {
    state = null;
    try {
      await _store.delete(StoreKeys.location);
    } on Object catch (error) {
      debugPrint('Location: could not clear: $error');
    }
  }

  Future<void> _load() async {
    final store = _store;
    try {
      final raw = await store.read(StoreKeys.location);
      // A point chosen while loading wins over the saved one.
      if (raw != null && raw.isNotEmpty && ref.mounted && state == null) {
        state = PickedLocation.fromJson(jsonObject(jsonDecode(raw)));
      }
    } on Object catch (error) {
      debugPrint('Location: ignoring unreadable point: $error');
    } finally {
      if (!_ready.isCompleted) _ready.complete();
    }
  }
}

final locationControllerProvider = NotifierProvider<LocationController, PickedLocation?>(
  LocationController.new,
);
