import 'dart:async';

import 'package:core/core.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:ui_kit/ui_kit.dart';

import '../cart/cart_controller.dart';
import '../data/data_providers.dart';
import '../data/models.dart';
import '../drive_thru/car_parts.dart';
import '../drive_thru/pickup_time_sheet.dart';
import '../foodcourt/store_intro.dart';
import '../location/address_plate.dart';
import '../location/location_controller.dart';
import '../location/location_picker_sheet.dart';
import '../location/saved_place.dart';
import '../push/web_push.dart';
import '../session/otp_sheet.dart';
import '../session/session_controller.dart';
import '../shared/brand_theme.dart';
import '../shared/failure_text.dart';
import '../shared/formatters.dart';
import '../shared/soft_section.dart';
import '../shell/app_routes.dart';
import '../storefront/cart_drawer.dart';
import '../storefront/feature_kit.dart';
import '../storefront/storefront_controller.dart';
import 'checkout_controller.dart';

/// Stable keys for tests.
abstract final class CheckoutKeys {
  static const place = ValueKey('checkout.place');
  static const delivery = ValueKey('checkout.type.delivery');
  static const pickup = ValueKey('checkout.type.pickup');
  static const driveThru = ValueKey('checkout.type.drive_thru');
  static const cars = ValueKey('checkout.cars');
  static const addCar = ValueKey('checkout.car.add');
  static const newCar = ValueKey('checkout.car.new');
  static const startNow = ValueKey('checkout.start.now');
  static const startOnWay = ValueKey('checkout.start.on_the_way');
  static const startScheduled = ValueKey('checkout.start.scheduled');

  /// "Choose a time" / "Change" under "At a time I choose".
  static const pickupTime = ValueKey('checkout.pickup_time');
  static ValueKey<String> vehicle(int id) => ValueKey('checkout.car.$id');
  static const coupon = ValueKey('checkout.coupon');
  static const couponApply = ValueKey('checkout.coupon.apply');
  static const points = ValueKey('checkout.points');
  static const referral = ValueKey('checkout.referral');
  static const notes = ValueKey('checkout.notes');
  static const summary = ValueKey('checkout.summary');
  static const signIn = ValueKey('checkout.sign_in');
  static const issues = ValueKey('checkout.issues');
  static const pin = ValueKey('checkout.pin');
  static const quoteProblem = ValueKey('checkout.quote_problem');
  static const switchToPickup = ValueKey('checkout.switch_to_pickup');
  static const changeAddress = ValueKey('checkout.change_address');
  static ValueKey<String> payment(PaymentMethod method) => ValueKey('checkout.pay.${method.name}');
  static ValueKey<String> address(int? id) => ValueKey('checkout.address.${id ?? 'pin'}');
}

/// `/checkout`: one scrolling screen. Guests sign in inline; then order
/// type, address (or, for drive-thru, the branch and the car), payment,
/// coupon, points, referral, notes and a live quote. Placing the order opens
/// its tracking page.
class CheckoutScreen extends ConsumerStatefulWidget {
  const CheckoutScreen({super.key});

  @override
  ConsumerState<CheckoutScreen> createState() => _CheckoutScreenState();
}

class _CheckoutScreenState extends ConsumerState<CheckoutScreen> {
  Future<void> _place() async {
    final controller = ref.read(checkoutControllerProvider.notifier);
    final router = GoRouter.of(context);
    final offers = ref.read(pushOfferProvider.notifier);
    // Order updates are offered after the first order placed on this phone
    // or browser, not only after the account's first order: a customer who
    // ordered elsewhere before was otherwise never asked, and never got a
    // push. Asked before placing, so the page moves on the moment the order
    // exists.
    final offerPush = await ref.read(webPushProvider).shouldOffer();
    final order = await controller.place();
    if (order == null) {
      unawaited(AppHaptics.warning());
      return;
    }
    unawaited(AppHaptics.success());
    if (offerPush) offers.offerFor(order.code);
    router.go(order.trackingPath ?? AppRoutes.orderPath(order.code));
  }

  @override
  Widget build(BuildContext context) {
    final cart = ref.watch(cartControllerProvider);
    final slug = cart.brandSlug;
    final store = (slug == null || slug.isEmpty) ? null : ref.watch(storefrontProvider(slug)).value;
    final state = ref.watch(checkoutControllerProvider);

    if (cart.isEmpty) {
      return Scaffold(
        body: Center(
          child: EmptyState(
            icon: Icons.shopping_bag_outlined,
            title: 'customer.cart_drawer.empty_title'.tr(),
            message: 'customer.checkout.empty_body'.tr(),
            actionLabel: 'customer.store.all_brands'.tr(),
            onAction: () => context.go(AppRoutes.foodCourt),
          ),
        ),
      );
    }

    return BrandThemed(
      primaryColor: store?.brand.primaryColor,
      child: Builder(
        builder: (context) {
          final wide = isWideLayout(context);
          final sections = _Sections(cart: cart, store: store, state: state);
          final summary = _SummaryCard(
            cart: cart,
            state: state,
            showPlace: wide,
            onPlace: () => unawaited(_place()),
          );
          return Scaffold(
            // On phones the button rides at the foot of the screen with the
            // total, so ordering never needs a scroll to the end.
            bottomNavigationBar: wide
                ? null
                : _PlaceBar(state: state, onPlace: () => unawaited(_place())),
            body: ListView(
              padding: const EdgeInsets.only(top: AppSpace.lg, bottom: AppSpace.xxxl),
              children: [
                ContentFrame(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      _Header(brandName: cart.brandName ?? store?.brand.name, slug: slug),
                      const SizedBox(height: AppSpace.lg),
                      if (wide)
                        Row(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Expanded(flex: 7, child: sections),
                            const SizedBox(width: AppSpace.xl),
                            Expanded(flex: 5, child: summary),
                          ],
                        )
                      else ...[
                        sections,
                        const SizedBox(height: AppSpace.lg),
                        summary,
                      ],
                    ],
                  ),
                ),
              ],
            ),
          );
        },
      ),
    );
  }
}

class _Header extends StatelessWidget {
  const _Header({required this.brandName, required this.slug});

  final String? brandName;
  final String? slug;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final back = slug == null ? AppRoutes.foodCourt : AppRoutes.storefrontPath(slug!);
    return Row(
      children: [
        RoundIconButton(
          icon: Icons.arrow_back_rounded,
          tooltip: 'customer.checkout.back_to_menu'.tr(),
          onTap: () => goBackOr(context, back),
        ),
        const SizedBox(width: AppSpace.md),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Semantics(
                header: true,
                child: Text(
                  'customer.checkout.title'.tr(),
                  style: theme.textTheme.headlineSmall?.copyWith(
                    fontWeight: FontWeight.w800,
                    letterSpacing: -0.6,
                  ),
                ),
              ),
              if (brandName != null)
                Text(
                  brandName!,
                  style: theme.textTheme.bodyMedium?.copyWith(
                    color: AppTokens.of(context).textMuted,
                  ),
                ),
            ],
          ),
        ),
      ],
    );
  }
}

