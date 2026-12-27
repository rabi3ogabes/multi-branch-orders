import 'dart:io';

import 'package:driver/src/location/location_service.dart';
import 'package:driver/src/session/background_push.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart';
import 'package:flutter_local_notifications/flutter_local_notifications.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:geolocator/geolocator.dart';

const _res = 'android/app/src/main/res';

/// The resource (`raw/offer`) is a file of the Android project, and on the
/// list of files the release build must not remove.
void _expectShipped(String resource) {
  final [folder, name] = resource.split('/');
  final files = Directory(
    '$_res/$folder',
  ).listSync().map((file) => file.uri.pathSegments.last.split('.').first);
  expect(files, contains(name), reason: '$_res/$folder has no $name');
  expect(File('$_res/raw/keep.xml').readAsStringSync(), contains('@$resource'));
}

/// Android refuses to show a notification whose sound or icon is not in the
/// app, so a missing file means a driver never hears about the offer.
void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  AndroidFlutterLocalNotificationsPlugin.registerWith();
  const channel = MethodChannel('dexterous.com/flutter/local_notifications');
  final calls = <MethodCall>[];

  setUp(() {
    debugDefaultTargetPlatformOverride = TargetPlatform.android;
    calls.clear();
    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger.setMockMethodCallHandler(
      channel,
      (call) async {
        calls.add(call);
        return call.method == 'initialize' ? true : null;
      },
    );
  });

  tearDown(() => debugDefaultTargetPlatformOverride = null);

  Map<Object?, Object?> argumentsOf(String method) =>
      calls.singleWhere((call) => call.method == method).arguments as Map<Object?, Object?>;

  test('a delivery offer uses a sound and an icon the app ships', () async {
    await OfferPushNotification.show({
      'type': 'driver.offer',
      'offer_id': '7',
      'title': 'New delivery',
      'body': 'Al Bidaa, 2.1 km',
    });

    final icon = argumentsOf('initialize')['defaultIcon'];
    final details = argumentsOf('show')['platformSpecifics']! as Map<Object?, Object?>;
    _expectShipped('drawable/$icon');
    _expectShipped('raw/${details['sound']}');
    expect(details['colorRed'], 0x8A);
  });

  test('the live location notice uses an icon the app ships', () {
    final settings =
        GeolocatorLocationSource(
              notificationTitle: () => 'Online',
              notificationText: () => 'Sharing your location',
            ).settingsFor(const Duration(seconds: 10))
            as AndroidSettings;

    final icon = settings.foregroundNotificationConfig!.notificationIcon;
    expect(icon.defType, 'drawable');
    _expectShipped('drawable/${icon.name}');
  });
}
