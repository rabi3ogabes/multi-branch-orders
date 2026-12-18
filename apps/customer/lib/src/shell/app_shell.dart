import 'dart:async';

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:ui_kit/ui_kit.dart';

import '../cart/cart_controller.dart';
import '../location/location_controller.dart';
import '../location/location_picker_sheet.dart';
import '../push/order_update_banner.dart';
import '../session/otp_sheet.dart';
import '../session/session_controller.dart';
import '../shared/brand_theme.dart';
import 'app_routes.dart';

/// The frame around every screen: a slim top bar (home, location chip,
/// cart, account) over the routed [child]. Guests who open an
/// account-only screen get a sign-in prompt in place of it. Order updates
/// pushed while the app is open show as a banner on top.
class AppShell extends ConsumerWidget {
  const AppShell({super.key, required this.location, required this.child});

  /// The current path, e.g. `/b/burger-house`.
  final String location;
  final Widget child;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final session = ref.watch(sessionControllerProvider);
    final gated = AppRoutes.requiresAccount(location) && !session.signedIn;

    return Scaffold(
      // Pushes that arrive while the app is open (order updates, offers, a
      // request to rate) drop in over the page.
      body: OrderUpdateBannerHost(
        currentLocation: location,
        onOpen: context.go,
        child: Column(
          children: [
            AppTopBar(location: location),
            Expanded(
              child: gated
                  ? (session.restoring
                        ? const Center(child: CircularProgressIndicator())
                        : const SignInPrompt())
                  : child,
            ),
          ],
        ),
      ),
    );
  }
}

/// The shell's top bar.
class AppTopBar extends ConsumerWidget {
  const AppTopBar({super.key, required this.location});

  final String location;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final width = MediaQuery.sizeOf(context).width;
    final compact = width < 600;