class _Sections extends ConsumerWidget {
  const _Sections({required this.cart, required this.store, required this.state});

  final CartState cart;
  final Storefront? store;
  final CheckoutState state;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final signedIn = ref.watch(sessionControllerProvider.select((s) => s.signedIn));
    final controller = ref.read(checkoutControllerProvider.notifier);
    final firstOrder = ref.watch(meProvider).value?.isFirstOrder ?? true;
    final delivery = cart.type == OrderType.delivery;
    final driveThru = cart.type == OrderType.driveThru;
    const gap = SizedBox(height: AppSpace.lg);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (!signedIn) ...[
          SoftSection(
            key: CheckoutKeys.signIn,
            title: 'customer.checkout.phone_title'.tr(),
            icon: Icons.phone_iphone_rounded,
            child: const OtpForm(showHeader: false),
          ),
          gap,
        ],
        SoftSection(
          title: 'customer.checkout.type_title'.tr(),
          icon: Icons.local_mall_outlined,
          child: _TypePicker(
            type: cart.type,
            store: store,
            onChanged: controller.setType,
          ),
        ),
        gap,
        if (delivery)
          _AddressSection(cart: cart, state: state, signedIn: signedIn)
        else if (driveThru) ...[
          _DriveThruBranchSection(store: store, quote: state.quote),
          gap,
          _CarSection(state: state, signedIn: signedIn),
          gap,
          _StartSection(
            state: state,
            branchId: cart.branchId ?? state.quote?.branchId ?? store?.branch.id,
          ),
        ] else
          _PickupSection(store: store, quote: state.quote),
        gap,
        SoftSection(
          title: 'customer.checkout.payment_title'.tr(),
          icon: Icons.payments_outlined,
          child: _PaymentPicker(
            value: state.payment,
            type: cart.type,
            cardAccepted: state.cardAccepted,
            onChanged: controller.setPayment,
          ),
        ),
        gap,
        SoftSection(
          title: 'customer.checkout.savings_title'.tr(),
          icon: Icons.sell_outlined,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              OffersStrip(
                brandSlug: cart.brandSlug,
                // "Applied" only once the server took the code, never for a refused one.
                applied: state.quote?.couponError == null ? state.quote?.couponCode : null,
                onUse: controller.setCoupon,
              ),
              _CouponField(
                applied: cart.couponCode,
                error: state.quote?.couponError,
                discount: state.quote?.couponError == null ? state.quote?.couponCode : null,
                type: state.quote?.couponType,
                onApply: controller.setCoupon,
              ),
              if (signedIn) _PointsToggle(state: state, onChanged: controller.setUsePoints),
              if (firstOrder) ...[
                const SizedBox(height: AppSpace.lg),
                _PlainField(
                  key: CheckoutKeys.referral,
                  initial: state.referralCode,
                  label: 'customer.checkout.referral'.tr(),
                  hint: 'customer.checkout.referral_hint'.tr(),
                  icon: Icons.card_giftcard_rounded,
                  maxLength: 12,
                  error: _fieldError(state.placeError, 'referral_code'),
                  onChanged: controller.setReferral,
                ),
              ],
            ],
          ),
        ),
        gap,
        SoftSection(
          title: 'customer.checkout.notes_title'.tr(),
          icon: Icons.sticky_note_2_outlined,
          child: _PlainField(
            key: CheckoutKeys.notes,
            initial: state.notes,
            label: 'customer.checkout.notes'.tr(),
            hint: 'customer.checkout.notes_hint'.tr(),
            icon: Icons.edit_note_rounded,
            maxLength: 300,
            maxLines: 3,
            onChanged: controller.setNotes,
          ),
        ),
      ],
    );
  }
}

String? _fieldError(Object? error, String field) =>
    error is ValidationFailure ? error.errorFor(field) : null;

class _TypePicker extends StatelessWidget {
  const _TypePicker({required this.type, required this.store, required this.onChanged});

  final OrderType type;
  final Storefront? store;
  final ValueChanged<OrderType> onChanged;

  @override
  Widget build(BuildContext context) {
    final deliveryOk = store?.delivery.available ?? true;
    final pickupOk = store?.pickup.available ?? true;
    final eta = store?.delivery.etaMin;
    final prep = store?.pickup.prepMin;
    final driveThru = store?.driveThru ?? StoreDriveThru.none;
    // Offered only where the branch has one (kept while it's the choice, so
    // the screen never hides what the cart says).
    final offerDriveThru = driveThru.available || type == OrderType.driveThru;
    final delivery = _ChoiceTile(
      key: CheckoutKeys.delivery,
      icon: Icons.delivery_dining_rounded,
      title: 'customer.checkout.delivery'.tr(),
      subtitle: eta == null ? null : 'customer.common.minutes'.tr(args: ['$eta']),
      selected: type == OrderType.delivery,
      enabled: deliveryOk || type == OrderType.delivery,
      onTap: () => onChanged(OrderType.delivery),
    );
    final pickup = _ChoiceTile(
      key: CheckoutKeys.pickup,
      icon: Icons.storefront_rounded,
      title: 'customer.checkout.pickup'.tr(),
      subtitle: prep == null ? null : 'customer.common.minutes'.tr(args: ['$prep']),
      selected: type == OrderType.pickup,
      enabled: pickupOk || type == OrderType.pickup,
      onTap: () => onChanged(OrderType.pickup),
    );
    final pair = Row(
      children: [
        Expanded(child: delivery),
        const SizedBox(width: AppSpace.md),
        Expanded(child: pickup),
      ],
    );
    if (!offerDriveThru) return pair;

    _ChoiceTile driveThruTile({required bool wide}) {
      final minutes = driveThru.prepMin == null
          ? null
          : 'customer.common.minutes'.tr(args: ['${driveThru.prepMin}']);
      return _ChoiceTile(
        key: CheckoutKeys.driveThru,
        icon: Icons.directions_car_rounded,
        title: 'customer.drive_thru.type'.tr(),
        // Full width on phones: room to say what drive-thru means.
        subtitle: wide ? minutes : 'customer.drive_thru.type_hint'.tr(),
        trailing: wide || minutes == null ? null : _MinutesPill(label: minutes),
        selected: type == OrderType.driveThru,
        enabled: driveThru.available || type == OrderType.driveThru,
        onTap: () => onChanged(OrderType.driveThru),
      );
    }

    return LayoutBuilder(
      builder: (context, constraints) {
        if (constraints.maxWidth >= 520) {
          return Row(
            children: [
              Expanded(child: delivery),
              const SizedBox(width: AppSpace.md),
              Expanded(child: pickup),
              const SizedBox(width: AppSpace.md),
              Expanded(child: driveThruTile(wide: true)),
            ],
          );
        }
        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [pair, const SizedBox(height: AppSpace.md), driveThruTile(wide: false)],
        );
      },
    );
  }
}

/// "8 min", quietly, at the end of a full-width choice.
class _MinutesPill extends StatelessWidget {
  const _MinutesPill({required this.label});

