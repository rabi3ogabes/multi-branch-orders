import 'dart:async';

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/data_providers.dart';
import '../data/models.dart';
import '../shared/brand_theme.dart';
import '../shared/formatters.dart';
import '../shared/ltr.dart';
import '../shell/app_routes.dart';
import '../theme/store_theme_controller.dart';

/// The offers on the store's home. An offer list that can't load is simply
/// not shown: the brands below are what matters.
final storeOffersProvider = FutureProvider.autoDispose<List<StoreOffer>>((ref) async {
  try {
    return await ref.watch(customerApiProvider).offers();
  } on Object {
    return const [];
  }
}, retry: (_, _) => null);

/// Stable keys for tests.
abstract final class StoreIntroKeys {
  static const intro = ValueKey('store.intro');
  static const event = ValueKey('store.event');
  static ValueKey<String> offer(String code) => ValueKey('store.offer.$code');
}

/// The welcome banner at the top of the store: what this is, in one line,
/// and the three reasons to order here.
class StoreIntro extends ConsumerWidget {
  const StoreIntro({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final event = ref.watch(storeThemeProvider).value;
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final scheme = theme.colorScheme;

    return DecoratedBox(
      key: StoreIntroKeys.intro,
      decoration: BoxDecoration(
        borderRadius: AppRadius.xlAll,
        gradient: LinearGradient(
          begin: AlignmentDirectional.topStart,
          end: AlignmentDirectional.bottomEnd,
          colors: [scheme.primary.withValues(alpha: 0.18), tokens.surfaceRaised],
        ),
        border: Border.all(color: tokens.border.withValues(alpha: 0.6)),
      ),
      child: Padding(
        padding: const EdgeInsets.all(AppSpace.xl),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            if (event != null && event.isEvent && event.headline != null) ...[
              _EventRibbon(headline: event.headline!, accent: brandColor(event.accent)),
              const SizedBox(height: AppSpace.md),
            ],
            Text('customer.intro.eyebrow'.tr().toUpperCase(),
                style: theme.textTheme.labelMedium?.copyWith(color: scheme.primary, letterSpacing: 1.4)),
            const SizedBox(height: AppSpace.xs),
            Text('customer.intro.title'.tr(), style: theme.textTheme.headlineSmall),
            const SizedBox(height: AppSpace.xs),
            Text(
              'customer.intro.body'.tr(),
              style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
            ),
            const SizedBox(height: AppSpace.md),
            Wrap(
              spacing: AppSpace.lg,
              runSpacing: AppSpace.xs,
              children: [
                _Perk(icon: Icons.bolt_rounded, label: 'customer.intro.perk_fast'.tr()),
                _Perk(icon: Icons.near_me_rounded, label: 'customer.intro.perk_live'.tr()),
                _Perk(icon: Icons.stars_rounded, label: 'customer.intro.perk_points'.tr()),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

/// The live event's banner line (National Day, Ramadan, Eid…), set by HQ.
class _EventRibbon extends StatelessWidget {
  const _EventRibbon({required this.headline, required this.accent});

  final String headline;
  final Color accent;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    return DecoratedBox(
      key: StoreIntroKeys.event,
      decoration: BoxDecoration(color: scheme.primary, borderRadius: AppRadius.pillAll),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: AppSpace.md, vertical: AppSpace.sm),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            DecoratedBox(
              decoration: BoxDecoration(color: accent, shape: BoxShape.circle),
              child: const SizedBox.square(dimension: 10),
            ),
            const SizedBox(width: AppSpace.sm),
            Flexible(
              child: Text(
                headline,
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                style: Theme.of(context).textTheme.labelLarge?.copyWith(color: scheme.onPrimary),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _Perk extends StatelessWidget {
  const _Perk({required this.icon, required this.label});

  final IconData icon;
  final String label;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Icon(icon, size: 18, color: theme.colorScheme.primary),
        const SizedBox(width: AppSpace.xs),
        Flexible(
          child: Text(
            label,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: theme.textTheme.labelLarge,
          ),
        ),
      ],
    );
  }
}

/// "Offers for you": a row of offer cards with their codes. A tap on the
/// code copies it; a tap on a brand's card opens that brand. Takes no space
/// when there are no offers.
class OffersStrip extends ConsumerWidget {
  const OffersStrip({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final offers = ref.watch(storeOffersProvider).value ?? const <StoreOffer>[];
    if (offers.isEmpty) return const SizedBox.shrink();

    final theme = Theme.of(context);
    return Padding(
      padding: const EdgeInsets.only(top: AppSpace.lg),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text('customer.intro.offers_title'.tr(), style: theme.textTheme.titleMedium),
          const SizedBox(height: AppSpace.sm),
          SizedBox(
            height: 148,
            child: ListView.separated(
              scrollDirection: Axis.horizontal,
              itemCount: offers.length,
              separatorBuilder: (_, _) => const SizedBox(width: AppSpace.md),
              itemBuilder: (context, i) => _OfferCard(offer: offers[i]),
            ),
          ),
        ],
      ),
    );
  }
}

class _OfferCard extends StatelessWidget {
  const _OfferCard({required this.offer});

  final StoreOffer offer;

  String _detail() {
    final parts = <String>[
      offer.brandName ?? 'customer.intro.every_brand'.tr(),
      if (offer.firstOrderOnly) 'customer.intro.first_order'.tr(),
      if (offer.expiresAt case final DateTime ends)
        'customer.intro.until'.tr(args: [shortDate(ends)]),
    ];
    return parts.join(' · ');
  }

  Future<void> _copy(BuildContext context) async {
    final messenger = ScaffoldMessenger.of(context);
    await Clipboard.setData(ClipboardData(text: offer.code));
    unawaited(AppHaptics.success());
    messenger
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text('customer.intro.copied'.tr(args: [offer.code]))));
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final accent = brandColor(offer.brandColor);
    final slug = offer.brandSlug;

    return SizedBox(
      key: StoreIntroKeys.offer(offer.code),
      width: 280,
      child: Material(
        color: tokens.surfaceRaised,
        shape: RoundedRectangleBorder(
          borderRadius: AppRadius.lgAll,
          side: BorderSide(color: accent.withValues(alpha: 0.35)),
        ),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: slug == null ? null : () => context.go(AppRoutes.storefrontPath(slug)),
          child: Padding(
            padding: const EdgeInsets.all(AppSpace.lg),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    Icon(Icons.local_offer_rounded, size: 18, color: accent),
                    const SizedBox(width: AppSpace.xs),
                    Expanded(
                      child: Text(
                        _detail(),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: theme.textTheme.labelMedium?.copyWith(color: tokens.textMuted),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: AppSpace.sm),
                Expanded(
                  child: Text(
                    offer.headline,
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                    style: theme.textTheme.titleMedium,
                  ),
                ),
                Tooltip(
                  message: 'customer.intro.copy'.tr(),
                  child: InkWell(
                    borderRadius: AppRadius.pillAll,
                    onTap: () => unawaited(_copy(context)),
                    child: DecoratedBox(
                      decoration: BoxDecoration(
                        color: accent.withValues(alpha: 0.12),
                        borderRadius: AppRadius.pillAll,
                      ),
                      child: Padding(
                        padding: const EdgeInsets.symmetric(horizontal: AppSpace.md, vertical: AppSpace.xs),
                        child: Row(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Text(
                              offer.code,
                              textDirection: kLtr,
                              style: theme.textTheme.labelLarge?.copyWith(
                                color: accent,
                                letterSpacing: 1.2,
                                fontWeight: FontWeight.w700,
                              ),
                            ),
                            const SizedBox(width: AppSpace.xs),
                            Icon(Icons.copy_rounded, size: 16, color: accent),
                          ],
                        ),
                      ),
                    ),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
