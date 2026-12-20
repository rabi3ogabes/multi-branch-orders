import 'dart:async';

import 'package:core/core.dart';
import 'package:customer/src/data/auth_api.dart';
import 'package:customer/src/data/key_value_store.dart';
import 'package:customer/src/push/web_push.dart';
import 'package:flutter_test/flutter_test.dart';

/// A phone (or browser) whose permission and tokens the test controls.
class _FakeTokenSource implements PushTokenSource {
  _FakeTokenSource({this.platform = 'android', this.available = true, this.allow = true});

  @override
  final String platform;

  @override
  final bool available;

  final bool allow;
  String current = 'token-1';
  bool asked = false;
  bool deleted = false;
  final rotations = StreamController<String>.broadcast();

  @override
  Future<bool> get permissionGranted async => allow && asked;

  @override
  Future<bool> requestPermission() async {
    asked = true;
    return allow;
  }

  @override
  Future<String?> token() async => current;

  @override
  Stream<String> get tokenRefresh => rotations.stream;

  @override
  Future<void> deleteToken() async {
    deleted = true;
  }

  Future<void> close() => rotations.close();
}

/// Records what the app tells `POST /devices` and `DELETE /devices`.
class _FakeAuthApi implements AuthApi {
  final registered = <(String, String)>[];
  final removed = <String>[];

  @override
  Future<Result<Object?>> registerDevice({
    required String fcmToken,
    required String platform,
    String? appVersion,
  }) async {
    registered.add((fcmToken, platform));
    return const Success<Object?>(null);
  }

  @override
  Future<Result<Object?>> unregisterDevice(String fcmToken) async {
    removed.add(fcmToken);
    return const Success<Object?>(null);
  }

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

void main() {
  late _FakeTokenSource source;
  late _FakeAuthApi auth;
  late InMemoryKeyValueStore store;
  var readyCalls = 0;

  WebPush push({_FakeTokenSource? other}) => WebPush(
    source: other ?? source,
    auth: auth,
    store: store,
    appVersion: '0.1.0',
    ready: () async {
      readyCalls++;
    },
  );

  setUp(() {
    source = _FakeTokenSource();
    auth = _FakeAuthApi();
    store = InMemoryKeyValueStore();
    readyCalls = 0;
  });

  tearDown(() => source.close());

  test('a phone registers its token as android once the customer says yes', () async {
    final phone = push();

    expect(phone.onPhone, isTrue);
    expect(await phone.optIn(), isTrue);
    expect(source.asked, isTrue);
    expect(auth.registered, [('token-1', 'android')]);
    expect(readyCalls, greaterThan(0), reason: 'waits for Firebase to start first');
  });

  test('a rotated token is registered again', () async {
    final phone = push();
    await phone.optIn();

    source.rotations.add('token-2');
    await pumpEventQueue();

    expect(auth.registered, [('token-1', 'android'), ('token-2', 'android')]);
  });

  test('sign-out removes the token and stops following rotations', () async {
    final phone = push();
    await phone.optIn();

    await phone.forget();
    source.rotations.add('token-3');
    await pumpEventQueue();

    expect(auth.removed, ['token-1']);
    expect(source.deleted, isTrue);
    expect(auth.registered, [('token-1', 'android')]);
  });

  test('forgetting before any registration does nothing', () async {
    await push().forget();

    expect(auth.removed, isEmpty);
    expect(source.deleted, isFalse);
  });

  test('stays off cleanly while Firebase is not set up', () async {
    final off = _FakeTokenSource(available: false);
    final phone = push(other: off);

    expect(phone.supported, isFalse);
    expect(await phone.shouldOffer(), isFalse);
    expect(await phone.optIn(), isFalse);
    await phone.resume();

    expect(off.asked, isFalse);
    expect(auth.registered, isEmpty);
    await off.close();
  });

  test('a refusal registers nothing', () async {
    final refused = _FakeTokenSource(allow: false);

    expect(await push(other: refused).optIn(), isFalse);
    expect(auth.registered, isEmpty);
    await refused.close();
  });

  test('a browser still registers as web', () async {
    final browser = _FakeTokenSource(platform: 'web');
    final web = push(other: browser);

    expect(web.onPhone, isFalse);
    expect(await web.optIn(), isTrue);
    expect(auth.registered, [('token-1', 'web')]);
    await browser.close();
  });
}