  final String label;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: AppSpace.sm, vertical: AppSpace.xxs),
      decoration: BoxDecoration(color: fresh.card, borderRadius: AppRadius.pillAll),
      child: Text(
        label,
        style: theme.textTheme.labelMedium?.copyWith(
          color: fresh.sub,
          fontWeight: FontWeight.w700,
          fontFeatures: AppTypography.tabular,
        ),
      ),
    );
  }
}

/// A selectable card: icon, title and an optional subtitle.
class _ChoiceTile extends StatelessWidget {
  const _ChoiceTile({
    super.key,
    required this.icon,
    required this.title,
    required this.selected,
    required this.onTap,
    this.subtitle,
    this.below,
    this.trailing,
    this.enabled = true,
  });

  final IconData icon;
  final String title;
  final String? subtitle;

  /// Under the title and subtitle, e.g. an address's blue plate.
  final Widget? below;

  /// Shown before the check, e.g. a small pill.
  final Widget? trailing;
  final bool selected;
  final bool enabled;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final primary = theme.colorScheme.primary;
    final still = MediaQuery.disableAnimationsOf(context);
    const radius = BorderRadius.all(Radius.circular(18));
    return Semantics(
      selected: selected,
      button: true,
      enabled: enabled,
      child: AnimatedContainer(
        duration: still ? Duration.zero : AppMotion.fast,
        decoration: BoxDecoration(
          color: selected ? primary.withValues(alpha: 0.07) : fresh.tileHi,
          borderRadius: radius,
          border: Border.all(
            color: selected ? primary : fresh.tileHi,
            width: 2,
          ),
        ),
        child: Material(
          type: MaterialType.transparency,
          child: InkWell(
            borderRadius: radius,
            onTap: enabled ? onTap : null,
            child: ConstrainedBox(
              constraints: const BoxConstraints(minHeight: 64),
              child: Padding(
                padding: const EdgeInsetsDirectional.fromSTEB(
                  AppSpace.sm,
                  AppSpace.sm,
                  AppSpace.md,
                  AppSpace.sm,
                ),
                child: Opacity(
                  opacity: enabled ? 1 : 0.45,
                  child: Row(
                    children: [
                      SoftIconDisc(
                        icon: icon,
                        size: 40,
                        color: selected ? theme.colorScheme.onPrimary : fresh.sub,
                        background: selected ? primary : fresh.card,
                      ),
                      const SizedBox(width: AppSpace.sm),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Text(
                              title,
                              style: theme.textTheme.titleSmall?.copyWith(
                                fontWeight: FontWeight.w700,
                              ),
                            ),
                            if (subtitle != null)
                              Text(
                                subtitle!,
                                style: theme.textTheme.bodySmall?.copyWith(color: fresh.sub),
                              ),
                            if (below != null) ...[
                              const SizedBox(height: AppSpace.xs),
                              below!,
                            ],
                          ],
                        ),
                      ),
                      if (trailing != null) ...[
                        const SizedBox(width: AppSpace.sm),
                        trailing!,
                      ],
                      if (selected) ...[
                        if (trailing != null) const SizedBox(width: AppSpace.sm),
                        Icon(Icons.check_circle_rounded, color: primary, size: 20),
                      ],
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

class _AddressSection extends ConsumerStatefulWidget {
  const _AddressSection({required this.cart, required this.state, required this.signedIn});

  final CartState cart;
  final CheckoutState state;
  final bool signedIn;

  @override
  ConsumerState<_AddressSection> createState() => _AddressSectionState();
}

class _AddressSectionState extends ConsumerState<_AddressSection> {
  bool _adopted = false;

  /// They were a guest when this page opened.
  late final bool _cameAsGuest;

  @override
  void initState() {
    super.initState();
    _cameAsGuest = ref.read(sessionControllerProvider).status == SessionStatus.signedOut;
    // Once the customer's saved addresses arrive (they signed in with their
    // number on this page, or were already), the matching one is chosen for
    // them, once per visit: a choice they make after that stays.
    ref.listenManual<AsyncValue<List<Address>>>(addressesProvider, (_, next) {
      final saved = next.value;
      // Right after signing in, the guest's empty list is still there while
      // the real one loads.
      if (_adopted || saved == null || next.isLoading) return;
      if (!ref.read(sessionControllerProvider).signedIn) return;
      _adopted = true;
      // After the frame: the list may already be there while this builds.
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (!mounted) return;
        final chosen = ref.read(cartControllerProvider).addressId;
        // Still theirs: keep it. One they have deleted since is let go.
        if (chosen != null && saved.any((address) => address.id == chosen)) return;
        final pick = checkoutAddressFor(
          ref.read(locationControllerProvider),
          saved,
          signedInHere: _cameAsGuest,
        );
        if (pick?.id != chosen) ref.read(checkoutControllerProvider.notifier).setAddress(pick?.id);
      });
    }, fireImmediately: true);
  }

  @override
  Widget build(BuildContext context) {
    final cart = widget.cart;
    final state = widget.state;
    final signedIn = widget.signedIn;
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final controller = ref.read(checkoutControllerProvider.notifier);
    final location = ref.watch(locationControllerProvider);
    final addresses = signedIn
        ? (ref.watch(addressesProvider).value ?? const <Address>[])
        : const <Address>[];
    final selectedId = cart.addressId;
    final missing = state.showErrors && selectedId == null && location == null;

    Future<void> changePin() async {
      final picked = await showLocationPicker(context);
      if (picked != null) controller.setAddress(picked.addressId);
    }

    final pinLabel = location == null
        ? 'customer.checkout.no_pin'.tr()
        : (location.label.isEmpty ? 'customer.location.pinned'.tr() : location.label);

    return SoftSection(
      title: 'customer.checkout.address_title'.tr(),
      icon: Icons.place_outlined,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final address in addresses) ...[
            _ChoiceTile(
              key: CheckoutKeys.address(address.id),
              icon: Icons.bookmark_outline_rounded,
              title: address.label,
              subtitle: address.hasPlate ? null : address.summary,
              below: address.hasPlate
                  ? AddressPlate(zone: address.zone, street: address.street, building: address.building)
                  : null,
              selected: selectedId == address.id,
              onTap: () => controller.setAddress(address.id),
            ),
            const SizedBox(height: AppSpace.sm),
          ],
          _ChoiceTile(
            key: CheckoutKeys.address(null),
            icon: Icons.push_pin_outlined,
            title: pinLabel,
            subtitle: location == null ? null : 'customer.checkout.pin_hint'.tr(),
            selected: selectedId == null && location != null,
            onTap: () {
              if (location == null) {
                unawaited(changePin());
              } else {
                controller.setAddress(null);
              }
            },
          ),
          const SizedBox(height: AppSpace.sm),
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: TextButton.icon(
              key: CheckoutKeys.pin,
              onPressed: () => unawaited(changePin()),
              icon: const Icon(Icons.map_outlined),
              label: Text(
                location == null
                    ? 'customer.checkout.set_pin'.tr()
                    : 'customer.checkout.move_pin'.tr(),
              ),
            ),
          ),
          if (missing)
            Text(
              'customer.checkout.issue.needs_location'.tr(),
              style: theme.textTheme.bodySmall?.copyWith(color: tokens.danger),
            ),
          if (selectedId == null && location != null) ...[
            const SizedBox(height: AppSpace.sm),
            _AddressDetails(details: state.details, onChanged: controller.setDetail),
          ],
        ],
      ),
    );
  }
}

class _AddressDetails extends StatelessWidget {
  const _AddressDetails({required this.details, required this.onChanged});

