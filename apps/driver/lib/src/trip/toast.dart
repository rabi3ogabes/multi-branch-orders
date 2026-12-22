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

/// Shows [message] in a floating snackbar, replacing the one on screen, for
/// [toastDuration]. It has no action button, so it times out also where the
/// phone's accessibility settings keep snackbars with one up: it never sits
/// over the swipe button.
void showToast(ScaffoldMessengerState? messenger, String message) {
  messenger
    ?..hideCurrentSnackBar()
    ..showSnackBar(
      SnackBar(
        content: Text(message),
        behavior: SnackBarBehavior.floating,
        duration: toastDuration,
      ),
    );
}
