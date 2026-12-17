import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../checkout/checkout_screen.dart';
import '../data/data_providers.dart';
import '../foodcourt/foodcourt_screen.dart';
import '../orders/order_detail_screen.dart';
import '../orders/orders_screen.dart';
import '../push/marketing_push.dart';
import '../session/session_controller.dart';
import '../session/whatsapp_link_screen.dart';
import '../settings/account_screen.dart';
import '../storefront/storefront_screen.dart';
import '../tracking/tracking_screen.dart';
import '../wallet/wallet_screen.dart';
import 'app_routes.dart';
import 'app_shell.dart';
import 'not_found_screen.dart';

/// A language a link asked for (`?lang=`). The app applies it with
/// `context.setLocale` and resets it to null.
class LocaleRequestController extends Notifier<String?> {
  @override
  String? build() => null;

  void request(String languageCode) => state = languageCode;

  void done() => state = null;
}

final localeRequestProvider = NotifierProvider<LocaleRequestController, String?>(
  LocaleRequestController.new,
);

/// The app's router. Every route but the WhatsApp sign-in link
/// (`/wa/{token}`) sits in the [AppShell] (top bar). Links
/// carrying `?ref=`, `?lang=` or `?mc=` are applied (a campaign token is
/// recorded as an open, once) and then cleaned from the address bar;
/// guests on account-only screens see a sign-in prompt from the shell
/// instead of a redirect, so the link still works after sign-in. A
/// rating-request link (`/orders/{code}?rate=1`) opens the rating sheet.
final routerProvider = Provider<GoRouter>((ref) {
  final refresh = ValueNotifier<int>(0);
  ref.listen<bool>(
    sessionControllerProvider.select((s) => s.signedIn),
    (_, _) => refresh.value++,
  );

  String? redirect(BuildContext context, GoRouterState state) {
    final params = readLinkParams(state.uri);
    if (params.isEmpty && params.cleanLocation == null) return null;
    // Providers can't change while the router builds: apply right after.
    final referral = params.referralCode;
    final language = params.language;
    final campaign = params.marketingToken;
    scheduleMicrotask(() {
      if (referral != null) unawaited(ref.read(referralCodeProvider.notifier).set(referral));
      if (language != null) ref.read(localeRequestProvider.notifier).request(language);
      if (campaign != null) unawaited(ref.read(marketingTrackerProvider).opened(campaign));
    });
    return params.cleanLocation;
  }

  final router = GoRouter(
    navigatorKey: rootNavigatorKey,
    initialLocation: AppRoutes.foodCourt,
    refreshListenable: refresh,
    redirect: redirect,
    errorBuilder: (context, state) => AppShell(
      location: state.uri.path,
      child: const NotFoundScreen(),
    ),
    routes: [
      // Full screen (no top bar): the sign-in link from a WhatsApp chat.
      GoRoute(
        path: AppRoutes.whatsAppLink,
        pageBuilder: (context, state) => NoTransitionPage<void>(
          key: state.pageKey,
          child: WhatsAppLinkScreen(
            token: state.pathParameters['token'] ?? '',
            brandSlug: state.uri.queryParameters['b'],
          ),
        ),
      ),
      ShellRoute(
        builder: (context, state, child) => AppShell(location: state.uri.path, child: child),
        routes: [
          GoRoute(
            path: AppRoutes.foodCourt,
            pageBuilder: (context, state) => const NoTransitionPage<void>(child: FoodCourtScreen()),
          ),
          GoRoute(
            path: AppRoutes.storefront,
            pageBuilder: (context, state) => NoTransitionPage<void>(
              key: state.pageKey,
              child: StorefrontScreen(slug: state.pathParameters['slug'] ?? ''),
            ),
          ),
          GoRoute(
            path: AppRoutes.checkout,
            pageBuilder: (context, state) => const NoTransitionPage<void>(child: CheckoutScreen()),
          ),
          GoRoute(
            path: AppRoutes.tracking,
            pageBuilder: (context, state) => NoTransitionPage<void>(
              key: state.pageKey,
              child: TrackingScreen(
                code: state.pathParameters['code'] ?? '',
                token: state.uri.queryParameters['k'] ?? '',
              ),
            ),
          ),
          GoRoute(
            path: AppRoutes.orders,
            pageBuilder: (context, state) => const NoTransitionPage<void>(child: OrdersScreen()),
            routes: [
              GoRoute(
                path: ':code',
                builder: (context, state) => OrderDetailScreen(
                  code: state.pathParameters['code'] ?? '',
                  askToRate: state.uri.queryParameters['rate'] == '1',
                ),
              ),
            ],
          ),
          GoRoute(
            path: AppRoutes.wallet,
            pageBuilder: (context, state) => const NoTransitionPage<void>(child: WalletScreen()),
          ),
          GoRoute(
            path: AppRoutes.account,
            pageBuilder: (context, state) => const NoTransitionPage<void>(child: AccountScreen()),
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