  final Map<String, String> details;
  final void Function(String field, String value) onChanged;

  @override
  Widget build(BuildContext context) {
    Widget field(String name, {int maxLines = 1, bool phone = false}) => _PlainField(
      key: ValueKey('checkout.detail.$name'),
      initial: details[name] ?? '',
      label: 'customer.checkout.detail.$name'.tr(),
      keyboardType: phone ? TextInputType.phone : null,
      maxLength: switch (name) {
        'directions' => 255,
        'phone' => 20,
        'car_plate' => 15,
        _ => 120,
      },
      maxLines: maxLines,
      dense: true,
      onChanged: (value) => onChanged(name, value),
    );
    return LayoutBuilder(
      builder: (context, constraints) {
        final twoUp = constraints.maxWidth >= 420;
        Widget pair(Widget a, Widget b) => twoUp
            ? Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Expanded(child: a),
                  const SizedBox(width: AppSpace.md),
                  Expanded(child: b),
                ],
              )
            : Column(children: [a, b]);
        final theme = Theme.of(context);
        return Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text('customer.location.plate_title'.tr(), style: theme.textTheme.titleSmall),
            Text(
              'customer.location.plate_hint'.tr(),
              style: theme.textTheme.bodySmall?.copyWith(color: FreshStyle.of(context).sub),
            ),
            const SizedBox(height: AppSpace.sm),
            AddressPlateForm(values: details, onChanged: onChanged),
            const SizedBox(height: AppSpace.md),
            pair(field('floor'), field('apartment')),
            pair(field('phone', phone: true), field('car_plate')),
            field('directions', maxLines: 2),
          ],
        );
      },
    );
  }
}

/// The branch the order goes to: the one the quote chose, which may not be
/// the one whose menu is open. Its opening times and preparation are known
/// only when it is the same.
({String? name, bool sameAsStore}) _servingBranch(Storefront? store, Quote? quote) {
  if (quote == null || quote.branchId == 0 || quote.branchId == store?.branch.id) {
    return (name: store?.branch.name, sameAsStore: true);
  }
  return (name: quote.branchName ?? store?.branch.name, sameAsStore: false);
}

class _PickupSection extends StatelessWidget {
  const _PickupSection({required this.store, required this.quote});

  final Storefront? store;
  final Quote? quote;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final (:name, :sameAsStore) = _servingBranch(store, quote);
    final prep = sameAsStore ? store?.pickup.prepMin : quote?.prepMinutes;
    return SoftSection(
      title: 'customer.checkout.pickup_title'.tr(),
      icon: Icons.storefront_rounded,
      child: name == null
          ? const Skeleton.line(width: 180)
          : Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(name, style: theme.textTheme.titleMedium),
                if (prep != null)
                  Text(
                    'customer.store.pickup_in'.tr(args: ['$prep']),
                    style: theme.textTheme.bodySmall?.copyWith(color: tokens.textMuted),
                  ),
              ],
            ),
    );
  }
}

/// Drive-thru: the branch the customer drives up to, and how soon.
class _DriveThruBranchSection extends StatelessWidget {
  const _DriveThruBranchSection({required this.store, required this.quote});

  final Storefront? store;
  final Quote? quote;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final (:name, :sameAsStore) = _servingBranch(store, quote);
    final branch = store?.branch;
    final driveThru = store?.driveThru ?? StoreDriveThru.none;
    final prep = sameAsStore ? driveThru.prepMin : quote?.prepMinutes;
    return SoftSection(
      title: 'customer.drive_thru.branch_title'.tr(),
      icon: Icons.directions_car_rounded,
      child: branch == null || name == null
          ? const Skeleton.line(width: 180)
          : Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(name, style: theme.textTheme.titleMedium),
                if (sameAsStore && !branch.isOpen)
                  Text(
                    _closedText(branch),
                    style: theme.textTheme.bodySmall?.copyWith(color: tokens.danger),
                  )
                else if (sameAsStore && !driveThru.available)
                  Text(
                    'customer.drive_thru.unavailable'.tr(),
                    style: theme.textTheme.bodySmall?.copyWith(color: tokens.danger),
                  )
                else if (prep != null)
                  Text(
                    '${'customer.tracking.ready_in'.tr()} '
                    '${'customer.common.minutes'.tr(args: ['$prep'])}',
                    style: theme.textTheme.bodySmall?.copyWith(color: tokens.textMuted),
                  ),
              ],
            ),
    );
  }
}

/// Drive-thru: which car to look out for. Saved cars are cards (the default
/// one picked), with "Add a car" for another; guests and customers without
/// a saved car fill the form in place.
class _CarSection extends ConsumerWidget {
  const _CarSection({required this.state, required this.signedIn});

  final CheckoutState state;
  final bool signedIn;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final controller = ref.read(checkoutControllerProvider.notifier);
    final vehicles = signedIn ? ref.watch(vehiclesProvider) : null;
    final saved = vehicles?.value ?? const <Vehicle>[];
    final chosen = chosenCar(saved: saved, vehicleId: state.vehicleId, typed: state.newCar);
    final typed = state.newCar;
    final missing = state.showErrors && chosen == null;

    Future<void> addCar() async {
      final draft = await showCarSheet(context, save: state.saveCar);
      if (draft == null) return;
      controller
        ..setCar(draft.car)
        ..setSaveCar(draft.save);
    }

    final Widget body;
    if (vehicles != null && vehicles.isLoading && !vehicles.hasValue) {
      body = const Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Skeleton(height: 64),
          SizedBox(height: AppSpace.sm),
          Skeleton.line(width: 140),
        ],
      );
    } else if (saved.isEmpty) {
      body = Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          CarFields(initial: typed, onChanged: (input) => controller.setCar(input.details)),
          if (signedIn) ...[
            const SizedBox(height: AppSpace.md),
            SaveCarSwitch(value: state.saveCar, onChanged: controller.setSaveCar),
          ],
        ],
      );
    } else {
      body = Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final vehicle in saved) ...[
            _CarChoice(
              key: CheckoutKeys.vehicle(vehicle.id),
              car: vehicle.car,
              badge: vehicle.isDefault ? 'customer.drive_thru.default'.tr() : null,
              selected: chosen?.saved?.id == vehicle.id,
              onTap: () => controller.selectVehicle(vehicle.id),
            ),
            const SizedBox(height: AppSpace.sm),
          ],
          if (typed != null) ...[
            _CarChoice(
              key: CheckoutKeys.newCar,
              car: typed,
              badge: 'customer.drive_thru.new_car'.tr(),
              selected: chosen?.typed != null,
              onTap: controller.useNewCar,
            ),
            const SizedBox(height: AppSpace.sm),
          ],
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: TextButton.icon(
              key: CheckoutKeys.addCar,
              onPressed: () => unawaited(addCar()),
              icon: const Icon(Icons.add_rounded),
              label: Text('customer.drive_thru.add_car'.tr()),
            ),
          ),
        ],
      );
    }

    return SoftSection(
      key: CheckoutKeys.cars,
      title: 'customer.drive_thru.car_title'.tr(),
      subtitle: 'customer.drive_thru.car_hint'.tr(),
      icon: Icons.directions_car_filled_outlined,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          body,
          if (missing) ...[
            const SizedBox(height: AppSpace.sm),
            Text(
              'customer.drive_thru.car_missing'.tr(),
              style: theme.textTheme.bodySmall?.copyWith(color: tokens.danger),
            ),
          ],
        ],
      ),
    );
  }
}

