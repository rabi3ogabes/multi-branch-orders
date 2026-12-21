import 'dart:async';
import 'dart:math' as math;

import 'package:core/core.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:ui_kit/ui_kit.dart';

import '../cart/cart_controller.dart';
import '../data/models.dart';
import '../foodcourt/brand_ratings.dart';
import '../foodcourt/store_intro.dart';
import '../location/location_controller.dart';
import '../location/location_picker_sheet.dart';
import '../shared/app_refresh.dart';
import '../shared/brand_theme.dart';
import '../shared/failure_text.dart';
import '../shared/formatters.dart';
import '../shared/ltr.dart';
import '../shared/url_opener.dart';
import '../shared/web_bridge.dart';
import '../shell/app_routes.dart';
import 'branch_picker.dart';
import 'cart_drawer.dart';
import 'feature_kit.dart';
import 'item_sheet.dart';
import 'search_normalizer.dart';
import 'store_motion.dart';
import 'store_signature.dart';
import 'storefront_controller.dart';

/// Stable keys for tests.
abstract final class StorefrontKeys {
  static const search = ValueKey('store.search');
  static const cartBar = ValueKey('store.cart_bar');
  static const header = ValueKey('store.header');
  static const noResults = ValueKey('store.no_results');
  static ValueKey<String> tab(int categoryId) => ValueKey('store.tab.$categoryId');
  static ValueKey<String> product(int productId) => ValueKey('store.product.$productId');
  static ValueKey<String> quickAdd(int productId) => ValueKey('store.quick_add.$productId');
  static const popular = ValueKey('store.popular');
  static ValueKey<String> popularItem(int productId) => ValueKey('store.popular.$productId');
  static const back = ValueKey('store.back');
  static const share = ValueKey('store.share');
  static const favourite = ValueKey('store.favourite');
  static const fee = ValueKey('store.fee');
  static const rating = ValueKey('store.rating');
  static const verified = ValueKey('store.verified');
  static const notice = ValueKey('store.notice');
  static const noticeAction = ValueKey('store.notice.action');
  static const menuTab = ValueKey('store.page.menu');
  static const infoTab = ValueKey('store.page.info');
  static const info = ValueKey('store.info');
  static const driveThru = ValueKey('store.drive_thru');
  static const signature = ValueKey('store.signature');
}

/// The storefront's two pages, under its header.
enum StorePage { menu, info }

/// `/b/:slug`: a brand's own storefront, themed in its colours.
///
/// Sticky category tabs follow the scroll, search filters as you type
/// (Arabic folded), sold-out items are greyed, and the cart bar opens the
/// cart drawer. Works without a location: delivery asks for it at checkout.
class StorefrontScreen extends ConsumerStatefulWidget {
  const StorefrontScreen({super.key, required this.slug});

  final String slug;

  @override
  ConsumerState<StorefrontScreen> createState() => _StorefrontScreenState();
}

class _StorefrontScreenState extends ConsumerState<StorefrontScreen> with TickerProviderStateMixin {
  final _scroll = ScrollController();

  /// The page's opening (see [StoreMotion]), played once the menu is in.
  late final AnimationController _intro = AnimationController(vsync: this, duration: StoreMotion.duration);
  bool _introStarted = false;

