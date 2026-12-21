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
import '../profile/profile_nudge.dart';
import '../session/otp_sheet.dart';
import '../session/session_controller.dart';
import '../shared/app_refresh.dart';
import '../shared/brand_theme.dart';
import '../shared/failure_text.dart';
import '../shared/formatters.dart';
import '../shell/app_routes.dart';
import '../shell/app_shell.dart';
import '../storefront/feature_kit.dart';
import '../storefront/search_normalizer.dart';
import 'brand_ratings.dart';
import 'home_launch.dart';
import 'store_intro.dart';

export 'brand_ratings.dart' show ratingCountLabel;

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
  final entries = await ref.watch(customerApiProvider).foodCourt(lat: point.$1, lng: point.$2);
  // The storefront shows the rating the list had (its own payload has none).
  if (ref.mounted) ref.read(brandRatingsProvider.notifier).remember(entries);
  return entries;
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
  static const avatar = ValueKey('foodcourt.avatar');
  static const filters = ValueKey('foodcourt.filters');
  static const popularRow = ValueKey('foodcourt.popular');
  static ValueKey<String> popular(String slug) => ValueKey('foodcourt.popular.$slug');
  static const popularTitle = ValueKey('foodcourt.popular_title');
  static const wordmark = ValueKey('foodcourt.wordmark');
  static const dish = ValueKey('foodcourt.dish');
  static const tiles = ValueKey('foodcourt.tiles');
  static const allTile = ValueKey('foodcourt.tile.all');
  static ValueKey<String> tile(String slug) => ValueKey('foodcourt.tile.$slug');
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

/// The restaurants for "Popular near you", at most [limit]: open ones
/// first, then the best rated (rated before new, then more ratings). Shown
/// whenever there is at least one restaurant.
List<FoodCourtEntry> popularEntries(List<FoodCourtEntry> entries, {int limit = 8}) =>
    sortEntries(entries, HomeSort.topRated).take(limit).toList();

/// Only [slug]'s restaurant (a brand tile is selected), or all of them.
List<FoodCourtEntry> brandEntries(List<FoodCourtEntry> entries, String? slug) => slug == null
    ? entries
    : [
        for (final e in entries)
          if (e.brand.slug == slug) e,
      ];

