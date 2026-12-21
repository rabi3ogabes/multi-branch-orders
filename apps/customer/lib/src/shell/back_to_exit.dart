import 'dart:async';

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:go_router/go_router.dart';

import 'app_routes.dart';

/// Where Android's back button goes when the screen has nothing of its own
/// to close: an order (its page or its tracking) goes to the orders list,
/// any other screen to home. Null on home itself, where back would leave
/// the app.
String? backFallback(String location) {
  if (location == AppRoutes.foodCourt) return null;
  if (location.startsWith('/t/') || location.startsWith('${AppRoutes.orders}/')) {
    return AppRoutes.orders;
  }
  return AppRoutes.foodCourt;
}

/// Keeps Android's back button from closing the app by accident.
///
/// Back on a screen with nothing to close goes to [backFallback]; on home
/// the first press says "Press back again to exit" and only a second press
/// within [window] leaves the app. Screens that can close something (an
/// order opened from the list, a sheet) still do so first.
///
/// The web keeps the browser's own back.
class BackToExit extends StatefulWidget {
  const BackToExit({
    super.key,
    required this.location,
    required this.child,
    this.screenHidden = false,
  });

  /// The current path, e.g. `/t/A1B2C3`.
  final String location;
  final Widget child;

  /// True while the screen is swapped for something else (a guest's sign-in
  /// prompt). Its navigator is then out of the tree and the router cannot
  /// handle back at all, so this widget takes back first.
  final bool screenHidden;

  /// How long the second press has.
  static const window = Duration(seconds: 2);

  /// Leaves the app. Tests replace it.
  @visibleForTesting
  static Future<void> Function() exitApp = SystemNavigator.pop;

  @override
  State<BackToExit> createState() => _BackToExitState();
}

class _BackToExitState extends State<BackToExit> {
  Timer? _armed;

  @override
  void dispose() {
    _armed?.cancel();
    super.dispose();
  }

  void _onBack(bool didPop, Object? result) {
    if (didPop) return;
    _goBack();
  }

  /// Back while the screen is hidden: an open dialog or sheet still closes
  /// first, then back goes on as anywhere else.
  Future<bool> _onBackWhileHidden() async {
    final root = Navigator.maybeOf(context, rootNavigator: true);
    if (root != null && root.canPop()) {
      await root.maybePop();
      return true;
    }
    if (mounted) _goBack();
    return true;
  }

  void _goBack() {
    final fallback = backFallback(widget.location);
    if (fallback != null) {
      _disarm();
      context.go(fallback);
      return;
    }

    if (_armed != null) {
      _disarm();
      ScaffoldMessenger.maybeOf(context)?.hideCurrentSnackBar();
      unawaited(BackToExit.exitApp());
      return;
    }

    _armed = Timer(BackToExit.window, _disarm);
    ScaffoldMessenger.maybeOf(context)
      ?..hideCurrentSnackBar()
      ..showSnackBar(
        SnackBar(
          content: Text('customer.shell.back_again'.tr()),
          behavior: SnackBarBehavior.floating,
          duration: BackToExit.window,
        ),
      );
  }

  void _disarm() {
    _armed?.cancel();
    _armed = null;
  }

  @override
  Widget build(BuildContext context) {
    final scope = PopScope<Object?>(
      canPop: kIsWeb,
      onPopInvokedWithResult: _onBack,
      child: widget.child,
    );
    // Without a router (a screen shown on its own) there is no back to take.
    if (kIsWeb || !widget.screenHidden || Router.maybeOf(context) == null) return scope;
    return BackButtonListener(onBackButtonPressed: _onBackWhileHidden, child: scope);
  }
}
