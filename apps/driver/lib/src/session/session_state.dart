import 'package:core/core.dart';
import 'package:flutter/foundation.dart';

import '../data/models.dart';

/// Where the session is. The router redirects on every change.
@immutable
sealed class SessionState {
  const SessionState();
}

/// App start: reading the stored token and cached user. [failure] is set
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

/// Signed in as a driver. There is no branch to pick: home comes next.
final class SessionSignedIn extends SessionState {
  const SessionSignedIn({required this.user});

  final SessionUser user;
}
