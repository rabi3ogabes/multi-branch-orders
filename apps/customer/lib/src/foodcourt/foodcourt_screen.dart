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
import '../orders/orders_providers.dart';
import '../shared/brand_theme.dart';
import '../shared/failure_text.dart';
import '../shared/formatters.dart';
import '../shell/app_routes.dart';
import '../storefront/feature_kit.dart';
import '../storefront/search_normalizer.dart';
import 'store_intro.dart';

/// Completes once the saved point (if any) is restored, so the page never
/// flashes the "where are you?" step to a returning customer.
final foodCourtLocationReadyProvider = FutureProvider.autoDispose<void>((ref) {
  ref.watch(locationControllerProvider.notifier);
  return ref.read(locationControllerProvider.notifier).ready;
});

/// C1 at the customer's point; null until there is a point.
/// Every restaurant, for the landing page. One that can't load leaves the
/// section out: the location step is what matters there.
final allBrandsProvider = FutureProvider.autoDispose<List<BrandSummary>>((ref) async {
  try {
    return await ref.watch(customerApiProvider).brands();
  } on Object {
    return const [];
  }
}, retry: (_, _) => null);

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
  static const search = ValueKey('foodcourt.search');
  static const sort = ValueKey('foodcourt.sort');
  static ValueKey<String> sortOption(HomeSort s) => ValueKey('foodcourt.sort.${s.name}');
  static const orderAgain = ValueKey('foodcourt.order_again');
  static const landingBrands = ValueKey('foodcourt.landing.brands');
  static ValueKey<String> landingBrand(String slug) => ValueKey('foodcourt.landing.brand.$slug');
  static const howItWorks = ValueKey('foodcourt.landing.how');
}

/// The quick filters above the restaurant list.
enum HomeFilter { open, freeDelivery, offers, fast, rated }

/// How the restaurant list is ordered. Recommended keeps the server's order
/// (open first, soonest delivery first).
enum HomeSort { recommended, fastest, topRated, nearest, lowestFee }

/// [entries] in [sort]'s order. Closed restaurants always come last, and
/// ties keep the server's order.
List<FoodCourtEntry> sortEntries(List<FoodCourtEntry> entries, HomeSort sort) {
  if (sort == HomeSort.recommended) return entries;
  int key(FoodCourtEntry a, FoodCourtEntry b) => switch (sort) {
    HomeSort.recommended => 0,
    HomeSort.fastest => (a.etaMin ?? 9999).compareTo(b.etaMin ?? 9999),
    // Rated before new; then the higher average, then more ratings.
    HomeSort.topRated => switch ((a.ratingAverage, b.ratingAverage)) {
      (null, null) => 0,
      (null, _) => 1,
      (_, null) => -1,
      (final x?, final y?) => x != y ? y.compareTo(x) : b.ratingCount.compareTo(a.ratingCount),
    },
    HomeSort.nearest => (a.distanceKm ?? 9999).compareTo(b.distanceKm ?? 9999),
    HomeSort.lowestFee => a.deliveryFee.compareTo(b.deliveryFee),
  };
  final indexed = entries.indexed.toList()
    ..sort((x, y) {
      if (x.$2.open != y.$2.open) return x.$2.open ? -1 : 1;
      final c = key(x.$2, y.$2);
      return c != 0 ? c : x.$1 - y.$1;
    });
  return [for (final (_, e) in indexed) e];
}

