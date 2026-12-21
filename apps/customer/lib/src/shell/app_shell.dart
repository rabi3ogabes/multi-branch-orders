import 'dart:async';
import 'dart:math' as math;

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:ui_kit/ui_kit.dart';

import '../cart/cart_controller.dart';
import '../foodcourt/home_launch.dart';
import '../location/location_controller.dart';
import '../location/location_picker_sheet.dart';
import '../location/saved_place.dart';
import '../push/order_update_banner.dart';
import '../session/otp_sheet.dart';
import '../session/session_controller.dart';
import '../shared/brand_theme.dart';
import 'app_routes.dart';
import 'back_to_exit.dart';

/// Stable keys for tests.
abstract final class AppNavKeys {
  static const bar = ValueKey('shell.nav');
  static ValueKey<String> item(ShellTab tab) => ValueKey('shell.nav.${tab.name}');
}

/// The phone's main destinations, in the bottom bar's order.
enum ShellTab { home, orders, wallet, account }

/// Where each tab goes.
String shellTabPath(ShellTab tab) => switch (tab) {
  ShellTab.home => AppRoutes.foodCourt,
  ShellTab.orders => AppRoutes.orders,
  ShellTab.wallet => AppRoutes.wallet,
  ShellTab.account => AppRoutes.account,
};

/// The tab whose screen [location] is, or null where the bottom bar steps
/// aside: a storefront (its own basket bar), checkout and an order's page
/// (each has its own way back). An order's tracking keeps the bar, with
/// Orders lit, so the customer can move on while they wait.
ShellTab? shellTabFor(String location) => switch (location) {
  AppRoutes.foodCourt => ShellTab.home,
  AppRoutes.orders => ShellTab.orders,
  AppRoutes.wallet => ShellTab.wallet,
  AppRoutes.account => ShellTab.account,
  _ when location.startsWith('/t/') => ShellTab.orders,
  _ => null,
};

/// Phones have no shell top bar: the food court draws its own header (the
/// Sufra wordmark, basket and account, then the location pill), and every
/// other screen draws its own too.
bool showsPhoneTopBar(String location) => false;

/// The frame around every screen. On phones: a floating bottom bar (home,
/// orders, rewards, account) on the main screens. On wider screens: a top bar (home, location,
/// basket, account menu). Guests who open an account-only screen get a
/// sign-in prompt in place of it. Order updates pushed while the app is
/// open show as a banner on top. Android's back never closes the app by
/// accident (see [BackToExit]).
class AppShell extends ConsumerWidget {
  const AppShell({super.key, required this.location, required this.child});

  /// The current path, e.g. `/b/burger-house`.
  final String location;
  final Widget child;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final session = ref.watch(sessionControllerProvider);
    final gated = AppRoutes.requiresAccount(location) && !session.signedIn;
    final phone = MediaQuery.sizeOf(context).width < LayoutBreakpoints.medium;
    final tab = phone ? shellTabFor(location) : null;
    final topBar = !phone || showsPhoneTopBar(location);

    final Widget body = gated
        ? (session.restoring
              ? const Center(child: CircularProgressIndicator())
              : const SignInPrompt())
        : child;

    final scaffold = Scaffold(
      backgroundColor: FreshStyle.of(context).page,
      bottomNavigationBar: tab == null ? null : AppBottomNav(current: tab),
      // Pushes that arrive while the app is open (order updates, offers, a
      // request to rate) drop in over the page.
      body: OrderUpdateBannerHost(
        currentLocation: location,
        onOpen: context.go,
        // Signed in, the chip follows the saved addresses and the saved
        // place is checked against the phone once a launch.
        child: SavedPlaceGuard(
          child: Column(
            children: [
              if (topBar) AppTopBar(location: location),
              // Without the top bar the screen starts under the status bar.
              Expanded(child: topBar ? body : SafeArea(bottom: false, child: body)),
            ],
          ),
        ),
      ),
    );
    // Android's back: home asks for a second press before the app closes.
    return BackToExit(location: location, screenHidden: gated, child: scaffold);
  }
}

