import 'dart:async';
import 'dart:math' as math;

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/data_providers.dart';
import '../data/models.dart';
import '../location/location_controller.dart';
import '../location/location_picker_sheet.dart';
import '../shared/brand_theme.dart';
import '../shared/failure_text.dart';
import '../shared/formatters.dart';
import '../shell/app_routes.dart';
import '../storefront/feature_kit.dart';
import 'store_intro.dart';

/// Completes once the saved point (if any) is restored, so the page never
/// flashes the "where are you?" step to a returning customer.
final foodCourtLocationReadyProvider = FutureProvider.autoDispose<void>((ref) {
  ref.watch(locationControllerProvider.notifier);
  return ref.read(locationControllerProvider.notifier).ready;
});

/// C1 at the customer's point; null until there is a point.
final foodCourtProvider = FutureProvider.autoDispose<List<FoodCourtEntry>?>((ref) async {
  final point = ref.watch(
    locationControllerProvider.select((l) => l == null ? null : (l.lat, l.lng)),
  );
  if (point == null) return null;
  return ref.watch(customerApiProvider).foodCourt(lat: point.$1, lng: point.$2);
}, retry: featureRetry);

/// Stable keys for tests.
abstract final class FoodCourtKeys {
  static const detect = ValueKey('foodcourt.detect');
  static const pick = ValueKey('foodcourt.pick');
  static const change = ValueKey('foodcourt.change');
  static const empty = ValueKey('foodcourt.empty');
  static ValueKey<String> brand(String slug) => ValueKey('foodcourt.brand.$slug');
  static ValueKey<String> filter(HomeFilter f) => ValueKey('foodcourt.filter.${f.name}');
  static const noMatch = ValueKey('foodcourt.no_match');
}

/// The quick filters above the restaurant list.
enum HomeFilter { open, freeDelivery, offers, fast }

/// The restaurants that pass every filter in [filters]. [offerSlugs] are the
/// brands with an offer of their own; an offer for every brand counts for
/// all of them.
List<FoodCourtEntry> filterEntries(
  List<FoodCourtEntry> entries,
  Set<HomeFilter> filters, {
  Set<String> offerSlugs = const {},
  bool offerForAll = false,
}) => [
  for (final e in entries)
    if (filters.every(
      (f) => switch (f) {
        HomeFilter.open => e.open,
        HomeFilter.freeDelivery => e.deliveryFee == 0,
        HomeFilter.offers => offerForAll || offerSlugs.contains(e.brand.slug),
        HomeFilter.fast => (e.etaMin ?? 999) <= 30,
      },
    ))
      e,
];

/// `/`: location first, then every brand that delivers there, with ETA,
/// fee and minimum order. Closed brands are dimmed with their opening time.
class FoodCourtScreen extends ConsumerWidget {
  const FoodCourtScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final ready = ref.watch(foodCourtLocationReadyProvider);
    final location = ref.watch(locationControllerProvider);
    final Widget body;
    if (ready.isLoading && location == null) {
      body = const _GridSkeleton();
    } else if (location == null) {
      body = const _LocationFirst();
    } else {
      body = _BrandsView(location: location);
    }
    return Scaffold(
      body: AnimatedSwitcher(
        duration: AppMotion.base,
        switchInCurve: AppMotion.standard,
        child: KeyedSubtree(key: ValueKey(body.runtimeType), child: body),
      ),
    );
  }
}

class _LocationFirst extends ConsumerStatefulWidget {
  const _LocationFirst();

  @override
  ConsumerState<_LocationFirst> createState() => _LocationFirstState();
}

class _LocationFirstState extends ConsumerState<_LocationFirst> {
  bool _detecting = false;
  String? _issue;

