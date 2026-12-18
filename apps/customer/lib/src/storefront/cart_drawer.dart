import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:ui_kit/ui_kit.dart';

import '../cart/cart_controller.dart';
import '../data/models.dart';
import '../shared/brand_theme.dart';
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
    final tokens = AppTokens.of(context);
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

    return Column(
      key: CartDrawerKeys.panel,
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(AppSpace.xl, AppSpace.lg, AppSpace.sm, AppSpace.sm),
          child: Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('customer.cart_drawer.title'.tr(), style: theme.textTheme.headlineSmall),
                    if (cart.brandName != null && cart.isNotEmpty)
                      Text(
                        cart.brandName!,
                        style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
                      ),
                  ],
                ),
              ),
              IconButton(
                tooltip: 'customer.common.close'.tr(),
                onPressed: () => Navigator.of(context).pop(),
                icon: const Icon(Icons.close_rounded),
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
              else
                for (final (index, line) in cart.lines.indexed) ...[
                  if (index > 0) const Divider(height: 1),
                  _LineRow(
                    key: CartDrawerKeys.line(line.key),
                    line: line,
                    currency: currency,
                    onQuantity: (q) => controller.setQuantity(line.key, q),
                  ),
                ],
            ],
          ),
        ),
        if (cart.isNotEmpty)
          DecoratedBox(
            decoration: BoxDecoration(
              color: tokens.surfaceRaised,
              border: Border(top: BorderSide(color: tokens.border)),
            ),
            child: Padding(
              padding: const EdgeInsets.all(AppSpace.xl),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  if (fee == null)
                    SummaryRow(
                      label: 'customer.cart_drawer.subtotal'.tr(),
                      amount: cart.subtotal,
                      currency: currency,
                      emphasis: true,
                    )
                  else ...[
                    SummaryRow(
                      label: 'customer.cart_drawer.subtotal'.tr(),
                      amount: cart.subtotal,
                      currency: currency,
                    ),
                    _FeeRow(fee: fee, currency: currency),
                    const Divider(height: AppSpace.lg),
                    SummaryRow(
                      key: CartDrawerKeys.total,
                      label: 'customer.cart_drawer.estimated_total'.tr(),
                      amount: cart.subtotal + fee,
                      currency: currency,
                      emphasis: true,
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
                  AppButton(
                    key: CartDrawerKeys.checkout,
                    label: 'customer.cart_drawer.checkout'.tr(),
                    icon: Icons.arrow_forward_rounded,
                    size: AppButtonSize.large,
                    expand: true,
                    onPressed: goCheckout,
                  ),
                  if (gap > 0 && (resolved?.pickup.available ?? false))
                    Padding(
                      padding: const EdgeInsets.only(top: AppSpace.sm),
                      child: Text(
                        'customer.cart_drawer.pickup_hint'.tr(),
                        textAlign: TextAlign.center,
                        style: theme.textTheme.bodySmall?.copyWith(color: tokens.textMuted),
                      ),
                    ),
                ],
              ),
            ),
          ),
      ],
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
    final tokens = AppTokens.of(context);
    final details = [
      if (line.optionNames.isNotEmpty) line.optionNames.join('، '),
      ?line.notes,
    ];
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: AppSpace.md),
      child: Row(
        children: [
          SizedBox.square(
            dimension: 56,
            child: ClipRRect(
              borderRadius: AppRadius.mdAll,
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
                    style: theme.textTheme.bodySmall?.copyWith(color: tokens.textMuted),
                  ),
                const SizedBox(height: AppSpace.xs),
                MoneyText(
                  line.lineTotal,
                  currency: currency,
                  style: theme.textTheme.bodyMedium?.copyWith(
                    color: theme.colorScheme.primary,
                    fontWeight: FontWeight.w800,
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(width: AppSpace.sm),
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
        decoration: BoxDecoration(color: tokens.warningSoft, borderRadius: AppRadius.mdAll),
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

