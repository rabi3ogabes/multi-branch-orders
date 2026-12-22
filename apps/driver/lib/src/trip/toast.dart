import 'dart:async';

import 'package:flutter/material.dart';

/// Shows a short message. Captured before an `await` or a route change, it
/// stays valid after the widget that created it is gone.
typedef Notify = void Function(String message);

/// How long a message stays on screen.
const toastDuration = Duration(seconds: 5);

/// A floating snackbar sink bound to the nearest [ScaffoldMessenger].
Notify notifierFor(BuildContext context) {
  final messenger = ScaffoldMessenger.maybeOf(context);
  return (message) => showToast(messenger, message);
}

/// Shows [message] in a floating snackbar, replacing the one on screen, and
/// takes it down after [toastDuration]. It is also taken down where the
/// phone's accessibility settings keep snackbars up until dismissed, so it
/// never sits over the swipe button.
void showToast(ScaffoldMessengerState? messenger, String message) {
  if (messenger == null) return;
  messenger.hideCurrentSnackBar();
  final bar = messenger.showSnackBar(
    SnackBar(
      content: Text(message),
      behavior: SnackBarBehavior.floating,
      duration: toastDuration,
    ),
  );
  var open = true;
  unawaited(bar.closed.then((_) => open = false));
  Timer(toastDuration, () {
    // A newer message replaced it: leave that one alone.
    if (open) bar.close();
  });
}