/// A car to pick: its plate, colour and make, with a quiet badge ("Default",
/// "New car") and the brand outline when chosen.
class _CarChoice extends StatelessWidget {
  const _CarChoice({
    super.key,
    required this.car,
    required this.selected,
    required this.onTap,
    this.badge,
  });

  final CarDetails car;
  final String? badge;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final primary = theme.colorScheme.primary;
    final still = MediaQuery.disableAnimationsOf(context);
    const radius = BorderRadius.all(Radius.circular(18));
    final badge = this.badge;
    return Semantics(
      selected: selected,
      button: true,
      label: [carDescription(car), ?badge].join(', '),
      onTap: onTap,
      child: ExcludeSemantics(
        child: AnimatedContainer(
          duration: still ? Duration.zero : AppMotion.fast,
          decoration: BoxDecoration(
            color: selected ? primary.withValues(alpha: 0.07) : fresh.tileHi,
            borderRadius: radius,
            border: Border.all(color: selected ? primary : fresh.tileHi, width: 2),
          ),
          child: Material(
            type: MaterialType.transparency,
            child: InkWell(
              borderRadius: radius,
              onTap: onTap,
              child: ConstrainedBox(
                constraints: const BoxConstraints(minHeight: 64),
                child: Padding(
                  padding: const EdgeInsetsDirectional.fromSTEB(
                    AppSpace.md,
                    AppSpace.md,
                    AppSpace.md,
                    AppSpace.md,
                  ),
                  child: Row(
                    children: [
                      Expanded(child: CarSummary(car: car)),
                      if (badge != null) ...[
                        const SizedBox(width: AppSpace.sm),
                        Container(
                          padding: const EdgeInsets.symmetric(
                            horizontal: AppSpace.sm,
                            vertical: AppSpace.xxs,
                          ),
                          decoration: BoxDecoration(
                            color: fresh.card,
                            borderRadius: AppRadius.pillAll,
                          ),
                          child: Text(
                            badge,
                            style: theme.textTheme.labelSmall?.copyWith(
                              color: fresh.sub,
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                        ),
                      ],
                      const SizedBox(width: AppSpace.sm),
                      AnimatedOpacity(
                        duration: still ? Duration.zero : AppMotion.fast,
                        opacity: selected ? 1 : 0,
                        child: Icon(Icons.check_circle_rounded, color: primary, size: 20),
                      ),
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

/// Drive-thru "Start cooking": right away, held until the customer sets off
/// so the food is hot when they pull up, or ready at a pickup time they
/// choose. Picking "At a time I choose" opens the branch's times; the time
/// chosen shows on the option, with "Change".
class _StartSection extends ConsumerWidget {
  const _StartSection({required this.state, required this.branchId});

  final CheckoutState state;

  /// The branch whose pickup times are offered.
  final int? branchId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final still = MediaQuery.disableAnimationsOf(context);
    final controller = ref.read(checkoutControllerProvider.notifier);
    final start = state.start;
    final pickupAt = state.pickupAt;
    final scheduled = start == DriveThruStart.scheduled;
    // The server's word wins: a time it no longer offers (422 on pickup_at).
    final error = _fieldError(state.placeError, 'pickup_at') ??
        (state.showErrors && state.pickupTimeMissing
            ? 'customer.drive_thru.pickup_required'.tr()
            : null);

    Future<void> chooseTime() async {
      final branch = branchId;
      if (branch == null) return;
      final picked = await showPickupTimeSheet(context, branchId: branch, selected: pickupAt);
      if (picked != null) controller.setPickupAt(picked);
    }

    return SoftSection(
      title: 'customer.drive_thru.start_title'.tr(),
      icon: Icons.local_fire_department_outlined,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          _ChoiceTile(
            key: CheckoutKeys.startNow,
            icon: Icons.bolt_rounded,
            title: 'customer.drive_thru.start_now'.tr(),
            subtitle: 'customer.drive_thru.start_now_hint'.tr(),
            selected: start == DriveThruStart.now,
            onTap: () => controller.setStart(DriveThruStart.now),
          ),
          const SizedBox(height: AppSpace.md),
          _ChoiceTile(
            key: CheckoutKeys.startOnWay,
            icon: Icons.near_me_rounded,
            title: 'customer.drive_thru.start_on_way'.tr(),
            subtitle: 'customer.drive_thru.start_on_way_hint'.tr(),
            selected: start == DriveThruStart.onTheWay,
            onTap: () => controller.setStart(DriveThruStart.onTheWay),
          ),
          const SizedBox(height: AppSpace.md),
          _ChoiceTile(
            key: CheckoutKeys.startScheduled,
            icon: Icons.schedule_rounded,
            title: 'customer.drive_thru.start_scheduled'.tr(),
            subtitle: scheduled && pickupAt != null
                ? 'customer.drive_thru.pickup_at'.tr(args: [pickupTimeLabel(pickupAt)])
                : 'customer.drive_thru.start_scheduled_hint'.tr(),
            selected: scheduled,
            onTap: () {
              controller.setStart(DriveThruStart.scheduled);
              // Back to a time already chosen: keep it. Otherwise pick one.
              if (scheduled || pickupAt == null) unawaited(chooseTime());
            },
          ),
          AnimatedSize(
            duration: still ? Duration.zero : AppMotion.base,
            curve: AppMotion.standard,
            alignment: AlignmentDirectional.topStart,
            child: scheduled
                ? Padding(
                    padding: const EdgeInsets.only(top: AppSpace.sm),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Align(
                          alignment: AlignmentDirectional.centerStart,
                          child: TextButton.icon(
                            key: CheckoutKeys.pickupTime,
                            onPressed: () => unawaited(chooseTime()),
                            icon: Icon(
                              pickupAt == null
                                  ? Icons.schedule_rounded
                                  : Icons.edit_calendar_rounded,
                            ),
                            label: Text(
                              pickupAt == null
                                  ? 'customer.drive_thru.pickup_choose'.tr()
                                  : 'customer.drive_thru.pickup_change'.tr(),
                            ),
                          ),
                        ),
                        if (error != null)
                          Semantics(
                            liveRegion: true,
                            child: Text(
                              error,
                              style: theme.textTheme.bodySmall?.copyWith(color: tokens.danger),
                            ),
                          ),
                      ],
                    ),
                  )
                : const SizedBox(width: double.infinity),
          ),
        ],
      ),
    );
  }
}

class _PaymentPicker extends StatelessWidget {
  const _PaymentPicker({
    required this.value,
    required this.type,
    required this.cardAccepted,
    required this.onChanged,
  });

  final PaymentMethod value;
  final OrderType type;

  /// A card is offered only when the server can take one.
  final bool cardAccepted;
  final ValueChanged<PaymentMethod> onChanged;

  @override
  Widget build(BuildContext context) {
    final where = switch (type) {
      OrderType.delivery => 'customer.checkout.pay_on_delivery'.tr(),
      OrderType.pickup => 'customer.checkout.pay_at_counter'.tr(),
      OrderType.driveThru => 'customer.drive_thru.pay_at_window'.tr(),
    };
    final cash = _ChoiceTile(
      key: CheckoutKeys.payment(PaymentMethod.cash),
      icon: Icons.payments_rounded,
      title: 'customer.checkout.pay_cash'.tr(),
      subtitle: where,
      selected: value == PaymentMethod.cash,
      onTap: () => onChanged(PaymentMethod.cash),
    );
    if (!cardAccepted) return cash;
    return Row(
      children: [
        Expanded(child: cash),
        const SizedBox(width: AppSpace.md),
        Expanded(
          child: _ChoiceTile(
            key: CheckoutKeys.payment(PaymentMethod.card),
            icon: Icons.credit_card_rounded,
            title: 'customer.checkout.pay_card'.tr(),
            subtitle: where,
            selected: value == PaymentMethod.card,
            onTap: () => onChanged(PaymentMethod.card),
          ),
        ),
      ],
    );
  }
}

class _CouponField extends StatefulWidget {
  const _CouponField({
    required this.applied,
    required this.error,
    required this.discount,
    required this.onApply,
    this.type,
  });

  final String? applied;
  final String? error;

  /// The code the server accepted, when it did.
  final String? discount;

  /// What the accepted code does, when the server says.
  final CouponType? type;
  final ValueChanged<String?> onApply;

  @override
  State<_CouponField> createState() => _CouponFieldState();
}

class _CouponFieldState extends State<_CouponField> {
  late final _controller = TextEditingController(text: widget.applied ?? '');

  @override
  void didUpdateWidget(_CouponField oldWidget) {
    super.didUpdateWidget(oldWidget);
    // A code applied from an offer card shows in the field too.
    final applied = widget.applied;
    if (applied != null && applied != oldWidget.applied && applied != _controller.text) {
      _controller.text = applied;
    }
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final tokens = AppTokens.of(context);
    final applied = widget.applied;
    final accepted = applied != null && widget.error == null && widget.discount != null;
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Expanded(
          child: TextField(
            key: CheckoutKeys.coupon,
            controller: _controller,
            textCapitalization: TextCapitalization.characters,
            textInputAction: TextInputAction.done,
            onSubmitted: widget.onApply,
            decoration: InputDecoration(
              labelText: 'customer.checkout.coupon'.tr(),
              prefixIcon: const Icon(Icons.confirmation_number_outlined),
              errorText: widget.error,
              helperText: accepted ? couponAppliedText(widget.type) : null,
              helperStyle: TextStyle(color: tokens.success),
            ),
          ),
        ),
        const SizedBox(width: AppSpace.sm),
        SizedBox(
          height: 56,
          child: applied == null
              ? AppButton(
                  key: CheckoutKeys.couponApply,
                  label: 'customer.checkout.apply'.tr(),
                  variant: AppButtonVariant.secondary,
                  onPressed: () => widget.onApply(_controller.text),
                )
              : AppButton(
                  key: CheckoutKeys.couponApply,
                  label: 'customer.checkout.remove'.tr(),
                  variant: AppButtonVariant.ghost,
                  onPressed: () {
                    _controller.clear();
                    widget.onApply(null);
                  },
                ),
        ),
      ],
    );
  }
}

class _PointsToggle extends StatelessWidget {
  const _PointsToggle({required this.state, required this.onChanged});

  final CheckoutState state;
  final ValueChanged<bool> onChanged;

  @override
  Widget build(BuildContext context) {
    final loyalty = state.quote?.loyalty;
    if (loyalty == null || !loyalty.enabled || loyalty.balance <= 0) {
      return const SizedBox.shrink();
    }
    final currency = state.quote!.currency;
    final usable = loyalty.canRedeem;
    final points = state.usePoints ? loyalty.appliedPoints : loyalty.maxPoints;
    final value = state.usePoints ? loyalty.discount : loyalty.maxDiscount;
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final on = state.usePoints && usable;
    return Padding(
      padding: const EdgeInsets.only(top: AppSpace.md),
      child: AnimatedContainer(
        duration: AppMotion.base,
        curve: AppMotion.standard,
        decoration: BoxDecoration(
          color: on ? AppPalette.gold.withValues(alpha: 0.12) : FreshStyle.of(context).tileHi,
          borderRadius: FreshStyle.cardRadius,
          border: Border.all(
            color: on ? AppPalette.gold.withValues(alpha: 0.7) : Colors.transparent,
          ),
        ),
        child: SwitchListTile.adaptive(
          key: CheckoutKeys.points,
          contentPadding: const EdgeInsetsDirectional.only(start: AppSpace.md, end: AppSpace.sm),
          shape: const RoundedRectangleBorder(borderRadius: FreshStyle.cardRadius),
          value: on,
          onChanged: usable ? onChanged : null,
          secondary: DecoratedBox(
            decoration: BoxDecoration(
              color: AppPalette.gold.withValues(alpha: 0.18),
              shape: BoxShape.circle,
            ),
            child: const Padding(
              padding: EdgeInsets.all(AppSpace.sm),
              child: Icon(Icons.stars_rounded, color: AppPalette.gold, size: 22),
            ),
          ),
          title: Text(
            usable
                ? 'customer.checkout.use_points'.tr(
                    args: ['$points', moneyLabel(context, value, currency)],
                  )
                : 'customer.checkout.points_too_few'.tr(),
            style: theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700),
          ),
          subtitle: Text(
            'customer.checkout.points_balance'.tr(args: ['${loyalty.balance}']),
            style: theme.textTheme.bodySmall?.copyWith(color: tokens.textMuted),
          ),
        ),
      ),
    );
  }
}

/// A text field that owns its controller and reports every change.
class _PlainField extends StatefulWidget {
  const _PlainField({
    super.key,
    required this.initial,
    required this.label,
    required this.onChanged,
    this.hint,
    this.icon,
    this.maxLength,
    this.maxLines = 1,
    this.error,
    this.dense = false,
    this.keyboardType,
  });

  final String initial;
  final String label;
  final String? hint;
  final IconData? icon;
  final int? maxLength;
  final int maxLines;
  final String? error;
  final bool dense;
  final TextInputType? keyboardType;
  final ValueChanged<String> onChanged;

  @override
  State<_PlainField> createState() => _PlainFieldState();
}

class _PlainFieldState extends State<_PlainField> {
  late final _controller = TextEditingController(text: widget.initial);

  @override
  void didUpdateWidget(_PlainField oldWidget) {
    super.didUpdateWidget(oldWidget);
    // A value set from outside (the stored referral code) shows up once,
    // unless the customer is already typing.
    if (widget.initial != oldWidget.initial && _controller.text.isEmpty) {
      _controller.text = widget.initial;
    }
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.only(bottom: widget.dense ? AppSpace.xs : 0),
      child: TextField(
        controller: _controller,
        onChanged: widget.onChanged,
        maxLength: widget.maxLength,
        keyboardType: widget.keyboardType,
        inputFormatters: [if (widget.keyboardType == TextInputType.phone) const LatinDigitsFormatter()],
        minLines: 1,
        maxLines: widget.maxLines,
        decoration: InputDecoration(
          isDense: widget.dense,
          labelText: widget.label,
          hintText: widget.hint,
          errorText: widget.error,
          counterText: '',
          prefixIcon: widget.icon == null ? null : Icon(widget.icon),
        ),
      ),
    );
  }
}

class _SummaryCard extends ConsumerWidget {
  const _SummaryCard({
    required this.cart,
    required this.state,
    this.showPlace = true,
    required this.onPlace,
  });

  final CartState cart;
  final CheckoutState state;

  /// False on phones, where [_PlaceBar] carries the button instead.
  final bool showPlace;
  final VoidCallback onPlace;

  String _issueText(CheckoutIssue issue, BuildContext context, Storefront? store) =>
      switch (issue) {
        CheckoutIssue.emptyCart => 'customer.cart_drawer.empty_title'.tr(),
        CheckoutIssue.signIn => 'customer.checkout.issue.sign_in'.tr(),
        CheckoutIssue.branchClosed => _closedText(store?.branch),
        CheckoutIssue.needsLocation => 'customer.checkout.issue.needs_location'.tr(),
        CheckoutIssue.deliveryUnavailable => 'customer.checkout.issue.delivery_unavailable'.tr(),
        CheckoutIssue.pickupUnavailable => 'customer.checkout.issue.pickup_unavailable'.tr(),
        CheckoutIssue.driveThruUnavailable => 'customer.drive_thru.unavailable'.tr(),
        CheckoutIssue.carMissing => 'customer.drive_thru.car_missing'.tr(),
        CheckoutIssue.pickupTimeMissing => 'customer.drive_thru.pickup_required'.tr(),
        CheckoutIssue.unavailableItems => 'customer.checkout.issue.unavailable_items'.tr(),
        CheckoutIssue.belowMinimum => 'customer.cart_drawer.min_gap'.tr(
          args: [
            moneyLabel(
              context,
              minimumOrderGap(subtotal: cart.subtotal, minOrder: store?.delivery.minOrder ?? 0),
              cart.currency,
            ),
          ],
        ),
        CheckoutIssue.noQuote => 'customer.checkout.issue.no_quote'.tr(),
      };

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final controller = ref.read(checkoutControllerProvider.notifier);
    final quote = state.quote;
    final slug = cart.brandSlug;
    final store = slug == null ? null : ref.watch(storefrontProvider(slug)).value;
    final issues = controller.issues();
    // A refused quote has its own message below: "calculating" would be wrong.
    final shown = (state.showErrors ? issues : issues.where((i) => i == CheckoutIssue.belowMinimum))
        .where((i) => !(i == CheckoutIssue.noQuote && state.quoteFailed))
        .toList();
    final currency = quote?.currency ?? cart.currency;
    final placeError = state.placeError;

    return SoftSection(
      key: CheckoutKeys.summary,
      title: 'customer.checkout.summary_title'.tr(),
      icon: Icons.receipt_long_rounded,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final line in cart.lines)
            Padding(
              padding: const EdgeInsets.only(bottom: AppSpace.xs),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text('${line.quantity}×', style: theme.textTheme.bodyMedium),
                  const SizedBox(width: AppSpace.sm),
                  Expanded(
                    child: Text(
                      line.optionNames.isEmpty
                          ? line.product.name
                          : '${line.product.name} (${listOf(line.optionNames, Localizations.localeOf(context).languageCode)})',
                      style: theme.textTheme.bodyMedium,
                    ),
                  ),
                  MoneyText(line.lineTotal, currency: cart.currency),
                ],
              ),
            ),
          const Divider(height: AppSpace.xl),
          AnimatedOpacity(
            duration: AppMotion.fast,
            opacity: state.quoting ? 0.5 : 1,
            child: Column(
              children: [
                SummaryRow(
                  label: 'customer.cart_drawer.subtotal'.tr(),
                  amount: quote?.subtotal ?? cart.subtotal,
                  currency: currency,
                ),
                // No delivery fee for an address the server can't deliver to.
                if (cart.type == OrderType.delivery && !state.quoteFailed)
                  SummaryRow(
                    label: deliveryFeeLabel(quote),
                    amount: quote?.deliveryFee ?? store?.delivery.deliveryFee ?? 0,
                    currency: currency,
                  ),
                if (quote != null && quote.discount > 0)
                  SummaryRow(
                    label: discountLabel(quote),
                    amount: quote.discount,
                    currency: currency,
                    negative: true,
                  ),
                const SizedBox(height: AppSpace.xs),
                SummaryRow(
                  label: 'customer.checkout.total'.tr(),
                  amount: quote?.total ?? cart.subtotal,
                  currency: currency,
                  emphasis: true,
                ),
              ],
            ),
          ),
          if (quote?.etaMin != null)
            Padding(
              padding: const EdgeInsets.only(top: AppSpace.xs),
              child: Row(
                children: [
                  Icon(Icons.schedule_rounded, size: 16, color: tokens.textMuted),
                  const SizedBox(width: AppSpace.xs),
                  Flexible(
                    child: Text(
                      // Drive-thru: ready at the window, nothing "arrives".
                      cart.type == OrderType.driveThru
                          ? '${'customer.tracking.ready_in'.tr()} '
                                '${'customer.common.minutes'.tr(args: ['${quote!.etaMin}'])}'
                          : 'customer.checkout.eta'.tr(args: ['${quote!.etaMin}']),
                      style: theme.textTheme.bodySmall?.copyWith(color: tokens.textMuted),
                    ),
                  ),
                ],
              ),
            ),
          if (cart.type == OrderType.delivery && (store?.delivery.minOrder ?? 0) > 0) ...[
            const SizedBox(height: AppSpace.md),
            MinimumOrderMeter(
              subtotal: cart.subtotal,
              minOrder: store!.delivery.minOrder,
              currency: cart.currency,
            ),
          ],
          if (state.quoteError != null && !state.quoting) ...[
            const SizedBox(height: AppSpace.md),
            _QuoteProblem(state: state, store: store),
          ],
          if (shown.isNotEmpty) ...[
            const SizedBox(height: AppSpace.md),
            Column(
              key: CheckoutKeys.issues,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final issue in shown)
                  Padding(
                    padding: const EdgeInsets.only(bottom: AppSpace.xs),
                    child: Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Icon(Icons.error_outline_rounded, size: 16, color: tokens.danger),
                        const SizedBox(width: AppSpace.xs),
                        Expanded(
                          child: Text(
                            _issueText(issue, context, store),
                            style: theme.textTheme.bodySmall?.copyWith(color: tokens.danger),
                          ),
                        ),
                      ],
                    ),
                  ),
              ],
            ),
          ],
          // Said once: a refused quote already explains why the order can't go.
          if (placeError != null && state.quoteError == null) ...[
            const SizedBox(height: AppSpace.sm),
            Text(
              failureText(placeError),
              style: theme.textTheme.bodyMedium?.copyWith(color: tokens.danger),
            ),
          ],
          if (showPlace) ...[
            const SizedBox(height: AppSpace.lg),
            _PlaceButton(state: state, onPlace: onPlace),
          ],
          const SizedBox(height: AppSpace.md),
          Text(
            'customer.checkout.terms'.tr(),
            textAlign: TextAlign.center,
            style: theme.textTheme.bodySmall?.copyWith(color: tokens.textMuted),
          ),
        ],
      ),
    );
  }
}