/// The phone's floating bottom bar: a white pill with the four main
/// destinations; the current one sits on a brand-colour pill.
class AppBottomNav extends StatelessWidget {
  const AppBottomNav({super.key, required this.current});

  final ShellTab current;

  static const _items = [
    (ShellTab.home, Icons.home_outlined, Icons.home_rounded, 'customer.shell.home'),
    (ShellTab.orders, Icons.receipt_long_outlined, Icons.receipt_long_rounded, 'customer.shell.nav_orders'),
    (ShellTab.wallet, Icons.redeem_outlined, Icons.redeem_rounded, 'customer.shell.nav_rewards'),
    (ShellTab.account, Icons.person_outline_rounded, Icons.person_rounded, 'customer.shell.account'),
  ];

  @override
  Widget build(BuildContext context) {
    // On the app's first home, the bar rises with the launch and the
    // current tab's icon hops and lands (see HomeLaunch).
    return ValueListenableBuilder<double?>(
      valueListenable: HomeLaunch.progress,
      builder: (context, launch, _) {
        if (launch == null) return _bar(context);
        final s = launch * HomeLaunch.seconds;
        final rise = Motion.span(s, 1.24, 1.7, Motion.swift);
        final hop = Motion.span(s, 1.7, 1.94, Curves.linear);
        return Opacity(
          opacity: Motion.span(s, 1.24, 1.36, Curves.linear),
          child: Transform.translate(
            offset: Offset(0, 110 * (1 - rise)),
            child: _bar(
              context,
              lift: hop > 0 && hop < 1 ? -10 * math.sin(math.pi * hop) : 0,
              squash: s >= 1.94 ? Motion.ring(s - 1.94, freq: 3, decay: 9) : 0,
              halo: Motion.span(s, 1.78, 2.16, Curves.linear),
            ),
          ),
        );
      },
    );
  }

