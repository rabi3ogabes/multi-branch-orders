import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:ui_kit/ui_kit.dart';

import '../cart/cart_controller.dart';
import '../data/data_providers.dart';
import '../data/models.dart';
import '../session/session_controller.dart';
import '../shared/formatters.dart';
import '../shared/ltr.dart';
import '../shared/soft_section.dart';
import '../shell/app_routes.dart';
import '../storefront/feature_kit.dart';

/// The signed-in customer's stamp cards.
final stampsProvider = FutureProvider.autoDispose<StampWallet>((ref) {
  ref.watch(sessionControllerProvider.select((s) => s.signedIn));
  return ref.watch(customerApiProvider).stamps();
}, retry: featureRetry);

/// Stable keys for tests.
abstract final class StampKeys {
  static const section = ValueKey('stamps.section');
  static ValueKey<String> card(int id) => ValueKey('stamps.card.$id');
  static ValueKey<String> stamp(int card, int index) => ValueKey('stamps.card.$card.stamp.$index');
  static ValueKey<String> use(int id) => ValueKey('stamps.use.$id');
}

/// "Stamp cards": each card as a row of circles, filled one per qualifying
/// delivery, the last one the prize. A full card turns into a code, listed
/// below with a button that puts it on the basket. Hidden when the company
/// runs no stamp cards and the customer holds no codes.
class StampsSection extends ConsumerWidget {
  const StampsSection({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final wallet = ref.watch(stampsProvider).value;
    if (wallet == null || wallet.isEmpty) return const SizedBox.shrink();
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);

    return Padding(
      padding: const EdgeInsets.only(top: AppSpace.lg),
      child: SoftSection(
        key: StampKeys.section,
        title: 'customer.stamps.title'.tr(),
        icon: Icons.local_activity_rounded,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (wallet.cards.isNotEmpty) ...[
              Text(
                'customer.stamps.subtitle'.tr(),
                style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
              ),
              const SizedBox(height: AppSpace.lg),
              for (final (i, card) in wallet.cards.indexed) ...[
                if (i > 0) const SizedBox(height: AppSpace.md),
                _CardTile(card: card),
              ],
            ],
            if (wallet.codes.isNotEmpty) ...[
              const SizedBox(height: AppSpace.xl),
              Text(
                'customer.stamps.my_codes'.tr(),
                style: theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700),
              ),
              const SizedBox(height: AppSpace.md),
              for (final (i, code) in wallet.codes.indexed) ...[
                if (i > 0) Divider(height: AppSpace.lg, color: FreshStyle.of(context).line),
                _CodeRow(code: code, onUse: () => _use(context, ref, code)),
              ],
            ],
          ],
        ),
      ),
    );
  }

  /// Puts the code on the basket: to checkout when the basket has food,
  /// else to the restaurants, where it waits.
  void _use(BuildContext context, WidgetRef ref, StampCode code) {
    ref.read(cartControllerProvider.notifier).setCoupon(code.code);
    final hasFood = ref.read(cartControllerProvider).isNotEmpty;
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(
        SnackBar(
          content: Text(
            (hasFood ? 'customer.rewards.applied' : 'customer.rewards.saved_for_basket').tr(),
          ),
        ),
      );
    context.go(hasFood ? AppRoutes.checkout : AppRoutes.foodCourt);
  }
}

IconData _prizeIcon(String kind) => switch (kind) {
  'percent' => Icons.percent_rounded,
  'free_delivery' => Icons.delivery_dining_rounded,
  'free_item' => Icons.restaurant_rounded,
  _ => Icons.local_offer_rounded,
};

class _CardTile extends StatelessWidget {
  const _CardTile({required this.card});

  final StampCard card;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final fresh = FreshStyle.of(context);
    final primary = theme.colorScheme.primary;
    final detail = [
      if (card.description != null) card.description!,
      if (card.description == null && card.brandName != null) card.brandName!,
    ].join(' · ');
    final toGo = card.toGo;

    return DecoratedBox(
      key: StampKeys.card(card.id),
      decoration: BoxDecoration(color: fresh.tileHi, borderRadius: FreshStyle.cardRadius),
      child: Padding(
        padding: const EdgeInsets.all(AppSpace.lg),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              children: [
                _BrandDisc(card: card),
                const SizedBox(width: AppSpace.md),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        card.name,
                        style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700),
                      ),
                      if (detail.isNotEmpty)
                        Text(
                          detail,
                          maxLines: 2,
                          overflow: TextOverflow.ellipsis,
                          style: theme.textTheme.bodySmall?.copyWith(color: tokens.textMuted),
                        ),
                    ],
                  ),
                ),
                if (card.filled > 0) ...[
                  const SizedBox(width: AppSpace.sm),
                  _FilledPill(times: card.filled),
                ],
              ],
            ),
            const SizedBox(height: AppSpace.lg),
            Semantics(
              label: 'customer.stamps.progress_label'.tr(args: ['${card.stamps}', '${card.stampsRequired}']),
              child: ExcludeSemantics(
                child: Wrap(
                  spacing: AppSpace.sm,
                  runSpacing: AppSpace.sm,
                  children: [
                    for (var i = 0; i < card.stampsRequired; i++)
                      _Stamp(
                        key: StampKeys.stamp(card.id, i),
                        index: i,
                        on: i < card.stamps,
                        prize: i == card.stampsRequired - 1,
                        prizeIcon: _prizeIcon(card.kind),
                        color: primary,
                      ),
                  ],
                ),
              ),
            ),
            const SizedBox(height: AppSpace.md),
            Text(
              toGo == 1
                  ? 'customer.stamps.one_to_go'.tr()
                  : 'customer.stamps.to_go'.tr(args: ['$toGo']),
              style: theme.textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w600),
            ),
            if (card.minSubtotal > 0)
              Text(
                'customer.stamps.min_order'.tr(
                  args: [formatMoney(card.minSubtotal, 'QAR', locale: Localizations.localeOf(context).languageCode)],
                ),
                style: theme.textTheme.bodySmall?.copyWith(color: tokens.textMuted),
              ),
          ],
        ),
      ),
    );
  }
}

