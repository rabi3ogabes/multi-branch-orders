import 'package:flutter/material.dart';

/// Shows a short message. Captured before an `await` or a route change, it
/// stays valid after the widget that created it is gone.
typedef Notify = void Function(String message);

/// A floating snackbar sink bound to the nearest [ScaffoldMessenger].
Notify notifierFor(BuildContext context) {
  final messenger = ScaffoldMessenger.maybeOf(context);
  return (message) {
    messenger
      ?..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text(message), behavior: SnackBarBehavior.floating));
  };
}
