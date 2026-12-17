import 'package:core/core.dart';
import 'package:flutter/foundation.dart';

import '../data/models.dart';

/// Where the session is. The router redirects on every change.
@immutable
sealed class SessionState {
  const SessionState();
}

/// App start: reading the stored token and cached session. [failure] is set
/// when nothing is cached and the server can't be reached; the splash
/// screen then offers a retry.
final class SessionRestoring extends SessionState {
  const SessionRestoring({this.failure});

  final AppFailure? failure;
}

/// No token: show sign-in.
final class SessionSignedOut extends SessionState {
  const SessionSignedOut();
}

/// Signed in, but no branch chosen yet (works at several, none remembered,
/// or the user asked to switch). [branches] may be empty: the picker then
/// explains that the account isn't assigned to a branch.
final class SessionChoosingBranch extends SessionState {
  const SessionChoosingBranch({required this.user, required this.branches});

  final SessionUser user;
  final List<StaffBranch> branches;
}

/// Ready to work at [branch].
final class SessionSignedIn extends SessionState {
  const SessionSignedIn({required this.user, required this.branch, required this.branches});

  final SessionUser user;
  final StaffBranch branch;

  /// Every branch the user works at (for "switch branch").
  final List<StaffBranch> branches;

  bool get canSwitchBranch => branches.length > 1;
}

/// Picks the next state once the user and their branches are known:
/// a single branch is chosen automatically, then the remembered one,
/// otherwise the picker is shown.
SessionState resolveSession(SessionUser user, List<StaffBranch> branches, int? rememberedId) {
  if (branches.length == 1) {
    return SessionSignedIn(user: user, branch: branches.single, branches: branches);
  }
  for (final branch in branches) {
    if (branch.id == rememberedId) {
      return SessionSignedIn(user: user, branch: branch, branches: branches);
    }
  }
  return SessionChoosingBranch(user: user, branches: branches);
}
