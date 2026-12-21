import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:ui_kit/ui_kit.dart';

import '../cart/cart_controller.dart';
import '../data/models.dart';
import '../shared/brand_theme.dart';
import '../shared/formatters.dart';
import '../shared/ltr.dart';
import '../shell/app_routes.dart';
import 'feature_kit.dart';
import 'storefront_controller.dart';

/// Stable keys for tests.
abstract final class CartDrawerKeys {
  static const panel = ValueKey('cart.panel');
  static const checkout = ValueKey('cart.checkout');
  static const gap = ValueKey('cart.gap');
  static const total = ValueKey('cart.total');
  static const unavailable = ValueKey('cart.unavailable');
  static const coupon = ValueKey('cart.coupon');
  static const couponApply = ValueKey('cart.coupon.apply');
  static const couponRemove = ValueKey('cart.coupon.remove');
  static ValueKey<String> line(String key) => ValueKey('cart.line.$key');
}

/// The minimum-order gap of a delivery cart: how much is still missing
/// (0 once reached, or when there is no minimum).
int minimumOrderGap({required int subtotal, required int minOrder}) =>
    minOrder <= 0 || subtotal >= minOrder ? 0 : minOrder - subtotal;

/// Opens the cart: a side panel on wide screens, a bottom sheet on phones.
/// [store] gives the minimum order; [unavailable] lists what a reorder
/// couldn't bring back.
Future<void> showCartDrawer(
  BuildContext context, {
  Storefront? store,
  List<UnavailableItem> unavailable = const [],
}) {
  final primary = store?.brand.primaryColor;
  Widget panel(BuildContext _) => BrandThemed(
    primaryColor: primary,
    child: CartPanel(store: store, unavailable: unavailable),
  );

  if (isWideLayout(context)) {
    final rtl = isRtl(context);
    return showGeneralDialog<void>(
      context: context,
      barrierDismissible: true,
      barrierLabel: 'customer.common.close'.tr(),
      barrierColor: Colors.black.withValues(alpha: 0.32),
      transitionDuration: AppMotion.slow,
      pageBuilder: (dialogContext, _, _) => Align(
        alignment: AlignmentDirectional.centerEnd,
        child: SizedBox(
          width: 420,
          height: double.infinity,
          child: Material(
            elevation: 12,
            color: FreshStyle.of(dialogContext).card,
            child: SafeArea(child: panel(dialogContext)),
          ),
        ),
      ),
      transitionBuilder: (_, animation, _, child) => SlideTransition(
        position: Tween<Offset>(
          begin: Offset(rtl ? -1 : 1, 0),
          end: Offset.zero,
        ).animate(CurvedAnimation(parent: animation, curve: AppMotion.standard)),
        child: child,
      ),
    );
  }

  return showModalBottomSheet<void>(
    context: context,
    isScrollControlled: true,
    useSafeArea: true,
    constraints: BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * 0.88),
    builder: panel,
  );
}

/// The cart's content: lines with steppers, what a reorder left out, the
/// subtotal, the minimum-order gap and the checkout button.
class CartPanel extends ConsumerWidget {
  const CartPanel({super.key, this.store, this.unavailable = const []});

  final Storefront? store;
  final List<UnavailableItem> unavailable;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final cart = ref.watch(cartControllerProvider);
    final slug = cart.brandSlug;
    final known = store;
    final resolved = known != null && known.brand.id == cart.brandId
        ? known
        : (slug == null ? null : ref.watch(storefrontProvider(slug)).value);
    final minOrder = cart.type == OrderType.delivery ? (resolved?.delivery.minOrder ?? 0) : 0;
    final gap = minimumOrderGap(subtotal: cart.subtotal, minOrder: minOrder);
    // The delivery fee to the customer's point, when the store knows it.
    final delivery = resolved?.delivery;
    final fee = cart.type == OrderType.delivery && delivery != null && delivery.available
        ? delivery.deliveryFee
        : null;
    final currency = cart.currency;
    final controller = ref.read(cartControllerProvider.notifier);

    void goCheckout() {
      final router = GoRouter.of(context);
      Navigator.of(context).pop();
      router.go(AppRoutes.checkout);
    }