  /// An item landing in the basket: the bar bumps and the basket rocks.
  late final AnimationController _landing = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 650),
  );

  /// Prices still flying to the basket; the bar's total counts them in as
  /// they land.
  int _pending = 0;
  final _basketKey = GlobalKey(debugLabel: 'store.basket');

  /// The brand's theme, for the dish photo that flies over the page.
  ThemeData? _brandTheme;
  final _viewportKey = AnchorKey();
  final _search = TextEditingController();
  final Map<int, AnchorKey> _sectionKeys = {};
  Storefront? _attachedStore;
  bool _jumping = false;
  StorePage _page = StorePage.menu;

  String get _slug => widget.slug;

  @override
  void initState() {
    super.initState();
    _scroll.addListener(_syncActiveTab);
  }

  @override
  void dispose() {
    _scroll
      ..removeListener(_syncActiveTab)
      ..dispose();
    _intro.dispose();
    _landing.dispose();
    _search.dispose();
    super.dispose();
  }

  /// Height of the pinned search + tabs bar for the current text scale.
  double _tabsExtent(BuildContext context) {
    final scale = MediaQuery.textScalerOf(context).scale(16) / 16;
    final base = isWideLayout(context) ? 76.0 : 124.0;
    return base + (math.max(1.0, scale) - 1) * 48;
  }

  void _onLoaded(Storefront store) {
    // A store loaded again (another language, a refresh) is attached again,
    // so the cart takes its names and prices.
    if (identical(_attachedStore, store)) return;
    _attachedStore = store;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      ref.read(cartControllerProvider.notifier).attachStore(store);
      final notice = ref.read(reorderNoticeProvider.notifier).take(_slug);
      if (notice != null) {
        unawaited(showCartDrawer(context, store: store, unavailable: notice.unavailable));
      }
    });
  }

  void _syncActiveTab() {
    if (_jumping || !mounted || _page != StorePage.menu) return;
    final viewport = _viewportKey.currentContext?.findRenderObject();
    if (viewport is! RenderBox || !viewport.hasSize) return;
    final top = viewport.localToGlobal(Offset.zero).dy + _tabsExtent(context) + 8;
    final sections = ref.read(storeSectionsProvider(_slug));
    int? active = sections.isEmpty ? null : sections.first.category.id;
    for (final section in sections) {
      final box = _sectionKeys[section.category.id]?.currentContext?.findRenderObject();
      if (box is! RenderBox || !box.attached || !box.hasSize) continue;
      if (box.localToGlobal(Offset.zero).dy <= top) active = section.category.id;
    }
    if (active != null) {
      ref.read(storefrontControllerProvider(_slug).notifier).showCategory(active);
    }
  }

  Future<void> _jumpTo(int categoryId) async {
    ref.read(storefrontControllerProvider(_slug).notifier).showCategory(categoryId);
    final viewport = _viewportKey.currentContext?.findRenderObject();
    final box = _sectionKeys[categoryId]?.currentContext?.findRenderObject();
    if (viewport is! RenderBox || box is! RenderBox || !box.attached || !_scroll.hasClients) {
      return;
    }
    final delta =
        box.localToGlobal(Offset.zero).dy -
        viewport.localToGlobal(Offset.zero).dy -
        _tabsExtent(context);
    final target = (_scroll.offset + delta).clamp(0.0, _scroll.position.maxScrollExtent);
    _jumping = true;
    try {
      await _scroll.animateTo(target, duration: AppMotion.slow, curve: AppMotion.standard);
    } finally {
      _jumping = false;
    }
  }

  /// Tosses the dish's photo from the "+" at [from] along an arc into the
  /// basket; the bar's total rolls up as it lands.
  void _toss(MenuProduct product, Rect from) {
    final screen = MediaQuery.sizeOf(context);
    final rtl = isRtl(context);
    final basket = _basketKey.currentContext;
    final basketRect = basket == null ? null : ArcFlight.rectOf(basket);
    // The first item: the bar is not up yet, so aim where its basket will be.
    final target =
        basketRect?.center ??
        Offset(rtl ? screen.width - 56 : 56, screen.height - MediaQuery.paddingOf(context).bottom - 52);
    final theme = _brandTheme ?? Theme.of(context);
    setState(() => _pending += product.price);
    unawaited(
      ArcFlight.fly(
        context,
        from: Rect.fromCenter(center: from.center, width: 46, height: 46),
        to: Rect.fromCenter(center: target, width: 18, height: 18),
        spins: 2,
        radius: (23, 9),
        // Global coordinates: the app's top overlay covers the whole screen.
        rootOverlay: true,
        child: Theme(
          data: theme,
          child: DishImage(name: product.name, url: product.imageUrl),
        ),
      ).then((_) {
        if (!mounted) return;
        setState(() => _pending = math.max(0, _pending - product.price));
        unawaited(_landing.forward(from: 0));
      }),
    );
  }

  Future<void> _quickAdd(Storefront store, MenuProduct product, [Rect? from]) async {
    final messenger = ScaffoldMessenger.of(context);
    if (from != null && !Motion.reduced(context)) _toss(product, from);
    final added = await ref
        .read(cartControllerProvider.notifier)
        .add(product, 1, const [], null, store: store);
    if (!added) return;
    unawaited(AppHaptics.success());
    messenger
      ..hideCurrentSnackBar()
      ..showSnackBar(
        SnackBar(
          duration: const Duration(seconds: 2),
          content: Text('customer.store.added'.tr(args: [product.name])),
        ),
      );
  }

  @override
  Widget build(BuildContext context) {
    final async = ref.watch(storefrontProvider(_slug));
    final store = async.value;
    if (store != null) _onLoaded(store);

    if (store == null) {
      return Scaffold(
        body: switch (async) {
          AsyncError(:final error) => _StoreError(
            error: error,
            onRetry: () => ref.invalidate(storefrontProvider(_slug)),
          ),
          _ => const _StoreSkeleton(),
        },
      );
    }

    return BrandThemed(
      primaryColor: store.brand.primaryColor,
      child: Builder(builder: (context) => _buildStore(context, store)),
    );
  }

  Widget _buildStore(BuildContext context, Storefront store) {
    _brandTheme = Theme.of(context);
    if (!_introStarted) {
      _introStarted = true;
      if (Motion.reduced(context)) {
        _intro.value = 1;
      } else {
        unawaited(_intro.forward());
      }
    }
    final sections = ref.watch(storeSectionsProvider(_slug));
    final view = ref.watch(storefrontControllerProvider(_slug));
    final cart = ref.watch(cartControllerProvider);
    final ownCart = cart.isNotEmpty && cart.brandId == store.brand.id;
    final wide = isWideLayout(context);
    // Menu rows read best at 380–540 pt: one column on phones, two on wide
    // screens.
    final columns = math.min(MediaQuery.sizeOf(context).width, kContentMaxWidth) >= 760 ? 2 : 1;
    final activeId = view.activeCategoryId ?? (sections.isEmpty ? null : sections.first.category.id);

    return StoreMotion(
      intro: _intro,
      scroll: _scroll,
      child: Scaffold(
      // The cart pill floats over the menu's foot.
      extendBody: true,
      body: AppRefresh(
        onRefresh: () async {
          ref.invalidate(storefrontProvider(_slug));
          await ref.read(storefrontProvider(_slug).future);
        },
        child: CustomScrollView(
          key: _viewportKey,
          controller: _scroll,
          // Pulling past the top stretches the cover (see StoreCover).
          physics: const BouncingScrollPhysics(parent: AlwaysScrollableScrollPhysics()),
          // Every section is laid out, so tab jumps and scroll sync know
          // where each one starts. Menus are a few dozen items.
          cacheExtent: 100000,
          slivers: [
            SliverToBoxAdapter(child: _StoreHeader(store: store)),
            SliverToBoxAdapter(
              child: _StorePageTabs(
                page: _page,
                onChanged: (page) => setState(() => _page = page),
              ),
            ),
            if (_page == StorePage.info)
              SliverToBoxAdapter(child: _StoreInfo(store: store))
            else ...[
              SliverPersistentHeader(
                pinned: true,
                delegate: _TabsHeader(
                  extent: _tabsExtent(context),
                  wide: wide,
                  sections: sections,
                  activeId: activeId,
                  search: _search,
                  onSearch: (q) {
                    ref.read(storefrontControllerProvider(_slug).notifier).search(q);
                  },
                  onTab: (id) => unawaited(_jumpTo(id)),
                ),
              ),
              if (store.menu.isEmpty)
                SliverToBoxAdapter(
                  child: Padding(
                    padding: const EdgeInsets.all(AppSpace.xxl),
                    child: EmptyState(
                      icon: Icons.restaurant_menu_rounded,
                      title: 'customer.store.menu_empty'.tr(),
                    ),
                  ),
                )
              else if (sections.isEmpty)
                SliverToBoxAdapter(
                  child: Padding(
                    key: StorefrontKeys.noResults,
                    padding: const EdgeInsets.all(AppSpace.xxl),
                    child: EmptyState(
                      icon: Icons.search_off_rounded,
                      title: 'customer.store.no_results'.tr(args: [view.query.trim()]),
                      actionLabel: 'customer.store.clear_search'.tr(),
                      onAction: () {
                        _search.clear();
                        ref.read(storefrontControllerProvider(_slug).notifier).clearSearch();
                      },
                    ),
                  ),
                )
              else ...[
                if (view.query.trim().isEmpty)
                  SliverToBoxAdapter(
                    child: _PopularRow(
                      store: store,
                      cart: cart,
                      onOpen: (product) =>
                          unawaited(showItemSheet(context, store: store, product: product)),
                      onQuickAdd: (product, from) => unawaited(_quickAdd(store, product, from)),
                    ),
                  ),
                for (final (index, section) in sections.indexed)
                  SliverToBoxAdapter(
                    child: ContentFrame(
                      child: _SectionBlock(
                        key: _sectionKeys.putIfAbsent(section.category.id, AnchorKey.new),
                        section: section,
                        // The dishes of the first sections slide in in turn.
                        firstRow: index * 3,
                        columns: columns,
                        cart: cart,
                        store: store,
                        onOpen: (product) =>
                            unawaited(showItemSheet(context, store: store, product: product)),
                        onQuickAdd: (product, from) => unawaited(_quickAdd(store, product, from)),
                      ),
                    ),
                  ),
              ],
            ],
            SliverToBoxAdapter(child: SizedBox(height: ownCart ? 132 : AppSpace.xxl)),
          ],
        ),
      ),
      bottomNavigationBar: AnimatedSwitcher(
        duration: AppMotion.base,
        switchInCurve: AppMotion.standard,
        transitionBuilder: (child, animation) => SizeTransition(
          sizeFactor: animation,
          axisAlignment: -1,
          child: child,
        ),
        child: ownCart
            ? _CartBar(
                key: StorefrontKeys.cartBar,
                cart: cart,
                minOrder: cart.type == OrderType.delivery ? store.delivery.minOrder : 0,
                pending: _pending,
                landing: _landing,
                basketKey: _basketKey,
                onOpen: () => unawaited(showCartDrawer(context, store: store)),
              )
            : const SizedBox.shrink(),
      ),
      ),
    );
  }
}

class _StoreHeader extends ConsumerWidget {
  const _StoreHeader({required this.store});

  final Storefront store;