/// The photo beside the home's greeting: the cover of the first popular
/// restaurant that has one, or null (the photo is left out). The food
/// court lists no dishes, so a restaurant's cover is the food photo it has.
String? homeHeroPhoto(List<FoodCourtEntry> entries) {
  for (final e in popularEntries(entries, limit: entries.length)) {
    if (e.brand.coverUrl case final cover?) return cover;
  }
  return null;
}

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
                        StaggerIn(
                          child: StoreIntro(
                            title: 'customer.landing.title'.tr(),
                            body: 'customer.landing.body'.tr(),
                            action: _LocationCard(
                              detecting: _detecting,
                              issue: issue,
                              onDetect: () => unawaited(_detect()),
                            ),
                          ),
                        ),
                        const OfferHint(),
                        if (brands.isNotEmpty) ...[
                          const SizedBox(height: AppSpace.xxl),
                          SectionHeader(
                            title: 'customer.landing.restaurants'.tr(),
                            subtitle: 'customer.landing.restaurant_count'.plural(brands.length),
                          ),
                          const SizedBox(height: AppSpace.lg),
                          _LandingBrands(brands: brands, columns: columns),
                        ],
                        const SizedBox(height: AppSpace.xxl),
                        SectionHeader(title: 'customer.landing.how_title'.tr()),
                        const SizedBox(height: AppSpace.lg),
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
    final scheme = theme.colorScheme;
    // Phones have no shell top bar, so the basket sits here; wide screens
    // keep it in the top bar.
    final phone = MediaQuery.sizeOf(context).width < LayoutBreakpoints.medium;
    return Row(
      children: [
        SufraMark(size: 38, plate: scheme.primary, rim: scheme.secondary, semanticLabel: null),
        const SizedBox(width: AppSpace.sm),
        Expanded(
          child: Text(
            'customer.landing.brand'.tr(),
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: theme.textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w800),
          ),
        ),
        if (phone) const CartButton(),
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
    final fresh = FreshStyle.of(context);
    final issue = this.issue;
    return DecoratedBox(
      decoration: BoxDecoration(
        color: fresh.card,
        borderRadius: const BorderRadius.all(Radius.circular(24)),
        boxShadow: fresh.floatShadow,
      ),
      child: Padding(
        padding: const EdgeInsets.all(AppSpace.lg),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              children: [
                Container(
                  width: 44,
                  height: 44,
                  decoration: BoxDecoration(color: fresh.tile, shape: BoxShape.circle),
                  alignment: Alignment.center,
                  child: Icon(Icons.place_rounded, color: theme.colorScheme.primary),
                ),
                const SizedBox(width: AppSpace.md),
                Expanded(
                  child: Text(
                    'customer.foodcourt.ask_title'.tr(),
                    style: theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w800),
                  ),
                ),
              ],
            ),
            const SizedBox(height: AppSpace.sm),
            Text(
              'customer.foodcourt.ask_body'.tr(),
              style: theme.textTheme.bodyMedium?.copyWith(color: fresh.sub),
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

/// [items] in rows of [columns], each cell the same width.
class _Grid extends StatelessWidget {
  const _Grid({super.key, required this.items, required this.columns, this.gap = AppSpace.lg});

  final List<Widget> items;
  final int columns;
  final double gap;

  @override
  Widget build(BuildContext context) {
    final rows = <List<Widget>>[
      for (var i = 0; i < items.length; i += columns) items.sublist(i, math.min(i + columns, items.length)),
    ];
    return Column(
      children: [
        for (final (r, row) in rows.indexed) ...[
          if (r > 0) SizedBox(height: gap),
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              for (var i = 0; i < columns; i++) ...[
                if (i > 0) SizedBox(width: gap),
                Expanded(child: i < row.length ? row[i] : const SizedBox.shrink()),
              ],
            ],
          ),
        ],
      ],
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
    return _Grid(
      key: FoodCourtKeys.landingBrands,
      columns: columns,
      items: [
        for (final (i, brand) in brands.indexed) StaggerIn(index: i, child: _LandingBrandCard(brand: brand)),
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
    final fresh = FreshStyle.of(context);
    final color = brandColor(brand.primaryColor);
    final cover = brand.coverUrl;
    void open() => context.go(AppRoutes.storefrontPath(brand.slug));
    return SoftCard(
      key: FoodCourtKeys.landingBrand(brand.slug),
      padding: EdgeInsets.zero,
      semanticLabel: brand.name,
      onTap: open,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          AspectRatio(aspectRatio: 16 / 9, child: _BrandPhoto(brand: brand, markSize: 64)),
          Padding(
            padding: const EdgeInsetsDirectional.fromSTEB(AppSpace.lg, AppSpace.md, AppSpace.xs, AppSpace.md),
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
                          style: theme.textTheme.bodySmall?.copyWith(color: fresh.sub),
                        ),
                    ],
                  ),
                ),
                PlusButton(
                  icon: Icons.arrow_forward_rounded,
                  tooltip: 'customer.foodcourt.open_brand'.tr(args: [brand.name]),
                  onTap: open,
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

/// A restaurant's cover photo on its own colour, or its logo there when it
/// has no photo (or the photo fails to load).
class _BrandPhoto extends StatelessWidget {
  const _BrandPhoto({required this.brand, this.markSize = 56});

  final BrandSummary brand;
  final double markSize;

  @override
  Widget build(BuildContext context) {
    final color = brandColor(brand.primaryColor);
    final deep = Color.lerp(color, Colors.black, 0.4) ?? color;
    final cover = brand.coverUrl;
    return Stack(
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
          CoverImage(url: cover)
        else
          Center(child: BrandMark(name: brand.name, logoUrl: brand.logoUrl, color: color, size: markSize)),
      ],
    );
  }
}

/// Three steps, from a pin to the door.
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
        StaggerIn(
          index: i,
          child: _Step(number: i + 1, icon: icon, title: title.tr(), body: body.tr()),
        ),
    ];
    if (columns == 1) {
      return Column(
        key: FoodCourtKeys.howItWorks,
        crossAxisAlignment: CrossAxisAlignment.stretch,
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
    final fresh = FreshStyle.of(context);
    final primary = theme.colorScheme.primary;
    return DecoratedBox(
      decoration: BoxDecoration(color: fresh.card, borderRadius: FreshStyle.cardRadius, boxShadow: fresh.cardShadow),
      child: Padding(
        padding: const EdgeInsets.all(AppSpace.lg),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Container(
                  width: 48,
                  height: 48,
                  decoration: BoxDecoration(color: fresh.tile, shape: BoxShape.circle),
                  alignment: Alignment.center,
                  child: Icon(icon, size: 22, color: primary),
                ),
                const Spacer(),
                ExcludeSemantics(
                  child: Text(
                    '0$number',
                    style: theme.textTheme.headlineLarge?.copyWith(color: primary.withValues(alpha: 0.22), height: 1),
                  ),
                ),
              ],
            ),
            const SizedBox(height: AppSpace.md),
            Text(title, style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800)),
            const SizedBox(height: AppSpace.xs),
            Text(body, style: theme.textTheme.bodySmall?.copyWith(color: fresh.sub, height: 1.45)),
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
    final scheme = theme.colorScheme;
    final primary = scheme.primary;
    final deep = Color.lerp(primary, Colors.black, 0.55) ?? primary;
    const onDeep = Colors.white;
    final soft = onDeep.withValues(alpha: 0.7);
    return DecoratedBox(
      decoration: BoxDecoration(
        color: deep,
        borderRadius: const BorderRadius.vertical(top: Radius.circular(28)),
      ),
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
                    SufraMark(size: 34, plate: onDeep, rim: scheme.secondary, semanticLabel: null),
                    const SizedBox(width: AppSpace.sm),
                    Text(
                      'customer.landing.brand'.tr(),
                      style: theme.textTheme.titleLarge?.copyWith(color: onDeep, fontWeight: FontWeight.w800),
                    ),
                  ],
                ),
                const SizedBox(height: AppSpace.sm),
                Text('customer.landing.footer_line'.tr(), style: theme.textTheme.bodySmall?.copyWith(color: soft)),
                if (brands.isNotEmpty) ...[
                  const SizedBox(height: AppSpace.xl),
                  Text(
                    'customer.landing.restaurants'.tr(),
                    style: theme.textTheme.labelLarge?.copyWith(
                      color: Color.lerp(scheme.secondary, Colors.white, 0.25),
                      fontWeight: FontWeight.w800,
                    ),
                  ),
                  const SizedBox(height: AppSpace.xs),
                  Wrap(
                    spacing: AppSpace.lg,
                    children: [
                      for (final brand in brands)
                        InkWell(
                          borderRadius: AppRadius.smAll,
                          onTap: () => context.go(AppRoutes.storefrontPath(brand.slug)),
                          child: ConstrainedBox(
                            constraints: const BoxConstraints(minHeight: 44),
                            child: Align(
                              widthFactor: 1,
                              child: Text(brand.name, style: theme.textTheme.bodyMedium?.copyWith(color: onDeep)),
                            ),
                          ),
                        ),
                    ],
                  ),
                ],
                const SizedBox(height: AppSpace.lg),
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

/// Whether the home's launch intro already played in this app start: it
/// plays once, the first time the home with restaurants appears.
bool _homeIntroPlayed = false;

class _BrandsView extends ConsumerStatefulWidget {
  const _BrandsView({required this.location});

  final PickedLocation location;

  @override
  ConsumerState<_BrandsView> createState() => _BrandsViewState();
}

class _BrandsViewState extends ConsumerState<_BrandsView> with TickerProviderStateMixin {
  /// The launch, 2.6 s (see [HomeLaunch]): an ink drop splashes, the
  /// wordmark stamps in and flies to the header, the dish falls and lands,
  /// the greeting springs up, the search grows, the tiles cascade and the
  /// popular card springs up. Each part reads its own beat of this one
  /// controller.
  late final AnimationController _intro = AnimationController(vsync: this, duration: HomeLaunch.duration);

  /// The idle loop after the launch: the dish floats, the leaf drifts, the
  /// glow breathes and a sheen crosses the greeting every 6 s. Its ticker
  /// pauses whenever the home is off screen.
  late final AnimationController _loop = AnimationController(vsync: this, duration: HomeLaunch.loop);
  late final LaunchClock _clock = LaunchClock(_intro, _loop);
  bool _introDecided = false;

  final Set<HomeFilter> _filters = {};
  HomeSort _sort = HomeSort.recommended;
  final _search = TextEditingController();
  String _query = '';

  /// The selected brand tile's slug; null for "All".
  String? _brand;

  /// The "Restaurants near you" title, for "See all" to scroll to.
  final _listKey = AnchorKey();

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_introDecided) return;
    _introDecided = true;
    // Reduced motion, or a second visit: everything is simply in place.
    final still = MediaQuery.maybeDisableAnimationsOf(context) ?? false;
    if (_homeIntroPlayed || still) {
      _intro.value = 1;
      if (!still) unawaited(_loop.repeat());
    } else {
      _homeIntroPlayed = true;
      // The shell's bottom bar rises with the launch.
      _intro.addListener(_mirrorLaunch);
      unawaited(
        _intro.forward().whenComplete(() {
          _intro.removeListener(_mirrorLaunch);
          HomeLaunch.progress.value = null;
          if (mounted) unawaited(_loop.repeat());
        }),
      );
    }
  }

  void _mirrorLaunch() => HomeLaunch.progress.value = _intro.value;

  @override
  void dispose() {
    if (_intro.isAnimating) {
      _intro.removeListener(_mirrorLaunch);
      // Not while the tree is being torn down: once this frame is done.
      WidgetsBinding.instance.addPostFrameCallback((_) => HomeLaunch.progress.value = null);
    }
    _intro.dispose();
    _loop.dispose();
    _search.dispose();
    super.dispose();
  }

  void _toggle(HomeFilter f) {
    unawaited(AppHaptics.tap());
    setState(() => _filters.contains(f) ? _filters.remove(f) : _filters.add(f));
  }

  /// A brand tile: selects that brand (again: back to all); "All" clears it.
  void _pickBrand(String? slug) => setState(() => _brand = slug == _brand ? null : slug);

  void _clear() => setState(() {
    _filters.clear();
    _brand = null;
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

  /// "See all": down to the full list.
  void _seeAll() {
    final target = _listKey.currentContext;
    if (target == null) return;
    unawaited(
      Scrollable.ensureVisible(
        target,
        duration: MediaQuery.disableAnimationsOf(context) ? Duration.zero : AppMotion.slow,
        curve: AppMotion.standard,
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final brands = ref.watch(foodCourtProvider);
    final offers = ref.watch(storeOffersProvider).value ?? const <StoreOffer>[];
    final offerSlugs = {for (final o in offers) ?o.brandSlug};
    final offerForAll = offers.any((o) => o.brandSlug == null);
    final width = MediaQuery.sizeOf(context).width;
    final phone = width < LayoutBreakpoints.medium;
    final inner = math.min(width, kContentMaxWidth) - 2 * ContentFrame.gutterFor(width);
    final columns = inner >= 980 ? 3 : (inner >= 620 ? 2 : 1);
    final all = brands.value ?? const <FoodCourtEntry>[];
    final openCount = all.where((e) => e.open).length;
    final browsing = _query.trim().isEmpty;
    // A brand that left the list (a new point) no longer filters it.
    final brand = _brand;
    final selected = brand != null && all.any((e) => e.brand.slug == brand) ? brand : null;

    // "Order again": the brands of past orders that deliver here, newest
    // first, once each.
    final past = ref.watch(ordersHistoryProvider).value?.orders ?? const <CustomerOrder>[];
    final bySlug = {for (final e in all) e.brand.slug: e};
    final again = <FoodCourtEntry>[];
    for (final order in past) {
      final entry = bySlug[order.brandSlug];
      if (entry != null && !again.contains(entry)) again.add(entry);
    }
    final popular = browsing && _filters.isEmpty && selected == null
        ? popularEntries(all)
        : const <FoodCourtEntry>[];
    bool hasOffer(FoodCourtEntry e) => offerForAll || offerSlugs.contains(e.brand.slug);
    final intro = _intro;
    final dir = Motion.dir(context);

    final header = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        const SizedBox(height: AppSpace.md),
        // Wide screens have the shell's top bar (wordmark, basket, account).
        if (phone) ...[
          _HomeTopBar(intro: intro),
          const SizedBox(height: AppSpace.lg),
        ],
        _Headline(now: DateTime.now(), photoUrl: homeHeroPhoto(all), clock: _clock),
        const SizedBox(height: AppSpace.md),
        _IntroBeat(
          animation: intro,
          start: 1.18,
          end: 1.56,
          dy: 10,
          child: const Align(
            alignment: AlignmentDirectional.centerStart,
            child: KeyedSubtree(key: FoodCourtKeys.change, child: LocationChip()),
          ),
        ),
        const SizedBox(height: AppSpace.lg),
        Row(
          children: [
            // The search grows out of a circle, its icon spinning in.
            Expanded(
              child: AnimatedBuilder(
                animation: intro,
                builder: (context, _) {
                  final s = intro.value * HomeLaunch.seconds;
                  final grow = Motion.springIn(s, 1.3, 1.92, bounce: 0.22, freq: 2.3);
                  return Opacity(
                    opacity: Motion.span(s, 1.3, 1.38, Curves.linear),
                    child: ClipPath(
                      clipper: _PillReveal(grow, rtl: dir < 0),
                      clipBehavior: s >= 1.92 ? Clip.none : Clip.antiAlias,
                      child: FreshSearchField(
                        fieldKey: FoodCourtKeys.search,
                        controller: _search,
                        hint: 'customer.foodcourt.search_hint'.tr(),
                        clearTooltip: 'customer.foodcourt.clear_search'.tr(),
                        iconTurn: dir * -1.5 * math.pi * (1 - Motion.span(s, 1.3, 1.74, Motion.swift)),
                        iconScale: Motion.springIn(s, 1.3, 1.72, bounce: 0.5),
                        onChanged: (value) => setState(() => _query = value),
                        onClear: () => setState(() {
                          _search.clear();
                          _query = '';
                        }),
                      ),
                    ),
                  );
                },
              ),
            ),
            const SizedBox(width: AppSpace.sm),
            LaunchPop(
              intro: intro,
              start: 1.68,
              end: 2.08,
              child: _FilterButton(
                active: _filters.isNotEmpty || _sort != HomeSort.recommended,
                onTap: () => unawaited(_pickSort()),
              ),
            ),
          ],
        ),
        if (all.isNotEmpty) ...[
          const SizedBox(height: AppSpace.lg),
          _BrandTiles(entries: all, selected: selected, intro: intro, onSelect: _pickBrand),
        ],
        if (browsing) ...[
          _IntroBeat(animation: intro, start: 1.5, end: 1.9, child: const EventBanner()),
          if (popular.isNotEmpty) ...[
            const SizedBox(height: AppSpace.xl),
            _IntroBeat(
              animation: intro,
              start: 1.52,
              end: 1.9,
              dy: 0,
              dx: -14,
              child: SectionHeader(
                key: FoodCourtKeys.popularTitle,
                title: 'customer.foodcourt.popular_title'.tr(),
                action: 'customer.foodcourt.see_all'.tr(),
                onAction: _seeAll,
              ),
            ),
            _PopularRow(entries: popular, intro: intro, hasOffer: offerForAll ? null : offerSlugs),
          ],
          const OfferHint(),
          const ProfileNudgeCard(
            offerSheetAfterDelivery: true,
            padding: EdgeInsetsDirectional.only(top: AppSpace.xl),
          ),
          if (again.isNotEmpty) ...[
            const SizedBox(height: AppSpace.xl),
            SectionHeader(title: 'customer.foodcourt.order_again'.tr()),
            const SizedBox(height: AppSpace.md),
            _OrderAgainRow(entries: again),
          ],
        ],
        const SizedBox(height: AppSpace.xl),
        // The list's title, its filter bar and the list arrive last, once the
        // popular row is up: during the splash they stay out of sight.
        _IntroBeat(
          animation: intro,
          start: HomeLaunch.listStart,
          end: HomeLaunch.listStart + 0.4,
          child: SectionHeader(
            key: _listKey,
            title: 'customer.foodcourt.near_you'.tr(),
            subtitle: openCount > 0 ? 'customer.foodcourt.open_count'.tr(args: ['$openCount']) : null,
          ),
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
          filterEntries(
            brandEntries(value, selected),
            _filters,
            offerSlugs: offerSlugs,
            offerForAll: offerForAll,
          ),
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
        final shown => Padding(
          padding: const EdgeInsets.only(top: AppSpace.sm),
          child: _Grid(
            columns: columns,
            gap: AppSpace.lg,
            items: [
              for (final (i, entry) in shown.indexed)
                StaggerIn(
                  index: i,
                  child: _BrandCard(entry: entry, hasOffer: !offerForAll && hasOffer(entry)),
                ),
            ],
          ),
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

    final scroller = AppRefresh(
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
              intro: intro,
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
          SliverToBoxAdapter(
            child: _IntroBeat(
              animation: intro,
              start: HomeLaunch.listStart + 0.08,
              end: HomeLaunch.listStart + 0.48,
              child: ContentFrame(child: list),
            ),
          ),
          const SliverToBoxAdapter(child: SizedBox(height: AppSpace.xxxl)),
        ],
      ),
    );
    // The launch's ink drop splashes on the page, behind the content.
    return Stack(
      children: [
        Positioned.fill(child: LaunchInk(intro: intro)),
        scroller,
      ],
    );
  }
}

/// Clips to a pill that grows from a circle on the start side to the full
/// width as [grow] runs from 0 to 1.
class _PillReveal extends CustomClipper<Path> {
  const _PillReveal(this.grow, {required this.rtl});

  final double grow;
  final bool rtl;

  @override
  Path getClip(Size size) {
    final width = (size.height + (size.width - size.height) * grow).clamp(0.0, size.width + 24);
    final left = rtl ? size.width - width : 0.0;
    // A little room around it for the field's shadow.
    final rect = Rect.fromLTWH(left - 12, -12, width + 24, size.height + 24);
    return Path()..addRRect(RRect.fromRectAndRadius(rect, Radius.circular(size.height / 2 + 12)));
  }

  @override
  bool shouldReclip(_PillReveal oldClipper) => oldClipper.grow != grow || oldClipper.rtl != rtl;
}

/// One beat of the home's launch: [child] fades in and slides [dx] (along
/// the reading way) and [dy] points into place between [start] and [end]
/// seconds of the launch. The tree stays the same once it is done, so
/// nothing inside is rebuilt.
class _IntroBeat extends StatelessWidget {
  const _IntroBeat({
    required this.animation,
    required this.start,
    required this.end,
    required this.child,
    this.dy = 16,
    this.dx = 0,
  });

  final Animation<double> animation;
  final double start;
  final double end;
  final double dy;
  final double dx;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    final dir = Motion.dir(context);
    return AnimatedBuilder(
      animation: animation,
      builder: (context, child) {
        final s = animation.value * HomeLaunch.seconds;
        final raw = Motion.span(s, start, end, Curves.linear);
        final left = 1 - Curves.easeOutCubic.transform(raw);
        return Opacity(
          opacity: raw,
          child: Transform.translate(offset: Offset(dx * dir * left, dy * left), child: child),
        );
      },
      child: child,
    );
  }
}

/// The phone header, like a native app's: the Sufra wordmark on the start
/// side, the basket and the account on the end side.
class _HomeTopBar extends StatelessWidget {
  const _HomeTopBar({required this.intro});

  final Animation<double> intro;

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        Expanded(
          child: Align(
            alignment: AlignmentDirectional.centerStart,
            child: LaunchWordmark(intro: intro, child: _Wordmark(intro: intro)),
          ),
        ),
        const SizedBox(width: AppSpace.sm),
        LaunchPop(intro: intro, start: 0.9, end: 1.4, child: const CartButton()),
        const SizedBox(width: AppSpace.sm),
        // The avatar pops in with a ring spreading from it.
        LaunchPop(intro: intro, start: 0.96, end: 1.46, ring: true, child: const _AvatarButton(size: 46)),
      ],
    );
  }
}