  Future<void> _detect() async {
    setState(() {
      _detecting = true;
      _issue = null;
    });
    final controller = ref.read(locationControllerProvider.notifier);
    final picked = await controller.detect();
    if (!mounted) return;
    setState(() {
      _detecting = false;
      _issue = picked != null
          ? null
          : (controller.lastIssue == LocationIssue.denied
                ? 'customer.location.denied'.tr()
                : 'customer.location.unavailable'.tr());
    });
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final primary = theme.colorScheme.primary;
    final issue = _issue;
    return Center(
      child: SingleChildScrollView(
        padding: const EdgeInsets.symmetric(vertical: AppSpace.xxl),
        child: ContentFrame(
          maxWidth: 520,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              DecoratedBox(
                decoration: BoxDecoration(
                  shape: BoxShape.circle,
                  gradient: RadialGradient(
                    colors: [primary.withValues(alpha: 0.22), primary.withValues(alpha: 0.04)],
                  ),
                ),
                child: Padding(
                  padding: const EdgeInsets.all(AppSpace.xxl),
                  child: Icon(Icons.place_rounded, size: 56, color: primary),
                ),
              ),
              const SizedBox(height: AppSpace.xl),
              Text(
                'customer.foodcourt.ask_title'.tr(),
                textAlign: TextAlign.center,
                style: theme.textTheme.headlineMedium,
              ),
              const SizedBox(height: AppSpace.sm),
              Text(
                'customer.foodcourt.ask_body'.tr(),
                textAlign: TextAlign.center,
                style: theme.textTheme.bodyLarge?.copyWith(color: tokens.textMuted),
              ),
              const SizedBox(height: AppSpace.xl),
              AppButton(
                key: FoodCourtKeys.detect,
                label: 'customer.location.use_mine'.tr(),
                icon: Icons.my_location_rounded,
                size: AppButtonSize.large,
                expand: true,
                isLoading: _detecting,
                onPressed: () => unawaited(_detect()),
              ),
              const SizedBox(height: AppSpace.md),
              AppButton(
                key: FoodCourtKeys.pick,
                label: 'customer.foodcourt.pick_on_map'.tr(),
                icon: Icons.map_outlined,
                variant: AppButtonVariant.secondary,
                size: AppButtonSize.large,
                expand: true,
                onPressed: () => unawaited(showLocationPicker(context)),
              ),
              if (issue != null) ...[
                const SizedBox(height: AppSpace.lg),
                Text(
                  issue,
                  textAlign: TextAlign.center,
                  style: theme.textTheme.bodyMedium?.copyWith(color: tokens.danger),
                ),
              ],
              const SizedBox(height: AppSpace.xxl),
              const StoreIntro(),
              const OffersStrip(),
            ],
          ),
        ),
      ),
    );
  }
}

class _BrandsView extends ConsumerStatefulWidget {
  const _BrandsView({required this.location});

  final PickedLocation location;

  @override
  ConsumerState<_BrandsView> createState() => _BrandsViewState();
}

class _BrandsViewState extends ConsumerState<_BrandsView> {
  final Set<HomeFilter> _filters = {};

  void _toggle(HomeFilter f) {
    unawaited(AppHaptics.tap());
    setState(() => _filters.contains(f) ? _filters.remove(f) : _filters.add(f));
  }

