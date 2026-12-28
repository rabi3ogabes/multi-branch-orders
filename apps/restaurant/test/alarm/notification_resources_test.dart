import 'dart:io';

import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart';
import 'package:flutter_local_notifications/flutter_local_notifications.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:restaurant/src/alarm/platform/alarm_notifications.dart';

const _res = 'android/app/src/main/res';

/// The resource (`raw/new_order`) is a file of the Android project, and on
/// the list of files the release build must not remove.
void _expectShipped(String resource) {
  final [folder, name] = resource.split('/');
  final files = Directory(
    '$_res/$folder',
  ).listSync().map((file) => file.uri.pathSegments.last.split('.').first);
  expect(files, contains(name), reason: '$_res/$folder has no $name');
  expect(File('$_res/raw/keep.xml').readAsStringSync(), contains('@$resource'));
}

/// Android refuses to show a notification whose sound or icon is not in the
/// app, so a missing file means a tablet that stays silent on a new order.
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

  void expectShippedLook() {
    final icon = argumentsOf('initialize')['defaultIcon'];
    final details = argumentsOf('show')['platformSpecifics']! as Map<Object?, Object?>;
    _expectShipped('drawable/$icon');
    _expectShipped('raw/${details['sound']}');
    expect(details['colorRed'], 0x8A);
  }

  test('the new-order alarm uses a sound and an icon the app ships', () async {
    await AlarmNotifications().showNewOrder(
      orderCode: 'BH7K2Q',
      title: 'New order',
      body: '3 items',
    );
    expectShippedLook();
  });

  test('a car at the window uses a sound and an icon the app ships', () async {
    await AlarmNotifications().showArrival(
      orderCode: 'BH7K2Q',
      title: 'Car at the window',
      body: 'White Land Cruiser',
    );
    expectShippedLook();
  });

  test('manager alerts get a channel that pops up, named in the app language', () async {
    final notifications = AlarmNotifications();
    // The board starts its keep-alive service while the first call still runs.
    await Future.wait([
      notifications.init(channelName: 'الطلبات', managerChannelName: 'تنبيهات المدير'),
      notifications.startKeepAlive(title: 'Lusail', body: 'Board is live'),
    ]);

    // Set up once: a second time would drop what a tapped notification does.
    expect(calls.where((call) => call.method == 'initialize'), hasLength(1));
    final channels = {
      for (final call in calls)
        if (call.method == 'createNotificationChannel')
          (call.arguments as Map<Object?, Object?>)['id']: call.arguments as Map<Object?, Object?>,
    };
    expect(channels.keys, ['new_orders', 'manager_alerts']);
    expect(channels['new_orders']!['name'], 'الطلبات');
    expect(channels['manager_alerts']!['name'], 'تنبيهات المدير');
    expect(channels['manager_alerts']!['importance'], Importance.high.value);
    // The build makes this the default channel of the pushes Android shows.
    expect(
      File('android-brand/channel.txt').readAsStringSync().trim(),
      AlarmNotifications.managerChannelId,
    );
  });

  // Android restarts a "sticky" service on its own after killing the app, and
  // the plugin crashes on that restart: the next order's push is then lost.
  test('a killed app is left for the next push to start, not restarted by Android', () async {
    await AlarmNotifications().startKeepAlive(title: 'Lusail', body: 'Board is live');
    expect(
      argumentsOf('startForegroundService')['startType'],
      AndroidServiceStartType.startNotSticky.index,
    );
  });
}