  /// Shares the store's page (the browser's share sheet, or a copied link).
  Future<void> _share(BuildContext context) async {
    final url = Uri.base.resolve(AppRoutes.storefrontPath(store.brand.slug)).toString();
    final outcome = await shareOrCopy(url, 'customer.store.share_title'.tr(args: [store.brand.name]));
    if (!context.mounted) return;
    final message = switch (outcome) {
      ShareOutcome.copied => 'customer.store.link_copied'.tr(),
      ShareOutcome.failed => 'customer.common.share_failed'.tr(),
      ShareOutcome.shared || ShareOutcome.dismissed => null,
    };
    if (message == null) return;
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text(message)));
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final primary = theme.colorScheme.primary;
    final brand = store.brand;
    final branch = store.branch;
    final delivery = store.delivery;
    final hasPoint = ref.watch(locationControllerProvider.select((l) => l != null));
    // The storefront payload has no rating; the food court list had one.
    final rating = ref.watch(brandRatingsProvider.select((all) => all[brand.slug]));
    final wide = isWideLayout(context);
    const logoSize = 56.0;

    // "★ 4.8 (120) · 28 min · 2.4 km", or without a rating
    // "28 min · 2.4 km · From Olaya": the line people scan first.
    final details = <String>[
      if (delivery.available && delivery.etaMin != null)
        'customer.common.minutes'.tr(args: ['${delivery.etaMin}']),
      if (branch.distanceKm != null) 'customer.common.km'.tr(args: [formatKm(branch.distanceKm!)]),
      if (rating == null) 'customer.store.branch'.tr(args: [branch.name]),
    ];

    // The open state, pickup and drive-thru, as quiet pills.
    final chips = <Widget>[
      StatusChip(
        tone: branch.isOpen ? StatusTone.success : StatusTone.warning,
        live: branch.isOpen,
        label: branch.isOpen
            ? 'customer.store.open'.tr()
            : (branch.opensAt == null
                  ? 'customer.store.closed'.tr()
                  : 'customer.store.opens_at'.tr(args: [clockTime(branch.opensAt!)])),
      ),
      if (store.pickup.available)
        StatusChip(
          icon: Icons.storefront_rounded,
          label: store.pickup.prepMin == null
              ? 'customer.store.pickup'.tr()
              : 'customer.store.pickup_in'.tr(args: ['${store.pickup.prepMin}']),
        ),
      if (store.driveThru.available)
        StatusChip(
          key: StorefrontKeys.driveThru,
          icon: Icons.directions_car_rounded,
          label: store.driveThru.prepMin == null
              ? 'customer.drive_thru.type'.tr()
              : '${'customer.drive_thru.type'.tr()} · '
                    '${'customer.common.minutes'.tr(args: ['${store.driveThru.prepMin}'])}',
        ),
    ];

    return Column(
      key: StorefrontKeys.header,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _StoreHero(
          brand: brand,
          height: wide ? 320 : 240,
          onShare: kIsWeb ? () => unawaited(_share(context)) : null,
        ),
        // Opaque, so the whole header answers taps and hit tests.
        ColoredBox(
          color: theme.scaffoldBackgroundColor,
          child: ContentFrame(
          child: SizedBox(
            width: double.infinity,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const SizedBox(height: AppSpace.sm),
                Row(
                  children: [
                    DecoratedBox(
                      decoration: BoxDecoration(
                        borderRadius: BorderRadius.circular(logoSize * 0.28),
                        boxShadow: fresh.cardShadow,
                      ),
                      child: BrandMark(
                        name: brand.name,
                        logoUrl: brand.logoUrl,
                        color: primary,
                        size: logoSize,
                      ),
                    ),
                    const SizedBox(width: AppSpace.md),
                    Expanded(
                      child: StoreBeat(
                        start: 0.1,
                        end: 0.48,
                        dy: 16,
                        child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            children: [
                              Flexible(
                                child: Semantics(
                                  header: true,
                                  child: Text(
                                    brand.name,
                                    maxLines: 2,
                                    overflow: TextOverflow.ellipsis,
                                    style: theme.textTheme.headlineLarge?.copyWith(height: 1.1),
                                  ),
                                ),
                              ),
                              const SizedBox(width: 6),
                              const StoreBeat(start: 0.36, end: 0.8, pop: true, bounce: 0.6, child: _VerifiedSeal()),
                            ],
                          ),
                          if (brand.tagline case final tagline?)
                            Text(
                              tagline,
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: theme.textTheme.bodyMedium?.copyWith(color: fresh.sub),
                            ),
                        ],
                      ),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: AppSpace.md),
                StoreBeat(
                  start: 0.18,
                  end: 0.54,
                  dy: 10,
                  child: RatingLine(
                    key: StorefrontKeys.rating,
                    rating: rating?.average.toStringAsFixed(1),
                    count: rating == null ? null : ratingCountLabel(rating.count),
                    details: details,
                  ),
                ),
                const SizedBox(height: AppSpace.xs),
                StoreBeat(
                  start: 0.24,
                  end: 0.6,
                  dx: -14,
                  child: delivery.available ? _FeeLine(store: store) : _DeliveryNotice(hasPoint: hasPoint, store: store),
                ),
                const SizedBox(height: AppSpace.md),
                StoreBeat(
                  start: 0.28,
                  end: 0.64,
                  dy: 10,
                  child: Wrap(spacing: AppSpace.sm, runSpacing: AppSpace.sm, children: chips),
                ),
                const SizedBox(height: AppSpace.md),
                // Which branch serves, why, and "Change".
                StoreBeat(start: 0.32, end: 0.68, dy: 10, child: BranchPickerCard(store: store)),
                OffersStrip(brandSlug: brand.slug),
                const SizedBox(height: AppSpace.sm),
              ],
            ),
          ),
        ),
        ),
      ],
    );
  }
}

/// The cover photo, edge to edge, with round back and share buttons over
/// it. It settles from a slight zoom on arrival and fades into the page at
/// its foot.
class _StoreHero extends StatelessWidget {
  const _StoreHero({required this.brand, required this.height, this.onShare});

  final BrandSummary brand;
  final double height;
  final VoidCallback? onShare;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final primary = theme.colorScheme.primary;
    final deep = Color.lerp(primary, Colors.black, 0.45) ?? primary;
    final cover = brand.coverUrl;
    final onShare = this.onShare;
    final mark = Center(
      child: Opacity(
        opacity: 0.9,
        child: BrandMark(name: brand.name, logoUrl: brand.logoUrl, color: primary, size: 88),
      ),
    );

    final photo = Stack(
      fit: StackFit.expand,
      children: [
        DecoratedBox(
          decoration: BoxDecoration(
            gradient: LinearGradient(
              begin: AlignmentDirectional.topStart,
              end: AlignmentDirectional.bottomEnd,
              colors: [primary, deep],
            ),
          ),
        ),
        // The gradient is only the placeholder: the photo fades in over it
        // once decoded, and a failed load is retried (CoverImage).
        if (cover != null)
          CoverImage(url: cover, fallback: mark)
        else
          mark,
      ],
    );

