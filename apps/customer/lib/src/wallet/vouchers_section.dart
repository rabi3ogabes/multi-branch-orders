import 'dart:async';

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:ui_kit/ui_kit.dart';

import '../cart/cart_controller.dart';
import '../data/data_providers.dart';
import '../data/models.dart';
import '../orders/rating_sheet.dart';
import '../session/session_controller.dart';
import '../shared/formatters.dart';
import '../shared/ltr.dart';
import '../shared/soft_section.dart';
import '../shell/app_routes.dart';
import '../storefront/feature_kit.dart';

/// The customer's own vouchers that still work: the birthday treat, an
/// apology, a campaign reward… Empty for guests.
final myCouponsProvider = FutureProvider.autoDispose<List<PersonalCoupon>>((ref) async {
  final signedIn = ref.watch(sessionControllerProvider.select((s) => s.signedIn));
  if (!signedIn) return const [];
  return ref.watch(customerApiProvider).myCoupons();
}, retry: featureRetry);

/// Stable keys for tests.
abstract final class VoucherKeys {
  static const section = ValueKey('vouchers.section');
  static ValueKey<String> voucher(String code) => ValueKey('vouchers.voucher.$code');
  static ValueKey<String> use(String code) => ValueKey('vouchers.use.$code');
}

/// "Your vouchers" in the wallet: each personal code with what it takes
/// off, until when, and a button that puts it on the basket. The birthday
/// treat stands out in gold. Hidden when the customer holds none.
class VouchersSection extends ConsumerWidget {
  const VouchersSection({super.key, required this.currency});

  final String currency;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final coupons = ref.watch(myCouponsProvider).value ?? const <PersonalCoupon>[];
    if (coupons.isEmpty) return const SizedBox.shrink();
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);

    return Padding(
      padding: const EdgeInsets.only(top: AppSpace.lg),
      child: SoftSection(
        key: VoucherKeys.section,
        title: 'customer.vouchers.title'.tr(),
        icon: Icons.confirmation_number_rounded,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text(
              'customer.vouchers.subtitle'.tr(),
              style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
            ),
            for (final coupon in coupons) ...[
              const SizedBox(height: AppSpace.md),
              coupon.isBirthday
                  ? _BirthdayVoucher(
                      coupon: coupon,
                      currency: currency,
                      onUse: () => _use(context, ref, coupon),
                    )
                  : _VoucherRow(
                      coupon: coupon,
                      currency: currency,
                      onUse: () => _use(context, ref, coupon),
                    ),
            ],
          ],
        ),
      ),
    );
  }

  /// Puts the code on the basket: straight to checkout when the basket has
  /// food, else to the restaurants with a note that it waits there.
  static void _use(BuildContext context, WidgetRef ref, PersonalCoupon coupon) {
    unawaited(HapticFeedback.selectionClick());
    ref.read(cartControllerProvider.notifier).setCoupon(coupon.code);
    final hasFood = ref.read(cartControllerProvider).isNotEmpty;
    final message = hasFood ? 'customer.rewards.applied' : 'customer.rewards.saved_for_basket';
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text(message.tr())));
    context.go(hasFood ? AppRoutes.checkout : AppRoutes.foodCourt);
  }
}

/// What the voucher gives, then its limits: "20% off your next order",
/// "Valid until 27/12/2026 · On orders from QAR 30.00 · At Burger House".
(String, String) _voucherLines(BuildContext context, PersonalCoupon coupon, String currency) {
  final offer = couponValueText(
    context,
    RewardCoupon(code: coupon.code, type: coupon.type, value: coupon.value),
    currency,
  );
  final expires = coupon.expiresAt;
  final brand = coupon.brandName;
  final details = [
    if (expires != null) 'customer.vouchers.valid_until'.tr(args: [shortDate(expires.toLocal())]),
    if (coupon.minSubtotal > 0)
      'customer.vouchers.min_order'.tr(args: [moneyLabel(context, coupon.minSubtotal, currency)]),
    if (brand != null) 'customer.vouchers.at_brand'.tr(args: [isolated(brand)]),
  ];
  return (offer, details.join(' · '));
}

class _VoucherRow extends StatelessWidget {
  const _VoucherRow({required this.coupon, required this.currency, required this.onUse});

  final PersonalCoupon coupon;
  final String currency;
  final VoidCallback onUse;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final (offer, details) = _voucherLines(context, coupon, currency);

