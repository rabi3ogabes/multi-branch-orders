import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../board/board_screen.dart';
import '../manager/manager_screen.dart';
import '../manager/order_history_screen.dart';
import '../printing/printer_settings_screen.dart';
import '../session/branch_picker_screen.dart';
import '../session/session_controller.dart';
import '../session/sign_in_screen.dart';
import '../settings/settings_screen.dart';
import '../startup/startup_screen.dart';
import '../stock/stock_screen.dart';
import 'app_routes.dart';
import 'home_shell.dart';

/// The app's router. Redirects follow the session (see [sessionRedirect]),
/// so screens never navigate on sign-in or sign-out themselves.
///
/// To add a screen inside the shell: add a `StatefulShellBranch` (a new tab)
/// or a nested `GoRoute` to the shell route below, and a [ShellDestination]
/// in `app_routes.dart` if it belongs in the rail. Sheets and dialogs don't
/// need routes.
final routerProvider = Provider<GoRouter>((ref) {
  final refresh = ValueNotifier<int>(0);
  ref.listen<SessionState>(sessionControllerProvider, (_, _) => refresh.value++);

  final router = GoRouter(
    initialLocation: AppRoutes.splash,
    refreshListenable: refresh,
    redirect: (context, state) =>
        sessionRedirect(ref.read(sessionControllerProvider), state.uri.path),
    routes: [
      GoRoute(path: AppRoutes.splash, builder: (context, state) => const StartupScreen()),
      GoRoute(path: AppRoutes.signIn, builder: (context, state) => const SignInScreen()),
      GoRoute(
        path: AppRoutes.branches,
        builder: (context, state) => const BranchPickerScreen(),
      ),
      // Each tab keeps its own navigator alive (an indexed stack): switching
      // back is instant, with its scroll, filters and loaded data intact.
      StatefulShellRoute.indexedStack(
        builder: (context, state, navigationShell) =>
            HomeShell(location: state.uri.path, child: navigationShell),
        branches: [
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: AppRoutes.board,
                pageBuilder: (context, state) => const NoTransitionPage<void>(child: BoardScreen()),
              ),
            ],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: AppRoutes.stock,
                pageBuilder: (context, state) => const NoTransitionPage<void>(child: StockScreen()),
              ),
            ],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: AppRoutes.manager,
                pageBuilder: (context, state) =>
                    const NoTransitionPage<void>(child: ManagerScreen()),
                routes: [
                  GoRoute(path: 'history', builder: (context, state) => const OrderHistoryScreen()),
                ],
              ),
            ],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: AppRoutes.settings,
                pageBuilder: (context, state) =>
                    const NoTransitionPage<void>(child: SettingsScreen()),
                routes: [
                  GoRoute(
                    path: 'printer',
                    builder: (context, state) => const PrinterSettingsScreen(),
                  ),
                ],
              ),
            ],
          ),
        ],
      ),
    ],
  );

  ref.onDispose(() {
    router.dispose();
    refresh.dispose();
  });
  return router;
});
