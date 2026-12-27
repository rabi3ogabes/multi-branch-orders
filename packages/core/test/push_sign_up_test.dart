import 'dart:async';

import 'package:core/core.dart';
import 'package:flutter_test/flutter_test.dart';

/// Firebase and the server, as the test wants them to behave.
class _World {
  /// What each request for a token gives, in order; the last one repeats.
  List<Object?> tokens = ['token-1'];

  /// What the server answers, in order; the last one repeats.
  List<Result<void>> answers = [const Success(null)];

  int asked = 0;
  final List<String> sent = [];

  /// Holds the server's answers back while set.
  Completer<void>? hold;

  Future<String?> getToken() async {
    final token = tokens[asked < tokens.length ? asked : tokens.length - 1];
    asked++;
    if (token is Exception) throw token;
    return token as String?;
  }

  Future<Result<void>> register(String token) async {
    final answer = answers[sent.length < answers.length ? sent.length : answers.length - 1];
    sent.add(token);
    await hold?.future;
    return answer;
  }

  PushSignUp signUp() => PushSignUp(getToken: getToken, register: register);
}

void main() {
  late _World world;

  setUp(() => world = _World());

  // testWidgets for its clock: pump() moves the waits along.

  testWidgets('sends the token once when all is well', (tester) async {
    final signUp = world.signUp();
    unawaited(signUp.start());
    await tester.pump();
    await tester.pump(const Duration(hours: 1));

    expect(world.sent, ['token-1']);
  });

  testWidgets('an app that starts without a signal signs up when it is back', (tester) async {
    world.answers = [
      const Failure(NetworkFailure()),
      const Failure(TimeoutFailure()),
      const Success(null),
    ];
    final signUp = world.signUp();
    unawaited(signUp.start());
    await tester.pump();
    expect(world.sent, hasLength(1));

    await tester.pump(const Duration(seconds: 5));
    expect(world.sent, hasLength(2));

    await tester.pump(const Duration(seconds: 15));
    expect(world.sent, hasLength(3));

    await tester.pump(const Duration(hours: 1));
    expect(world.sent, hasLength(3), reason: 'it worked, so it stops');
  });

  testWidgets('keeps asking Firebase for a token it could not get', (tester) async {
    world.tokens = [Exception('SERVICE_NOT_AVAILABLE'), null, 'token-1'];
    final signUp = world.signUp();
    unawaited(signUp.start());
    await tester.pump();
    expect(world.sent, isEmpty);

    await tester.pump(const Duration(seconds: 5));
    await tester.pump(const Duration(seconds: 15));
    expect(world.sent, ['token-1']);
  });

  testWidgets('a server in trouble is tried once a minute, for as long as it takes', (
    tester,
  ) async {
    world.answers = [const Failure(ServerFailure(500))];
    final signUp = world.signUp();
    unawaited(signUp.start());
    await tester.pump();
    for (final wait in PushSignUp.defaultWaits) {
      await tester.pump(wait);
    }
    final before = world.sent.length;
    expect(before, 5);

    for (var minute = 0; minute < 10; minute++) {
      await tester.pump(const Duration(minutes: 1));
    }
    expect(world.sent, hasLength(before + 10));

    world.answers = [const Success(null)];
    await tester.pump(const Duration(minutes: 1));
    await tester.pump(const Duration(hours: 1));
    expect(world.sent, hasLength(before + 11));
  });

  testWidgets('a refusal is not asked again', (tester) async {
    for (final refusal in const [
      UnauthorizedFailure(),
      ForbiddenFailure(),
      ValidationFailure(),
    ]) {
      world = _World()..answers = [Failure(refusal)];
      final signUp = world.signUp();
      unawaited(signUp.start());
      await tester.pump();
      await tester.pump(const Duration(hours: 1));
      expect(world.sent, hasLength(1), reason: '$refusal');
    }
  });

  testWidgets('a new token goes to the server, the same one does not', (tester) async {
    final signUp = world.signUp();
    unawaited(signUp.start());
    await tester.pump();

    unawaited(signUp.tokenChanged('token-1'));
    await tester.pump();
    expect(world.sent, ['token-1']);

    unawaited(signUp.tokenChanged('token-2'));
    await tester.pump();
    expect(world.sent, ['token-1', 'token-2']);
  });

  testWidgets('a token replaced while the old one is on its way wins', (tester) async {
    world
      ..hold = Completer<void>()
      ..answers = [const Failure(NetworkFailure()), const Success(null)];
    final signUp = world.signUp();
    unawaited(signUp.start());
    await tester.pump();
    unawaited(signUp.tokenChanged('token-2'));
    await tester.pump();
    expect(world.sent, ['token-1', 'token-2']);

    // The old token's failure comes in late: nothing more to do.
    world.hold!.complete();
    await tester.pump();
    await tester.pump(const Duration(hours: 1));
    expect(world.sent, ['token-1', 'token-2']);
  });

  testWidgets('nothing is sent after sign-out', (tester) async {
    world.answers = [const Failure(NetworkFailure())];
    final signUp = world.signUp();
    unawaited(signUp.start());
    await tester.pump();
    signUp.stop();

    await tester.pump(const Duration(hours: 1));
    unawaited(signUp.tokenChanged('token-2'));
    unawaited(signUp.start());
    await tester.pump();
    expect(world.sent, ['token-1']);
  });

  test('a build made without a version says so', () {
    expect(const AppIdentity(name: 'driver').version, 'dev');
  });
}