    return Row(
      key: VoucherKeys.voucher(coupon.code),
      children: [
        SoftIconDisc(icon: _typeIcon(coupon.type)),
        const SizedBox(width: AppSpace.md),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                coupon.title,
                style: theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700),
              ),
              Text(offer, style: theme.textTheme.bodyMedium),
              Ltr(
                child: SelectableText(
                  coupon.code,
                  style: theme.textTheme.bodyMedium?.copyWith(
                    fontWeight: FontWeight.w700,
                    letterSpacing: 1.2,
                  ),
                ),
              ),
              if (details.isNotEmpty)
                Text(details, style: theme.textTheme.bodySmall?.copyWith(color: tokens.textMuted)),
            ],
          ),
        ),
        const SizedBox(width: AppSpace.sm),
        AppButton(
          key: VoucherKeys.use(coupon.code),
          label: 'customer.vouchers.use'.tr(),
          variant: AppButtonVariant.secondary,
          onPressed: onUse,
        ),
      ],
    );
  }
}

/// The birthday treat as a small gold-edged ticket on the brand colour.
class _BirthdayVoucher extends StatelessWidget {
  const _BirthdayVoucher({required this.coupon, required this.currency, required this.onUse});

  final PersonalCoupon coupon;
  final String currency;
  final VoidCallback onUse;

  void _copy(BuildContext context) {
    unawaited(Clipboard.setData(ClipboardData(text: coupon.code)));
    unawaited(HapticFeedback.selectionClick());
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text('customer.vouchers.copied'.tr())));
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final gold = scheme.secondary;
    final deep = Color.lerp(scheme.primary, Colors.black, 0.35) ?? scheme.primary;
    final onDeep = AppTheme.onColor(scheme.primary);
    final (offer, details) = _voucherLines(context, coupon, currency);

    return Container(
      key: VoucherKeys.voucher(coupon.code),
      padding: const EdgeInsets.all(AppSpace.lg),
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(AppRadius.lg),
        gradient: LinearGradient(
          begin: AlignmentDirectional.topStart,
          end: AlignmentDirectional.bottomEnd,
          colors: [scheme.primary, deep],
        ),
        border: Border.all(color: gold.withValues(alpha: 0.6)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Icon(Icons.cake_rounded, color: gold, size: 20),
              const SizedBox(width: AppSpace.xs),
              Expanded(
                child: Text(
                  'customer.vouchers.birthday_badge'.tr().toUpperCase(),
                  style: theme.textTheme.labelSmall?.copyWith(
                    color: gold,
                    fontWeight: FontWeight.w800,
                    letterSpacing: 1.4,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: AppSpace.sm),
          Text(
            coupon.title,
            style: theme.textTheme.titleMedium?.copyWith(
              color: onDeep,
              fontWeight: FontWeight.w800,
            ),
          ),
          const SizedBox(height: AppSpace.xxs),
          Text(offer, style: theme.textTheme.bodyMedium?.copyWith(color: onDeep)),
          const SizedBox(height: AppSpace.md),
          Row(
            children: [
              Expanded(
                child: Container(
                  padding: const EdgeInsetsDirectional.only(start: AppSpace.md),
                  decoration: BoxDecoration(
                    borderRadius: BorderRadius.circular(AppRadius.md),
                    border: Border.all(color: gold.withValues(alpha: 0.7)),
                    color: Colors.black.withValues(alpha: 0.12),
                  ),
                  child: Row(
                    children: [
                      Expanded(
                        child: Ltr(
                          child: SelectableText(
                            coupon.code,
                            style: theme.textTheme.titleSmall?.copyWith(
                              color: gold,
                              fontWeight: FontWeight.w800,
                              letterSpacing: 1.6,
                            ),
                          ),
                        ),
                      ),
                      IconButton(
                        tooltip: 'customer.vouchers.copy'.tr(),
                        visualDensity: VisualDensity.compact,
                        color: gold,
                        icon: const Icon(Icons.copy_rounded, size: 18),
                        onPressed: () => _copy(context),
                      ),
                    ],
                  ),
                ),
              ),
              const SizedBox(width: AppSpace.sm),
              FilledButton(
                key: VoucherKeys.use(coupon.code),
                style: FilledButton.styleFrom(
                  backgroundColor: gold,
                  foregroundColor: deep,
                  shape: const StadiumBorder(),
                ),
                onPressed: onUse,
                child: Text(
                  'customer.vouchers.use'.tr(),
                  style: const TextStyle(fontWeight: FontWeight.w800),
                ),
              ),
            ],
          ),
          if (details.isNotEmpty) ...[
            const SizedBox(height: AppSpace.sm),
            Text(
              details,
              style: theme.textTheme.bodySmall?.copyWith(color: onDeep.withValues(alpha: 0.75)),
            ),
          ],
        ],
      ),
    );
  }
}

IconData _typeIcon(CouponType type) => switch (type) {
  CouponType.percent => Icons.percent_rounded,
  CouponType.freeDelivery => Icons.delivery_dining_rounded,
  CouponType.bogo => Icons.fastfood_rounded,
  CouponType.fixed || CouponType.other => Icons.local_offer_rounded,
};