/// The Sufra plate and name ("Sufra" / "سفرة"), in the theme's colours.
class _Wordmark extends StatelessWidget {
  const _Wordmark({required this.intro});

  /// The plate stamps in (0.26–0.70 s, a bouncy spring from 1.75×) and the
  /// name rises through a slot (0.15–0.46 s).
  final Animation<double> intro;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final name = 'customer.landing.brand'.tr();
    return Semantics(
      key: FoodCourtKeys.wordmark,
      label: name,
      excludeSemantics: true,
      child: AnimatedBuilder(
        animation: intro,
        builder: (context, _) {
          final s = intro.value * HomeLaunch.seconds;
          final stamp = Motion.springIn(s, 0.26, 0.7, bounce: 0.55, freq: 2.6);
          final rise = Motion.span(s, 0.15, 0.46);
          return Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Opacity(
                opacity: Motion.span(s, 0.26, 0.34, Curves.linear),
                child: Transform.scale(
                  scale: Motion.lerp(1.75, 1, stamp),
                  child: SufraMark(size: 36, plate: scheme.primary, rim: scheme.secondary, semanticLabel: null),
                ),
              ),
              const SizedBox(width: AppSpace.sm),
              Flexible(
                child: ClipRect(
                  clipBehavior: rise >= 1 ? Clip.none : Clip.hardEdge,
                  child: FractionalTranslation(
                    translation: Offset(0, 1 - rise),
                    child: Text(
                      name,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: theme.textTheme.headlineSmall?.copyWith(
                        fontWeight: FontWeight.w800,
                        letterSpacing: -0.6,
                        color: FreshStyle.of(context).ink,
                      ),
                    ),
                  ),
                ),
              ),
            ],
          );
        },
      ),
    );
  }
}

