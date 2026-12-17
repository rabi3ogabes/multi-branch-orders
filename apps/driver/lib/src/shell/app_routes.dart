import 'package:flutter/material.dart';

import '../session/session_state.dart';

/// Every route path.
abstract final class AppRoutes {
  static const splash = '/splash';
  static const signIn = '/sign-in';

  // Inside the home shell (bottom navigation).
  static const home = '/home';
  static const earnings = '/earnings';
  static const earningsShifts = '/earnings/shifts';
  static const earningsCash = '/earnings/cash';
  static const settings = '/settings';

  // Full screen, over the shell.
  /// Route pattern; navigate with [offerPath].
  static const offer = '/offer/:id';
  static const trip = '/trip';

  /// `/offer/901`.
  static String offerPath(int offerId) => '/offer/$offerId';
}

/// One entry of the home shell's bottom navigation.
@immutable
class ShellDestination {
  const ShellDestination({
    required this.path,
    required this.icon,
    required this.selectedIcon,
    required this.labelKey,
  });

  /// Top-level route this destination opens; nested routes keep it selected.
  final String path;
  final IconData icon;
  final IconData selectedIcon;

  /// Translation key for the label.
  final String labelKey;
}

/// The shell's destinations, in display order.
const shellDestinations = <ShellDestination>[
  ShellDestination(
    path: AppRoutes.home,
    icon: Icons.two_wheeler_outlined,
    selectedIcon: Icons.two_wheeler_rounded,
    labelKey: 'driver.nav.home',
  ),
  ShellDestination(
    path: AppRoutes.earnings,
    icon: Icons.account_balance_wallet_outlined,
    selectedIcon: Icons.account_balance_wallet_rounded,
    labelKey: 'driver.nav.earnings',
  ),
  ShellDestination(
    path: AppRoutes.settings,
    icon: Icons.settings_outlined,
    selectedIcon: Icons.settings_rounded,
    labelKey: 'driver.nav.settings',
  ),
];

/// Index of the destination that owns [location], or 0.
int destinationIndexFor(String location) {
  final index = shellDestinations.indexWhere((d) => isUnderPath(location, d.path));
  return index < 0 ? 0 : index;
}

/// True for [root] itself and anything nested below it.
bool isUnderPath(String location, String root) =>
    location == root || location.startsWith('$root/');

/// The offer id in `/offer/{id}`, or null for any other location.
int? offerIdFrom(String location) {
  const prefix = '/offer/';
  if (!location.startsWith(prefix)) return null;
  final id = int.tryParse(location.substring(prefix.length));
  return id == null || id <= 0 ? null : id;
}

/// Where the router must go for [session] when the user is at [location];
/// null to stay. Pure, so it is unit-tested without a widget tree.
String? sessionRedirect(SessionState session, String location) {
  switch (session) {
    case SessionRestoring():
      return location == AppRoutes.splash ? null : AppRoutes.splash;
    case SessionSignedOut():
      return location == AppRoutes.signIn ? null : AppRoutes.signIn;
    case SessionSignedIn():
      const entryPoints = {'/', '', AppRoutes.splash, AppRoutes.signIn};
      if (entryPoints.contains(location)) return AppRoutes.home;
      // A malformed offer link goes home instead of a broken screen.
      if (isUnderPath(location, '/offer') && offerIdFrom(location) == null) {
        return AppRoutes.home;
      }
      return null;
  }
}