class _BrandDisc extends StatelessWidget {
  const _BrandDisc({required this.card});

  final StampCard card;

  @override
  Widget build(BuildContext context) {
    final logo = card.brandLogoUrl;
    if (logo == null) {
      return const SoftIconDisc(icon: Icons.local_activity_rounded, size: 46);
    }
    return ClipOval(
      child: Image.network(
        logo,
        width: 46,
        height: 46,
        fit: BoxFit.cover,
        errorBuilder: (_, _, _) => const SoftIconDisc(icon: Icons.local_activity_rounded, size: 46),
      ),
    );
  }
}

/// One circle on the card: filled with a tick once stamped, the last one
/// gold with the prize's icon. Stamped circles pop in one after another,
/// still under reduced motion.
class _Stamp extends StatelessWidget {
  const _Stamp({
    super.key,
    required this.index,
    required this.on,
    required this.prize,
    required this.prizeIcon,
    required this.color,
  });

  final int index;
  final bool on;
  final bool prize;
  final IconData prizeIcon;
  final Color color;

  static const double size = 34;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final gold = theme.colorScheme.secondary;
    final fresh = FreshStyle.of(context);
    final still = MediaQuery.disableAnimationsOf(context);

    final Widget circle;
    if (prize) {
      circle = Container(
        width: size,
        height: size,
        decoration: BoxDecoration(
          shape: BoxShape.circle,
          color: gold.withValues(alpha: on ? 1 : 0.22),
          border: Border.all(color: gold, width: 1.5),
        ),
        child: Icon(prizeIcon, size: 17, color: on ? Colors.white : Color.lerp(gold, Colors.black, 0.35)),
      );
    } else if (on) {
      circle = Container(
        width: size,
        height: size,
        decoration: BoxDecoration(shape: BoxShape.circle, color: color),
        child: const Icon(Icons.check_rounded, size: 18, color: Colors.white),
      );
    } else {
      circle = Container(
        width: size,
        height: size,
        decoration: BoxDecoration(
          shape: BoxShape.circle,
          color: fresh.card,
          border: Border.all(color: fresh.line, width: 1.5),
        ),
      );
    }
    if (!on || still) return circle;

    return TweenAnimationBuilder<double>(
      tween: Tween(begin: 0, end: 1),
      duration: Duration(milliseconds: 380 + 70 * index),
      curve: Interval((70 * index) / (380 + 70 * index), 1, curve: Curves.easeOutBack),
      builder: (context, t, child) => Transform.scale(scale: 0.6 + 0.4 * t, child: Opacity(opacity: t.clamp(0.0, 1.0), child: child)),
      child: circle,
    );
  }
}

class _FilledPill extends StatelessWidget {
  const _FilledPill({required this.times});

  final int times;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final gold = theme.colorScheme.secondary;
    return DecoratedBox(
      decoration: BoxDecoration(color: gold.withValues(alpha: 0.2), borderRadius: AppRadius.pillAll),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: AppSpace.md, vertical: AppSpace.xs),
        child: Text(
          'customer.stamps.filled'.tr(args: ['$times']),
          style: theme.textTheme.labelLarge?.copyWith(fontWeight: FontWeight.w800),
        ),
      ),
    );
  }
}

class _CodeRow extends StatelessWidget {
  const _CodeRow({required this.code, required this.onUse});

  final StampCode code;
  final VoidCallback onUse;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final muted = !code.isAvailable;
    final expires = code.expiresAt;
    final status = switch (code.status) {
      'used' => 'customer.rewards.status_used'.tr(),
      'expired' => 'customer.rewards.status_expired'.tr(),
      _ => expires == null ? '' : 'customer.rewards.valid_until'.tr(args: [shortDate(expires.toLocal())]),
    };

    return Opacity(
      opacity: muted ? 0.55 : 1,
      child: Row(
        children: [
          SoftIconDisc(
            icon: _prizeIcon(code.kind),
            color: muted ? tokens.textMuted : theme.colorScheme.primary,
          ),
          const SizedBox(width: AppSpace.md),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(code.name, style: theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700)),
                Ltr(
                  child: SelectableText(
                    code.code,
                    style: theme.textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w700, letterSpacing: 1.2),
                  ),
                ),
                if (status.isNotEmpty)
                  Text(status, style: theme.textTheme.bodySmall?.copyWith(color: tokens.textMuted)),
              ],
            ),
          ),
          if (code.isAvailable)
            AppButton(
              key: StampKeys.use(code.id),
              label: 'customer.rewards.use'.tr(),
              variant: AppButtonVariant.secondary,
              onPressed: onUse,
            ),
        ],
      ),
    );
  }
}
