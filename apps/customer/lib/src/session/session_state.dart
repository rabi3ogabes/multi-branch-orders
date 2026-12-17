import 'package:flutter/foundation.dart';

import '../data/models.dart';

enum SessionStatus {
  /// App start: reading the stored token.
  restoring,

  /// Browsing as a guest. Checkout signs in inline.
  signedOut,

  /// A customer token is stored.
  signedIn,
}

/// Who is using the app. Guests can browse, build a cart and track a shared
/// link; orders, wallet and account need [signedIn].
@immutable
class SessionState {
  const SessionState({required this.status, this.user});

  const SessionState.restoring() : this(status: SessionStatus.restoring);

  const SessionState.signedOut() : this(status: SessionStatus.signedOut);

  final SessionStatus status;

  /// The customer, once known. May be null for a moment after a restore
  /// without a cached profile.
  final Me? user;

  bool get signedIn => status == SessionStatus.signedIn;

  bool get restoring => status == SessionStatus.restoring;
}