    final total = cart.subtotal + (fee ?? 0);
    // A bottom sheet runs under the phone's own buttons (edge to edge), so
    // its foot keeps clear of them.
    final bottomInset = MediaQuery.paddingOf(context).bottom;
    return Column(
      key: CartDrawerKeys.panel,
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Padding(
          padding: const EdgeInsetsDirectional.fromSTEB(AppSpace.xl, AppSpace.lg, AppSpace.lg, AppSpace.sm),
          child: Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Semantics(
                      header: true,
                      child: Text('customer.cart_drawer.title'.tr(), style: theme.textTheme.headlineLarge),
                    ),
                    if (cart.brandName != null && cart.isNotEmpty)
                      Text(
                        cart.itemCount > 0
                            ? '${cart.brandName!}  ·  ${'customer.store.items'.plural(cart.itemCount)}'
                            : cart.brandName!,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: theme.textTheme.bodyMedium?.copyWith(color: fresh.sub),
                      ),
                  ],
                ),
              ),
              const SizedBox(width: AppSpace.sm),
              RoundIconButton(
                icon: Icons.close_rounded,
                tooltip: 'customer.common.close'.tr(),
                onTap: () => Navigator.of(context).pop(),
              ),
            ],
          ),
        ),
        Flexible(
          child: ListView(
            shrinkWrap: true,
            padding: const EdgeInsets.symmetric(horizontal: AppSpace.xl),
            children: [
              if (unavailable.isNotEmpty) _UnavailableNotice(items: unavailable),
              if (cart.isEmpty)
                Padding(
                  padding: const EdgeInsets.symmetric(vertical: AppSpace.xxl),
                  child: EmptyState(
                    icon: Icons.shopping_bag_outlined,
                    title: 'customer.cart_drawer.empty_title'.tr(),
                    message: 'customer.cart_drawer.empty_body'.tr(),
                  ),
                )
              else ...[
                for (final (index, line) in cart.lines.indexed) ...[
                  if (index > 0) Divider(height: 1, thickness: 1, color: fresh.line),
                  StaggerIn(
                    index: index,
                    offset: 10,
                    child: _LineRow(
                      key: CartDrawerKeys.line(line.key),
                      line: line,
                      currency: currency,
                      onQuantity: (q) => controller.setQuantity(line.key, q),
                    ),
                  ),
                ],
                const SizedBox(height: AppSpace.md),
                _CouponField(applied: cart.couponCode, onApply: controller.setCoupon),
                const SizedBox(height: AppSpace.lg),
              ],
            ],
          ),
        ),
        if (cart.isNotEmpty)
          DecoratedBox(
            decoration: BoxDecoration(
              color: fresh.card,
              border: Border(top: BorderSide(color: fresh.line)),
            ),
            child: Padding(
              padding: EdgeInsets.fromLTRB(AppSpace.xl, AppSpace.lg, AppSpace.xl, AppSpace.lg + bottomInset),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  if (fee == null)
                    SummaryRow(
                      label: 'customer.cart_drawer.subtotal'.tr(),
                      amount: cart.subtotal,
                      currency: currency,
                      emphasis: true,
                      animate: true,
                    )
                  else ...[
                    SummaryRow(
                      label: 'customer.cart_drawer.subtotal'.tr(),
                      amount: cart.subtotal,
                      currency: currency,
                      animate: true,
                    ),
                    _FeeRow(fee: fee, currency: currency),
                    Divider(height: AppSpace.lg, color: fresh.line),
                    SummaryRow(
                      key: CartDrawerKeys.total,
                      label: 'customer.cart_drawer.estimated_total'.tr(),
                      amount: total,
                      currency: currency,
                      emphasis: true,
                      animate: true,
                    ),
                  ],
                  if (minOrder > 0) ...[
                    const SizedBox(height: AppSpace.sm),
                    MinimumOrderMeter(
                      key: CartDrawerKeys.gap,
                      subtotal: cart.subtotal,
                      minOrder: minOrder,
                      currency: currency,
                    ),
                  ],
                  const SizedBox(height: AppSpace.lg),
                  FloatingTotalBar(
                    key: CartDrawerKeys.checkout,
                    label: 'customer.cart_drawer.checkout'.tr(),
                    total: moneyLabel(context, total, currency),
                    count: cart.itemCount,
                    onTap: goCheckout,
                  ),
                  if (gap > 0 && (resolved?.pickup.available ?? false))
                    Padding(
                      padding: const EdgeInsets.only(top: AppSpace.sm),
                      child: Text(
                        'customer.cart_drawer.pickup_hint'.tr(),
                        textAlign: TextAlign.center,
                        style: theme.textTheme.bodySmall?.copyWith(color: fresh.sub),
                      ),
                    ),
                ],
              ),
            ),
          )
        else
          SizedBox(height: bottomInset),
      ],
    );
  }
}

/// A promo code for the order. It is kept with the cart; checkout checks it
/// with the server and shows the discount.
class _CouponField extends StatefulWidget {
  const _CouponField({required this.applied, required this.onApply});

  final String? applied;
  final ValueChanged<String?> onApply;

