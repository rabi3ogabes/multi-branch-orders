import 'package:core/core.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

final _newer = AppRelease(version: '1.0.95', url: Uri.https('example.test', '/app.apk'));

/// Gives each answer in turn; the last one repeats.
class _Api implements AppReleaseApi {
  _Api(this.answers);

  List<Result<AppRelease?>> answers;
  final List<String> asked = [];

  @override
  Future<Result<AppRelease?>> forApp(String app) async {
    final answer = answers[asked.length < answers.length ? asked.length : answers.length - 1];
    asked.add(app);
    return answer;
  }
}

void main() {
  test('compares versions by number, not by letter', () {
    expect(isOlderVersion('1.0.94', '1.0.95'), isTrue);
    expect(isOlderVersion('1.0.9', '1.0.10'), isTrue);
    expect(isOlderVersion('1.0.99', '1.1.0'), isTrue);
    expect(isOlderVersion('1.0', '1.0.1'), isTrue);
    expect(isOlderVersion('0.1.0', '1.0.94'), isTrue);

    expect(isOlderVersion('1.0.95', '1.0.95'), isFalse);
    expect(isOlderVersion('1.0.100', '1.0.95'), isFalse);
    expect(isOlderVersion('2.0.0', '1.9.9'), isFalse);
    expect(isOlderVersion('1.0.1', '1.0'), isFalse);
  });

  test('a build without a release number is never told to update', () {
    expect(isOlderVersion('dev', '1.0.95'), isFalse);
    expect(isOlderVersion('web-12', '1.0.95'), isFalse);
    expect(isOlderVersion('1.0.94', ''), isFalse);
  });

  test('reads the release, and only a secure download', () {
    Object? body(Object? url) => <String, Object?>{
      'data': <String, Object?>{'version': '1.0.95', 'url': url},
    };

    final release = AppRelease.fromJson(body('https://example.test/app.apk'));
    expect(release?.version, '1.0.95');
    expect(release?.url, Uri.parse('https://example.test/app.apk'));

    expect(AppRelease.fromJson(body('http://example.test/app.apk')), isNull);
    expect(AppRelease.fromJson(body(null)), isNull);
    expect(AppRelease.fromJson(const <String, Object?>{'data': null}), isNull);
    expect(AppRelease.fromJson('<html>'), isNull);
  });

  group('the offer', () {
    late _Api api;

    ProviderContainer containerFor(String version, {bool supported = true}) {
      final container = ProviderContainer(
        overrides: [
          appIdentityProvider.overrideWithValue(AppIdentity(name: 'restaurant', version: version)),
          appReleaseApiProvider.overrideWithValue(api),
          appUpdateSupportedProvider.overrideWithValue(supported),
        ],
      );
      container.listen<AppRelease?>(appUpdateProvider, (previous, next) {});
      return container;
    }

    setUp(() => api = _Api([Success(_newer)]));

    // testWidgets for its clock: pump() moves the waits along. Each container
    // is disposed in the test, so no timer is left when it ends.

    testWidgets('shows on a phone with an older version', (tester) async {
      final container = containerFor('1.0.94');
      expect(container.read(appUpdateProvider), isNull);

      await tester.pump();
      expect(container.read(appUpdateProvider)?.version, '1.0.95');
      expect(api.asked, ['restaurant']);
      container.dispose();
    });

    testWidgets('stays away on the newest version', (tester) async {
      final container = containerFor('1.0.95');
      await tester.pump();
      expect(api.asked, hasLength(1));
      expect(container.read(appUpdateProvider), isNull);
      container.dispose();
    });

    testWidgets('comes up by itself on a tablet that is never restarted', (tester) async {
      api.answers = [const Success(null), Success(_newer)];
      final container = containerFor('1.0.94');
      await tester.pump();
      expect(container.read(appUpdateProvider), isNull);

      await tester.pump(AppUpdateController.every);
      expect(container.read(appUpdateProvider)?.version, '1.0.95');
      container.dispose();
    });

    testWidgets('looks again soon after a start without a signal', (tester) async {
      api.answers = [const Failure(NetworkFailure()), Success(_newer)];
      final container = containerFor('1.0.94');
      await tester.pump();
      expect(container.read(appUpdateProvider), isNull);

      await tester.pump(AppUpdateController.afterFailure);
      expect(container.read(appUpdateProvider)?.version, '1.0.95');
      container.dispose();
    });

    testWidgets('a lost signal does not take the offer away', (tester) async {
      api.answers = [Success(_newer), const Failure(NetworkFailure())];
      final container = containerFor('1.0.94');
      await tester.pump();
      await tester.pump(AppUpdateController.every);
      expect(api.asked, hasLength(2));
      expect(container.read(appUpdateProvider)?.version, '1.0.95');
      container.dispose();
    });

    testWidgets('"Later" puts it away for half a day', (tester) async {
      final container = containerFor('1.0.94');
      await tester.pump();
      container.read(appUpdateProvider.notifier).later();
      expect(container.read(appUpdateProvider), isNull);

      await tester.pump(AppUpdateController.snooze - const Duration(minutes: 1));
      expect(container.read(appUpdateProvider), isNull);
      expect(api.asked, hasLength(1));

      await tester.pump(const Duration(minutes: 1));
      expect(container.read(appUpdateProvider)?.version, '1.0.95');
      container.dispose();
    });

    testWidgets('never asks where the app is not installed from a download', (tester) async {
      final container = containerFor('1.0.94', supported: false);
      await tester.pump(AppUpdateController.every);
      expect(api.asked, isEmpty);
      container.dispose();
    });
  });
}