/// "Place order · QAR 34.00".
class _PlaceButton extends StatelessWidget {
  const _PlaceButton({required this.state, required this.onPlace});

  final CheckoutState state;
  final VoidCallback onPlace;

  @override
  Widget build(BuildContext context) {
    final quote = state.quote;
    return AppButton(
      key: CheckoutKeys.place,
      label: quote == null
          ? 'customer.checkout.place'.tr()
          : 'customer.checkout.place_total'.tr(
              args: [moneyLabel(context, quote.total, quote.currency)],
            ),
      icon: Icons.check_rounded,
      size: AppButtonSize.large,
      expand: true,
      isLoading: state.placing,
      // Nothing to pay for until the quote goes through, and not at a price
      // that is being worked out again.
      onPressed: state.quoteFailed || state.quoting ? null : onPlace,
    );
  }
}

/// Why the order can't be priced, with what actually helps: for an address
/// nobody delivers to, pickup or another address; otherwise, try again.
class _QuoteProblem extends ConsumerWidget {
  const _QuoteProblem({required this.state, required this.store});

  final CheckoutState state;
  final Storefront? store;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final controller = ref.read(checkoutControllerProvider.notifier);
    final message = Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Icon(Icons.error_outline_rounded, size: 18, color: tokens.danger),
        const SizedBox(width: AppSpace.xs),
        Expanded(
          child: Text(
            failureText(state.quoteError!),
            style: theme.textTheme.bodyMedium?.copyWith(color: tokens.danger, fontWeight: FontWeight.w600),
          ),
        ),
      ],
    );

    if (!state.outsideZone) {
      return Row(
        key: CheckoutKeys.quoteProblem,
        children: [
          Expanded(child: message),
          TextButton(onPressed: controller.refreshQuote, child: Text('actions.retry'.tr())),
        ],
      );
    }

    Future<void> changeAddress() async {
      final picked = await showLocationPicker(context);
      if (picked != null) controller.setAddress(picked.addressId);
    }

    final pickup = store?.pickup.available ?? false;
    return Column(
      key: CheckoutKeys.quoteProblem,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        message,
        const SizedBox(height: AppSpace.xs),
        Text(
          'customer.checkout.outside_zone_hint'.tr(),
          style: theme.textTheme.bodySmall?.copyWith(color: tokens.textMuted),
        ),
        const SizedBox(height: AppSpace.sm),
        Wrap(
          spacing: AppSpace.sm,
          runSpacing: AppSpace.sm,
          children: [
            if (pickup)
              FilledButton.tonalIcon(
                key: CheckoutKeys.switchToPickup,
                onPressed: () => controller.setType(OrderType.pickup),
                icon: const Icon(Icons.storefront_rounded, size: 18),
                label: Text('customer.checkout.switch_to_pickup'.tr()),
              ),
            OutlinedButton.icon(
              key: CheckoutKeys.changeAddress,
              onPressed: () => unawaited(changeAddress()),
              icon: const Icon(Icons.edit_location_alt_outlined, size: 18),
              label: Text('customer.checkout.change_address'.tr()),
            ),
          ],
        ),
      ],
    );
  }
}