  @override
  Widget build(BuildContext context) {
    final location = widget.location;
    final offers = ref.watch(storeOffersProvider).value ?? const <StoreOffer>[];
    final offerSlugs = {
      for (final o in offers)
        if (o.brandSlug case final slug?) slug,
    };
    final offerForAll = offers.any((o) => o.brandSlug == null);
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final brands = ref.watch(foodCourtProvider);
    final width = MediaQuery.sizeOf(context).width;
    final columns = math.max(1, math.min(3, (math.min(width, kContentMaxWidth) / 340).floor()));
    final place = location.label.isEmpty ? 'customer.location.current'.tr() : location.label;

    final openCount = brands.value?.where((e) => e.open).length;
    final header = Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const SizedBox(height: AppSpace.xl),
        Text(
          _greeting(DateTime.now()),
          style: theme.textTheme.titleSmall?.copyWith(color: tokens.textMuted),
        ),
        const SizedBox(height: AppSpace.xxs),
        Text(
          'customer.foodcourt.title'.tr(),
          style: theme.textTheme.headlineMedium?.copyWith(
            fontWeight: FontWeight.w800,
            letterSpacing: -0.6,
          ),
        ),
        const SizedBox(height: AppSpace.xs),
        Row(
          children: [
            Icon(Icons.place_rounded, size: 18, color: theme.colorScheme.primary),
            const SizedBox(width: AppSpace.xs),
            Flexible(
              child: Text(
                '${'customer.foodcourt.delivering_to'.tr()} $place',
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
              ),
            ),
            TextButton(
              key: FoodCourtKeys.change,
              style: TextButton.styleFrom(
                visualDensity: VisualDensity.compact,
                padding: const EdgeInsets.symmetric(horizontal: AppSpace.sm),
              ),
              onPressed: () => unawaited(showLocationPicker(context)),
              child: Text('customer.foodcourt.change'.tr()),
            ),
          ],
        ),
        const SizedBox(height: AppSpace.lg),
        const StoreIntro(),
        const OffersStrip(),
        const SizedBox(height: AppSpace.xxl),
        Row(
          crossAxisAlignment: CrossAxisAlignment.baseline,
          textBaseline: TextBaseline.alphabetic,
          children: [
            Expanded(
              child: Text(
                'customer.foodcourt.near_you'.tr(),
                style: theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w800),
              ),
            ),
            if (openCount != null && openCount > 0)
              Text(
                'customer.foodcourt.open_count'.tr(args: ['$openCount']),
                style: theme.textTheme.labelLarge?.copyWith(color: tokens.success),
              ),
          ],
        ),
        const SizedBox(height: AppSpace.md),
        _FilterBar(
          selected: _filters,
          showOffers: offers.isNotEmpty,
          onToggle: _toggle,
        ),
        const SizedBox(height: AppSpace.lg),
      ],
    );

    final Widget content = switch (brands) {
      AsyncData(value: final List<FoodCourtEntry> value) when value.isEmpty => Padding(
        key: FoodCourtKeys.empty,
        padding: const EdgeInsets.symmetric(vertical: AppSpace.xxl),
        child: EmptyState(
          icon: Icons.travel_explore_rounded,
          title: 'customer.foodcourt.empty_title'.tr(),
          message: 'customer.foodcourt.empty_body'.tr(),
          actionLabel: 'customer.foodcourt.change'.tr(),
          onAction: () => unawaited(showLocationPicker(context)),
        ),
      ),
      AsyncData(value: final List<FoodCourtEntry> value) => switch (filterEntries(
        value,
        _filters,
        offerSlugs: offerSlugs,
        offerForAll: offerForAll,
      )) {
        final shown when shown.isEmpty => Padding(
          key: FoodCourtKeys.noMatch,
          padding: const EdgeInsets.symmetric(vertical: AppSpace.xxl),
          child: EmptyState(
            icon: Icons.filter_alt_off_rounded,
            title: 'customer.foodcourt.no_match_title'.tr(),
            message: 'customer.foodcourt.no_match_body'.tr(),
            actionLabel: 'customer.foodcourt.clear_filters'.tr(),
            onAction: () => setState(_filters.clear),
          ),
        ),
        final shown => _BrandGrid(
          entries: shown,
          columns: columns,
          offerSlugs: offerForAll ? null : offerSlugs,
        ),
      },
      AsyncError(:final error) => Padding(
        padding: const EdgeInsets.symmetric(vertical: AppSpace.xxl),
        child: ErrorState(
          title: 'customer.foodcourt.error'.tr(),
          message: failureText(error),
          retryLabel: 'actions.retry'.tr(),
          onRetry: () => ref.invalidate(foodCourtProvider),
        ),
      ),
      _ => _BrandGridSkeleton(columns: columns),
    };

    return RefreshIndicator(
      onRefresh: () async {
        ref
          ..invalidate(foodCourtProvider)
          ..invalidate(storeOffersProvider);
        await ref.read(foodCourtProvider.future);
      },
      child: ListView(
        padding: const EdgeInsets.only(bottom: AppSpace.xxxl),
        children: [
          ContentFrame(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [header, content],
            ),
          ),
        ],
      ),
    );
  }
}

/// "Good morning / afternoon / evening", by the phone's clock.
String _greeting(DateTime now) => switch (now.hour) {
  >= 5 && < 12 => 'customer.foodcourt.greet_morning'.tr(),
  >= 12 && < 17 => 'customer.foodcourt.greet_afternoon'.tr(),
  _ => 'customer.foodcourt.greet_evening'.tr(),
};

