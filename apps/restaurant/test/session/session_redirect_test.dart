import 'package:flutter_test/flutter_test.dart';
import 'package:restaurant/src/data/models.dart';
import 'package:restaurant/src/session/session_state.dart';
import 'package:restaurant/src/shell/app_routes.dart';

const _user = SessionUser(id: 1, name: 'Huda', phone: '+966500000001');
const _brand = BranchBrand(id: 1, name: 'Burger House', primaryColor: '#C8102E');

StaffBranch _branch(int id, {StaffRole role = StaffRole.branchStaff}) => StaffBranch(
  id: id,
  name: 'Branch $id',
  brand: _brand,
  status: BranchStatus.open,
  role: role,
);

SessionSignedIn _signedIn({StaffRole role = StaffRole.branchStaff}) {
  final branch = _branch(3, role: role);
  return SessionSignedIn(user: _user, branch: branch, branches: [branch]);
}

void main() {
  group('resolveSession', () {
    test('a single branch is chosen automatically', () {
      final state = resolveSession(_user, [_branch(3)], null);
      expect(state, isA<SessionSignedIn>());
      expect((state as SessionSignedIn).branch.id, 3);
      expect(state.canSwitchBranch, isFalse);
    });

    test('the remembered branch is reused', () {
      final state = resolveSession(_user, [_branch(3), _branch(7)], 7);
      expect((state as SessionSignedIn).branch.id, 7);
      expect(state.canSwitchBranch, isTrue);
    });

    test('several branches and nothing remembered shows the picker', () {
      expect(resolveSession(_user, [_branch(3), _branch(7)], null), isA<SessionChoosingBranch>());
    });

    test('a remembered branch the user lost access to shows the picker', () {
      expect(resolveSession(_user, [_branch(3), _branch(7)], 99), isA<SessionChoosingBranch>());
    });

    test('no branches shows the picker (which explains it)', () {
      expect(resolveSession(_user, const [], 3), isA<SessionChoosingBranch>());
    });
  });

  group('sessionRedirect', () {
    test('restoring holds everything on the splash', () {
      expect(sessionRedirect(const SessionRestoring(), AppRoutes.board), AppRoutes.splash);
      expect(sessionRedirect(const SessionRestoring(), AppRoutes.splash), isNull);
    });

    test('signed out goes to sign-in', () {
      expect(sessionRedirect(const SessionSignedOut(), AppRoutes.board), AppRoutes.signIn);
      expect(sessionRedirect(const SessionSignedOut(), AppRoutes.splash), AppRoutes.signIn);
      expect(sessionRedirect(const SessionSignedOut(), AppRoutes.signIn), isNull);
    });

    test('choosing a branch stays on the picker', () {
      final state = SessionChoosingBranch(user: _user, branches: [_branch(3), _branch(7)]);
      expect(sessionRedirect(state, AppRoutes.board), AppRoutes.branches);
      expect(sessionRedirect(state, AppRoutes.branches), isNull);
    });

    test('signed in leaves the entry screens for the board', () {
      for (final entry in [AppRoutes.splash, AppRoutes.signIn, AppRoutes.branches, '/']) {
        expect(sessionRedirect(_signedIn(), entry), AppRoutes.board, reason: entry);
      }
      expect(sessionRedirect(_signedIn(), AppRoutes.stock), isNull);
      expect(sessionRedirect(_signedIn(), AppRoutes.printer), isNull);
    });

    test('only managers reach the manager area', () {
      expect(sessionRedirect(_signedIn(), AppRoutes.manager), AppRoutes.board);
      expect(sessionRedirect(_signedIn(), '${AppRoutes.manager}/history'), AppRoutes.board);
      expect(sessionRedirect(_signedIn(role: StaffRole.branchManager), AppRoutes.manager), isNull);
    });
  });

  group('destinations', () {
    test('staff see three tabs, managers four', () {
      expect(visibleDestinations(isManager: false).map((d) => d.path), [
        AppRoutes.board,
        AppRoutes.stock,
        AppRoutes.settings,
      ]);
      expect(visibleDestinations(isManager: true), hasLength(4));
    });

    test('nested locations select their tab', () {
      final tabs = visibleDestinations(isManager: true);
      expect(destinationIndexFor(tabs, AppRoutes.printer), tabs.indexWhere((d) => d.path == AppRoutes.settings));
      expect(destinationIndexFor(tabs, AppRoutes.board), 0);
    });
  });
}