/// The big greeting with its one-line promise under it on the start side,
/// and a dish photo on the end side.
class _Headline extends StatelessWidget {
  const _Headline({required this.now, required this.photoUrl, required this.clock});

  final DateTime now;

  /// A restaurant's cover, shown round if the dish art cannot load.
  final String? photoUrl;
  final LaunchClock clock;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final width = MediaQuery.sizeOf(context).width;
    return Row(
      children: [
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              _Greeting(now: now, clock: clock),
              const SizedBox(height: AppSpace.sm),
              _IntroBeat(
                animation: clock.intro,
                start: 1.24,
                end: 1.62,
                dy: 12,
                child: Text(
                  'customer.foodcourt.subtitle'.tr(),
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  style: theme.textTheme.bodyLarge?.copyWith(color: fresh.sub, height: 1.35),
                ),
              ),
            ],
          ),
        ),
        const SizedBox(width: AppSpace.md),
        KeyedSubtree(
          key: FoodCourtKeys.dish,
          child: LaunchDish(clock: clock, size: (width * 0.32).clamp(104.0, 172.0), photoUrl: photoUrl),
        ),
      ],
    );
  }
}

/// "Good evening, / hungry?": large and tight, the second line in the
/// brand colour. In the launch intro each line rises through a mask.
class _Greeting extends StatelessWidget {
  const _Greeting({required this.now, required this.clock});

  final DateTime now;
  final LaunchClock clock;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    // Large on phones; "Good afternoon," may wrap beside the dish photo,
    // which reads like the kit's stacked headline.
    final size = (MediaQuery.sizeOf(context).width * 0.085).clamp(28.0, 46.0);
    final style = theme.textTheme.displaySmall?.copyWith(
      fontSize: size,
      height: 1.06,
      letterSpacing: -size * 0.03,
      fontWeight: FontWeight.w800,
      color: fresh.ink,
    );
    final first = 'customer.foodcourt.greet_line'.tr(args: [_greeting(now)]);
    final second = 'customer.foodcourt.hungry'.tr();
    // Already display size: larger text settings grow it a little, not so
    // much that single words break.
    return MediaQuery.withClampedTextScaling(
      maxScaleFactor: 1.3,
      child: Semantics(
        header: true,
        label: '$first $second',
        excludeSemantics: true,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            LaunchLine(intro: clock.intro, start: 0.84, child: Text(first, style: style)),
            // The accent line: speed streaks as it lands, then a sheen.
            LaunchLine(
              intro: clock.intro,
              start: 0.95,
              child: LaunchStreaks(
                intro: clock.intro,
                child: LaunchSheen(
                  clock: clock,
                  child: Text(second, style: style?.copyWith(color: theme.colorScheme.primary)),
                ),
              ),
            ),
          ],
        ),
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

/// "All" and one tile per restaurant, like the kit's category tiles: a tap
/// shows only that restaurant in the list below.
class _BrandTiles extends StatelessWidget {
  const _BrandTiles({required this.entries, required this.selected, required this.intro, required this.onSelect});

  final List<FoodCourtEntry> entries;

  /// The selected restaurant's slug; null for "All".
  final String? selected;
  final Animation<double> intro;
  final ValueChanged<String?> onSelect;