/// One row of quick filters that scrolls sideways on phones.
class _FilterBar extends StatelessWidget {
  const _FilterBar({required this.selected, required this.showOffers, required this.onToggle});

  final Set<HomeFilter> selected;
  final bool showOffers;
  final ValueChanged<HomeFilter> onToggle;

  @override
  Widget build(BuildContext context) {
    final filters = [
      (HomeFilter.open, Icons.storefront_rounded, 'customer.foodcourt.filter_open'),
      (HomeFilter.fast, Icons.bolt_rounded, 'customer.foodcourt.filter_fast'),
      (HomeFilter.freeDelivery, Icons.delivery_dining_rounded, 'customer.foodcourt.filter_free'),
      if (showOffers) (HomeFilter.offers, Icons.local_offer_rounded, 'customer.foodcourt.filter_offers'),
    ];
    return SingleChildScrollView(
      scrollDirection: Axis.horizontal,
      clipBehavior: Clip.none,
      child: Row(
        children: [
          for (final (i, (filter, icon, label)) in filters.indexed) ...[
            if (i > 0) const SizedBox(width: AppSpace.sm),
            _FilterChip(
              key: FoodCourtKeys.filter(filter),
              icon: icon,
              label: label.tr(),
              selected: selected.contains(filter),
              onTap: () => onToggle(filter),
            ),
          ],
        ],
      ),
    );
  }
}

class _FilterChip extends StatelessWidget {
  const _FilterChip({
    super.key,
    required this.icon,
    required this.label,
    required this.selected,
    required this.onTap,
  });