    return SizedBox(
      height: height,
      child: Stack(
        fit: StackFit.expand,
        // The cover may stretch up past its top when the page is pulled.
        clipBehavior: Clip.none,
        children: [
          // Settles from 1.1× on arrival, scrolls away at half speed and
          // stretches when the page is pulled down.
          StoreCover(height: height, child: photo),
          // A shade at the top for the buttons; the page rises at the foot.
          DecoratedBox(
            decoration: BoxDecoration(
              gradient: LinearGradient(
                begin: Alignment.topCenter,
                end: Alignment.bottomCenter,
                stops: const [0, 0.3, 0.72, 1],
                colors: [
                  const Color(0x59000000),
                  const Color(0x00000000),
                  fresh.page.withValues(alpha: 0),
                  fresh.page,
                ],
              ),
            ),
          ),
          // The brand's signature piece at the cover's foot, on the end side:
          // its own food, built in motion as the store opens.
          if (SignatureKind.parse(brand.heroMotion) case final kind?)
            Positioned(
              left: 0,
              right: 0,
              bottom: 0,
              child: ContentFrame(
                child: Align(
                  alignment: AlignmentDirectional.bottomEnd,
                  child: StoreSignature(key: StorefrontKeys.signature, kind: kind, size: height * 0.58),
                ),
              ),
            ),
          ContentFrame(
            child: Padding(
              padding: EdgeInsets.only(top: MediaQuery.paddingOf(context).top + AppSpace.md),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  StoreBeat(
                    start: 0.05,
                    end: 0.45,
                    pop: true,
                    child: RoundIconButton(
                      key: StorefrontKeys.back,
                      icon: Icons.arrow_back_rounded,
                      tooltip: 'customer.store.all_brands'.tr(),
                      fill: fresh.card,
                      shadow: true,
                      onTap: () => goBackOr(context, AppRoutes.foodCourt),
                    ),
                  ),
                  const Spacer(),
                  StoreBeat(
                    start: 0.08,
                    end: 0.48,
                    pop: true,
                    child: FavouriteHeart(key: StorefrontKeys.favourite, slug: brand.slug),
                  ),
                  if (onShare != null) ...[
                    const SizedBox(width: AppSpace.sm),
                    StoreBeat(
                      start: 0.1,
                      end: 0.5,
                      pop: true,
                      child: RoundIconButton(
                        key: StorefrontKeys.share,
                        icon: Icons.ios_share_rounded,
                        tooltip: 'customer.common.share'.tr(),
                        fill: fresh.card,
                        shadow: true,
                        onTap: onShare,
                      ),
                    ),
                  ],
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// The delivery fee in the brand's colour: "Free delivery" only when it is
/// free, otherwise the fee itself, then the minimum order.
class _FeeLine extends StatelessWidget {
  const _FeeLine({required this.store});

  final Storefront store;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final primary = theme.colorScheme.primary;
    final delivery = store.delivery;
    final free = delivery.deliveryFee == 0;
    return Row(
      key: StorefrontKeys.fee,
      children: [
        Icon(Icons.delivery_dining_rounded, size: 21, color: primary),
        const SizedBox(width: 6),
        Flexible(
          child: Text.rich(
            TextSpan(
              children: [
                TextSpan(
                  text: free
                      ? 'customer.store.free_delivery'.tr()
                      : 'customer.store.delivery_fee_line'.tr(
                          args: [moneyLabel(context, delivery.deliveryFee, store.currency)],
                        ),
                  style: theme.textTheme.titleSmall?.copyWith(color: primary, fontWeight: FontWeight.w700),
                ),
                if (delivery.minOrder > 0)
                  TextSpan(
                    text:
                        '  ·  ${'customer.store.min_order'.tr(args: [moneyLabel(context, delivery.minOrder, store.currency)])}',
                    style: theme.textTheme.bodyMedium?.copyWith(color: fresh.sub),
                  ),
              ],
            ),
            maxLines: 2,
            overflow: TextOverflow.ellipsis,
          ),
        ),
      ],
    );
  }
}

/// Why delivery is off, in one line, with the way out:
/// - the branch is closed or paused: when orders open (nothing to change);
/// - the customer chose a branch that does not reach them while another
///   one does: switch to that one;
/// - no point yet, or out of every branch's range (pickup still works):
///   set or change the location.
class _DeliveryNotice extends ConsumerWidget {
  const _DeliveryNotice({required this.hasPoint, required this.store});

  final bool hasPoint;
  final Storefront store;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final primary = theme.colorScheme.primary;
    final branch = store.branch;
    final closed = !branch.isOpen;
    final opensAt = branch.opensAt;
    final delivering = hasPoint && !closed
        ? store.branches.where((b) => b.delivers && b.id != branch.id).firstOrNull
        : null;

    final String text;
    final IconData icon;
    String? action;
    VoidCallback? onAction;
    if (closed) {
      icon = Icons.schedule_rounded;
      text = branch.status == 'paused'
          ? 'customer.store.paused_short'.tr()
          : opensAt != null
          ? 'customer.store.closed_until_short'.tr(args: [clockTime(opensAt)])
          : 'customer.store.closed_short'.tr();
    } else if (delivering != null) {
      icon = Icons.storefront_rounded;
      text = 'customer.store.branch_no_delivery'.tr();
      action = 'customer.store.use_branch'.tr(args: [delivering.name]);
      onAction = () => ref.read(chosenBranchProvider(store.brand.slug).notifier).choose(delivering.id);
    } else {
      icon = hasPoint ? Icons.wrong_location_outlined : Icons.location_on_outlined;
      text = hasPoint ? 'customer.store.out_of_range_short'.tr() : 'customer.store.set_location_short'.tr();
      action = hasPoint ? 'customer.store.change'.tr() : 'customer.store.set'.tr();
      onAction = () => unawaited(showLocationPicker(context));
    }

    return Container(
      key: StorefrontKeys.notice,
      constraints: const BoxConstraints(minHeight: 44),
      padding: const EdgeInsetsDirectional.only(start: AppSpace.md, end: AppSpace.xxs),
      decoration: BoxDecoration(color: primary.withValues(alpha: 0.07), borderRadius: FreshStyle.pill),
      child: Row(
        children: [
          Icon(icon, color: primary, size: 18),
          const SizedBox(width: AppSpace.sm),
          Expanded(
            child: Text(
              text,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: theme.textTheme.bodyMedium?.copyWith(color: fresh.ink),
            ),
          ),
          if (action != null)
            TextButton(
              key: StorefrontKeys.noticeAction,
              style: TextButton.styleFrom(
                foregroundColor: primary,
                visualDensity: VisualDensity.compact,
                padding: const EdgeInsets.symmetric(horizontal: AppSpace.md),
              ),
              onPressed: onAction,
              child: Text(action),
            ),
        ],
      ),
    );
  }
}

/// The small seal by the restaurant's name, in its colour. It pops in with
/// a spring as the page opens (see [StoreBeat]).
class _VerifiedSeal extends StatelessWidget {
  const _VerifiedSeal();

  @override
  Widget build(BuildContext context) {
    final label = 'customer.store.verified'.tr();
    return Tooltip(
      key: StorefrontKeys.verified,
      message: label,
      excludeFromSemantics: true,
      child: Icon(Icons.verified_rounded, size: 24, color: Theme.of(context).colorScheme.primary, semanticLabel: label),
    );
  }
}

/// "Menu" and "Info" under the header. The underline stretches as it moves:
/// its leading edge runs ahead and the trailing edge catches up.
class _StorePageTabs extends StatefulWidget {
  const _StorePageTabs({required this.page, required this.onChanged});

  final StorePage page;
  final ValueChanged<StorePage> onChanged;

  @override
  State<_StorePageTabs> createState() => _StorePageTabsState();
}

class _StorePageTabsState extends State<_StorePageTabs> with SingleTickerProviderStateMixin {
  late final AnimationController _move = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 420),
    value: 1,
  );
  late StorePage _from = widget.page;

  @override
  void didUpdateWidget(_StorePageTabs oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.page == widget.page) return;
    _from = oldWidget.page;
    if (MediaQuery.disableAnimationsOf(context)) {
      _move.value = 1;
    } else {
      unawaited(_move.forward(from: 0));
    }
  }

  @override
  void dispose() {
    _move.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final primary = theme.colorScheme.primary;
    final scale = math.max(1.0, MediaQuery.textScalerOf(context).scale(16) / 16);
    final height = 48 + (scale - 1) * 16;
    final pages = [
      (StorePage.menu, StorefrontKeys.menuTab, 'customer.store.tab_menu'.tr()),
      (StorePage.info, StorefrontKeys.infoTab, 'customer.store.tab_info'.tr()),
    ];
    final intro = StoreMotion.maybeOf(context)?.intro;
    return ColoredBox(
      color: theme.scaffoldBackgroundColor,
      child: ContentFrame(
        child: SizedBox(
          height: height,
          child: StoreBeat(
            start: 0.3,
            end: 0.66,
            dy: 8,
            child: LayoutBuilder(
            builder: (context, constraints) {
              final segment = math.min(constraints.maxWidth / pages.length, 132.0);
              return Stack(
                children: [
                  PositionedDirectional(
                    start: 0,
                    end: 0,
                    bottom: 0,
                    child: Container(height: 1, color: fresh.line),
                  ),
                  Row(
                    children: [
                      for (final (page, key, label) in pages)
                        SizedBox(
                          width: segment,
                          child: Pressable(
                            key: key,
                            onTap: () => widget.onChanged(page),
                            scale: 0.95,
                            semanticLabel: label,
                            child: Semantics(
                              selected: page == widget.page,
                              child: ExcludeSemantics(
                                child: SizedBox(
                                  height: height,
                                  child: Center(
                                    child: AnimatedDefaultTextStyle(
                                      duration: AppMotion.fast,
                                      style: (theme.textTheme.titleMedium ?? const TextStyle()).copyWith(
                                        color: page == widget.page ? fresh.ink : fresh.sub,
                                        fontWeight: page == widget.page ? FontWeight.w800 : FontWeight.w600,
                                      ),
                                      child: Text(label, maxLines: 1, overflow: TextOverflow.ellipsis),
                                    ),
                                  ),
                                ),
                              ),
                            ),
                          ),
                        ),
                    ],
                  ),
                  AnimatedBuilder(
                    animation: intro == null ? _move : Listenable.merge([_move, intro]),
                    builder: (context, _) {
                      final from = _from.index.toDouble();
                      final to = widget.page.index.toDouble();
                      // The leading edge runs ahead, the trailing one
                      // catches up: the line stretches as it moves.
                      final lead = from + (to - from) * Motion.swift.transform(_move.value);
                      final trail = from + (to - from) * Curves.easeInOutCubic.transform(_move.value);
                      const inset = 20.0;
                      final first = math.min(lead, trail);
                      final span = (lead - trail).abs() + 1;
                      final width = math.max(16.0, span * segment - inset * 2);
                      // On opening it grows out from its centre.
                      final grow = intro == null
                          ? 1.0
                          : Motion.span(intro.value * StoreMotion.seconds, 0.42, 0.82);
                      return PositionedDirectional(
                        start: first * segment + inset + width * (1 - grow) / 2,
                        bottom: 0,
                        width: math.max(0.0, width * grow),
                        child: Container(
                          height: 3,
                          decoration: BoxDecoration(color: primary, borderRadius: FreshStyle.pill),
                        ),
                      );
                    },
                  ),
                ],
              );
            },
          ),
          ),
        ),
      ),
    );
  }
}

/// The Info page: where the branch is, whether it is open, its phone, and
/// delivery and pickup, all from the storefront the app already has.
class _StoreInfo extends ConsumerWidget {
  const _StoreInfo({required this.store});

