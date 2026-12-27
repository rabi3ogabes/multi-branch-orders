import 'package:core/core.dart';
import 'package:flutter/foundation.dart';
import 'package:geolocator/geolocator.dart';

import '../data/models.dart';

/// Where GPS fixes come from. The app uses [GeolocatorLocationSource];
/// tests feed points through a fake.
///
/// Permission prompts are not part of this: the online toggle asks for them
/// (when in use, then "allow all the time") before tracking starts.
abstract interface class LocationSource {
  /// Fixes at roughly [interval] while listened to. Battery is left null
  /// (the uploader adds it). Errors (permission revoked, location services
  /// off) arrive on the stream.
  Stream<LocationPoint> watch({required Duration interval});

  /// One fix now, or null when location is unavailable.
  Future<LocationPoint?> current();
}

/// geolocator's position stream.
///
/// On Android it runs as a foreground service with an ongoing notification
/// ([notificationTitle], [notificationText]), so tracking continues with the
/// screen off or another app (Maps, Waze) in front. On iOS it uses
/// automotive navigation updates that don't pause on their own.
class GeolocatorLocationSource implements LocationSource {
  GeolocatorLocationSource({
    required this.notificationTitle,
    required this.notificationText,
  });

  /// Read when tracking starts, so the notification follows the UI language.
  final String Function() notificationTitle;
  final String Function() notificationText;

  @override
  Stream<LocationPoint> watch({required Duration interval}) =>
      Geolocator.getPositionStream(locationSettings: settingsFor(interval)).map(pointFromPosition);

  @override
  Future<LocationPoint?> current() async {
    try {
      final position = await Geolocator.getCurrentPosition(
        locationSettings: const LocationSettings(
          accuracy: LocationAccuracy.high,
          timeLimit: Duration(seconds: 15),
        ),
      );
      return pointFromPosition(position);
    } on Object catch (error) {
      debugPrint('Location: no current fix: $error');
      return null;
    }
  }

  /// Platform settings for a stream that delivers about one fix per [interval].
  LocationSettings settingsFor(Duration interval) {
    if (kIsWeb) return const LocationSettings(accuracy: LocationAccuracy.high);
    switch (defaultTargetPlatform) {
      case TargetPlatform.android:
        return AndroidSettings(
          accuracy: LocationAccuracy.high,
          intervalDuration: interval,
          foregroundNotificationConfig: ForegroundNotificationConfig(
            notificationTitle: notificationTitle(),
            notificationText: notificationText(),
            notificationChannelName: 'Live location',
            notificationIcon: const AndroidResource(name: NotificationLook.icon, defType: 'drawable'),
            color: NotificationLook.color,
            enableWakeLock: true,
            setOngoing: true,
          ),
        );
      case TargetPlatform.iOS:
      case TargetPlatform.macOS:
        return AppleSettings(
          accuracy: LocationAccuracy.high,
          activityType: ActivityType.automotiveNavigation,
          distanceFilter: 5,
          showBackgroundLocationIndicator: true,
        );
      case TargetPlatform.fuchsia:
      case TargetPlatform.linux:
      case TargetPlatform.windows:
        return const LocationSettings(accuracy: LocationAccuracy.high);
    }
  }
}

/// Converts a geolocator fix to the D3 point (speed in km/h; negative
/// "unknown" values dropped).
LocationPoint pointFromPosition(Position position) => LocationPoint(
  lat: position.latitude,
  lng: position.longitude,
  accuracy: position.accuracy > 0 ? position.accuracy : null,
  speed: position.speed >= 0 ? double.parse((position.speed * 3.6).toStringAsFixed(1)) : null,
  heading: position.heading >= 0 ? position.heading.round() % 360 : null,
  recordedAt: position.timestamp.toUtc(),
);
