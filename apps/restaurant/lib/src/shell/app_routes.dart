import 'package:flutter/material.dart';

import '../session/session_state.dart';

/// Every route path. Feature screens add theirs here.
abstract final class AppRoutes {
  static const splash = '/splash';
  static const signIn = '/sign-in';
  static const branches = '/branches';

  // Inside the home shell (navigation rail / bottom bar).
  static const board = '/board';
  static const stock = '/stock';
  static const manager = '/manager';
  static const settings = '/settings';
  static const printer = '/settings/printer';
}

/// One entry of the home shell's navigation rail / bottom bar.
@immutable
class ShellDestination {
  const ShellDestination({
    required this.path,
    required this.icon,
    required this.selectedIcon,
    required this.labelKey,
    this.managerOnly = false,
  });

  /// Top-level route this destination opens; nested routes keep it selected.
  final String path;
  final IconData icon;
  final IconData selectedIcon;

  /// Translation key for the label.
  final String labelKey;

  /// Hidden (and redirected away from) for branch staff.
  final bool managerOnly;
}

/// The shell's destinations, in display order. To add one: append it here
/// and add a matching `GoRoute` inside the `ShellRoute` in `router.dart`.
const shellDestinations = <ShellDestination>[
  ShellDestination(
    path: AppRoutes.board,
    icon: Icons.view_kanban_outlined,
    selectedIcon: Icons.view_kanban_rounded,
    labelKey: 'restaurant.nav.board',
  ),
  ShellDestination(
    path: AppRoutes.stock,
    icon: Icons.inventory_2_outlined,
    selectedIcon: Icons.inventory_2_rounded,
    labelKey: 'restaurant.nav.stock',
  ),
  ShellDestination(
    path: AppRoutes.manager,
    icon: Icons.insights_outlined,
    selectedIcon: Icons.insights_rounded,
    labelKey: 'restaurant.nav.manager',
    managerOnly: true,
  ),
  ShellDestination(
    path: AppRoutes.settings,
    icon: Icons.settings_outlined,
    selectedIcon: Icons.settings_rounded,
    labelKey: 'restaurant.nav.settings',
  ),
];

/// Destinations visible to this user.
List<ShellDestination> visibleDestinations({required bool isManager}) => [
  for (final d in shellDestinations)
    if (!d.managerOnly || isManager) d,
];

/// Index of the destination that owns [location], or 0.
int destinationIndexFor(List<ShellDestination> destinations, String location) {
  final index = destinations.indexWhere((d) => isUnderPath(location, d.path));
  return index < 0 ? 0 : index;
}

/// True for [root] itself and anything nested below it.
bool isUnderPath(String location, String root) =>
    location == root || location.startsWith('$root/');

/// Where the router must go for [session] when the user is at [location];
/// null to stay. Pure, so it is unit-tested without a widget tree.
String? sessionRedirect(SessionState session, String location) {
  switch (session) {
    case SessionRestoring():
      return location == AppRoutes.splash ? null : AppRoutes.splash;
    case SessionSignedOut():
      return location == AppRoutes.signIn ? null : AppRoutes.signIn;
    case SessionChoosingBranch():
      return location == AppRoutes.branches ? null : AppRoutes.branches;
    case SessionSignedIn(:final branch):
      const entryPoints = {'/', '', AppRoutes.splash, AppRoutes.signIn, AppRoutes.branches};
      if (entryPoints.contains(location)) return AppRoutes.board;
      if (!branch.isManager && isUnderPath(location, AppRoutes.manager)) return AppRoutes.board;
      return null;
  }
}