  @override
  Widget build(BuildContext context) {
    final scale = math.max(1.0, MediaQuery.textScalerOf(context).scale(14) / 14);
    final tiles = <(String?, String, BrandSummary?)>[
      (null, 'customer.foodcourt.all'.tr(), null),
      for (final e in entries) (e.brand.slug, e.brand.name, e.brand),
    ];
    return SizedBox(
      key: FoodCourtKeys.tiles,
      height: 104 + (scale - 1) * 22,
      child: ListView.separated(
        scrollDirection: Axis.horizontal,
        clipBehavior: Clip.none,
        padding: const EdgeInsets.only(bottom: AppSpace.sm),
        itemCount: tiles.length,
        separatorBuilder: (_, _) => const SizedBox(width: AppSpace.sm + 2),
        itemBuilder: (context, i) {
          final (slug, label, brand) = tiles[i];
          final isSelected = selected == slug;
          // Each tile springs in from the reading side, 70 ms after the one
          // before it; the selected one then floods with the brand colour
          // from its centre and gives a small pop.
          final start = 1.34 + 0.07 * math.min(i, 9);
          final dir = Motion.dir(context);
          return AnimatedBuilder(
            animation: intro,
            builder: (context, child) {
              final s = intro.value * HomeLaunch.seconds;
              final v = Motion.springIn(s, start, start + 0.56, bounce: 0.38, freq: 2.5);
              final pop = isSelected && s >= 1.9 ? 0.1 * Motion.ring(s - 1.9, freq: 2.4, decay: 7) : 0.0;
              return Opacity(
                opacity: Motion.span(s, start, start + 0.12, Curves.linear),
                child: Transform.translate(
                  offset: Offset(28 * dir * (1 - v), 0),
                  child: Transform.scale(
                    scale: Motion.lerp(0.5, 1, v) + pop,
                    child: _BrandTile(
                      key: slug == null ? FoodCourtKeys.allTile : FoodCourtKeys.tile(slug),
                      label: label,
                      brand: brand,
                      selected: isSelected,
                      flood: Motion.span(s, 1.7, 2.08, Motion.swift),
                      onTap: () => onSelect(slug),
                    ),
                  ),
                ),
              );
            },
          );
        },
      ),
    );
  }
}

/// A rounded tile: the restaurant's logo (or a plate for "All") on a white
/// disc, the name under it. The selected tile floods with the brand colour
/// and its name turns white.
class _BrandTile extends StatelessWidget {
  const _BrandTile({
    super.key,
    required this.label,
    required this.brand,
    required this.selected,
    required this.onTap,
    this.flood = 1,
  });

  final String label;

  /// Null for "All".
  final BrandSummary? brand;
  final bool selected;
  final VoidCallback onTap;

