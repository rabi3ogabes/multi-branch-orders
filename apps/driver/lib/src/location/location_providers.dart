import 'dart:async';

import 'package:battery_plus/battery_plus.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../data/data_providers.dart';
import '../data/models.dart';
import '../offline/offline_providers.dart';
import '../shared/listenable_bridge.dart';
import 'location_service.dart';
import 'location_uploader.dart';

/// GPS fixes. Override with a fake in tests.
final locationSourceProvider = Provider<LocationSource>(
  (ref) => GeolocatorLocationSource(
    notificationTitle: () => 'driver.location.notification_title'.tr(),
    notificationText: () => 'driver.location.notification_text'.tr(),
  ),
);

/// Reads the battery percent for each location point.
final batteryLevelProvider = Provider<BatteryLevelReader>((ref) {
  final battery = Battery();
  return () async {
    try {
      return await battery.batteryLevel;
    } on Object {
      return null;
    }
  };
});

/// Buffers fixes and uploads them (D3) while the driver is online.
///
/// `start(interval: Duration(seconds: profile.idleIntervalS))` when going
/// online, `setInterval(...onTripIntervalS)` on a trip, `stop()` when going
/// offline. Sign-out stops it too.
final locationUploaderProvider = Provider<LocationUploader>((ref) {
  final api = ref.watch(driverApiProvider);
  final uploader = LocationUploader(
    source: ref.watch(locationSourceProvider),
    send: api.sendLocations,
    batteryLevel: ref.watch(batteryLevelProvider),
    network: ref.watch(connectivityServiceProvider),
  );
  ref.onDispose(() => unawaited(uploader.dispose()));
  return uploader;
});

/// True while the uploader is tracking.
final locationTrackingProvider = Provider<bool>(
  (ref) => watchListenable(ref, ref.watch(locationUploaderProvider).running),
);

/// The driver's latest fix while tracking, or null.
final driverPositionProvider = Provider<LocationPoint?>(
  (ref) => watchListenable(ref, ref.watch(locationUploaderProvider).lastFix),
);

/// Rises each time the server refuses an upload because it has the driver
/// offline (409).
final locationRefusalsProvider = Provider<int>(
  (ref) => watchListenable(ref, ref.watch(locationUploaderProvider).refusals),
);

/// The latest location problem (permission revoked, location off), or null.
final locationErrorProvider = Provider<Object?>(
  (ref) => watchListenable(ref, ref.watch(locationUploaderProvider).sourceError),
);

/// A fix older than this is read again for an arrival step.
const arrivalFixMaxAge = Duration(seconds: 30);

/// Where the phone is for an arrival step: the tracker's latest fix while it
/// is fresh, else one read now. Null when location is off; the server then
/// falls back to the last upload. Override in tests.
final arrivalFixProvider = Provider<Future<LocationPoint?> Function()>(
  (ref) => () async {
    final last = ref.read(driverPositionProvider);
    final age = last == null ? null : DateTime.now().toUtc().difference(last.recordedAt.toUtc());
    if (last != null && age != null && age < arrivalFixMaxAge) return last;
    return ref.read(locationSourceProvider).current();
  },
);

/// One fix now (e.g. to centre a map). Null when location is unavailable.
final currentLocationProvider = FutureProvider.autoDispose<LocationPoint?>(
  (ref) => ref.watch(locationSourceProvider).current(),
);