/// The place-order button pinned to the foot of the screen on phones, on a
/// raised sheet so it reads apart from the form scrolling under it.
class _PlaceBar extends StatelessWidget {
  const _PlaceBar({required this.state, required this.onPlace});

  final CheckoutState state;
  final VoidCallback onPlace;

  @override
  Widget build(BuildContext context) {
    final fresh = FreshStyle.of(context);
    return DecoratedBox(
      decoration: BoxDecoration(
        color: fresh.card,
        borderRadius: const BorderRadius.vertical(top: Radius.circular(28)),
        boxShadow: fresh.floatShadow,
      ),
      child: SafeArea(
        top: false,
        child: ContentFrame(
          child: Padding(
            padding: const EdgeInsets.symmetric(vertical: AppSpace.md),
            child: _PlaceButton(state: state, onPlace: onPlace),
          ),
        ),
      ),
    );
  }
}

/// The coupon field's note once the server accepted the code: what the code
/// does when that is more than money off.
String couponAppliedText(CouponType? type) => switch (type) {
  CouponType.freeDelivery => 'customer.checkout.coupon_applied_free_delivery'.tr(),
  CouponType.bogo => 'customer.checkout.coupon_applied_bogo'.tr(),
  _ => 'customer.checkout.coupon_applied'.tr(),
};