  /// In the launch, how far the selected tile's colour has flooded out
  /// from its centre (1 at rest).
  final double flood;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final scheme = theme.colorScheme;
    final flooding = selected && flood < 1;
    // While it floods, the painter draws the tile and the colour; the tile
    // takes the colour itself (at once) once the flood covers it.
    final lit = selected && flood >= 0.9;
    final duration = MediaQuery.disableAnimationsOf(context) || flooding
        ? Duration.zero
        : const Duration(milliseconds: 260);
    final brand = this.brand;
    return Pressable(
      onTap: onTap,
      scale: 0.92,
      semanticLabel: label,
      child: Semantics(
        selected: selected,
        child: ExcludeSemantics(
          child: CustomPaint(
            painter: _TileFlood(
              fill: flooding ? flood : 0,
              base: fresh.tile,
              color: scheme.primary,
            ),
            child: AnimatedContainer(
            duration: duration,
            curve: Curves.easeOutCubic,
            width: 80,
            padding: const EdgeInsets.fromLTRB(6, 10, 6, 8),
            decoration: BoxDecoration(
              color: lit ? scheme.primary : (flooding ? fresh.tile.withValues(alpha: 0) : fresh.tile),
              borderRadius: const BorderRadius.all(Radius.circular(22)),
              boxShadow: lit
                  ? [BoxShadow(color: scheme.primary.withValues(alpha: 0.3), blurRadius: 16, offset: const Offset(0, 7))]
                  : const [BoxShadow(color: Color(0x00000000), blurRadius: 16, offset: Offset(0, 7))],
            ),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                Container(
                  width: 46,
                  height: 46,
                  decoration: BoxDecoration(color: fresh.card, shape: BoxShape.circle),
                  alignment: Alignment.center,
                  child: brand == null
                      ? Icon(Icons.restaurant_menu_rounded, size: 22, color: lit ? scheme.primary : fresh.ink)
                      : ClipOval(
                          child: BrandMark(
                            name: brand.name,
                            logoUrl: brand.logoUrl,
                            color: brandColor(brand.primaryColor),
                            size: 40,
                          ),
                        ),
                ),
                const SizedBox(height: 6),
                AnimatedDefaultTextStyle(
                  duration: duration,
                  style: (theme.textTheme.labelMedium ?? const TextStyle()).copyWith(
                    color: lit ? scheme.onPrimary : fresh.ink,
                    fontWeight: selected ? FontWeight.w700 : FontWeight.w600,
                  ),
                  child: Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, textAlign: TextAlign.center),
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

/// The selected tile during the launch: the quiet tile, flooded with the
/// brand colour from just above its centre, a bright ripple on the edge.
class _TileFlood extends CustomPainter {
  const _TileFlood({required this.fill, required this.base, required this.color});

  final double fill;
  final Color base;
  final Color color;

  @override
  void paint(Canvas canvas, Size size) {
    if (fill <= 0) return;
    final shape = RRect.fromRectAndRadius(Offset.zero & size, const Radius.circular(22));
    canvas
      ..save()
      ..clipRRect(shape)
      ..drawRect(Offset.zero & size, Paint()..color = base);
    final c = Offset(size.width / 2, size.height * 0.42);
    final radius = fill * math.sqrt(size.width * size.width + size.height * size.height) * 0.62;
    final top = Color.lerp(color, Colors.white, 0.18)!;
    final bottom = Color.lerp(color, Colors.black, 0.1)!;
    canvas
      ..drawCircle(
        c,
        radius,
        Paint()
          ..shader = LinearGradient(
            begin: Alignment.topCenter,
            end: Alignment.bottomCenter,
            colors: [top, color, bottom],
            stops: const [0, 0.55, 1],
          ).createShader(Offset.zero & size),
      )
      ..drawCircle(
        c,
        radius,
        Paint()
          ..style = PaintingStyle.stroke
          ..strokeWidth = 3
          ..color = Colors.white.withValues(alpha: 0.35 * (1 - fill)),
      )
      ..restore();
  }

  @override
  bool shouldRepaint(_TileFlood oldDelegate) =>
      oldDelegate.fill != fill || oldDelegate.base != base || oldDelegate.color != color;
}

/// The round account button by the greeting: the customer's initials (to
/// their account), or a person to sign in.
class _AvatarButton extends ConsumerWidget {
  const _AvatarButton({this.size = 52});

  final double size;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final session = ref.watch(sessionControllerProvider);
    final fresh = FreshStyle.of(context);
    if (!session.signedIn) {
      return RoundIconButton(
        key: FoodCourtKeys.avatar,
        icon: Icons.person_outline_rounded,
        size: size,
        iconSize: 24,
        fill: fresh.card,
        shadow: true,
        tooltip: 'customer.shell.sign_in'.tr(),
        onTap: session.restoring ? null : () => unawaited(showOtpSheet(context)),
      );
    }
    final scheme = Theme.of(context).colorScheme;
    final initials = _initials(session.user?.name ?? '');
    final deep = Color.lerp(scheme.primary, Colors.black, 0.25) ?? scheme.primary;
    return Tooltip(
      message: 'customer.shell.account'.tr(),
      excludeFromSemantics: true,
      child: Pressable(
        key: FoodCourtKeys.avatar,
        scale: 0.9,
        semanticLabel: 'customer.shell.account'.tr(),
        onTap: () => context.go(AppRoutes.account),
        child: Container(
          width: size,
          height: size,
          decoration: BoxDecoration(
            shape: BoxShape.circle,
            gradient: LinearGradient(
              begin: Alignment.topCenter,
              end: Alignment.bottomCenter,
              colors: [scheme.primary, deep],
            ),
            border: Border.all(color: fresh.card, width: 2.5),
            boxShadow: fresh.cardShadow,
          ),
          alignment: Alignment.center,
          child: initials.isEmpty
              ? Icon(Icons.person_rounded, color: scheme.onPrimary)
              : Text(
                  initials,
                  style: Theme.of(context).textTheme.titleMedium?.copyWith(
                    color: scheme.onPrimary,
                    fontWeight: FontWeight.w800,
                  ),
                ),
        ),
      ),
    );
  }

  static String _initials(String name) {
    final words = name.trim().split(RegExp(r'\s+')).where((w) => w.isNotEmpty).toList();
    if (words.isEmpty) return '';
    final first = String.fromCharCode(words.first.runes.first);
    if (words.length == 1) return first.toUpperCase();
    return (first + String.fromCharCode(words[1].runes.first)).toUpperCase();
  }
}

/// The round sort-and-filter button by the search, with a dot while a sort
/// or filter is on.
class _FilterButton extends StatelessWidget {
  const _FilterButton({required this.active, required this.onTap});

  final bool active;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final fresh = FreshStyle.of(context);
    final scheme = Theme.of(context).colorScheme;
    return Stack(
      clipBehavior: Clip.none,
      children: [
        RoundIconButton(
          key: FoodCourtKeys.filters,
          icon: Icons.tune_rounded,
          size: 52,
          iconSize: 24,
          fill: fresh.card,
          shadow: true,
          tooltip: 'customer.foodcourt.sort_filter'.tr(),
          onTap: onTap,
        ),
        PositionedDirectional(
          top: 6,
          end: 6,
          child: IgnorePointer(
            child: AnimatedScale(
              duration: AppMotion.fast,
              scale: active ? 1 : 0,
              child: Container(
                width: 12,
                height: 12,
                decoration: BoxDecoration(
                  color: scheme.primary,
                  shape: BoxShape.circle,
                  border: Border.all(color: fresh.card, width: 2),
                ),
              ),
            ),
          ),
        ),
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
    final fresh = FreshStyle.of(context);
    final ring = theme.colorScheme.secondary;
    final scale = math.max(1.0, MediaQuery.textScalerOf(context).scale(14) / 14);
    return SizedBox(
      key: FoodCourtKeys.orderAgain,
      height: 100 + (scale - 1) * 20,
      child: ListView.separated(
        scrollDirection: Axis.horizontal,
        clipBehavior: Clip.none,
        itemCount: entries.length,
        separatorBuilder: (_, _) => const SizedBox(width: AppSpace.md),
        itemBuilder: (context, i) {
          final brand = entries[i].brand;
          return StaggerIn(
            index: i,
            offset: 10,
            child: Pressable(
              scale: 0.92,
              semanticLabel: brand.name,
              onTap: () => context.go(AppRoutes.storefrontPath(brand.slug)),
              child: SizedBox(
                width: 76,
                child: ExcludeSemantics(
                  child: Column(
                    children: [
                      DecoratedBox(
                        decoration: BoxDecoration(
                          shape: BoxShape.circle,
                          color: fresh.card,
                          border: Border.all(color: ring, width: 2),
                          boxShadow: fresh.cardShadow,
                        ),
                        child: Padding(
                          padding: const EdgeInsets.all(3),
                          child: ClipOval(
                            child: BrandMark(
                              name: brand.name,
                              logoUrl: brand.logoUrl,
                              color: brandColor(brand.primaryColor),
                              size: 60,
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
              ),
            ),
          );
        },
      ),
    );
  }
}

/// "Popular near you": photo cards that scroll sideways, the next one
/// peeking in. In the launch intro the first cards spring up.
class _PopularRow extends StatelessWidget {
  const _PopularRow({required this.entries, required this.intro, this.hasOffer});

  final List<FoodCourtEntry> entries;
  final Animation<double> intro;

  /// Brands to tag with "Offer"; null when an offer covers every brand.
  final Set<String>? hasOffer;

  @override
  Widget build(BuildContext context) {
    final width = MediaQuery.sizeOf(context).width;
    final cardWidth = math.min(320.0, width * 0.8);
    final scale = math.max(1.0, MediaQuery.textScalerOf(context).scale(16) / 16);
    return SizedBox(
      key: FoodCourtKeys.popularRow,
      height: 236 + (scale - 1) * 44,
      child: ListView.separated(
        scrollDirection: Axis.horizontal,
        clipBehavior: Clip.none,
        padding: const EdgeInsets.only(top: AppSpace.md, bottom: AppSpace.lg),
        itemCount: entries.length,
        separatorBuilder: (_, _) => const SizedBox(width: AppSpace.md),
        itemBuilder: (context, i) {
          final card = SizedBox(
            width: cardWidth,
            child: _PopularCard(
              entry: entries[i],
              hasOffer: hasOffer?.contains(entries[i].brand.slug) ?? false,
              // The first card's photo, chip, text and arrow have beats of
              // their own.
              intro: i == 0 ? intro : null,
            ),
          );
          final dir = Motion.dir(context);
          return AnimatedBuilder(
            animation: intro,
            builder: (context, child) {
              final s = intro.value * HomeLaunch.seconds;
              if (i == 0) {
                // The first card springs up from below.
                final v = Motion.springIn(s, 1.6, 2.22, bounce: 0.22, freq: 2.2);
                return Opacity(
                  opacity: Motion.span(s, 1.6, 1.7, Curves.linear),
                  child: Transform.translate(offset: Offset(0, 120 * (1 - v)), child: child),
                );
              }
              // The next ones slide in from the reading side, peeking.
              final start = 1.78 + 0.08 * math.min(i - 1, 4);
              final v = Motion.span(s, start, start + 0.42);
              return Opacity(
                opacity: v,
                child: Transform.translate(offset: Offset(60 * dir * (1 - v), 0), child: child),
              );
            },
            child: card,
          );
        },
      ),
    );
  }
}

/// A popular restaurant: its photo with the rating (or "New") over it, then
/// the name, time and fee, and a round arrow in.
class _PopularCard extends StatelessWidget {
  const _PopularCard({required this.entry, required this.hasOffer, this.intro});

  final FoodCourtEntry entry;
  final bool hasOffer;

  /// The launch, for the first card: its photo settles from 1.18× as it
  /// rises (parallax), the rating chip pops, the name and details fade up
  /// and the arrow spins in.
  final Animation<double>? intro;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final primary = theme.colorScheme.primary;
    final brand = entry.brand;
    final opensAt = entry.opensAt;
    final free = entry.deliveryFee == 0;
    // The card's photo flies up into the restaurant's cover as its page
    // opens (the routes swap without a transition, so no Hero).
    void open() {
      final card = ArcFlight.rectOf(context);
      if (card != null) {
        final screen = MediaQuery.sizeOf(context);
        unawaited(
          ArcFlight.fly(
            context,
            from: Rect.fromLTWH(card.left, card.top, card.width, 128),
            to: Rect.fromLTWH(0, 0, screen.width, isWideLayout(context) ? 320 : 240),
            duration: const Duration(milliseconds: 460),
            lift: 26,
            radius: (16, 0),
            fadeOut: 0.4,
            rootOverlay: true,
            child: _BrandPhoto(brand: brand),
          ),
        );
      }
      context.go(AppRoutes.storefrontPath(brand.slug));
    }

    final muted = theme.textTheme.bodySmall?.copyWith(color: fresh.sub);
    final intro = this.intro;
    Widget photo = _BrandPhoto(brand: brand, markSize: 56);
    Widget chip = _RatingChip(entry: entry, compact: true);
    Widget plus = PlusButton(
      icon: Icons.arrow_forward_rounded,
      size: 40,
      tooltip: 'customer.foodcourt.open_brand'.tr(args: [brand.name]),
      onTap: open,
    );
    if (intro != null) {
      final dir = Motion.dir(context);
      photo = AnimatedBuilder(
        animation: intro,
        builder: (context, child) {
          final s = intro.value * HomeLaunch.seconds;
          final card = Motion.springIn(s, 1.6, 2.22, bounce: 0.22, freq: 2.2);
          return Transform.translate(
            offset: Offset(0, -48 * (1 - card)),
            child: Transform.scale(scale: Motion.lerp(1.18, 1, Motion.span(s, 1.6, 2.3)), child: child),
          );
        },
        child: photo,
      );
      chip = LaunchPop(intro: intro, start: 1.9, end: 2.26, child: chip);
      plus = AnimatedBuilder(
        animation: intro,
        builder: (context, child) {
          final s = intro.value * HomeLaunch.seconds;
          final v = Motion.springIn(s, 1.98, 2.4, bounce: 0.5);
          return Transform.rotate(
            angle: -dir * math.pi / 2 * (1 - v),
            child: Transform.scale(scale: math.max(0.0, v), child: child),
          );
        },
        child: plus,
      );
    }
    Widget textBeat(Widget child, double start, double end) =>
        intro == null ? child : _IntroBeat(animation: intro, start: start, end: end, dy: 8, child: child);
    return SoftCard(
      key: FoodCourtKeys.popular(brand.slug),
      padding: EdgeInsets.zero,
      semanticLabel: brand.name,
      onTap: open,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          SizedBox(
            height: 128,
            child: Stack(
              fit: StackFit.expand,
              children: [
                ClipRect(child: photo),
                PositionedDirectional(
                  top: AppSpace.md,
                  start: AppSpace.md,
                  child: chip,
                ),
                if (hasOffer)
                  PositionedDirectional(
                    top: AppSpace.md,
                    end: AppSpace.md,
                    child: _Tag(icon: Icons.local_offer_rounded, label: 'customer.foodcourt.offer_badge'.tr(), gold: true),
                  ),
                if (!entry.open)
                  ColoredBox(
                    color: const Color(0x99000000),
                    child: Center(
                      child: Text(
                        opensAt == null
                            ? 'customer.store.closed'.tr()
                            : 'customer.store.opens_at'.tr(args: [clockTime(opensAt)]),
                        textAlign: TextAlign.center,
                        style: theme.textTheme.titleSmall?.copyWith(color: Colors.white, fontWeight: FontWeight.w800),
                      ),
                    ),
                  ),
              ],
            ),
          ),
          Expanded(
            child: Padding(
              padding: const EdgeInsetsDirectional.fromSTEB(AppSpace.lg, AppSpace.xs, AppSpace.xs, AppSpace.xs),
              child: Row(
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: [
                        textBeat(
                          Text(
                            brand.name,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800),
                          ),
                          1.86,
                          2.18,
                        ),
                        const SizedBox(height: 2),
                        textBeat(
                          Text.rich(
                          TextSpan(
                            children: [
                              if (entry.open && entry.etaMin != null)
                                TextSpan(text: '${'customer.common.minutes'.tr(args: ['${entry.etaMin}'])}  ·  '),
                              if (free)
                                TextSpan(
                                  text: 'customer.store.free_delivery'.tr(),
                                  style: TextStyle(color: primary, fontWeight: FontWeight.w700),
                                )
                              else
                                TextSpan(
                                  text: 'customer.foodcourt.fee_line'.tr(
                                    args: [moneyLabel(context, entry.deliveryFee, entry.currency)],
                                  ),
                                ),
                            ],
                          ),
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: muted,
                          ),
                          1.93,
                          2.24,
                        ),
                      ],
                    ),
                  ),
                  plus,
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// "★ 4.7 (1k+)" on a white pill over a photo, or "New" for a restaurant
/// without ratings yet.
class _RatingChip extends StatelessWidget {
  const _RatingChip({required this.entry, this.compact = false});

  final FoodCourtEntry entry;

  /// One text run (the popular cards); the list's chip keeps the parts apart.
  final bool compact;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final rating = entry.ratingAverage;
    final strong = theme.textTheme.labelLarge?.copyWith(color: fresh.ink, fontWeight: FontWeight.w800, height: 1.1);
    final muted = theme.textTheme.labelMedium?.copyWith(color: fresh.sub, height: 1.1);
    final Widget content;
    if (rating == null) {
      content = Text(
        'customer.foodcourt.new_badge'.tr(),
        style: strong?.copyWith(color: theme.colorScheme.primary),
      );
    } else {
      final value = rating.toStringAsFixed(1);
      final count = ' (${ratingCountLabel(entry.ratingCount)})';
      content = Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(Icons.star_rounded, size: 16, color: fresh.star),
          const SizedBox(width: 2),
          if (compact)
            Text.rich(TextSpan(children: [TextSpan(text: value, style: strong), TextSpan(text: count, style: muted)]))
          else ...[
            Text(value, style: strong),
            Text(count, style: muted),
          ],
        ],
      );
    }
    return DecoratedBox(
      decoration: BoxDecoration(
        color: fresh.card,
        borderRadius: FreshStyle.pill,
        boxShadow: const [BoxShadow(color: Color(0x29000000), blurRadius: 8, offset: Offset(0, 2))],
      ),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: AppSpace.sm + 2, vertical: 5),
        child: content,
      ),
    );
  }
}

/// Keeps the sort and filter row under the status bar while the list
/// scrolls, like a native list header.
class _PinnedBar extends SliverPersistentHeaderDelegate {
  const _PinnedBar({required this.intro, required this.child});

  /// The home's launch: the whole bar, its background too, rises with the
  /// list, so no plain stripe crosses the splash.
  final Animation<double> intro;
  final Widget child;

  static const double _height = 60;

  @override
  double get minExtent => _height;

  @override
  double get maxExtent => _height;

  @override
  Widget build(BuildContext context, double shrinkOffset, bool overlapsContent) {
    final fresh = FreshStyle.of(context);
    final lifted = overlapsContent || shrinkOffset > 0;
    return _IntroBeat(
      animation: intro,
      start: HomeLaunch.listStart + 0.04,
      end: HomeLaunch.listStart + 0.44,
      child: AnimatedContainer(
        duration: AppMotion.fast,
        decoration: BoxDecoration(
          color: Theme.of(context).scaffoldBackgroundColor,
          border: Border(bottom: BorderSide(color: lifted ? fresh.line : fresh.line.withValues(alpha: 0))),
          boxShadow: lifted ? const [BoxShadow(color: Color(0x0F000000), blurRadius: 12, offset: Offset(0, 4))] : null,
        ),
        child: SizedBox.expand(child: Align(alignment: AlignmentDirectional.centerStart, child: child)),
      ),
    );
  }

  @override
  bool shouldRebuild(_PinnedBar oldDelegate) => oldDelegate.child != child || oldDelegate.intro != intro;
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
    final star = FreshStyle.of(context).star;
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
          FreshPill(
            key: FoodCourtKeys.sort,
            icon: Icons.swap_vert_rounded,
            trailingIcon: Icons.expand_more_rounded,
            selected: sort != HomeSort.recommended,
            onTap: onSort,
            child: Text(
              sort == HomeSort.recommended
                  ? 'customer.foodcourt.sort'.tr()
                  : 'customer.foodcourt.sort_${sort.name}'.tr(),
            ),
          ),
          for (final (filter, icon, label) in filters) ...[
            const SizedBox(width: AppSpace.sm),
            FreshPill(
              key: FoodCourtKeys.filter(filter),
              icon: selected.contains(filter) ? Icons.check_rounded : icon,
              iconColor: icon == Icons.star_rounded ? star : null,
              selected: selected.contains(filter),
              onTap: () => onToggle(filter),
              child: Text(label.tr()),
            ),
          ],
        ],
      ),
    );
  }
}

/// The sort choices, as a sheet; pops with the one picked.
class _SortSheet extends StatelessWidget {
  const _SortSheet({required this.selected});

  final HomeSort selected;

  static const _icons = {
    HomeSort.recommended: Icons.thumb_up_alt_outlined,
    HomeSort.fastest: Icons.bolt_rounded,
    HomeSort.topRated: Icons.star_outline_rounded,
    HomeSort.nearest: Icons.near_me_outlined,
    HomeSort.lowestFee: Icons.delivery_dining_outlined,
  };

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final primary = theme.colorScheme.primary;
    final fresh = FreshStyle.of(context);
    return SafeArea(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(AppSpace.xl, 0, AppSpace.xl, AppSpace.md),
            child: Text('customer.foodcourt.sort_by'.tr(), style: theme.textTheme.headlineSmall),
          ),
          for (final sort in HomeSort.values)
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: AppSpace.md),
              child: ListTile(
                key: FoodCourtKeys.sortOption(sort),
                leading: Container(
                  width: 40,
                  height: 40,
                  decoration: BoxDecoration(
                    color: sort == selected ? primary.withValues(alpha: 0.12) : fresh.tile,
                    shape: BoxShape.circle,
                  ),
                  alignment: Alignment.center,
                  child: Icon(_icons[sort], size: 20, color: sort == selected ? primary : fresh.ink),
                ),
                title: Text(
                  'customer.foodcourt.sort_${sort.name}'.tr(),
                  style: sort == selected ? const TextStyle(fontWeight: FontWeight.w700) : null,
                ),
                trailing: sort == selected ? Icon(Icons.check_circle_rounded, color: primary) : null,
                selected: sort == selected,
                selectedColor: fresh.ink,
                selectedTileColor: primary.withValues(alpha: 0.06),
                onTap: () => Navigator.of(context).pop(sort),
              ),
            ),
          const SizedBox(height: AppSpace.md),
        ],
      ),
    );
  }
}

/// One restaurant as a photo card: its rating and any offer over the
/// photo, then the name, delivery time, fee and minimum, and a round arrow
/// in. Closed restaurants are dimmed with their opening time.
class _BrandCard extends StatelessWidget {
  const _BrandCard({required this.entry, this.hasOffer = false});

