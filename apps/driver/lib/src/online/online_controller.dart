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
import '../session/session_controller.dart';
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
  /// Whether location is switched on for the whole phone.
  Future<bool> isServiceEnabled();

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
  Future<bool> isServiceEnabled() async {
    try {
      return await Geolocator.isLocationServiceEnabled();
    } on Object catch (error) {
      debugPrint('Location service check failed: $error');
      return true;
    }
  }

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
  const OnlineState({
    this.target,
    this.isBusy = false,
    this.isQueued = false,
    this.offlineByServer = false,
  });

  /// The status the driver just asked for, shown before the server confirms.
  final bool? target;

  /// The request is on its way.
  final bool isBusy;

  /// Sent while offline: it will sync ("Will sync").
  final bool isQueued;

  /// The server put the driver offline while the app showed online (the
  /// phone stopped reporting its location, or HQ). Home explains it and
  /// offers to go online again; cleared by the next toggle.
  final bool offlineByServer;
}

/// Online / offline, and the location uploader that goes with it.
///
/// - [setOnline] goes through [ActionRunner] (queued when offline) and shows
///   the new status at once.
/// - While the profile says online, the uploader runs: at `idleIntervalS`
///   when idle, at `onTripIntervalS` while a trip is active. Offline stops it.
/// - When the server refuses an upload because it has the driver offline,
///   the profile is read again; a switch to offline the driver did not ask
///   for raises [OnlineState.offlineByServer].
/// - Signed out, nothing is shared and the last driver's choice is forgotten.
class OnlineController extends Notifier<OnlineState> {
  bool _rechecking = false;

  @override
  OnlineState build() {
    ref.watch(currentUserProvider.select((user) => user?.id));
    ref.listen<AsyncValue<DriverProfile>>(driverProfileProvider, (previous, next) {
      _noticeServerChange(_known(previous), _known(next));
      _syncUploader();
    });
    ref.listen<int>(locationRefusalsProvider, (previous, next) {
      if (next > (previous ?? 0)) unawaited(_recheck());
    });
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

  DriverProfile? get _profile => _known(ref.read(driverProfileProvider));

  /// The profile, unless it is being replaced: after a new sign-in the old
  /// value is the last driver's.
  static DriverProfile? _known(AsyncValue<DriverProfile>? profile) =>
      profile == null || profile.isLoading ? null : profile.value;

  /// Switches status. Returns the failure to show, or null on success
  /// (including "queued, will sync").
  Future<AppFailure?> setOnline(bool online) async {
    if (state.isBusy) return null;
    state = OnlineState(target: online, isBusy: true);
    final driver = ref.read(currentUserProvider)?.id;
    final outcome = await ref.read(actionRunnerProvider).setStatus(online: online);
    // Signed out meanwhile: the answer is the last driver's.
    if (!ref.mounted || ref.read(currentUserProvider)?.id != driver) return null;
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

  /// The profile went offline without the driver asking (or came back).
  void _noticeServerChange(DriverProfile? previous, DriverProfile? next) {
    if (next == null || state.target != null || state.isBusy) return;
    if (next.isOnline) {
      if (state.offlineByServer) state = const OnlineState();
    } else if (previous?.isOnline ?? false) {
      state = const OnlineState(offlineByServer: true);
    }
  }

  /// The server refused a location because it has the driver offline: the
  /// status on screen is stale, so read the profile again (once at a time).
  Future<void> _recheck() async {
    if (_rechecking) return;
    _rechecking = true;
    try {
      await ref.read(driverProfileProvider.notifier).refresh();
    } finally {
      _rechecking = false;
    }
  }

  /// Starts, retimes or stops the uploader to match the current status.
  void _syncUploader() {
    if (!ref.mounted) return;
    final signedIn = ref.read(currentUserProvider) != null;
    final profile = _profile;
    final online = signedIn && (state.target ?? profile?.isOnline ?? false);
    final uploader = ref.read(locationUploaderProvider);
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
  final profile = ref.watch(driverProfileProvider);
  // Loading after a sign-in, the old value is the last driver's.
  return !profile.isLoading && (profile.value?.isOnline ?? false);
});