/// The summary's delivery line: says why it is free when the server waived
/// the fee (a free-delivery code, or a tier perk).
String deliveryFeeLabel(Quote? quote) => switch (quote?.freeDelivery) {
  'coupon' => 'customer.checkout.delivery_free_coupon'.tr(),
  'perk' => 'customer.checkout.delivery_free_perk'.tr(),
  _ => 'customer.checkout.delivery_fee'.tr(),
};

/// The summary's discount line: named after the coupon when the coupon is
/// the whole discount (free delivery, buy one get one), else "Discount".
/// When the server waives the fee itself ([Quote.freeDelivery]), the
/// discount is something else and keeps the plain label.
String discountLabel(Quote quote) {
  final couponOnly =
      quote.couponCode != null && quote.couponError == null && quote.loyalty.appliedPoints == 0;
  return switch (quote.couponType) {
    CouponType.freeDelivery when couponOnly && quote.freeDelivery == null =>
      'customer.checkout.discount_free_delivery'.tr(),
    CouponType.bogo when couponOnly => 'customer.checkout.discount_bogo'.tr(),
    _ => 'customer.checkout.discount'.tr(),
  };
}

/// "Closed · Opens at 12:00", or "Closed" when the reopening time isn't known.
String _closedText(StoreBranch? branch) {
  final opensAt = branch?.opensAt;
  final closed = 'customer.store.closed'.tr();
  if (opensAt == null) return closed;
  return '$closed · ${'customer.store.opens_at'.tr(args: [clockTime(opensAt)])}';
}