  final FoodCourtEntry entry;
  final bool hasOffer;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final primary = theme.colorScheme.primary;
    final brand = entry.brand;
    final color = brandColor(brand.primaryColor);
    final cover = brand.coverUrl;
    final open = entry.open;
    final opensAt = entry.opensAt;
    final eta = entry.etaMin;
    final free = entry.deliveryFee == 0;
    final muted = theme.textTheme.bodySmall?.copyWith(color: fresh.sub);
    void go() => context.go(AppRoutes.storefrontPath(brand.slug));

    final facts = <Widget>[
      if (open && eta != null) Text('customer.common.minutes'.tr(args: ['$eta']), style: muted),
      Text(
        free
            ? 'customer.store.free_delivery'.tr()
            : 'customer.foodcourt.fee_line'.tr(args: [moneyLabel(context, entry.deliveryFee, entry.currency)]),
        style: free ? theme.textTheme.bodySmall?.copyWith(color: primary, fontWeight: FontWeight.w700) : muted,
      ),
      if (entry.minOrder > 0)
        Text(
          'customer.store.min_order'.tr(args: [moneyLabel(context, entry.minOrder, entry.currency)]),
          style: muted,
        ),
    ];

    final photo = AspectRatio(
      aspectRatio: 2.15,
      child: Stack(
        fit: StackFit.expand,
        children: [
          _BrandPhoto(brand: brand),
          if (cover != null)
            PositionedDirectional(
              start: AppSpace.md,
              bottom: AppSpace.md,
              child: DecoratedBox(
                decoration: BoxDecoration(
                  borderRadius: BorderRadius.circular(13),
                  border: Border.all(color: fresh.card, width: 2),
                  boxShadow: const [BoxShadow(color: Color(0x33000000), blurRadius: 8, offset: Offset(0, 2))],
                ),
                child: BrandMark(name: brand.name, logoUrl: brand.logoUrl, color: color, size: 40),
              ),
            ),
          PositionedDirectional(top: AppSpace.md, start: AppSpace.md, child: _RatingChip(entry: entry)),
          if (hasOffer)
            PositionedDirectional(
              top: AppSpace.md,
              end: AppSpace.md,
              child: _Tag(icon: Icons.local_offer_rounded, label: 'customer.foodcourt.offer_badge'.tr(), gold: true),
            ),
          if (!open)
            ColoredBox(
              color: const Color(0x99000000),
              child: Center(
                child: Padding(
                  padding: const EdgeInsets.all(AppSpace.sm),
                  child: Text(
                    opensAt == null
                        ? 'customer.store.closed'.tr()
                        : 'customer.store.opens_at'.tr(args: [clockTime(opensAt)]),
                    textAlign: TextAlign.center,
                    style: theme.textTheme.titleSmall?.copyWith(color: Colors.white, fontWeight: FontWeight.w800),
                  ),
                ),
              ),
            ),
        ],
      ),
    );

