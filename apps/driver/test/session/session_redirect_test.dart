import 'package:core/core.dart';
import 'package:driver/src/data/models.dart';
import 'package:driver/src/session/session_state.dart';
import 'package:driver/src/shell/app_routes.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  const user = SessionUser(
    id: 12,
    name: 'Yousef Al-Dosari',
    phone: '+966500000005',
    roles: ['driver'],
  );
  const signedIn = SessionSignedIn(user: user);

  group('sessionRedirect', () {
    test('restoring always shows the splash', () {
      expect(sessionRedirect(const SessionRestoring(), AppRoutes.home), AppRoutes.splash);
      expect(sessionRedirect(const SessionRestoring(), AppRoutes.signIn), AppRoutes.splash);
      expect(sessionRedirect(const SessionRestoring(), AppRoutes.splash), isNull);
      expect(
        sessionRedirect(const SessionRestoring(failure: NetworkFailure()), AppRoutes.trip),
        AppRoutes.splash,
      );
    });

    test('signed out always shows sign-in', () {
      const out = SessionSignedOut();
      expect(sessionRedirect(out, AppRoutes.splash), AppRoutes.signIn);
      expect(sessionRedirect(out, AppRoutes.home), AppRoutes.signIn);
      expect(sessionRedirect(out, AppRoutes.offerPath(901)), AppRoutes.signIn);
      expect(sessionRedirect(out, AppRoutes.signIn), isNull);
    });

    test('signed in goes straight home from the entry points (no branch picker)', () {
      expect(sessionRedirect(signedIn, AppRoutes.splash), AppRoutes.home);
      expect(sessionRedirect(signedIn, AppRoutes.signIn), AppRoutes.home);
      expect(sessionRedirect(signedIn, '/'), AppRoutes.home);
    });

    test('signed in stays on app screens', () {
      for (final path in [
        AppRoutes.home,
        AppRoutes.trip,
        AppRoutes.earnings,
        AppRoutes.earningsShifts,
        AppRoutes.earningsCash,
        AppRoutes.settings,
        AppRoutes.offerPath(901),
      ]) {
        expect(sessionRedirect(signedIn, path), isNull, reason: path);
      }
    });

    test('a malformed offer link goes home', () {
      expect(sessionRedirect(signedIn, '/offer/abc'), AppRoutes.home);
      expect(sessionRedirect(signedIn, '/offer/0'), AppRoutes.home);
      expect(sessionRedirect(signedIn, '/offer'), AppRoutes.home);
    });
  });

  group('routes', () {
    test('offer paths round-trip', () {
      expect(AppRoutes.offerPath(901), '/offer/901');
      expect(offerIdFrom('/offer/901'), 901);
      expect(offerIdFrom('/trip'), isNull);
    });

    test('nested routes keep their destination selected', () {
      expect(destinationIndexFor(AppRoutes.home), 0);
      expect(destinationIndexFor(AppRoutes.earnings), 1);
      expect(destinationIndexFor(AppRoutes.earningsShifts), 1);
      expect(destinationIndexFor(AppRoutes.earningsCash), 1);
      expect(destinationIndexFor(AppRoutes.settings), 2);
      expect(destinationIndexFor('/elsewhere'), 0);
      expect(isUnderPath('/earningsX', AppRoutes.earnings), isFalse);
    });
  });
}
