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

/// The hero at the top of the store: what Sufra is, in one line, and the
/// three reasons to order here, on the store's deep colour. During an event
/// (National Day, Ramadan, Eid…) it wears that event's colours and banner.
class StoreIntro extends ConsumerWidget {
  const StoreIntro({super.key, this.title, this.body, this.action});

  /// Replace the usual line and its body (the landing page says more).
  final String? title;
  final String? body;

  /// Shown under the perks, inside the hero: the landing page's location step.
  final Widget? action;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final event = ref.watch(storeThemeProvider).value;
    final theme = Theme.of(context);
    final primary = theme.colorScheme.primary;
    final deep = Color.lerp(primary, Colors.black, 0.45) ?? primary;
    final live = (event != null && event.isEvent) ? event : null;
    final accent = live == null ? AppPalette.gold : brandColor(live.accent);
    final headline = live?.headline;
    const onHero = Colors.white;

    return ClipRRect(
      key: StoreIntroKeys.intro,
      borderRadius: AppRadius.xlAll,
      child: DecoratedBox(
        decoration: BoxDecoration(
          gradient: LinearGradient(
            begin: AlignmentDirectional.topStart,
            end: AlignmentDirectional.bottomEnd,
            colors: [primary, deep],
          ),
        ),
        child: Stack(
          children: [
            // The Sufra plate, large and quiet, in the corner.
            PositionedDirectional(
              end: -48,
              bottom: -56,
              child: Opacity(
                opacity: 0.16,
                child: SufraMark(size: 210, plate: onHero, rim: accent, semanticLabel: null),
              ),
            ),
            Padding(
              padding: const EdgeInsets.all(AppSpace.xl),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  if (headline != null) ...[
                    _EventRibbon(headline: headline, accent: accent),
                    const SizedBox(height: AppSpace.lg),
                  ],
                  Text(
                    title ?? 'customer.intro.title'.tr(),
                    style: theme.textTheme.headlineSmall?.copyWith(
                      color: onHero,
                      fontWeight: FontWeight.w800,
                      letterSpacing: -0.4,
                      height: 1.15,
                    ),
                  ),
                  const SizedBox(height: AppSpace.sm),
                  Text(
                    body ?? 'customer.intro.body'.tr(),
                    style: theme.textTheme.bodyMedium?.copyWith(
                      color: onHero.withValues(alpha: 0.78),
                    ),
                  ),
                  const SizedBox(height: AppSpace.lg),
                  Wrap(
                    spacing: AppSpace.sm,
                    runSpacing: AppSpace.sm,
                    children: [
                      _Perk(
                        icon: Icons.bolt_rounded,
                        label: 'customer.intro.perk_fast'.tr(),
                        accent: accent,
                      ),
                      _Perk(
                        icon: Icons.near_me_rounded,
                        label: 'customer.intro.perk_live'.tr(),
                        accent: accent,
                      ),
                      _Perk(
                        icon: Icons.stars_rounded,
                        label: 'customer.intro.perk_points'.tr(),
                        accent: accent,
                      ),
                    ],
                  ),
                  if (action case final action?) ...[
                    const SizedBox(height: AppSpace.xl),
                    action,
                  ],
                ],
              ),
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
    return DecoratedBox(
      key: StoreIntroKeys.event,
      decoration: BoxDecoration(
        color: Colors.white.withValues(alpha: 0.12),
        borderRadius: AppRadius.pillAll,
        border: Border.all(color: accent.withValues(alpha: 0.7)),
      ),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: AppSpace.md, vertical: AppSpace.sm),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(Icons.celebration_rounded, size: 16, color: accent),
            const SizedBox(width: AppSpace.sm),
            Flexible(
              child: Text(
                headline,
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                style: Theme.of(context).textTheme.labelLarge?.copyWith(
                  color: Colors.white,
                  fontWeight: FontWeight.w700,
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// One reason to order here, as a soft chip on the hero.
class _Perk extends StatelessWidget {
  const _Perk({required this.icon, required this.label, required this.accent});

  final IconData icon;
  final String label;
  final Color accent;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return DecoratedBox(
      decoration: BoxDecoration(
        color: Colors.white.withValues(alpha: 0.1),
        borderRadius: AppRadius.pillAll,
      ),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: AppSpace.md, vertical: AppSpace.xs + 2),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(icon, size: 16, color: accent),
            const SizedBox(width: AppSpace.xs),
            Flexible(
              child: Text(
                label,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: theme.textTheme.labelLarge?.copyWith(color: Colors.white),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// "Offers for you": a row of offer cards with their codes. A tap on the
/// code copies it; a tap on a brand's card opens that brand. Takes no space
/// when there are no offers.
class OffersStrip extends ConsumerWidget {
  const OffersStrip({super.key, this.brandSlug});

  /// On a brand's page: only that brand's offers and those for every brand.
  final String? brandSlug;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final all = ref.watch(storeOffersProvider).value ?? const <StoreOffer>[];
    final slug = brandSlug;
    final offers = slug == null
        ? all
        : [for (final o in all) if (o.brandSlug == null || o.brandSlug == slug) o];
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
