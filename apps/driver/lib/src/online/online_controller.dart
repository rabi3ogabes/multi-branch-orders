import 'dart:async';

import 'package:core/core.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:geolocator/geolocator.dart';
import 'package:permission_handler/permission_handler.dart';

import '../data/data_providers.dart';
import '../data/models.dart';
import '../location/location_providers.dart';
import '../offline/action_queue.dart';
import '../offline/action_runner.dart';
import '../offline/offline_providers.dart';
import '../offline/pending_action.dart';
import '../trip/trip_controller.dart';

/// Result of asking for location before going online.
enum LocationAccess {
  /// "While using the app" (or better) is granted.
  granted,

  /// The driver said no this time.
  denied,

  /// Denied for good: only the system settings can change it.
  permanentlyDenied,

  /// Location services are switched off on the phone.
  serviceDisabled,
}

/// The location permission prompts the online toggle needs. Tests use a fake.
abstract interface class LocationPermissionGate {
  /// Location services on, then "while using the app".
  Future<LocationAccess> requestForeground();

  /// True when "Allow all the time" is still missing on a platform that has
  /// it (Android 10+). The app then explains why before asking.
  Future<bool> shouldAskBackground();

  /// Asks for "Allow all the time". Returns whether it was granted.
  Future<bool> requestBackground();

  /// Opens the app's system settings page.
  Future<void> openAppSettings();

  /// Opens the phone's location settings.
  Future<void> openLocationSettings();
}

/// [LocationPermissionGate] backed by permission_handler and geolocator.
class DeviceLocationPermissionGate implements LocationPermissionGate {
  const DeviceLocationPermissionGate();

  @override
  Future<LocationAccess> requestForeground() async {
    try {
      if (!await Geolocator.isLocationServiceEnabled()) return LocationAccess.serviceDisabled;
      final status = await Permission.locationWhenInUse.request();
      if (status.isGranted || status.isLimited) return LocationAccess.granted;
      if (status.isPermanentlyDenied || status.isRestricted) {
        return LocationAccess.permanentlyDenied;
      }
      return LocationAccess.denied;
    } on Object catch (error) {
      debugPrint('Location permission check failed: $error');
      return LocationAccess.denied;
    }
  }

  @override
  Future<bool> shouldAskBackground() async {
    if (kIsWeb || defaultTargetPlatform != TargetPlatform.android) return false;
    try {
      final status = await Permission.locationAlways.status;
      return !status.isGranted && !status.isPermanentlyDenied;
    } on Object {
      return false;
    }
  }

  @override
  Future<bool> requestBackground() async {
    try {
      return (await Permission.locationAlways.request()).isGranted;
    } on Object catch (error) {
      debugPrint('Background location request failed: $error');
      return false;
    }
  }

  @override
  Future<void> openAppSettings() async {
    try {
      await Geolocator.openAppSettings();
    } on Object catch (error) {
      debugPrint('Cannot open app settings: $error');
    }
  }

  @override
  Future<void> openLocationSettings() async {
    try {
      await Geolocator.openLocationSettings();
    } on Object catch (error) {
      debugPrint('Cannot open location settings: $error');
    }
  }
}

final locationPermissionGateProvider = Provider<LocationPermissionGate>(
  (ref) => const DeviceLocationPermissionGate(),
);

/// The online toggle's own state, on top of the profile's status.
@immutable
class OnlineState {
  const OnlineState({this.target, this.isBusy = false, this.isQueued = false});

  /// The status the driver just asked for, shown before the server confirms.
  final bool? target;

  /// The request is on its way.
  final bool isBusy;

  /// Sent while offline: it will sync ("Will sync").
  final bool isQueued;
}

/// Online / offline, and the location uploader that goes with it.
///
/// - [setOnline] goes through [ActionRunner] (queued when offline) and shows
///   the new status at once.
/// - While the profile says online, the uploader runs: at `idleIntervalS`
///   when idle, at `onTripIntervalS` while a trip is active. Offline stops it.
class OnlineController extends Notifier<OnlineState> {
  @override
  OnlineState build() {
    ref.listen<AsyncValue<DriverProfile>>(
      driverProfileProvider,
      (previous, next) => _syncUploader(),
    );
    ref.listen<bool>(
      tripControllerProvider.select((state) => state.trip?.isActive ?? false),
      (previous, next) => _syncUploader(),
    );
    // A status change saved offline reached the server (or was refused):
    // the server's profile is the truth again.
    ref.listen<AsyncValue<QueueEvent>>(actionQueueEventsProvider, (previous, next) {
      final event = next.value;
      if (event == null || event.action.kind != ActionKinds.driverStatus || !state.isQueued) {
        return;
      }
      state = const OnlineState();
      unawaited(ref.read(driverProfileProvider.notifier).refresh());
    });
    // After build: the state must exist before the uploader is matched to it.
    unawaited(Future.microtask(_syncUploader));
    return const OnlineState();
  }

  DriverProfile? get _profile => ref.read(driverProfileProvider).value;

  /// Switches status. Returns the failure to show, or null on success
  /// (including "queued, will sync").
  Future<AppFailure?> setOnline(bool online) async {
    if (state.isBusy) return null;
    state = OnlineState(target: online, isBusy: true);
    final outcome = await ref.read(actionRunnerProvider).setStatus(online: online);
    if (!ref.mounted) return null;
    final profiles = ref.read(driverProfileProvider.notifier);
    switch (outcome) {
      case ActionDone(:final value):
        profiles.replace(value);
        state = const OnlineState();
        return null;
      case ActionQueued():
        final profile = _profile;
        if (profile != null) {
          profiles.replace(
            profile.copyWith(
              status: online
                  ? (profile.currentTripId != null ? DriverStatus.onTrip : DriverStatus.available)
                  : DriverStatus.offline,
              clearShift: !online,
            ),
          );
        }
        state = OnlineState(target: online, isQueued: true);
        _syncUploader();
        return null;
      case ActionFailed(:final failure):
        state = const OnlineState();
        _syncUploader();
        if (failure is ConflictFailure) unawaited(profiles.refresh());
        return failure;
    }
  }

  /// Starts, retimes or stops the uploader to match the current status.
  void _syncUploader() {
    if (!ref.mounted) return;
    final online = state.target ?? _profile?.isOnline ?? false;
    final uploader = ref.read(locationUploaderProvider);
    final profile = _profile;
    if (!online || profile == null) {
      if (uploader.isRunning) unawaited(uploader.stop());
      return;
    }
    final onTrip = ref.read(tripControllerProvider).trip?.isActive ?? profile.isOnTrip;
    final interval = Duration(
      seconds: onTrip ? profile.onTripIntervalS : profile.idleIntervalS,
    );
    unawaited(uploader.start(interval: interval));
  }
}

final onlineControllerProvider = NotifierProvider<OnlineController, OnlineState>(
  OnlineController.new,
);

/// The toggle's displayed status (pending choice first, then the profile).
final isOnlineProvider = Provider<bool>((ref) {
  final pending = ref.watch(onlineControllerProvider).target;
  if (pending != null) return pending;
  return ref.watch(driverProfileProvider).value?.isOnline ?? false;
});