/// The restaurants whose name or tagline has every word of [query]
/// (Arabic letter forms and diacritics folded).
List<FoodCourtEntry> searchEntries(List<FoodCourtEntry> entries, String query) =>
    query.trim().isEmpty
    ? entries
    : [
        for (final e in entries)
          if (matchesAllWords(query, [e.brand.name, e.brand.tagline])) e,
      ];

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
        HomeFilter.rated => (e.ratingAverage ?? 0) >= 4,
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
    final issue = _issue;
    final brands = ref.watch(allBrandsProvider).value ?? const <BrandSummary>[];
    return LayoutBuilder(
      builder: (context, constraints) {
        final width = constraints.maxWidth;
        final columns = width >= 900 ? 3 : (width >= 560 ? 2 : 1);
        return CustomScrollView(
          slivers: [
            SliverToBoxAdapter(
              child: SafeArea(
                bottom: false,
                child: ContentFrame(
                  child: Padding(
                    padding: const EdgeInsets.only(top: AppSpace.lg),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        const _LandingBar(),
                        const SizedBox(height: AppSpace.lg),
                        StoreIntro(
                          title: 'customer.landing.title'.tr(),
                          body: 'customer.landing.body'.tr(),
                          action: _LocationCard(
                            detecting: _detecting,
                            issue: issue,
                            onDetect: () => unawaited(_detect()),
                          ),
                        ),
                        const OffersStrip(),
                        if (brands.isNotEmpty) ...[
                          const SizedBox(height: AppSpace.xxl),
                          _SectionTitle(
                            title: 'customer.landing.restaurants'.tr(),
                            trailing: Text(
                              'customer.landing.restaurant_count'.plural(brands.length),
                              style: Theme.of(context).textTheme.labelLarge?.copyWith(
                                color: AppTokens.of(context).textMuted,
                              ),
                            ),
                          ),
                          const SizedBox(height: AppSpace.md),
                          _LandingBrands(brands: brands, columns: columns),
                        ],
                        const SizedBox(height: AppSpace.xxl),
                        _SectionTitle(title: 'customer.landing.how_title'.tr()),
                        const SizedBox(height: AppSpace.md),
                        _HowItWorks(columns: columns == 1 ? 1 : 3),
                        const SizedBox(height: AppSpace.xxl),
                      ],
                    ),
                  ),
                ),
              ),
            ),
            SliverToBoxAdapter(child: _LandingFooter(brands: brands)),
          ],
        );
      },
    );
  }
}

/// The landing page's top line: the Sufra plate and name, like a site header.
class _LandingBar extends StatelessWidget {
  const _LandingBar();

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Row(
      children: [
        SufraMark(size: 36, plate: theme.colorScheme.primary, rim: AppPalette.gold, semanticLabel: null),
        const SizedBox(width: AppSpace.sm),
        Text(
          'customer.landing.brand'.tr(),
          style: theme.textTheme.titleLarge?.copyWith(
            fontWeight: FontWeight.w800,
            letterSpacing: -0.3,
          ),
        ),
      ],
    );
  }
}

/// Inside the hero: where to deliver, and the two ways to say it.
class _LocationCard extends StatelessWidget {
  const _LocationCard({required this.detecting, required this.issue, required this.onDetect});

  final bool detecting;
  final String? issue;
  final VoidCallback onDetect;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final issue = this.issue;
    return DecoratedBox(
      decoration: BoxDecoration(
        color: tokens.surfaceRaised,
        borderRadius: AppRadius.lgAll,
        boxShadow: AppShadows.md,
      ),
      child: Padding(
        padding: const EdgeInsets.all(AppSpace.lg),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              children: [
                Icon(Icons.place_rounded, color: theme.colorScheme.primary),
                const SizedBox(width: AppSpace.sm),
                Expanded(
                  child: Text(
                    'customer.foodcourt.ask_title'.tr(),
                    style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800),
                  ),
                ),
              ],
            ),
            const SizedBox(height: AppSpace.xs),
            Text(
              'customer.foodcourt.ask_body'.tr(),
              style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
            ),
            const SizedBox(height: AppSpace.lg),
            Wrap(
              spacing: AppSpace.md,
              runSpacing: AppSpace.md,
              children: [
                AppButton(
                  key: FoodCourtKeys.detect,
                  label: 'customer.location.use_mine'.tr(),
                  icon: Icons.my_location_rounded,
                  size: AppButtonSize.large,
                  isLoading: detecting,
                  onPressed: onDetect,
                ),
                AppButton(
                  key: FoodCourtKeys.pick,
                  label: 'customer.foodcourt.pick_on_map'.tr(),
                  icon: Icons.map_outlined,
                  variant: AppButtonVariant.secondary,
                  size: AppButtonSize.large,
                  onPressed: () => unawaited(showLocationPicker(context)),
                ),
              ],
            ),
            if (issue != null) ...[
              const SizedBox(height: AppSpace.md),
              Text(issue, style: theme.textTheme.bodyMedium?.copyWith(color: tokens.danger)),
            ],
          ],
        ),
      ),
    );
  }
}

/// Every restaurant as a photo card; a tap opens its menu, so a visitor can
/// browse before saying where they are.
class _LandingBrands extends StatelessWidget {
  const _LandingBrands({required this.brands, required this.columns});

  final List<BrandSummary> brands;
  final int columns;