  final IconData icon;
  final String label;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final primary = theme.colorScheme.primary;
    final fg = selected ? theme.colorScheme.onPrimary : tokens.text;
    return Semantics(
      selected: selected,
      button: true,
      child: AnimatedContainer(
        duration: AppMotion.fast,
        curve: AppMotion.standard,
        decoration: BoxDecoration(
          color: selected ? primary : tokens.surfaceRaised,
          borderRadius: AppRadius.pillAll,
          border: Border.all(color: selected ? primary : tokens.border),
        ),
        child: Material(
          type: MaterialType.transparency,
          child: InkWell(
            borderRadius: AppRadius.pillAll,
            onTap: onTap,
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: AppSpace.md, vertical: AppSpace.sm),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Icon(selected ? Icons.check_rounded : icon, size: 18, color: selected ? fg : primary),
                  const SizedBox(width: AppSpace.xs),
                  Text(
                    label,
                    style: theme.textTheme.labelLarge?.copyWith(
                      color: fg,
                      fontWeight: FontWeight.w700,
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

class _BrandGrid extends StatelessWidget {
  const _BrandGrid({required this.entries, required this.columns, this.offerSlugs});

  final List<FoodCourtEntry> entries;
  final int columns;

  /// Brands to badge with "Offer"; null when an offer covers every brand
  /// (then the badge says nothing).
  final Set<String>? offerSlugs;

  @override
  Widget build(BuildContext context) {
    final rows = <List<FoodCourtEntry>>[
      for (var i = 0; i < entries.length; i += columns)
        entries.sublist(i, math.min(i + columns, entries.length)),
    ];
    return Column(
      children: [
        for (final (rowIndex, row) in rows.indexed)
          Padding(
            padding: const EdgeInsets.only(bottom: AppSpace.lg),
            child: IntrinsicHeight(
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  for (var i = 0; i < columns; i++) ...[
                    if (i > 0) const SizedBox(width: AppSpace.lg),
                    Expanded(
                      child: i < row.length
                          ? _Appear(
                              delay: Duration(milliseconds: 40 * (rowIndex * columns + i)),
                              child: _BrandCard(
                                entry: row[i],
                                hasOffer: offerSlugs?.contains(row[i].brand.slug) ?? false,
                              ),
                            )
                          : const SizedBox.shrink(),
                    ),
                  ],
                ],
              ),
            ),
          ),
      ],
    );
  }
}

/// Fades and lifts a card in once, staggered by [delay] (capped).
class _Appear extends StatelessWidget {
  const _Appear({required this.delay, required this.child});

  final Duration delay;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    final capped = delay > const Duration(milliseconds: 320)
        ? const Duration(milliseconds: 320)
        : delay;
    final total = AppMotion.slow + capped;
    final start = capped.inMilliseconds / total.inMilliseconds;
    return TweenAnimationBuilder<double>(
      tween: Tween<double>(begin: 0, end: 1),
      duration: total,
      curve: Interval(start, 1, curve: AppMotion.standard),
      builder: (context, t, child) => Opacity(
        opacity: t,
        child: Transform.translate(offset: Offset(0, (1 - t) * 12), child: child),
      ),
      child: child,
    );
  }
}

class _BrandCard extends StatelessWidget {
  const _BrandCard({required this.entry, this.hasOffer = false});

  final FoodCourtEntry entry;
  final bool hasOffer;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final brand = entry.brand;
    final color = brandColor(brand.primaryColor);
    final deep = Color.lerp(color, Colors.black, 0.4) ?? color;
    final cover = brand.coverUrl;
    final open = entry.open;
    final opensAt = entry.opensAt;
    final eta = entry.etaMin;
    final free = entry.deliveryFee == 0;

    final card = DecoratedBox(
      decoration: const BoxDecoration(borderRadius: AppRadius.lgAll, boxShadow: AppShadows.sm),
      child: Material(
        color: tokens.surfaceRaised,
        clipBehavior: Clip.antiAlias,
        shape: RoundedRectangleBorder(
          borderRadius: AppRadius.lgAll,
          side: BorderSide(color: tokens.border.withValues(alpha: 0.5)),
        ),
        child: InkWell(
          key: FoodCourtKeys.brand(brand.slug),
          onTap: () => context.go(AppRoutes.storefrontPath(brand.slug)),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              SizedBox(
                height: 168,
                child: Stack(
                  fit: StackFit.expand,
                  children: [
                    DecoratedBox(
                      decoration: BoxDecoration(
                        gradient: LinearGradient(
                          begin: AlignmentDirectional.topStart,
                          end: AlignmentDirectional.bottomEnd,
                          colors: [color, deep],
                        ),
                      ),
                    ),
                    if (cover != null)
                      Image.network(
                        cover,
                        fit: BoxFit.cover,
                        errorBuilder: (_, _, _) => const SizedBox.shrink(),
                      ),
                    // A soft shade at the foot of the photo, so the logo
                    // always sits on something calm.
                    const DecoratedBox(
                      decoration: BoxDecoration(
                        gradient: LinearGradient(
                          begin: Alignment.topCenter,
                          end: Alignment.bottomCenter,
                          stops: [0.5, 1],
                          colors: [Color(0x00000000), Color(0x59000000)],
                        ),
                      ),
                    ),
                    PositionedDirectional(
                      start: AppSpace.lg,
                      bottom: AppSpace.md,
                      child: DecoratedBox(
                        decoration: BoxDecoration(
                          borderRadius: BorderRadius.circular(18),
                          border: Border.all(color: tokens.surfaceRaised, width: 3),
                          boxShadow: AppShadows.md,
                        ),
                        child: BrandMark(
                          name: brand.name,
                          logoUrl: brand.logoUrl,
                          color: color,
                          size: 56,
                        ),
                      ),
                    ),
                    if (hasOffer)
                      PositionedDirectional(
                        top: AppSpace.md,
                        start: AppSpace.md,
                        child: _PhotoPill(
                          icon: Icons.local_offer_rounded,
                          label: 'customer.foodcourt.offer_badge'.tr(),
                          accent: AppPalette.gold,
                        ),
                      ),
                    PositionedDirectional(
                      top: AppSpace.md,
                      end: AppSpace.md,
                      child: open
                          ? (eta == null
                                ? const SizedBox.shrink()
                                : _PhotoPill(
                                    icon: Icons.schedule_rounded,
                                    label: 'customer.common.minutes'.tr(args: ['$eta']),
                                  ))
                          : StatusChip(
                              tone: StatusTone.warning,
                              icon: Icons.nightlight_round,
                              label: opensAt == null
                                  ? 'customer.store.closed'.tr()
                                  : 'customer.store.opens_at'.tr(args: [clockTime(opensAt)]),
                            ),
                    ),
                  ],
                ),
              ),
              Padding(
                padding: const EdgeInsets.fromLTRB(
                  AppSpace.lg,
                  AppSpace.md,
                  AppSpace.lg,
                  AppSpace.lg,
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      brand.name,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: theme.textTheme.titleMedium?.copyWith(
                        fontWeight: FontWeight.w800,
                        letterSpacing: -0.2,
                      ),
                    ),
                    if (brand.tagline != null) ...[
                      const SizedBox(height: AppSpace.xxs),
                      Text(
                        brand.tagline!,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: theme.textTheme.bodySmall?.copyWith(color: tokens.textMuted),
                      ),
                    ],
                    const SizedBox(height: AppSpace.md),
                    Wrap(
                      spacing: AppSpace.md,
                      runSpacing: AppSpace.xs,
                      children: [
                        _Fact(
                          icon: Icons.delivery_dining_rounded,
                          text: free
                              ? 'customer.store.free_delivery'.tr()
                              : moneyLabel(context, entry.deliveryFee, entry.currency),
                          color: free ? tokens.success : null,
                        ),
                        if (entry.minOrder > 0)
                          _Fact(
                            icon: Icons.shopping_basket_outlined,
                            text: 'customer.store.min_order'.tr(
                              args: [moneyLabel(context, entry.minOrder, entry.currency)],
                            ),
                          ),
                      ],
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );

    return Semantics(
      label: open ? null : 'customer.store.closed'.tr(),
      child: AnimatedOpacity(
        duration: AppMotion.base,
        opacity: open ? 1 : 0.6,
        child: card,
      ),
    );
  }
}

/// A small frosted label on a brand's photo (the delivery time).
class _PhotoPill extends StatelessWidget {
  const _PhotoPill({required this.icon, required this.label, this.accent});

  final IconData icon;
  final String label;
  final Color? accent;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    return DecoratedBox(
      decoration: BoxDecoration(
        color: tokens.surfaceRaised.withValues(alpha: 0.94),
        borderRadius: AppRadius.pillAll,
        boxShadow: AppShadows.sm,
      ),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: AppSpace.md, vertical: AppSpace.xs + 1),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(icon, size: 15, color: accent ?? theme.colorScheme.primary),
            const SizedBox(width: AppSpace.xs),
            Text(
              label,
              style: theme.textTheme.labelMedium?.copyWith(fontWeight: FontWeight.w700),
            ),
          ],
        ),
      ),
    );
  }
}

class _Fact extends StatelessWidget {
  const _Fact({required this.icon, required this.text, this.color});