  @override
  State<_CouponField> createState() => _CouponFieldState();
}

class _CouponFieldState extends State<_CouponField> {
  final _code = TextEditingController();

  @override
  void initState() {
    super.initState();
    _code.addListener(_onText);
  }

  @override
  void dispose() {
    _code
      ..removeListener(_onText)
      ..dispose();
    super.dispose();
  }

  void _onText() => setState(() {});

  void _apply() {
    final code = _code.text.trim();
    if (code.isEmpty) return;
    widget.onApply(code.toUpperCase());
    _code.clear();
    FocusScope.of(context).unfocus();
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final fresh = FreshStyle.of(context);
    final applied = widget.applied;
    final still = MediaQuery.disableAnimationsOf(context);

    final Widget body;
    if (applied != null) {
      body = DecoratedBox(
        key: const ValueKey('applied'),
        decoration: BoxDecoration(
          color: scheme.primary.withValues(alpha: 0.08),
          borderRadius: FreshStyle.pill,
          border: Border.all(color: scheme.primary.withValues(alpha: 0.35)),
        ),
        child: Padding(
          padding: const EdgeInsetsDirectional.only(start: AppSpace.lg),
          child: Row(
            children: [
              Icon(Icons.local_offer_rounded, size: 18, color: scheme.primary),
              const SizedBox(width: AppSpace.sm),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text(
                      applied,
                      textDirection: kLtr,
                      style: theme.textTheme.labelLarge?.copyWith(
                        color: scheme.primary,
                        fontWeight: FontWeight.w800,
                        letterSpacing: 1.1,
                      ),
                    ),
                    Text(
                      'customer.cart_drawer.coupon_saved'.tr(),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: theme.textTheme.bodySmall?.copyWith(color: fresh.sub),
                    ),
                  ],
                ),
              ),
              IconButton(
                key: CartDrawerKeys.couponRemove,
                tooltip: 'customer.cart_drawer.coupon_remove'.tr(),
                onPressed: () => widget.onApply(null),
                icon: const Icon(Icons.close_rounded),
              ),
            ],
          ),
        ),
      );
    } else {
      const none = OutlineInputBorder(borderRadius: FreshStyle.pill, borderSide: BorderSide.none);
      body = TextField(
        key: CartDrawerKeys.coupon,
        controller: _code,
        textCapitalization: TextCapitalization.characters,
        textInputAction: TextInputAction.done,
        onSubmitted: (_) => _apply(),
        decoration: InputDecoration(
          isDense: true,
          filled: true,
          fillColor: fresh.tile,
          hintText: 'customer.cart_drawer.coupon_hint'.tr(),
          prefixIcon: Icon(Icons.local_offer_outlined, color: fresh.sub),
          contentPadding: const EdgeInsets.symmetric(horizontal: AppSpace.lg, vertical: 14),
          border: none,
          enabledBorder: none,
          focusedBorder: OutlineInputBorder(
            borderRadius: FreshStyle.pill,
            borderSide: BorderSide(color: scheme.primary, width: 1.6),
          ),
          suffixIcon: Padding(
            padding: const EdgeInsetsDirectional.only(end: AppSpace.xs),
            child: TextButton(
              key: CartDrawerKeys.couponApply,
              onPressed: _code.text.trim().isEmpty ? null : _apply,
              child: Text('customer.cart_drawer.coupon_apply'.tr()),
            ),
          ),
        ),
      );
    }
    return AnimatedSwitcher(
      duration: still ? Duration.zero : AppMotion.base,
      child: body,
    );
  }
}

/// A slim progress bar towards the delivery minimum, with the amount left.
class MinimumOrderMeter extends StatelessWidget {
  const MinimumOrderMeter({
    super.key,
    required this.subtotal,
    required this.minOrder,
    required this.currency,
  });

  final int subtotal;
  final int minOrder;
  final String currency;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final gap = minimumOrderGap(subtotal: subtotal, minOrder: minOrder);
    final reached = gap == 0;
    final progress = minOrder <= 0 ? 1.0 : (subtotal / minOrder).clamp(0.0, 1.0);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        ClipRRect(
          borderRadius: AppRadius.pillAll,
          child: TweenAnimationBuilder<double>(
            tween: Tween(end: progress),
            duration: AppMotion.slow,
            curve: AppMotion.standard,
            builder: (context, value, _) => LinearProgressIndicator(
              value: value,
              minHeight: 6,
              color: reached ? tokens.success : theme.colorScheme.primary,
              backgroundColor: tokens.surfaceSunken,
            ),
          ),
        ),
        const SizedBox(height: AppSpace.xs),
        Row(
          children: [
            Icon(
              reached ? Icons.check_circle_rounded : Icons.info_outline_rounded,
              size: 16,
              color: reached ? tokens.success : tokens.textMuted,
            ),
            const SizedBox(width: AppSpace.xs),
            Expanded(
              child: Text(
                reached
                    ? 'customer.cart_drawer.min_reached'.tr()
                    : 'customer.cart_drawer.min_gap'.tr(
                        args: [moneyLabel(context, gap, currency)],
                      ),
                style: theme.textTheme.bodySmall?.copyWith(
                  color: reached ? tokens.success : tokens.textMuted,
                ),
              ),
            ),
          ],
        ),
      ],
    );
  }
}

