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
    final scheme = theme.colorScheme;
    final primary = scheme.primary;
    final deep = Color.lerp(primary, Colors.black, 0.5) ?? primary;
    final live = (event != null && event.isEvent) ? event : null;
    final accent = live == null ? scheme.secondary : brandColor(live.accent);
    final headline = live?.headline;
    final hero = action != null;
    final wide = MediaQuery.sizeOf(context).width >= 760;
    const onHero = Colors.white;

    final titleStyle = (hero ? theme.textTheme.displaySmall : theme.textTheme.headlineSmall)?.copyWith(
      color: onHero,
      fontWeight: FontWeight.w800,
      letterSpacing: hero ? -1 : -0.4,
      height: hero ? 1.06 : 1.15,
      fontSize: hero && wide ? 44 : null,
    );

    return DecoratedBox(
      key: StoreIntroKeys.intro,
      decoration: BoxDecoration(
        borderRadius: const BorderRadius.all(Radius.circular(28)),
        boxShadow: [BoxShadow(color: primary.withValues(alpha: 0.22), blurRadius: 28, offset: const Offset(0, 12))],
      ),
      child: ClipRRect(
        borderRadius: const BorderRadius.all(Radius.circular(28)),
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
              // A warm glow behind the words, in the accent colour.
              PositionedDirectional(
                top: -120,
                start: -80,
                child: IgnorePointer(
                  child: Container(
                    width: 320,
                    height: 320,
                    decoration: BoxDecoration(
                      shape: BoxShape.circle,
                      gradient: RadialGradient(
                        colors: [accent.withValues(alpha: 0.28), accent.withValues(alpha: 0)],
                      ),
                    ),
                  ),
                ),
              ),
              // The Sufra plate, large and quiet, in the corner.
              PositionedDirectional(
                end: -48,
                bottom: -56,
                child: Opacity(
                  opacity: 0.14,
                  child: SufraMark(size: hero ? 260 : 190, plate: onHero, rim: accent, semanticLabel: null),
                ),
              ),
              Padding(
                padding: EdgeInsets.all(hero ? AppSpace.xl : AppSpace.lg + 4),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    if (headline != null) ...[
                      _EventRibbon(headline: headline, accent: accent),
                      const SizedBox(height: AppSpace.lg),
                    ],
                    Text(title ?? 'customer.intro.title'.tr(), style: titleStyle),
                    const SizedBox(height: AppSpace.sm),
                    Text(
                      body ?? 'customer.intro.body'.tr(),
                      style: theme.textTheme.bodyMedium?.copyWith(
                        color: onHero.withValues(alpha: 0.82),
                        height: 1.45,
                      ),
                    ),
                    const SizedBox(height: AppSpace.lg),
                    Wrap(
                      spacing: AppSpace.sm,
                      runSpacing: AppSpace.sm,
                      children: [
                        _Perk(icon: Icons.bolt_rounded, label: 'customer.intro.perk_fast'.tr(), accent: accent),
                        _Perk(icon: Icons.near_me_rounded, label: 'customer.intro.perk_live'.tr(), accent: accent),
                        _Perk(icon: Icons.stars_rounded, label: 'customer.intro.perk_points'.tr(), accent: accent),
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
      ),
    );
  }
}

/// The home's slim event card: the live event's banner line on its deep
/// colour, only while HQ runs an event (National Day, Ramadan, Eid…). Takes
/// no space otherwise. The home no longer shows the big intro card, so this
/// keeps the event visible there.
class EventBanner extends ConsumerWidget {
  const EventBanner({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final event = ref.watch(storeThemeProvider).value;
    final headline = event != null && event.isEvent ? event.headline : null;
    if (event == null || headline == null) return const SizedBox.shrink();
    final primary = Theme.of(context).colorScheme.primary;
    final deep = Color.lerp(primary, Colors.black, 0.5) ?? primary;
    return Padding(
      padding: const EdgeInsets.only(top: AppSpace.lg),
      child: DecoratedBox(
        decoration: BoxDecoration(
          borderRadius: FreshStyle.cardRadius,
          gradient: LinearGradient(
            begin: AlignmentDirectional.centerStart,
            end: AlignmentDirectional.centerEnd,
            colors: [primary, deep],
          ),
          boxShadow: [BoxShadow(color: primary.withValues(alpha: 0.2), blurRadius: 18, offset: const Offset(0, 8))],
        ),
        child: Padding(
          padding: const EdgeInsets.all(AppSpace.md),
          child: Align(
            alignment: AlignmentDirectional.centerStart,
            child: _EventRibbon(headline: headline, accent: brandColor(event.accent)),
          ),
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
        borderRadius: FreshStyle.pill,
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

/// One reason to order here, as a soft glass pill on the hero.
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
        color: Colors.white.withValues(alpha: 0.12),
        borderRadius: FreshStyle.pill,
        border: Border.all(color: Colors.white.withValues(alpha: 0.14)),
      ),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: AppSpace.md, vertical: AppSpace.xs + 3),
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
                style: theme.textTheme.labelLarge?.copyWith(color: Colors.white, fontWeight: FontWeight.w600),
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

    final scale = MediaQuery.textScalerOf(context).scale(16) / 16;
    return Padding(
      padding: const EdgeInsets.only(top: AppSpace.xl),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          SectionHeader(title: 'customer.intro.offers_title'.tr()),
          SizedBox(
            height: 164 + (scale > 1 ? (scale - 1) * 48 : 0),
            child: ListView.separated(
              scrollDirection: Axis.horizontal,
              clipBehavior: Clip.none,
              padding: const EdgeInsets.only(top: AppSpace.md, bottom: AppSpace.md),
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
    final fresh = FreshStyle.of(context);
    final accent = brandColor(offer.brandColor);
    final slug = offer.brandSlug;

    return SizedBox(
      key: StoreIntroKeys.offer(offer.code),
      width: 280,
      child: SoftCard(
        padding: EdgeInsets.zero,
        onTap: slug == null ? null : () => context.go(AppRoutes.storefrontPath(slug)),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            // A strip of the brand's colour down the leading edge.
            Container(
              width: 6,
              decoration: BoxDecoration(
                gradient: LinearGradient(
                  begin: Alignment.topCenter,
                  end: Alignment.bottomCenter,
                  colors: [accent, Color.lerp(accent, Colors.black, 0.3) ?? accent],
                ),
              ),
            ),
            Expanded(
              child: Padding(
                padding: const EdgeInsetsDirectional.fromSTEB(AppSpace.lg, AppSpace.md, AppSpace.md, AppSpace.md),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Container(
                          width: 26,
                          height: 26,
                          decoration: BoxDecoration(color: accent.withValues(alpha: 0.12), shape: BoxShape.circle),
                          alignment: Alignment.center,
                          child: Icon(Icons.local_offer_rounded, size: 14, color: accent),
                        ),
                        const SizedBox(width: AppSpace.sm),
                        Expanded(
                          child: Text(
                            _detail(),
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: theme.textTheme.labelMedium?.copyWith(color: fresh.sub),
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
                        style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800, height: 1.2),
                      ),
                    ),
                    Tooltip(
                      message: 'customer.intro.copy'.tr(),
                      child: Pressable(
                        scale: 0.94,
                        semanticLabel: 'customer.intro.copy'.tr(),
                        onTap: () => unawaited(_copy(context)),
                        child: ConstrainedBox(
                          constraints: const BoxConstraints(minHeight: 36),
                          child: DecoratedBox(
                            decoration: BoxDecoration(
                              color: accent.withValues(alpha: 0.1),
                              borderRadius: FreshStyle.pill,
                              border: Border.all(color: accent.withValues(alpha: 0.4)),
                            ),
                            child: Padding(
                              padding: const EdgeInsets.symmetric(horizontal: AppSpace.md, vertical: AppSpace.xs + 2),
                              child: Row(
                                mainAxisSize: MainAxisSize.min,
                                children: [
                                  Text(
                                    offer.code,
                                    textDirection: kLtr,
                                    style: theme.textTheme.labelLarge?.copyWith(
                                      color: accent,
                                      letterSpacing: 1.2,
                                      fontWeight: FontWeight.w800,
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
                    ),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