    return Semantics(
      label: open ? null : 'customer.store.closed'.tr(),
      child: SoftCard(
        key: FoodCourtKeys.brand(brand.slug),
        padding: EdgeInsets.zero,
        onTap: go,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            photo,
            Padding(
              padding: const EdgeInsetsDirectional.fromSTEB(AppSpace.lg, AppSpace.md, AppSpace.xs, AppSpace.md),
              child: Row(
                children: [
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
                        const SizedBox(height: 2),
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
                      ],
                    ),
                  ),
                  PlusButton(
                    icon: Icons.arrow_forward_rounded,
                    tooltip: 'customer.foodcourt.open_brand'.tr(args: [brand.name]),
                    onTap: go,
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// A small pill over a photo (an offer).
class _Tag extends StatelessWidget {
  const _Tag({required this.icon, required this.label, this.gold = false});

  final IconData icon;
  final String label;
  final bool gold;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final fresh = FreshStyle.of(context);
    final bg = gold ? scheme.secondary : fresh.card;
    final fg = gold ? scheme.onSecondary : fresh.ink;
    return DecoratedBox(
      decoration: BoxDecoration(
        color: bg,
        borderRadius: FreshStyle.pill,
        boxShadow: const [BoxShadow(color: Color(0x29000000), blurRadius: 8, offset: Offset(0, 2))],
      ),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: AppSpace.sm + 2, vertical: 5),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(icon, size: 14, color: fg),
            const SizedBox(width: AppSpace.xxs),
            Flexible(
              child: Text(
                label,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: theme.textTheme.labelMedium?.copyWith(color: fg, fontWeight: FontWeight.w800, height: 1.1),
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
          for (var r = 0; r < 3; r++)
            const Padding(
              padding: EdgeInsets.symmetric(vertical: AppSpace.sm),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  AspectRatio(aspectRatio: 2.15, child: Skeleton(height: double.infinity, radius: 20)),
                  SizedBox(height: AppSpace.md),
                  Skeleton(width: 160, height: 18),
                  SizedBox(height: AppSpace.sm),
                  Skeleton(width: 220, height: 14),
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