    return Material(
      color: theme.colorScheme.surfaceContainerLowest,
      child: SafeArea(
        bottom: false,
        child: DecoratedBox(
          decoration: BoxDecoration(
            border: Border(bottom: BorderSide(color: tokens.border.withValues(alpha: 0.6))),
          ),
          child: Center(
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: kContentMaxWidth),
              child: SizedBox(
                height: 64,
                child: Padding(
                  padding: EdgeInsets.symmetric(horizontal: compact ? AppSpace.sm : AppSpace.lg),
                  child: Row(
                    children: [
                      _HomeMark(compact: compact),
                      const SizedBox(width: AppSpace.sm),
                      Expanded(
                        child: AppRoutes.showsLocation(location)
                            ? const Align(
                                alignment: AlignmentDirectional.centerStart,
                                child: LocationChip(),
                              )
                            : const SizedBox.shrink(),
                      ),
                      if (AppRoutes.showsCart(location)) const CartButton(),
                      const AccountButton(),
                    ],
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class _HomeMark extends StatelessWidget {
  const _HomeMark({required this.compact});

  /// On phones the mark stands alone, so the location chip has room.
  final bool compact;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    return Semantics(
      button: true,
      label: 'customer.shell.home'.tr(),
      child: InkWell(
        borderRadius: AppRadius.mdAll,
        onTap: () => context.go(AppRoutes.foodCourt),
        child: ConstrainedBox(
          constraints: const BoxConstraints(minHeight: 44, minWidth: 44),
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: AppSpace.xs),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                // Wears the event's colour during event themes.
                SufraMark(size: 32, plate: scheme.primary, semanticLabel: null),
                if (!compact) ...[
                  const SizedBox(width: AppSpace.sm),
                  Text(
                    'app.customer'.tr(),
                    style: theme.textTheme.titleMedium?.copyWith(
                      fontWeight: FontWeight.w800,
                      letterSpacing: -0.3,
                    ),
                  ),
                ],
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// Where the food court and quotes deliver to. Tap to change it.
class LocationChip extends ConsumerWidget {
  const LocationChip({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final picked = ref.watch(locationControllerProvider);
    final label = picked == null
        ? 'customer.location.choose'.tr()
        : (picked.isCurrent ? 'customer.location.current'.tr() : picked.label);

    return Semantics(
      button: true,
      label: 'customer.location.change'.tr(),
      child: InkWell(
        borderRadius: AppRadius.pillAll,
        onTap: () => unawaited(showLocationPicker(context)),
        child: ConstrainedBox(
          constraints: const BoxConstraints(minHeight: 44, maxWidth: 320),
          child: DecoratedBox(
            decoration: BoxDecoration(
              color: tokens.surfaceSunken,
              borderRadius: AppRadius.pillAll,
            ),
            child: Padding(
              padding: const EdgeInsetsDirectional.fromSTEB(AppSpace.md, 0, AppSpace.sm, 0),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Icon(Icons.place_rounded, size: 18, color: theme.colorScheme.primary),
                  const SizedBox(width: AppSpace.xs),
                  Flexible(
                    child: Text(
                      label,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: theme.textTheme.labelLarge,
                    ),
                  ),
                  Icon(Icons.expand_more_rounded, size: 18, color: tokens.textMuted),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// The cart with its item count. Opens the cart's storefront.
class CartButton extends ConsumerWidget {
  const CartButton({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final cart = ref.watch(cartControllerProvider);
    final count = cart.itemCount;
    final slug = cart.brandSlug;
    final target = cart.isNotEmpty && slug != null && slug.isNotEmpty
        ? AppRoutes.storefrontPath(slug)
        : null;

    return IconButton(
      tooltip: 'customer.shell.cart'.tr(),
      constraints: const BoxConstraints(minWidth: 48, minHeight: 48),
      onPressed: target == null ? null : () => context.go(target),
      icon: Badge(
        isLabelVisible: count > 0,
        label: Text('$count'),
        child: const Icon(Icons.shopping_bag_outlined),
      ),
    );
  }
}

enum _AccountAction { orders, wallet, account, signOut }

/// Sign-in for guests; a menu (orders, wallet, account, sign out) for
/// customers.
class AccountButton extends ConsumerWidget {
  const AccountButton({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final session = ref.watch(sessionControllerProvider);
    if (!session.signedIn) {
      return IconButton(
        tooltip: 'customer.shell.sign_in'.tr(),
        constraints: const BoxConstraints(minWidth: 48, minHeight: 48),
        onPressed: session.restoring ? null : () => unawaited(showOtpSheet(context)),
        icon: const Icon(Icons.person_outline_rounded),
      );
    }

    return PopupMenuButton<_AccountAction>(
      tooltip: 'customer.shell.account'.tr(),
      icon: const Icon(Icons.account_circle_rounded),
      onSelected: (action) {
        switch (action) {
          case _AccountAction.orders:
            context.go(AppRoutes.orders);
          case _AccountAction.wallet:
            context.go(AppRoutes.wallet);
          case _AccountAction.account:
            context.go(AppRoutes.account);
          case _AccountAction.signOut:
            unawaited(ref.read(sessionControllerProvider.notifier).signOut());
        }
      },
      itemBuilder: (context) => [
        _item(_AccountAction.orders, Icons.receipt_long_rounded, 'customer.shell.orders'),
        _item(_AccountAction.wallet, Icons.account_balance_wallet_rounded, 'customer.shell.wallet'),
        _item(_AccountAction.account, Icons.manage_accounts_rounded, 'customer.shell.account'),
        const PopupMenuDivider(),
        _item(_AccountAction.signOut, Icons.logout_rounded, 'customer.shell.sign_out'),
      ],
    );
  }

  static PopupMenuItem<_AccountAction> _item(_AccountAction value, IconData icon, String key) =>
      PopupMenuItem<_AccountAction>(
        value: value,
        child: Row(
          children: [
            Icon(icon, size: 20),
            const SizedBox(width: AppSpace.md),
            Text(key.tr()),
          ],
        ),
      );
}

/// Shown in place of an account-only screen for guests.
class SignInPrompt extends StatelessWidget {
  const SignInPrompt({super.key});

  @override
  Widget build(BuildContext context) {
    return EmptyState(
      icon: Icons.lock_person_rounded,
      title: 'customer.gate.title'.tr(),
      message: 'customer.gate.message'.tr(),
      actionLabel: 'customer.shell.sign_in'.tr(),
      onAction: () => unawaited(showOtpSheet(context)),
    );
  }
}