  @override
  Widget build(BuildContext context) {
    final rows = <List<BrandSummary>>[
      for (var i = 0; i < brands.length; i += columns)
        brands.sublist(i, math.min(i + columns, brands.length)),
    ];
    return Column(
      key: FoodCourtKeys.landingBrands,
      children: [
        for (final (r, row) in rows.indexed) ...[
          if (r > 0) const SizedBox(height: AppSpace.lg),
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              for (var i = 0; i < columns; i++) ...[
                if (i > 0) const SizedBox(width: AppSpace.lg),
                Expanded(
                  child: i < row.length ? _LandingBrandCard(brand: row[i]) : const SizedBox.shrink(),
                ),
              ],
            ],
          ),
        ],
      ],
    );
  }
}

class _LandingBrandCard extends StatelessWidget {
  const _LandingBrandCard({required this.brand});

  final BrandSummary brand;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final color = brandColor(brand.primaryColor);
    final deep = Color.lerp(color, Colors.black, 0.4) ?? color;
    final cover = brand.coverUrl;
    return Material(
      color: tokens.surfaceRaised,
      borderRadius: AppRadius.lgAll,
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        key: FoodCourtKeys.landingBrand(brand.slug),
        onTap: () => context.go(AppRoutes.storefrontPath(brand.slug)),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            AspectRatio(
              aspectRatio: 16 / 9,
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
                    Image.network(cover, fit: BoxFit.cover, errorBuilder: (_, _, _) => const SizedBox.shrink()),
                  if (cover == null)
                    Center(child: BrandMark(name: brand.name, logoUrl: brand.logoUrl, color: color, size: 64)),
                ],
              ),
            ),
            Padding(
              padding: const EdgeInsets.all(AppSpace.md),
              child: Row(
                children: [
                  if (cover != null) ...[
                    BrandMark(name: brand.name, logoUrl: brand.logoUrl, color: color, size: 40),
                    const SizedBox(width: AppSpace.md),
                  ],
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          brand.name,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800),
                        ),
                        if (brand.tagline case final tagline?)
                          Text(
                            tagline,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: theme.textTheme.bodySmall?.copyWith(color: tokens.textMuted),
                          ),
                      ],
                    ),
                  ),
                  Icon(Icons.arrow_forward_rounded, size: 20, color: theme.colorScheme.primary),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Three steps, from a pin to the door, each with a gold numeral.
class _HowItWorks extends StatelessWidget {
  const _HowItWorks({required this.columns});

  final int columns;

  @override
  Widget build(BuildContext context) {
    final steps = [
      (Icons.place_outlined, 'customer.landing.step1_title', 'customer.landing.step1_body'),
      (Icons.restaurant_menu_rounded, 'customer.landing.step2_title', 'customer.landing.step2_body'),
      (Icons.near_me_outlined, 'customer.landing.step3_title', 'customer.landing.step3_body'),
    ];
    final cards = [
      for (final (i, (icon, title, body)) in steps.indexed)
        _Step(number: i + 1, icon: icon, title: title.tr(), body: body.tr()),
    ];
    if (columns == 1) {
      return Column(
        key: FoodCourtKeys.howItWorks,
        children: [
          for (final (i, card) in cards.indexed) ...[
            if (i > 0) const SizedBox(height: AppSpace.md),
            card,
          ],
        ],
      );
    }
    return IntrinsicHeight(
      key: FoodCourtKeys.howItWorks,
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final (i, card) in cards.indexed) ...[
            if (i > 0) const SizedBox(width: AppSpace.lg),
            Expanded(child: card),
          ],
        ],
      ),
    );
  }
}

class _Step extends StatelessWidget {
  const _Step({required this.number, required this.icon, required this.title, required this.body});