  final Storefront store;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final branch = store.branch;
    final delivery = store.delivery;
    final pickup = store.pickup;
    final hasPoint = ref.watch(locationControllerProvider.select((l) => l != null));
    final phone = branch.phone;
    final km = branch.distanceKm;

    final deliveryValue = delivery.available
        ? [
            if (delivery.etaMin != null) 'customer.common.minutes'.tr(args: ['${delivery.etaMin}']),
            if (delivery.deliveryFee == 0)
              'customer.store.free_delivery'.tr()
            else
              'customer.store.delivery_fee_line'.tr(args: [moneyLabel(context, delivery.deliveryFee, store.currency)]),
          ].join('  ·  ')
        : (hasPoint ? 'customer.store.delivery_unavailable'.tr() : 'customer.store.set_location_short'.tr());

    final rows = <Widget>[
      _InfoRow(
        icon: Icons.storefront_rounded,
        label: 'customer.store.info_branch'.tr(),
        value: km == null ? branch.name : '${isolated(branch.name)}  ·  ${'customer.store.km_away'.tr(args: [formatKm(km)])}',
      ),
      _InfoRow(
        icon: Icons.schedule_rounded,
        label: 'customer.store.info_hours'.tr(),
        value: branch.isOpen
            ? 'customer.store.open'.tr()
            : (branch.opensAt == null
                  ? 'customer.store.closed'.tr()
                  : 'customer.store.opens_at'.tr(args: [clockTime(branch.opensAt!)])),
      ),
      if (phone != null)
        _InfoRow(
          icon: Icons.call_rounded,
          label: 'customer.store.info_phone'.tr(),
          value: phone,
          ltrValue: true,
          tooltip: 'customer.store.call'.tr(args: [branch.name]),
          onTap: () => unawaited(ref.read(urlOpenerProvider)(Uri(scheme: 'tel', path: phone))),
        ),
      _InfoRow(icon: Icons.delivery_dining_rounded, label: 'customer.store.info_delivery'.tr(), value: deliveryValue),
      if (delivery.available && delivery.minOrder > 0)
        _InfoRow(
          icon: Icons.shopping_bag_outlined,
          label: 'customer.store.info_min'.tr(),
          value: moneyLabel(context, delivery.minOrder, store.currency),
        ),
      if (pickup.available)
        _InfoRow(
          icon: Icons.directions_walk_rounded,
          label: 'customer.store.info_pickup'.tr(),
          value: pickup.prepMin == null
              ? 'customer.store.pickup'.tr()
              : 'customer.store.pickup_in'.tr(args: ['${pickup.prepMin}']),
        ),
      if (store.driveThru.available)
        _InfoRow(
          icon: Icons.directions_car_rounded,
          label: 'customer.drive_thru.type'.tr(),
          value: store.driveThru.prepMin == null
              ? 'customer.drive_thru.type_hint'.tr()
              : '${'customer.tracking.ready_in'.tr()} '
                    '${'customer.common.minutes'.tr(args: ['${store.driveThru.prepMin}'])}',
        ),
    ];
    final line = FreshStyle.of(context).line;
    return StaggerIn(
      child: ContentFrame(
        child: Padding(
          padding: const EdgeInsets.only(top: AppSpace.lg),
          child: SoftCard(
            key: StorefrontKeys.info,
            padding: const EdgeInsets.symmetric(horizontal: AppSpace.lg, vertical: AppSpace.xs),
            child: Column(
              children: [
                for (final (i, row) in rows.indexed) ...[
                  if (i > 0) Divider(height: 1, thickness: 1, color: line),
                  row,
                ],
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// One fact on the Info page: an icon on a quiet disc, its label and value.
/// Tappable when [onTap] is set (the phone calls the branch).
class _InfoRow extends StatelessWidget {
  const _InfoRow({
    required this.icon,
    required this.label,
    required this.value,
    this.ltrValue = false,
    this.onTap,
    this.tooltip,
  });

  final IconData icon;
  final String label;
  final String value;

  /// Phone numbers read left to right in Arabic too.
  final bool ltrValue;
  final VoidCallback? onTap;
  final String? tooltip;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final primary = theme.colorScheme.primary;
    final valueText = Text(
      value,
      maxLines: 2,
      overflow: TextOverflow.ellipsis,
      style: theme.textTheme.titleSmall?.copyWith(
        color: onTap == null ? fresh.ink : primary,
        fontWeight: FontWeight.w700,
      ),
    );
    final row = Padding(
      padding: const EdgeInsets.symmetric(vertical: AppSpace.md),
      child: Row(
        children: [
          Container(
            width: 40,
            height: 40,
            decoration: BoxDecoration(color: fresh.tile, shape: BoxShape.circle),
            alignment: Alignment.center,
            child: Icon(icon, size: 20, color: primary),
          ),
          const SizedBox(width: AppSpace.md),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(label, style: theme.textTheme.labelMedium?.copyWith(color: fresh.sub)),
                const SizedBox(height: 2),
                if (ltrValue)
                  Align(alignment: AlignmentDirectional.centerStart, child: Ltr(child: valueText))
                else
                  valueText,
              ],
            ),
          ),
          if (onTap != null) Icon(Icons.chevron_right_rounded, color: fresh.sub),
        ],
      ),
    );
    final tap = onTap;
    if (tap == null) return Semantics(container: true, child: row);
    return Tooltip(
      message: tooltip ?? label,
      excludeFromSemantics: true,
      child: Pressable(onTap: tap, scale: 0.98, semanticLabel: tooltip ?? label, child: row),
    );
  }
}

class _TabsHeader extends SliverPersistentHeaderDelegate {
  _TabsHeader({
    required this.extent,
    required this.wide,
    required this.sections,
    required this.activeId,
    required this.search,
    required this.onSearch,
    required this.onTab,
  });

  final double extent;
  final bool wide;
  final List<StoreSection> sections;
  final int? activeId;
  final TextEditingController search;
  final ValueChanged<String> onSearch;
  final ValueChanged<int> onTab;

  @override
  double get minExtent => extent;

  @override
  double get maxExtent => extent;

  @override
  bool shouldRebuild(_TabsHeader old) =>
      old.extent != extent || old.wide != wide || old.activeId != activeId || old.sections != sections;

  @override
  Widget build(BuildContext context, double shrinkOffset, bool overlapsContent) {
    final fresh = FreshStyle.of(context);
    final lifted = overlapsContent || shrinkOffset > 0;
    final field = _SearchField(controller: search, onChanged: onSearch);
    final tabs = _CategoryTabs(sections: sections, activeId: activeId, onTab: onTab);
    return AnimatedContainer(
      duration: AppMotion.fast,
      decoration: BoxDecoration(
        color: Theme.of(context).scaffoldBackgroundColor,
        border: Border(bottom: BorderSide(color: lifted ? fresh.line : fresh.line.withValues(alpha: 0))),
        boxShadow: lifted
            ? const [BoxShadow(color: Color(0x0F000000), blurRadius: 12, offset: Offset(0, 4))]
            : null,
      ),
      child: ContentFrame(
        child: Padding(
          padding: const EdgeInsets.symmetric(vertical: AppSpace.sm),
          child: wide
              ? Row(
                  children: [
                    Expanded(child: tabs),
                    const SizedBox(width: AppSpace.lg),
                    SizedBox(width: 320, child: field),
                  ],
                )
              : Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    field,
                    const SizedBox(height: AppSpace.sm),
                    Expanded(child: tabs),
                  ],
                ),
        ),
      ),
    );
  }
}

/// The menu search, as a lifted white pill.
class _SearchField extends StatefulWidget {
  const _SearchField({required this.controller, required this.onChanged});

