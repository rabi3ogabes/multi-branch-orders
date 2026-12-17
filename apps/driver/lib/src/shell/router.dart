import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../earnings/cash_screen.dart';
import '../earnings/earnings_screen.dart';
import '../earnings/shift_history_screen.dart';
import '../offer/offer_launcher.dart';
import '../offer/offer_screen.dart';
import '../online/home_screen.dart';
import '../session/session_controller.dart';
import '../session/sign_in_screen.dart';
import '../settings/settings_screen.dart';
import '../startup/startup_screen.dart';
import '../trip/trip_screen.dart';
import 'app_routes.dart';
import 'home_shell.dart';

/// Root navigator: the offer and trip screens open over the shell.
final rootNavigatorKey = GlobalKey<NavigatorState>(debugLabel: 'root');

/// The app's router. Redirects follow the session (see [sessionRedirect]),
/// so screens never navigate on sign-in or sign-out themselves.
///
/// Inside the shell (bottom navigation): Home, Earnings (with shifts and
/// cash), Settings. Over it, full screen: the offer (`/offer/:id`, opened
/// with `context.push(AppRoutes.offerPath(id))`) and the trip.
final routerProvider = Provider<GoRouter>((ref) {
  final refresh = ValueNotifier<int>(0);
  ref.listen<SessionState>(sessionControllerProvider, (_, _) => refresh.value++);

  final router = GoRouter(
    navigatorKey: rootNavigatorKey,
    initialLocation: AppRoutes.splash,
    refreshListenable: refresh,
    redirect: (context, state) =>
        sessionRedirect(ref.read(sessionControllerProvider), state.uri.path),
    routes: [
      GoRoute(path: AppRoutes.splash, builder: (context, state) => const StartupScreen()),
      GoRoute(path: AppRoutes.signIn, builder: (context, state) => const SignInScreen()),
      GoRoute(
        path: AppRoutes.offer,
        pageBuilder: (context, state) => MaterialPage<void>(
          key: state.pageKey,
          fullscreenDialog: true,
          child: OfferScreen(offerId: offerIdFrom(state.uri.path) ?? 0),
        ),
      ),
      GoRoute(
        path: AppRoutes.trip,
        pageBuilder: (context, state) =>
            MaterialPage<void>(key: state.pageKey, child: const TripScreen()),
      ),
      ShellRoute(
        builder: (context, state, child) => HomeShell(
          location: state.uri.path,
          child: OfferLauncher(child: child),
        ),
        routes: [
          GoRoute(
            path: AppRoutes.home,
            pageBuilder: (context, state) => const NoTransitionPage<void>(child: HomeScreen()),
          ),
          GoRoute(
            path: AppRoutes.earnings,
            pageBuilder: (context, state) =>
                const NoTransitionPage<void>(child: EarningsScreen()),
            routes: [
              GoRoute(path: 'shifts', builder: (context, state) => const ShiftHistoryScreen()),
              GoRoute(path: 'cash', builder: (context, state) => const CashScreen()),
            ],
          ),
          GoRoute(
            path: AppRoutes.settings,
            pageBuilder: (context, state) =>
                const NoTransitionPage<void>(child: SettingsScreen()),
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