  final int number;
  final IconData icon;
  final String title;
  final String body;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    return DecoratedBox(
      decoration: BoxDecoration(
        color: tokens.surfaceRaised,
        borderRadius: AppRadius.lgAll,
        border: Border.all(color: tokens.border),
      ),
      child: Padding(
        padding: const EdgeInsets.all(AppSpace.lg),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              '$number',
              style: theme.textTheme.displaySmall?.copyWith(
                color: AppPalette.gold,
                fontWeight: FontWeight.w800,
                height: 1,
              ),
            ),
            const SizedBox(width: AppSpace.md),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Icon(icon, size: 18, color: theme.colorScheme.primary),
                      const SizedBox(width: AppSpace.xs),
                      Expanded(
                        child: Text(
                          title,
                          style: theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w800),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: AppSpace.xs),
                  Text(body, style: theme.textTheme.bodySmall?.copyWith(color: tokens.textMuted)),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// The deep maroon foot of the page: the name, where we are, and every
/// restaurant as a link.
class _LandingFooter extends StatelessWidget {
  const _LandingFooter({required this.brands});

  final List<BrandSummary> brands;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final primary = theme.colorScheme.primary;
    final deep = Color.lerp(primary, Colors.black, 0.55) ?? primary;
    const onDeep = Colors.white;
    final soft = onDeep.withValues(alpha: 0.7);
    return ColoredBox(
      color: deep,
      child: SafeArea(
        top: false,
        child: ContentFrame(
          child: Padding(
            padding: const EdgeInsets.symmetric(vertical: AppSpace.xxl),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    const SufraMark(size: 32, plate: onDeep, rim: AppPalette.gold, semanticLabel: null),
                    const SizedBox(width: AppSpace.sm),
                    Text(
                      'customer.landing.brand'.tr(),
                      style: theme.textTheme.titleMedium?.copyWith(color: onDeep, fontWeight: FontWeight.w800),
                    ),
                  ],
                ),
                const SizedBox(height: AppSpace.sm),
                Text('customer.landing.footer_line'.tr(), style: theme.textTheme.bodySmall?.copyWith(color: soft)),
                if (brands.isNotEmpty) ...[
                  const SizedBox(height: AppSpace.xl),
                  Text(
                    'customer.landing.restaurants'.tr(),
                    style: theme.textTheme.labelLarge?.copyWith(color: AppPalette.gold, fontWeight: FontWeight.w800),
                  ),
                  const SizedBox(height: AppSpace.sm),
                  Wrap(
                    spacing: AppSpace.xl,
                    runSpacing: AppSpace.sm,
                    children: [
                      for (final brand in brands)
                        InkWell(
                          onTap: () => context.go(AppRoutes.storefrontPath(brand.slug)),
                          child: Text(brand.name, style: theme.textTheme.bodyMedium?.copyWith(color: onDeep)),
                        ),
                    ],
                  ),
                ],
                const SizedBox(height: AppSpace.xl),
                Divider(color: onDeep.withValues(alpha: 0.14), height: 1),
                const SizedBox(height: AppSpace.lg),
                Text(
                  'customer.landing.copyright'.tr(args: ['${DateTime.now().year}']),
                  style: theme.textTheme.labelSmall?.copyWith(color: soft),
                ),
              ],
            ),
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
  HomeSort _sort = HomeSort.recommended;
  final _search = TextEditingController();
  String _query = '';

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  void _toggle(HomeFilter f) {
    unawaited(AppHaptics.tap());
    setState(() => _filters.contains(f) ? _filters.remove(f) : _filters.add(f));
  }

  void _clear() => setState(() {
    _filters.clear();
    _search.clear();
    _query = '';
  });

  Future<void> _pickSort() async {
    final picked = await showModalBottomSheet<HomeSort>(
      context: context,
      showDragHandle: true,
      builder: (sheetContext) => _SortSheet(selected: _sort),
    );
    if (picked != null && mounted) setState(() => _sort = picked);
  }

  @override
  Widget build(BuildContext context) {
    final location = widget.location;
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final brands = ref.watch(foodCourtProvider);
    final offers = ref.watch(storeOffersProvider).value ?? const <StoreOffer>[];
    final offerSlugs = {for (final o in offers) ?o.brandSlug};
    final offerForAll = offers.any((o) => o.brandSlug == null);
    final width = MediaQuery.sizeOf(context).width;
    final columns = math.min(width, kContentMaxWidth) >= 760 ? 2 : 1;
    final place = location.label.isEmpty ? 'customer.location.current'.tr() : location.label;
    final all = brands.value ?? const <FoodCourtEntry>[];
    final openCount = all.where((e) => e.open).length;

    // "Order again": the brands of past orders that deliver here, newest
    // first, once each.
    final past = ref.watch(ordersHistoryProvider).value?.orders ?? const <CustomerOrder>[];
    final bySlug = {for (final e in all) e.brand.slug: e};
    final again = <FoodCourtEntry>[];
    for (final order in past) {
      final entry = bySlug[order.brandSlug];
      if (entry != null && !again.contains(entry)) again.add(entry);
    }

    final header = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        const SizedBox(height: AppSpace.lg),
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
        const SizedBox(height: AppSpace.md),
        TextField(
          key: FoodCourtKeys.search,
          controller: _search,
          textInputAction: TextInputAction.search,
          onChanged: (value) => setState(() => _query = value),
          decoration: InputDecoration(
            hintText: 'customer.foodcourt.search_hint'.tr(),
            prefixIcon: const Icon(Icons.search_rounded),
            suffixIcon: _query.isEmpty
                ? null
                : IconButton(
                    tooltip: 'customer.foodcourt.clear_search'.tr(),
                    icon: const Icon(Icons.close_rounded),
                    onPressed: () => setState(() {
                      _search.clear();
                      _query = '';
                    }),
                  ),
            filled: true,
            fillColor: tokens.surfaceSunken,
            border: const OutlineInputBorder(
              borderRadius: AppRadius.pillAll,
              borderSide: BorderSide.none,
            ),
            contentPadding: const EdgeInsets.symmetric(vertical: AppSpace.md),
          ),
        ),
        if (_query.trim().isEmpty) ...[
          const SizedBox(height: AppSpace.lg),
          const StoreIntro(),
          const OffersStrip(),
          if (again.isNotEmpty) ...[
            const SizedBox(height: AppSpace.xl),
            _SectionTitle(title: 'customer.foodcourt.order_again'.tr()),
            const SizedBox(height: AppSpace.md),
            _OrderAgainRow(entries: again),
          ],
        ],
        const SizedBox(height: AppSpace.xl),
        _SectionTitle(
          title: 'customer.foodcourt.near_you'.tr(),
          trailing: openCount > 0
              ? Text(
                  'customer.foodcourt.open_count'.tr(args: ['$openCount']),
                  style: theme.textTheme.labelLarge?.copyWith(color: tokens.success),
                )
              : null,
        ),
      ],
    );

    final Widget list = switch (brands) {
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
      AsyncData(value: final List<FoodCourtEntry> value) => switch (sortEntries(
        searchEntries(
          filterEntries(value, _filters, offerSlugs: offerSlugs, offerForAll: offerForAll),
          _query,
        ),
        _sort,
      )) {
        final shown when shown.isEmpty => Padding(
          key: FoodCourtKeys.noMatch,
          padding: const EdgeInsets.symmetric(vertical: AppSpace.xxl),
          child: EmptyState(
            icon: Icons.filter_alt_off_rounded,
            title: 'customer.foodcourt.no_match_title'.tr(),
            message: 'customer.foodcourt.no_match_body'.tr(),
            actionLabel: 'customer.foodcourt.clear_filters'.tr(),
            onAction: _clear,
          ),
        ),
        final shown => _BrandList(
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
      _ => const _ListSkeleton(),
    };

    return RefreshIndicator(
      onRefresh: () async {
        ref
          ..invalidate(foodCourtProvider)
          ..invalidate(storeOffersProvider);
        await ref.read(foodCourtProvider.future);
      },
      child: CustomScrollView(
        slivers: [
          SliverToBoxAdapter(child: ContentFrame(child: header)),
          SliverPersistentHeader(
            pinned: true,
            delegate: _PinnedBar(
              child: ColoredBox(
                color: theme.scaffoldBackgroundColor,
                child: ContentFrame(
                  child: _FilterBar(
                    selected: _filters,
                    sort: _sort,
                    showOffers: offers.isNotEmpty,
                    onToggle: _toggle,
                    onSort: () => unawaited(_pickSort()),
                  ),
                ),
              ),
            ),
          ),
          SliverToBoxAdapter(child: ContentFrame(child: list)),
          const SliverToBoxAdapter(child: SizedBox(height: AppSpace.xxxl)),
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

/// A section heading with an optional note at its end.
class _SectionTitle extends StatelessWidget {
  const _SectionTitle({required this.title, this.trailing});

  final String title;
  final Widget? trailing;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Row(
      crossAxisAlignment: CrossAxisAlignment.baseline,
      textBaseline: TextBaseline.alphabetic,
      children: [
        Expanded(
          child: Text(
            title,
            style: theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w800),
          ),
        ),
        ?trailing,
      ],
    );
  }
}

/// Round logos of the restaurants the customer ordered from, one tap back in.
class _OrderAgainRow extends StatelessWidget {
  const _OrderAgainRow({required this.entries});

  final List<FoodCourtEntry> entries;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return SizedBox(
      key: FoodCourtKeys.orderAgain,
      height: 104,
      child: ListView.separated(
        scrollDirection: Axis.horizontal,
        clipBehavior: Clip.none,
        itemCount: entries.length,
        separatorBuilder: (_, _) => const SizedBox(width: AppSpace.lg),
        itemBuilder: (context, i) {
          final brand = entries[i].brand;
          return SizedBox(
            width: 76,
            child: InkWell(
              borderRadius: AppRadius.mdAll,
              onTap: () => context.go(AppRoutes.storefrontPath(brand.slug)),
              child: Column(
                children: [
                  DecoratedBox(
                    decoration: BoxDecoration(
                      shape: BoxShape.circle,
                      border: Border.all(color: AppPalette.gold, width: 2),
                    ),
                    child: Padding(
                      padding: const EdgeInsets.all(3),
                      child: ClipOval(
                        child: BrandMark(
                          name: brand.name,
                          logoUrl: brand.logoUrl,
                          color: brandColor(brand.primaryColor),
                          size: 62,
                        ),
                      ),
                    ),
                  ),
                  const SizedBox(height: AppSpace.xs),
                  Text(
                    brand.name,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    textAlign: TextAlign.center,
                    style: theme.textTheme.labelMedium?.copyWith(fontWeight: FontWeight.w600),
                  ),
                ],
              ),
            ),
          );
        },
      ),
    );
  }
}

/// Keeps the sort and filter row under the status bar while the list
/// scrolls, like a native list header.
class _PinnedBar extends SliverPersistentHeaderDelegate {
  const _PinnedBar({required this.child});

  final Widget child;

  static const double _height = 60;

  @override
  double get minExtent => _height;

  @override
  double get maxExtent => _height;

  @override
  Widget build(BuildContext context, double shrinkOffset, bool overlapsContent) {
    final tokens = AppTokens.of(context);
    return DecoratedBox(
      decoration: BoxDecoration(
        border: Border(
          bottom: BorderSide(
            color: overlapsContent || shrinkOffset > 0 ? tokens.border : const Color(0x00000000),
          ),
        ),
      ),
      child: SizedBox.expand(child: Align(alignment: Alignment.centerLeft, child: child)),
    );
  }

  @override
  bool shouldRebuild(_PinnedBar oldDelegate) => oldDelegate.child != child;
}

/// Sort, then the quick filters, in one row that scrolls sideways on phones.
class _FilterBar extends StatelessWidget {
  const _FilterBar({
    required this.selected,
    required this.sort,
    required this.showOffers,
    required this.onToggle,
    required this.onSort,
  });

  final Set<HomeFilter> selected;
  final HomeSort sort;
  final bool showOffers;
  final ValueChanged<HomeFilter> onToggle;
  final VoidCallback onSort;

  @override
  Widget build(BuildContext context) {
    final filters = [
      if (showOffers) (HomeFilter.offers, Icons.local_offer_rounded, 'customer.foodcourt.filter_offers'),
      (HomeFilter.rated, Icons.star_rounded, 'customer.foodcourt.filter_rated'),
      (HomeFilter.fast, Icons.bolt_rounded, 'customer.foodcourt.filter_fast'),
      (HomeFilter.freeDelivery, Icons.delivery_dining_rounded, 'customer.foodcourt.filter_free'),
      (HomeFilter.open, Icons.storefront_rounded, 'customer.foodcourt.filter_open'),
    ];
    return SingleChildScrollView(
      scrollDirection: Axis.horizontal,
      clipBehavior: Clip.none,
      child: Row(
        children: [
          _FilterChip(
            key: FoodCourtKeys.sort,
            icon: Icons.swap_vert_rounded,
            label: sort == HomeSort.recommended
                ? 'customer.foodcourt.sort'.tr()
                : 'customer.foodcourt.sort_${sort.name}'.tr(),
            selected: sort != HomeSort.recommended,
            trailingIcon: Icons.expand_more_rounded,
            onTap: onSort,
          ),
          for (final (filter, icon, label) in filters) ...[
            const SizedBox(width: AppSpace.sm),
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
    this.trailingIcon,
  });

  final IconData icon;
  final String label;
  final bool selected;
  final VoidCallback onTap;
  final IconData? trailingIcon;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final primary = theme.colorScheme.primary;
    final fg = selected ? theme.colorScheme.onPrimary : theme.colorScheme.onSurface;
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
                  Icon(
                    selected && trailingIcon == null ? Icons.check_rounded : icon,
                    size: 18,
                    color: selected ? fg : (icon == Icons.star_rounded ? AppPalette.gold : primary),
                  ),
                  const SizedBox(width: AppSpace.xs),
                  Text(
                    label,
                    style: theme.textTheme.labelLarge?.copyWith(
                      color: fg,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                  if (trailingIcon != null) Icon(trailingIcon, size: 18, color: fg),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// The sort choices, as a sheet; pops with the one picked.
class _SortSheet extends StatelessWidget {
  const _SortSheet({required this.selected});

  final HomeSort selected;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return SafeArea(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(AppSpace.xl, 0, AppSpace.xl, AppSpace.sm),
            child: Text(
              'customer.foodcourt.sort_by'.tr(),
              style: theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w800),
            ),
          ),
          for (final sort in HomeSort.values)
            ListTile(
              key: FoodCourtKeys.sortOption(sort),
              title: Text(
                'customer.foodcourt.sort_${sort.name}'.tr(),
                style: sort == selected ? const TextStyle(fontWeight: FontWeight.w700) : null,
              ),
              trailing: sort == selected
                  ? Icon(Icons.check_rounded, color: theme.colorScheme.primary)
                  : null,
              selected: sort == selected,
              onTap: () => Navigator.of(context).pop(sort),
            ),
          const SizedBox(height: AppSpace.md),
        ],
      ),
    );
  }
}

/// The restaurants as compact rows: photo, name, rating, time and fee.
/// Two columns on wide screens.
class _BrandList extends StatelessWidget {
  const _BrandList({required this.entries, required this.columns, this.offerSlugs});

  final List<FoodCourtEntry> entries;
  final int columns;

  /// Brands to tag with "Offer"; null when an offer covers every brand.
  final Set<String>? offerSlugs;

  @override
  Widget build(BuildContext context) {
    final rows = <List<FoodCourtEntry>>[
      for (var i = 0; i < entries.length; i += columns)
        entries.sublist(i, math.min(i + columns, entries.length)),
    ];
    return Column(
      children: [
        for (final row in rows)
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              for (var i = 0; i < columns; i++) ...[
                if (i > 0) const SizedBox(width: AppSpace.xl),
                Expanded(
                  child: i < row.length
                      ? _BrandRow(
                          entry: row[i],
                          hasOffer: offerSlugs?.contains(row[i].brand.slug) ?? false,
                        )
                      : const SizedBox.shrink(),
                ),
              ],
            ],
          ),
      ],
    );
  }
}

/// One restaurant: a photo with its logo, then name, tagline, the rating,
/// delivery time and fee, and its tags.
class _BrandRow extends StatelessWidget {
  const _BrandRow({required this.entry, this.hasOffer = false});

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
    final rating = entry.ratingAverage;
    final muted = theme.textTheme.bodySmall?.copyWith(color: tokens.textMuted);

    final photo = SizedBox.square(
      dimension: 96,
      child: ClipRRect(
        borderRadius: AppRadius.lgAll,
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
              Image.network(cover, fit: BoxFit.cover, errorBuilder: (_, _, _) => const SizedBox.shrink()),
            if (cover == null)
              Center(child: BrandMark(name: brand.name, logoUrl: brand.logoUrl, color: color, size: 56))
            else
              PositionedDirectional(
                start: AppSpace.xs,
                bottom: AppSpace.xs,
                child: DecoratedBox(
                  decoration: BoxDecoration(
                    borderRadius: BorderRadius.circular(11),
                    border: Border.all(color: tokens.surfaceRaised, width: 2),
                  ),
                  child: BrandMark(name: brand.name, logoUrl: brand.logoUrl, color: color, size: 32),
                ),
              ),
            if (!open)
              ColoredBox(
                color: const Color(0x99000000),
                child: Center(
                  child: Padding(
                    padding: const EdgeInsets.all(AppSpace.xs),
                    child: Text(
                      opensAt == null
                          ? 'customer.store.closed'.tr()
                          : 'customer.store.opens_at'.tr(args: [clockTime(opensAt)]),
                      textAlign: TextAlign.center,
                      style: theme.textTheme.labelMedium?.copyWith(
                        color: Colors.white,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                  ),
                ),
              ),
          ],
        ),
      ),
    );

    final facts = <Widget>[
      if (rating != null)
        Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            const Icon(Icons.star_rounded, size: 16, color: AppPalette.gold),
            const SizedBox(width: 2),
            Text(
              rating.toStringAsFixed(1),
              style: theme.textTheme.labelLarge?.copyWith(fontWeight: FontWeight.w800),
            ),
            Text(' (${ratingCountLabel(entry.ratingCount)})', style: muted),
          ],
        )
      else
        Text(
          'customer.foodcourt.new_badge'.tr(),
          style: theme.textTheme.labelLarge?.copyWith(
            color: AppPalette.gold,
            fontWeight: FontWeight.w800,
          ),
        ),
      if (open && eta != null) Text('customer.common.minutes'.tr(args: ['$eta']), style: muted),
      Text(
        free
            ? 'customer.store.free_delivery'.tr()
            : moneyLabel(context, entry.deliveryFee, entry.currency),
        style: free
            ? theme.textTheme.bodySmall?.copyWith(color: tokens.success, fontWeight: FontWeight.w700)
            : muted,
      ),
    ];

    final tags = <Widget>[
      if (hasOffer)
        _Tag(icon: Icons.local_offer_rounded, label: 'customer.foodcourt.offer_badge'.tr(), gold: true),
      if (entry.minOrder > 0)
        _Tag(
          icon: Icons.shopping_basket_outlined,
          label: 'customer.store.min_order'.tr(args: [moneyLabel(context, entry.minOrder, entry.currency)]),
        ),
    ];

    return Semantics(
      label: open ? null : 'customer.store.closed'.tr(),
      child: InkWell(
        key: FoodCourtKeys.brand(brand.slug),
        borderRadius: AppRadius.lgAll,
        onTap: () => context.go(AppRoutes.storefrontPath(brand.slug)),
        child: Padding(
          padding: const EdgeInsets.symmetric(vertical: AppSpace.md),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              photo,
              const SizedBox(width: AppSpace.lg),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    const SizedBox(height: AppSpace.xxs),
                    Text(
                      brand.name,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: theme.textTheme.titleMedium?.copyWith(
                        fontWeight: FontWeight.w800,
                        letterSpacing: -0.2,
                      ),
                    ),
                    if (brand.tagline != null)
                      Text(brand.tagline!, maxLines: 1, overflow: TextOverflow.ellipsis, style: muted),
                    const SizedBox(height: AppSpace.xs),
                    Wrap(
                      crossAxisAlignment: WrapCrossAlignment.center,
                      spacing: AppSpace.xs,
                      runSpacing: AppSpace.xxs,
                      children: [
                        for (final (i, fact) in facts.indexed) ...[
                          if (i > 0) Text('·', style: muted),
                          fact,
                        ],
                      ],
                    ),
                    if (tags.isNotEmpty) ...[
                      const SizedBox(height: AppSpace.sm),
                      Wrap(spacing: AppSpace.xs, runSpacing: AppSpace.xs, children: tags),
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

/// "12", "350", "1k+", "12k+": how many ratings, the way delivery apps
/// round them.
String ratingCountLabel(int count) =>
    count >= 1000 ? '${count ~/ 1000}k+' : '$count';

/// A small soft label under a restaurant (an offer, the minimum order).
class _Tag extends StatelessWidget {
  const _Tag({required this.icon, required this.label, this.gold = false});

  final IconData icon;
  final String label;
  final bool gold;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final fg = gold ? const Color(0xFF8A5A12) : tokens.textMuted;
    return DecoratedBox(
      decoration: BoxDecoration(
        color: gold ? AppPalette.gold.withValues(alpha: 0.16) : tokens.surfaceSunken,
        borderRadius: AppRadius.pillAll,
      ),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: AppSpace.sm, vertical: 3),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(icon, size: 13, color: fg),
            const SizedBox(width: AppSpace.xxs),
            Flexible(
              child: Text(
                label,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: theme.textTheme.labelSmall?.copyWith(color: fg, fontWeight: FontWeight.w700),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _ListSkeleton extends StatelessWidget {
  const _ListSkeleton();

  @override
  Widget build(BuildContext context) {
    return SkeletonScope(
      child: Column(
        children: [
          for (var r = 0; r < 4; r++)
            const Padding(
              padding: EdgeInsets.symmetric(vertical: AppSpace.md),
              child: Row(
                children: [
                  Skeleton(width: 96, height: 96, radius: AppRadius.lg),
                  SizedBox(width: AppSpace.lg),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Skeleton(width: 160, height: 18),
                        SizedBox(height: AppSpace.sm),
                        Skeleton(width: 220, height: 14),
                        SizedBox(height: AppSpace.sm),
                        Skeleton(width: 120, height: 14),
                      ],
                    ),
                  ),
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
        child: _ListSkeleton(),
      ),
    );
  }
}