  final TextEditingController controller;
  final ValueChanged<String> onChanged;

  @override
  State<_SearchField> createState() => _SearchFieldState();
}

class _SearchFieldState extends State<_SearchField> {
  @override
  void initState() {
    super.initState();
    widget.controller.addListener(_onText);
  }

  @override
  void dispose() {
    widget.controller.removeListener(_onText);
    super.dispose();
  }

  void _onText() => setState(() {});

  @override
  Widget build(BuildContext context) {
    return FreshSearchField(
      fieldKey: StorefrontKeys.search,
      controller: widget.controller,
      hint: 'customer.store.search_hint'.tr(),
      clearTooltip: 'customer.store.clear_search'.tr(),
      dense: true,
      onChanged: widget.onChanged,
      onClear: () {
        widget.controller.clear();
        widget.onChanged('');
      },
    );
  }
}

class _CategoryTabs extends StatefulWidget {
  const _CategoryTabs({required this.sections, required this.activeId, required this.onTab});

  final List<StoreSection> sections;
  final int? activeId;
  final ValueChanged<int> onTab;

  @override
  State<_CategoryTabs> createState() => _CategoryTabsState();
}

class _CategoryTabsState extends State<_CategoryTabs> {
  final Map<int, AnchorKey> _chipKeys = {};

  @override
  void didUpdateWidget(_CategoryTabs oldWidget) {
    super.didUpdateWidget(oldWidget);
    final active = widget.activeId;
    if (active != null && active != oldWidget.activeId) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        final chip = _chipKeys[active]?.currentContext;
        if (chip == null || !chip.mounted) return;
        unawaited(
          Scrollable.ensureVisible(
            chip,
            alignment: 0.5,
            duration: AppMotion.base,
            curve: AppMotion.standard,
          ),
        );
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return ListView.separated(
      scrollDirection: Axis.horizontal,
      clipBehavior: Clip.none,
      itemCount: widget.sections.length,
      separatorBuilder: (_, _) => const SizedBox(width: AppSpace.sm),
      itemBuilder: (context, index) {
        final category = widget.sections[index].category;
        final start = 0.4 + 0.05 * math.min(index, 8);
        return Center(
          child: StoreBeat(
            start: start,
            end: start + 0.46,
            dx: 30,
            spring: true,
            child: FreshPill(
              key: _chipKeys.putIfAbsent(category.id, AnchorKey.new),
              selected: category.id == widget.activeId,
              onTap: () => widget.onTab(category.id),
              child: Text(category.name, key: StorefrontKeys.tab(category.id)),
            ),
          ),
        );
      },
    );
  }
}

/// "Most loved": the brand's popular dishes as large photo cards above the
/// menu, the first thing to order. Shown when at least two are marked
/// popular and nothing is being searched.
class _PopularRow extends StatelessWidget {
  const _PopularRow({
    required this.store,
    required this.cart,
    required this.onOpen,
    required this.onQuickAdd,
  });

  final Storefront store;
  final CartState cart;
  final ValueChanged<MenuProduct> onOpen;

  /// Adds one at once; [Rect] is where the "+" is, for the toss.
  final void Function(MenuProduct product, Rect? from) onQuickAdd;

