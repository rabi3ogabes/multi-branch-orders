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

  /// Firebase can't be reached: asking for a token throws.
  bool unreachable = false;

  @override
  Future<bool> get permissionGranted async => allow && asked;

  @override
  Future<bool> requestPermission() async {
    asked = true;
    return allow;
  }

  @override
  Future<String?> token() async => unreachable ? throw Exception('SERVICE_NOT_AVAILABLE') : current;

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

  /// What the server answers to a sign-up; null for yes.
  AppFailure? trouble;

  @override
  Future<Result<Object?>> registerDevice({
    required String fcmToken,
    required String platform,
    String? appVersion,
  }) async {
    registered.add((fcmToken, platform));
    final failure = trouble;
    return failure == null ? const Success<Object?>(null) : Failure<Object?>(failure);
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
  var optIns = 0;

  WebPush push({_FakeTokenSource? other}) => WebPush(
    source: other ?? source,
    auth: auth,
    store: store,
    appVersion: '0.1.0',
    ready: () async {
      readyCalls++;
    },
    onOptedIn: () async {
      optIns++;
    },
  );

  setUp(() {
    source = _FakeTokenSource();
    auth = _FakeAuthApi();
    store = InMemoryKeyValueStore();
    readyCalls = 0;
    optIns = 0;
  });

  tearDown(() => source.close());

  test('a phone registers its token as android once the customer says yes', () async {
    final phone = push();

    expect(phone.onPhone, isTrue);
    expect(await phone.optIn(), PushOptIn.on);
    expect(source.asked, isTrue);
    expect(auth.registered, [('token-1', 'android')]);
    expect(readyCalls, greaterThan(0), reason: 'waits for Firebase to start first');
    expect(optIns, 1, reason: 'the account hears about it');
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
    expect(await phone.optIn(), PushOptIn.blocked);
    await phone.resume();

    expect(off.asked, isFalse);
    expect(auth.registered, isEmpty);
    await off.close();
  });

  test('a refusal registers nothing', () async {
    final refused = _FakeTokenSource(allow: false);

    expect(await push(other: refused).optIn(), PushOptIn.blocked);
    expect(auth.registered, isEmpty);
    await refused.close();
  });

  test('a browser still registers as web', () async {
    final browser = _FakeTokenSource(platform: 'web');
    final web = push(other: browser);

    expect(web.onPhone, isFalse);
    expect(await web.optIn(), PushOptIn.on);
    expect(auth.registered, [('token-1', 'web')]);
    await browser.close();
  });

  // testWidgets for its clock: pump() moves the waits along.

  testWidgets('without a signal it says soon, and signs up when it is back', (tester) async {
    auth.trouble = const NetworkFailure();
    final phone = push();

    expect(await phone.optIn(), PushOptIn.soon);
    expect(auth.registered, hasLength(1));
    expect(optIns, 0);

    auth.trouble = null;
    await tester.pump(const Duration(seconds: 5));
    expect(auth.registered, hasLength(2));
    expect(optIns, 1);

    await tester.pump(const Duration(hours: 1));
    expect(auth.registered, hasLength(2), reason: 'it worked, so it stops');
    phone.dispose();
  });

  testWidgets('an app that starts without a signal keeps trying', (tester) async {
    source
      ..asked = true
      ..unreachable = true;
    final phone = push();
    await phone.resume();
    expect(auth.registered, isEmpty);

    source.unreachable = false;
    await tester.pump(const Duration(seconds: 5));
    expect(auth.registered, [('token-1', 'android')]);
    expect(optIns, 0, reason: 'the customer said yes earlier');
    phone.dispose();
  });

  testWidgets('signing up twice at once leaves one sign-up', (tester) async {
    source.asked = true;
    auth.trouble = const NetworkFailure();
    final phone = push();
    await Future.wait([phone.resume(), phone.optIn()]);
    final before = auth.registered.length;

    auth.trouble = null;
    await tester.pump(const Duration(hours: 1));
    expect(auth.registered, hasLength(before + 1));
    phone.dispose();
  });

  testWidgets('sign-out stops the trying', (tester) async {
    auth.trouble = const ServerFailure(503);
    final phone = push();
    await phone.optIn();
    // Not awaited: letting go of the token stream ends outside the test's clock.
    unawaited(phone.forget());
    auth.trouble = null;

    await tester.pump(const Duration(hours: 1));
    expect(auth.registered, hasLength(1));
  });

  test('a browser with its push service off is told where to allow it', () async {
    final browser = _FakeTokenSource(platform: 'web')..unreachable = true;
    final web = push(other: browser);

    expect(await web.optIn(), PushOptIn.blocked);
    web.dispose();
    await browser.close();
  });
}