/// "Delivery fee", or "Free" in green when there is none.
class _FeeRow extends StatelessWidget {
  const _FeeRow({required this.fee, required this.currency});

  final int fee;
  final String currency;

  @override
  Widget build(BuildContext context) {
    if (fee > 0) {
      return SummaryRow(
        label: 'customer.cart_drawer.delivery_fee'.tr(),
        amount: fee,
        currency: currency,
      );
    }
    final theme = Theme.of(context);
    final success = AppTokens.of(context).success;
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: AppSpace.xs),
      child: Row(
        children: [
          Expanded(
            child: Text(
              'customer.cart_drawer.delivery_fee'.tr(),
              style: theme.textTheme.bodyLarge,
            ),
          ),
          Text(
            'customer.cart_drawer.free'.tr(),
            style: theme.textTheme.bodyLarge?.copyWith(color: success, fontWeight: FontWeight.w700),
          ),
        ],
      ),
    );
  }
}

class _LineRow extends StatelessWidget {
  const _LineRow({
    super.key,
    required this.line,
    required this.currency,
    required this.onQuantity,
  });

  final CartLine line;
  final String currency;
  final ValueChanged<int> onQuantity;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final details = [
      if (line.optionNames.isNotEmpty) listOf(line.optionNames, Localizations.localeOf(context).languageCode),
      ?line.notes,
    ];
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: AppSpace.md),
      child: Row(
        children: [
          SizedBox.square(
            dimension: 64,
            child: ClipRRect(
              borderRadius: FreshStyle.thumbRadius,
              child: DishImage(name: line.product.name, url: line.product.imageUrl),
            ),
          ),
          const SizedBox(width: AppSpace.md),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  line.product.name,
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  style: theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700),
                ),
                for (final detail in details)
                  Text(
                    detail,
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                    style: theme.textTheme.bodySmall?.copyWith(color: fresh.sub),
                  ),
                const SizedBox(height: AppSpace.xs),
                AmountSwitcher(
                  child: MoneyText(
                    line.lineTotal,
                    key: ValueKey(line.lineTotal),
                    currency: currency,
                    style: theme.textTheme.titleSmall?.copyWith(color: fresh.ink, fontWeight: FontWeight.w800),
                  ),
                ),
              ],
            ),
          ),
          Ltr(
            child: QtyStepper(
              value: line.quantity,
              min: 0,
              max: CartLine.maxQuantity,
              compact: true,
              onChanged: onQuantity,
            ),
          ),
        ],
      ),
    );
  }
}

class _UnavailableNotice extends StatelessWidget {
  const _UnavailableNotice({required this.items});

  final List<UnavailableItem> items;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    return Padding(
      key: CartDrawerKeys.unavailable,
      padding: const EdgeInsets.only(bottom: AppSpace.md),
      child: DecoratedBox(
        decoration: BoxDecoration(color: tokens.warningSoft, borderRadius: const BorderRadius.all(Radius.circular(16))),
        child: Padding(
          padding: const EdgeInsets.all(AppSpace.md),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Icon(Icons.info_outline_rounded, size: 18, color: tokens.warning),
                  const SizedBox(width: AppSpace.sm),
                  Expanded(
                    child: Text(
                      'customer.reorder.unavailable_title'.tr(),
                      style: theme.textTheme.titleSmall,
                    ),
                  ),
                ],
              ),
              const SizedBox(height: AppSpace.xs),
              for (final item in items)
                Text(
                  '• ${item.name} · ${unavailableReasonText(item.reason)}',
                  style: theme.textTheme.bodySmall,
                ),
            ],
          ),
        ),
      ),
    );
  }
}

/// `sold_out`, `removed`, `option_removed` as a short phrase.
String unavailableReasonText(String reason) => switch (reason) {
  'sold_out' => 'customer.reorder.reason.sold_out'.tr(),
  'option_removed' => 'customer.reorder.reason.option_removed'.tr(),
  _ => 'customer.reorder.reason.removed'.tr(),
};