  @override
  Widget build(BuildContext context) {
    final popular = [
      for (final p in store.menu.products)
        if (p.isFeatured && p.available) p,
    ];
    if (popular.length < 2) return const SizedBox.shrink();
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final gutter = ContentFrame.gutterFor(MediaQuery.sizeOf(context).width);
    final scale = math.max(1.0, MediaQuery.textScalerOf(context).scale(16) / 16);
    final ownCart = cart.brandId == store.brand.id;
    return Padding(
      key: StorefrontKeys.popular,
      padding: const EdgeInsets.only(top: AppSpace.lg),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          ContentFrame(
            child: Row(
              children: [
                Icon(Icons.local_fire_department_rounded, color: theme.colorScheme.secondary, size: 24),
                const SizedBox(width: AppSpace.xs),
                Expanded(
                  child: Semantics(
                    header: true,
                    child: Text('customer.store.popular_title'.tr(), style: theme.textTheme.headlineSmall),
                  ),
                ),
              ],
            ),
          ),
          SizedBox(
            height: 256 + (scale - 1) * 64,
            child: Center(
              child: ConstrainedBox(
                constraints: const BoxConstraints(maxWidth: kContentMaxWidth),
                child: ListView.separated(
                  scrollDirection: Axis.horizontal,
                  clipBehavior: Clip.none,
                  padding: EdgeInsets.fromLTRB(gutter, AppSpace.md, gutter, AppSpace.lg),
                  itemCount: popular.length,
                  separatorBuilder: (_, _) => const SizedBox(width: AppSpace.md),
                  itemBuilder: (context, i) {
                    final product = popular[i];
                    final inCart = ownCart ? cart.quantityOf(product.id) : 0;
                    final start = 0.46 + 0.08 * math.min(i, 5);
                    return StoreBeat(
                      start: start,
                      end: start + 0.55,
                      dx: 70,
                      spring: true,
                      bounce: 0.28,
                      child: SizedBox(
                        width: 176,
                        child: SoftCard(
                          key: StorefrontKeys.popularItem(product.id),
                          padding: EdgeInsets.zero,
                          semanticLabel: product.name,
                          onTap: () => onOpen(product),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.stretch,
                            children: [
                              SizedBox(
                                height: 128,
                                child: Stack(
                                  fit: StackFit.expand,
                                  children: [
                                    DishImage(name: product.name, url: product.imageUrl),
                                    if (inCart > 0)
                                      PositionedDirectional(
                                        top: AppSpace.sm,
                                        start: AppSpace.sm,
                                        child: _InCartBadge(count: inCart),
                                      ),
                                  ],
                                ),
                              ),
                              Expanded(
                                child: Padding(
                                  padding: const EdgeInsetsDirectional.fromSTEB(
                                    AppSpace.md,
                                    AppSpace.sm,
                                    AppSpace.xxs,
                                    AppSpace.sm,
                                  ),
                                  child: Row(
                                    crossAxisAlignment: CrossAxisAlignment.end,
                                    children: [
                                      Expanded(
                                        child: Column(
                                          crossAxisAlignment: CrossAxisAlignment.start,
                                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                          children: [
                                            Text(
                                              product.name,
                                              maxLines: 2,
                                              overflow: TextOverflow.ellipsis,
                                              style: theme.textTheme.titleSmall?.copyWith(
                                                fontWeight: FontWeight.w700,
                                                height: 1.2,
                                              ),
                                            ),
                                            FittedBox(
                                              fit: BoxFit.scaleDown,
                                              alignment: AlignmentDirectional.centerStart,
                                              child: MoneyText(
                                                product.price,
                                                currency: store.currency,
                                                style: theme.textTheme.titleSmall?.copyWith(
                                                  color: fresh.ink,
                                                  fontWeight: FontWeight.w800,
                                                ),
                                              ),
                                            ),
                                          ],
                                        ),
                                      ),
                                      SpinningPlus(
                                        tooltip: 'customer.store.add_item'.tr(args: [product.name]),
                                        onTap: (from) =>
                                            product.hasOptions ? onOpen(product) : onQuickAdd(product, from),
                                      ),
                                    ],
                                  ),
                                ),
                              ),
                            ],
                          ),
                        ),
                      ),
                    );
                  },
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _SectionBlock extends StatelessWidget {
  const _SectionBlock({
    super.key,
    required this.section,
    required this.firstRow,
    required this.columns,
    required this.cart,
    required this.store,
    required this.onOpen,
    required this.onQuickAdd,
  });

  final StoreSection section;

  /// This section's first row, counted down the page, for the opening's
  /// cascade.
  final int firstRow;
  final int columns;
  final CartState cart;
  final Storefront store;
  final ValueChanged<MenuProduct> onOpen;
  final void Function(MenuProduct product, Rect? from) onQuickAdd;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final products = section.products;
    final rows = <List<MenuProduct>>[
      for (var i = 0; i < products.length; i += columns)
        products.sublist(i, math.min(i + columns, products.length)),
    ];
    final ownCart = cart.brandId == store.brand.id;

    Widget tile(MenuProduct product, int row) => _MenuRow(
      product: product,
      currency: store.currency,
      inCart: ownCart ? cart.quantityOf(product.id) : 0,
      order: firstRow + row,
      onOpen: () => onOpen(product),
      onQuickAdd: product.hasOptions ? null : (from) => onQuickAdd(product, from),
    );

    return Padding(
      padding: const EdgeInsets.only(top: AppSpace.xl),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.baseline,
            textBaseline: TextBaseline.alphabetic,
            children: [
              Expanded(
                child: Semantics(
                  header: true,
                  child: Text(section.category.name, style: theme.textTheme.headlineSmall),
                ),
              ),
              Text(
                'customer.store.items'.plural(products.length),
                style: theme.textTheme.labelMedium?.copyWith(color: fresh.sub),
              ),
            ],
          ),
          const SizedBox(height: AppSpace.xs),
          for (final (r, row) in rows.indexed) ...[
            if (r > 0) Divider(height: 1, thickness: 1, color: fresh.line),
            if (columns == 1)
              tile(row.first, r)
            else
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  for (var i = 0; i < columns; i++) ...[
                    if (i > 0) const SizedBox(width: AppSpace.xl),
                    Expanded(child: i < row.length ? tile(row[i], r) : const SizedBox.shrink()),
                  ],
                ],
              ),
          ],
        ],
      ),
    );
  }
}

/// One dish, the way delivery apps list them: a rounded photo, the name,
/// two lines of description, the price in bold and a round "+" that adds it
/// (or opens its options). Sold-out dishes are greyed and can't be opened.
class _MenuRow extends StatelessWidget {
  const _MenuRow({
    required this.product,
    required this.currency,
    required this.inCart,
    required this.order,
    required this.onOpen,
    required this.onQuickAdd,
  });

  final MenuProduct product;
  final String currency;
  final int inCart;

  /// Its place down the page: in the opening the rows slide in in turn.
  final int order;
  final VoidCallback onOpen;

  /// Adds one at once, given where the "+" is; null when the dish has
  /// options (the "+" opens it).
  final ValueChanged<Rect?>? onQuickAdd;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final available = product.available;
    final description = product.description;
    final quickAdd = onQuickAdd;
    // Rows far down the page are off screen while the page opens: they are
    // simply in place.
    final animate = order <= 8;
    final start = 0.5 + 0.09 * math.min(order, 6);

    final plus = SpinningPlus(
      buttonKey: quickAdd == null ? null : StorefrontKeys.quickAdd(product.id),
      tooltip: 'customer.store.add_item'.tr(args: [product.name]),
      onTap: (from) => quickAdd == null ? onOpen() : quickAdd(from),
    );