  final IconData icon;
  final String text;

  /// Highlights good news (free delivery); muted otherwise.
  final Color? color;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tone = color ?? AppTokens.of(context).textMuted;
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Icon(icon, size: 16, color: tone),
        const SizedBox(width: AppSpace.xs),
        Text(
          text,
          style: theme.textTheme.bodySmall?.copyWith(
            color: tone,
            fontWeight: color == null ? null : FontWeight.w700,
          ),
        ),
      ],
    );
  }
}

class _BrandGridSkeleton extends StatelessWidget {
  const _BrandGridSkeleton({required this.columns});

  final int columns;

  @override
  Widget build(BuildContext context) {
    return SkeletonScope(
      child: Column(
        children: [
          for (var r = 0; r < 2; r++)
            Padding(
              padding: const EdgeInsets.only(bottom: AppSpace.lg),
              child: Row(
                children: [
                  for (var i = 0; i < columns; i++) ...[
                    if (i > 0) const SizedBox(width: AppSpace.lg),
                    const Expanded(child: Skeleton(height: 260, radius: AppRadius.lg)),
                  ],
                ],
              ),
            ),
        ],
      ),
    );
  }
}

class _GridSkeleton extends StatelessWidget {
  const _GridSkeleton();

  @override
  Widget build(BuildContext context) {
    return const ContentFrame(
      child: Padding(
        padding: EdgeInsets.only(top: AppSpace.xxl),
        child: _BrandGridSkeleton(columns: 1),
      ),
    );
  }
}