  Widget _bar(BuildContext context, {double lift = 0, double squash = 0, double halo = 0}) {
    final fresh = FreshStyle.of(context);
    // Labels may grow with the text size, but not past what the bar holds.
    return MediaQuery.withClampedTextScaling(
      maxScaleFactor: 1.3,
      child: SafeArea(
        top: false,
        minimum: const EdgeInsets.only(bottom: AppSpace.md),
        child: Padding(
          padding: const EdgeInsets.fromLTRB(AppSpace.lg, AppSpace.xs, AppSpace.lg, 0),
          child: Semantics(
            container: true,
            explicitChildNodes: true,
            label: 'customer.shell.nav_label'.tr(),
            child: Container(
              key: AppNavKeys.bar,
              height: 68,
              padding: const EdgeInsets.symmetric(horizontal: AppSpace.xs),
              decoration: BoxDecoration(
                color: fresh.card,
                borderRadius: FreshStyle.pill,
                boxShadow: fresh.floatShadow,
              ),
              child: Row(
                children: [
                  for (final (tab, icon, activeIcon, label) in _items)
                    Expanded(
                      child: _NavItem(
                        key: AppNavKeys.item(tab),
                        icon: icon,
                        activeIcon: activeIcon,
                        label: label.tr(),
                        selected: tab == current,
                        lift: tab == current ? lift : 0,
                        squash: tab == current ? squash : 0,
                        halo: tab == current ? halo : 0,
                        onTap: () => context.go(shellTabPath(tab)),
                      ),
                    ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class _NavItem extends StatelessWidget {
  const _NavItem({
    super.key,
    required this.icon,
    required this.activeIcon,
    required this.label,
    required this.selected,
    required this.onTap,
    this.lift = 0,
    this.squash = 0,
    this.halo = 0,
  });

  final IconData icon;
  final IconData activeIcon;
  final String label;
  final bool selected;
  final VoidCallback onTap;

  /// The launch's hop: how far the pill is lifted (points, negative is up),
  /// its landing squash and the ring spreading from it.
  final double lift;
  final double squash;
  final double halo;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final fresh = FreshStyle.of(context);
    final still = MediaQuery.disableAnimationsOf(context);
    return Pressable(
      onTap: onTap,
      scale: 0.92,
      semanticLabel: label,
      child: Semantics(
        selected: selected,
        child: ExcludeSemantics(
          child: Column(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              Transform.translate(
                offset: Offset(0, lift),
                child: Transform.scale(
                  scaleX: 1 + 0.08 * squash,
                  scaleY: 1 - 0.12 * squash,
                  alignment: Alignment.bottomCenter,
                  child: CustomPaint(
                    foregroundPainter: RipplePainter(
                      progress: halo,
                      color: scheme.primary.withValues(alpha: 0.45),
                      from: 1,
                      to: 1.9,
                    ),
                    child: AnimatedContainer(
                      duration: still ? Duration.zero : const Duration(milliseconds: 260),
                      curve: Curves.easeOutCubic,
                      width: selected ? 56 : 44,
                      height: 32,
                      decoration: BoxDecoration(
                        color: selected ? scheme.primary : scheme.primary.withValues(alpha: 0),
                        borderRadius: FreshStyle.pill,
                      ),
                      child: Icon(
                        selected ? activeIcon : icon,
                        size: 22,
                        color: selected ? scheme.onPrimary : fresh.sub,
                      ),
                    ),
                  ),
                ),
              ),
              const SizedBox(height: AppSpace.xs),
              Text(
                label,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: theme.textTheme.labelMedium?.copyWith(
                  color: selected ? scheme.primary : fresh.sub,
                  fontWeight: selected ? FontWeight.w700 : FontWeight.w500,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// The shell's top bar: on the page colour, with round buttons.
class AppTopBar extends ConsumerWidget {
  const AppTopBar({super.key, required this.location});

  final String location;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final fresh = FreshStyle.of(context);
    final width = MediaQuery.sizeOf(context).width;
    final phone = width < LayoutBreakpoints.medium;
    final showsLocation = AppRoutes.showsLocation(location);
    final showsCart = AppRoutes.showsCart(location);

    return Material(
      color: fresh.page,
      child: SafeArea(
        bottom: false,
        child: Center(
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: kContentMaxWidth),
            child: SizedBox(
              height: phone ? 64 : 72,
              child: Padding(
                padding: EdgeInsets.symmetric(horizontal: ContentFrame.gutterFor(width)),
                child: Row(
                  children: [
                    // Phones reach home from the bottom bar.
                    if (!phone) ...[
                      const _HomeMark(),
                      const SizedBox(width: AppSpace.lg),
                    ],
                    Expanded(
                      child: showsLocation
                          ? const Align(
                              alignment: AlignmentDirectional.centerStart,
                              child: LocationChip(),
                            )
                          : const SizedBox.shrink(),
                    ),
                    if (showsCart) ...[
                      const SizedBox(width: AppSpace.sm),
                      const CartButton(),
                    ],
                    // Phones keep the account in the bottom bar.
                    if (!phone) ...[
                      const SizedBox(width: AppSpace.sm),
                      const AccountButton(),
                    ],
                  ],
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
  const _HomeMark();

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final fresh = FreshStyle.of(context);
    return Pressable(
      onTap: () => context.go(AppRoutes.foodCourt),
      scale: 0.95,
      semanticLabel: 'customer.shell.home'.tr(),
      child: ExcludeSemantics(
        child: ConstrainedBox(
          constraints: const BoxConstraints(minHeight: 44, minWidth: 44),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              // Wears the event's colour during event themes.
              SufraMark(size: 36, plate: scheme.primary, semanticLabel: null),
              const SizedBox(width: AppSpace.sm),
              Text(
                'app.customer'.tr(),
                style: theme.textTheme.titleLarge?.copyWith(
                  fontWeight: FontWeight.w800,
                  letterSpacing: -0.5,
                  color: fresh.ink,
                ),
              ),
            ],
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
    final fresh = FreshStyle.of(context);
    final scheme = theme.colorScheme;
    final picked = ref.watch(locationControllerProvider);
    final label = picked == null
        ? 'customer.location.choose'.tr()
        : (picked.isCurrent ? 'customer.location.set'.tr() : picked.label);

    return Pressable(
      onTap: () => unawaited(showLocationPicker(context)),
      scale: 0.97,
      semanticLabel: 'customer.location.change'.tr(),
      child: ConstrainedBox(
        constraints: const BoxConstraints(minHeight: 44, maxWidth: 320),
        child: DecoratedBox(
          decoration: BoxDecoration(
            color: fresh.card,
            borderRadius: FreshStyle.pill,
            boxShadow: fresh.cardShadow,
          ),
          child: Padding(
            padding: const EdgeInsetsDirectional.fromSTEB(6, 6, AppSpace.md, 6),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                Container(
                  width: 32,
                  height: 32,
                  alignment: Alignment.center,
                  decoration: BoxDecoration(
                    color: scheme.primary.withValues(alpha: 0.1),
                    shape: BoxShape.circle,
                  ),
                  child: Icon(Icons.place_rounded, size: 18, color: scheme.primary),
                ),
                const SizedBox(width: AppSpace.sm),
                Flexible(
                  child: Text(
                    label,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: theme.textTheme.labelLarge?.copyWith(
                      color: fresh.ink,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                ),
                const SizedBox(width: AppSpace.xxs),
                Icon(Icons.expand_more_rounded, size: 20, color: fresh.sub),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// The basket with its item count, on a round button. Opens the basket's
/// storefront.
class CartButton extends ConsumerWidget {
  const CartButton({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final fresh = FreshStyle.of(context);
    final cart = ref.watch(cartControllerProvider);
    final count = cart.itemCount;
    final slug = cart.brandSlug;
    final target = cart.isNotEmpty && slug != null && slug.isNotEmpty
        ? AppRoutes.storefrontPath(slug)
        : null;
    final tooltip = 'customer.shell.cart'.tr();

    return Tooltip(
      message: tooltip,
      excludeFromSemantics: true,
      child: Pressable(
        onTap: target == null ? null : () => context.go(target),
        scale: 0.88,
        semanticLabel: count > 0 ? '$tooltip ($count)' : tooltip,
        child: Container(
          width: 44,
          height: 44,
          alignment: Alignment.center,
          decoration: BoxDecoration(
            color: fresh.card,
            shape: BoxShape.circle,
            boxShadow: fresh.cardShadow,
          ),
          child: Badge(
            isLabelVisible: count > 0,
            label: Text('$count'),
            backgroundColor: scheme.primary,
            textColor: scheme.onPrimary,
            child: Icon(
              Icons.shopping_bag_outlined,
              size: 22,
              color: target == null ? fresh.sub : fresh.ink,
            ),
          ),
        ),
      ),
    );
  }
}

enum _AccountAction { orders, wallet, account, signOut }

/// Sign-in for guests; a menu (orders, wallet, account, sign out) for
/// customers. Wide screens only: phones use the bottom bar.
class AccountButton extends ConsumerWidget {
  const AccountButton({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final fresh = FreshStyle.of(context);
    final scheme = Theme.of(context).colorScheme;
    final session = ref.watch(sessionControllerProvider);
    if (!session.signedIn) {
      return RoundIconButton(
        icon: Icons.person_outline_rounded,
        tooltip: 'customer.shell.sign_in'.tr(),
        fill: fresh.card,
        shadow: true,
        onTap: session.restoring ? null : () => unawaited(showOtpSheet(context)),
      );
    }

    return PopupMenuButton<_AccountAction>(
      tooltip: 'customer.shell.account'.tr(),
      icon: Icon(Icons.person_rounded, color: scheme.primary),
      style: IconButton.styleFrom(
        backgroundColor: scheme.primary.withValues(alpha: 0.1),
        fixedSize: const Size.square(44),
        minimumSize: const Size.square(44),
      ),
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
        _item(_AccountAction.wallet, Icons.redeem_rounded, 'customer.shell.wallet'),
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