    final row = Pressable(
      key: StorefrontKeys.product(product.id),
      onTap: available ? onOpen : null,
      scale: 0.98,
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 14),
        child: Row(
          children: [
            SizedBox(
              width: 114,
              height: 96,
              child: ClipRRect(
                borderRadius: FreshStyle.thumbRadius,
                child: Stack(
                  fit: StackFit.expand,
                  children: [
                    DishImage(name: product.name, url: product.imageUrl),
                    if (inCart > 0)
                      PositionedDirectional(top: 6, start: 6, child: _InCartBadge(count: inCart)),
                  ],
                ),
              ),
            ),
            const SizedBox(width: 14),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    product.name,
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                    style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700, height: 1.2),
                  ),
                  if (description != null) ...[
                    const SizedBox(height: 3),
                    Text(
                      description,
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: theme.textTheme.bodySmall?.copyWith(color: fresh.sub, height: 1.3),
                    ),
                  ],
                  const SizedBox(height: AppSpace.sm),
                  Wrap(
                    spacing: AppSpace.sm,
                    runSpacing: AppSpace.xs,
                    crossAxisAlignment: WrapCrossAlignment.center,
                    children: [
                      MoneyText(
                        product.price,
                        currency: currency,
                        style: theme.textTheme.titleMedium?.copyWith(
                          color: fresh.ink,
                          fontWeight: FontWeight.w800,
                        ),
                      ),
                      if (!available)
                        StatusChip(label: 'customer.store.sold_out'.tr())
                      else if (product.isBuilder)
                        StatusChip(
                          tone: StatusTone.brand,
                          icon: Icons.auto_awesome_rounded,
                          label: 'customer.builder.badge'.tr(),
                        )
                      else if (product.isFeatured)
                        StatusChip(
                          tone: StatusTone.warning,
                          icon: Icons.local_fire_department_rounded,
                          label: 'customer.store.popular'.tr(),
                        ),
                    ],
                  ),
                ],
              ),
            ),
            if (available) ...[
              const SizedBox(width: AppSpace.xxs),
              if (animate)
                StoreBeat(start: start + 0.26, end: start + 0.7, pop: true, bounce: 0.55, child: plus)
              else
                plus,
            ],
          ],
        ),
      ),
    );

    final body = Semantics(
      enabled: available,
      child: AnimatedOpacity(
        duration: AppMotion.base,
        opacity: available ? 1 : 0.5,
        child: available ? row : ColorFiltered(colorFilter: _greyscale, child: row),
      ),
    );
    if (!animate) return body;
    return StoreBeat(start: start, end: start + 0.55, dx: 70, spring: true, bounce: 0.28, child: body);
  }
}

const ColorFilter _greyscale = ColorFilter.matrix(<double>[
  0.2126, 0.7152, 0.0722, 0, 0, //
  0.2126, 0.7152, 0.0722, 0, 0, //
  0.2126, 0.7152, 0.0722, 0, 0, //
  0, 0, 0, 1, 0, //
]);

/// "× 2" on a dish photo: how many are already in the cart.
class _InCartBadge extends StatelessWidget {
  const _InCartBadge({required this.count});

  final int count;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    return DecoratedBox(
      decoration: BoxDecoration(
        color: scheme.primary,
        borderRadius: FreshStyle.pill,
        boxShadow: const [BoxShadow(color: Color(0x33000000), blurRadius: 6, offset: Offset(0, 2))],
      ),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: AppSpace.sm, vertical: 3),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(Icons.shopping_bag_outlined, size: 13, color: scheme.onPrimary),
            const SizedBox(width: 3),
            Text(
              '× $count',
              style: Theme.of(context).textTheme.labelSmall?.copyWith(
                color: scheme.onPrimary,
                fontWeight: FontWeight.w800,
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// The floating cart pill at the foot of the store, with the minimum-order
/// gap above it while there is one.
class _CartBar extends StatelessWidget {
  const _CartBar({
    super.key,
    required this.cart,
    required this.minOrder,
    required this.pending,
    required this.landing,
    required this.basketKey,
    required this.onOpen,
  });

  final CartState cart;
  final int minOrder;

  /// Prices still flying in; the total counts them as they land.
  final int pending;

  /// An item landing: the bar bumps and the basket rocks.
  final Animation<double> landing;
  final Key basketKey;
  final VoidCallback onOpen;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final gap = minimumOrderGap(subtotal: cart.subtotal, minOrder: minOrder);
    return SafeArea(
      top: false,
      child: ContentFrame(
        maxWidth: 640,
        child: Padding(
          padding: const EdgeInsets.only(bottom: AppSpace.lg, top: AppSpace.sm),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              if (gap > 0) ...[
                Center(
                  child: DecoratedBox(
                    decoration: BoxDecoration(
                      color: fresh.card,
                      borderRadius: FreshStyle.pill,
                      boxShadow: fresh.floatShadow,
                    ),
                    child: Padding(
                      padding: const EdgeInsets.symmetric(horizontal: AppSpace.md, vertical: 6),
                      child: Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Icon(Icons.info_outline_rounded, size: 16, color: theme.colorScheme.primary),
                          const SizedBox(width: AppSpace.xs),
                          Flexible(
                            child: Text(
                              'customer.cart_drawer.min_gap'.tr(args: [moneyLabel(context, gap, cart.currency)]),
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: theme.textTheme.labelMedium?.copyWith(color: fresh.ink),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                ),
                const SizedBox(height: AppSpace.sm),
              ],
              _pill(context),
            ],
          ),
        ),
      ),
    );
  }

  /// The pill: it springs up with a sheen as the page opens, and bumps with
  /// a rocking basket each time an item lands in it.
  Widget _pill(BuildContext context) {
    final intro = StoreMotion.maybeOf(context)?.intro;
    final total = moneyLabel(context, math.max(0, cart.subtotal - pending), cart.currency);
    return AnimatedBuilder(
      animation: intro == null ? landing : Listenable.merge([intro, landing]),
      builder: (context, _) {
        final s = (intro?.value ?? 1) * StoreMotion.seconds;
        final rise = Motion.springIn(s, 0.55, 1.05, bounce: 0.3);
        final v = landing.value;
        final landed = v > 0 && v < 1;
        return Opacity(
          opacity: Motion.span(s, 0.55, 0.65, Curves.linear),
          child: Transform.translate(
            offset: Offset(0, 90 * (1 - rise)),
            child: FloatingTotalBar(
              label: 'customer.store.view_cart'.tr(),
              total: total,
              count: cart.itemCount,
              iconKey: basketKey,
              bump: landed ? 0.06 * Motion.ring(v * 0.65, freq: 2.8, decay: 7) : 0,
              iconTurn: landed ? -0.35 * Motion.ring(v * 0.65, freq: 3.2, decay: 6) : 0,
              sheen: Motion.span(s, 0.95, 1.3, Curves.easeInOut),
              onTap: onOpen,
            ),
          ),
        );
      },
    );
  }
}

class _StoreError extends StatelessWidget {
  const _StoreError({required this.error, required this.onRetry});

  final Object error;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    if (error is NotFoundFailure) {
      return Center(
        child: EmptyState(
          icon: Icons.storefront_outlined,
          title: 'customer.store.not_found'.tr(),
          message: 'customer.store.not_found_body'.tr(),
          actionLabel: 'customer.store.all_brands'.tr(),
          onAction: () => context.go(AppRoutes.foodCourt),
        ),
      );
    }
    return Center(
      child: ErrorState(
        title: 'customer.store.error'.tr(),
        message: failureText(error),
        retryLabel: 'actions.retry'.tr(),
        onRetry: onRetry,
      ),
    );
  }
}

class _StoreSkeleton extends StatelessWidget {
  const _StoreSkeleton();

  @override
  Widget build(BuildContext context) {
    return SkeletonScope(
      child: ListView(
        children: [
          const Skeleton(height: 240, radius: 0),
          const SizedBox(height: AppSpace.xl),
          ContentFrame(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Skeleton.line(width: 200, height: 28),
                const SizedBox(height: AppSpace.sm),
                const Skeleton.line(width: 260),
                const SizedBox(height: AppSpace.xl),
                for (var i = 0; i < 4; i++) ...[
                  const Row(
                    children: [
                      Skeleton(width: 114, height: 96, radius: 14),
                      SizedBox(width: 14),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Skeleton.line(width: 160, height: 18),
                            SizedBox(height: AppSpace.sm),
                            Skeleton.line(width: 200),
                            SizedBox(height: AppSpace.sm),
                            Skeleton.line(width: 72, height: 18),
                          ],
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: AppSpace.xl),
                ],
              ],
            ),
          ),
        ],
      ),
    );
  }
}
