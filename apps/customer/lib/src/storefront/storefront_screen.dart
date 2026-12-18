import 'dart:async';
import 'dart:math' as math;

import 'package:core/core.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:ui_kit/ui_kit.dart';

import '../cart/cart_controller.dart';
import '../data/models.dart';
import '../foodcourt/store_intro.dart';
import '../location/location_controller.dart';
import '../location/location_picker_sheet.dart';
import '../shared/brand_theme.dart';
import '../shared/failure_text.dart';
import '../shared/formatters.dart';
import '../shell/app_routes.dart';
import 'cart_drawer.dart';
import 'feature_kit.dart';
import 'item_sheet.dart';
import 'search_normalizer.dart';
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
}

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

class _StorefrontScreenState extends ConsumerState<StorefrontScreen> {
  final _scroll = ScrollController();
  final _viewportKey = AnchorKey();
  final _search = TextEditingController();
  final Map<int, AnchorKey> _sectionKeys = {};
  int? _attachedBrandId;
  bool _jumping = false;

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
    if (_attachedBrandId == store.brand.id) return;
    _attachedBrandId = store.brand.id;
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
    if (_jumping || !mounted) return;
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

  Future<void> _quickAdd(Storefront store, MenuProduct product) async {
    final messenger = ScaffoldMessenger.of(context);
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
    final sections = ref.watch(storeSectionsProvider(_slug));
    final view = ref.watch(storefrontControllerProvider(_slug));
    final cart = ref.watch(cartControllerProvider);
    final ownCart = cart.isNotEmpty && cart.brandId == store.brand.id;
    final wide = isWideLayout(context);
    final columns = math.max(1, math.min(3, (MediaQuery.sizeOf(context).width / 380).floor()));
    final activeId = view.activeCategoryId ?? (sections.isEmpty ? null : sections.first.category.id);

    return Scaffold(
      body: RefreshIndicator(
        onRefresh: () async {
          ref.invalidate(storefrontProvider(_slug));
          await ref.read(storefrontProvider(_slug).future);
        },
        child: CustomScrollView(
          key: _viewportKey,
          controller: _scroll,
          // Every section is laid out, so tab jumps and scroll sync know
          // where each one starts. Menus are a few dozen items.
          cacheExtent: 100000,
          slivers: [
            SliverToBoxAdapter(child: _StoreHeader(store: store)),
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
                    onQuickAdd: (product) => unawaited(_quickAdd(store, product)),
                  ),
                ),
              for (final section in sections)
                SliverToBoxAdapter(
                  child: ContentFrame(
                    child: _SectionBlock(
                      key: _sectionKeys.putIfAbsent(section.category.id, AnchorKey.new),
                      section: section,
                      columns: columns,
                      cart: cart,
                      store: store,
                      onOpen: (product) =>
                          unawaited(showItemSheet(context, store: store, product: product)),
                      onQuickAdd: (product) => unawaited(_quickAdd(store, product)),
                    ),
                  ),
                ),
            ],
            SliverToBoxAdapter(child: SizedBox(height: ownCart ? 120 : AppSpace.xxl)),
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
                onOpen: () => unawaited(showCartDrawer(context, store: store)),
              )
            : const SizedBox.shrink(),
      ),
    );
  }
}

class _StoreHeader extends ConsumerWidget {
  const _StoreHeader({required this.store});

  final Storefront store;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final primary = theme.colorScheme.primary;
    final deep = Color.lerp(primary, Colors.black, 0.45) ?? primary;
    final brand = store.brand;
    final branch = store.branch;
    final delivery = store.delivery;
    final hasPoint = ref.watch(locationControllerProvider.select((l) => l != null));
    final cover = brand.coverUrl;
    final wide = isWideLayout(context);
    final logoSize = wide ? 88.0 : 76.0;
    final coverHeight = wide ? 280.0 : 210.0;

    // The secondary facts: open state, pickup and distance.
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
      if (branch.distanceKm != null)
        StatusChip(
          icon: Icons.near_me_outlined,
          label: 'customer.common.km'.tr(args: [formatKm(branch.distanceKm!)]),
        ),
    ];

    return Column(
      key: StorefrontKeys.header,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Stack(
          clipBehavior: Clip.none,
          children: [
            SizedBox(
              height: coverHeight,
              child: Stack(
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
                  if (cover != null)
                    Image.network(
                      cover,
                      fit: BoxFit.cover,
                      errorBuilder: (_, _, _) => const SizedBox.shrink(),
                    ),
                  // A shade at the top for the back button and one at the
                  // foot for the logo; the photo stays bright between them.
                  const DecoratedBox(
                    decoration: BoxDecoration(
                      gradient: LinearGradient(
                        begin: Alignment.topCenter,
                        end: Alignment.bottomCenter,
                        stops: [0, 0.3, 0.65, 1],
                        colors: [
                          Color(0x66000000),
                          Color(0x00000000),
                          Color(0x00000000),
                          Color(0x4D000000),
                        ],
                      ),
                    ),
                  ),
                  ContentFrame(
                    child: SizedBox(
                      width: double.infinity,
                      child: Align(
                        alignment: AlignmentDirectional.topStart,
                        child: Padding(
                          padding: const EdgeInsets.only(top: AppSpace.md),
                          child: _GlassButton(
                            tooltip: 'customer.store.all_brands'.tr(),
                            icon: Icons.arrow_back_rounded,
                            onPressed: () => goBackOr(context, AppRoutes.foodCourt),
                          ),
                        ),
                      ),
                    ),
                  ),
                ],
              ),
            ),
            PositionedDirectional(
              start: 0,
              end: 0,
              bottom: -logoSize / 2,
              child: ContentFrame(
                child: SizedBox(
                  width: double.infinity,
                  child: Align(
                    alignment: AlignmentDirectional.centerStart,
                    child: DecoratedBox(
                      decoration: BoxDecoration(
                        borderRadius: BorderRadius.circular(logoSize * 0.3),
                        border: Border.all(color: tokens.surfaceRaised, width: 4),
                        boxShadow: AppShadows.lg,
                      ),
                      child: BrandMark(
                        name: brand.name,
                        logoUrl: brand.logoUrl,
                        color: primary,
                        size: logoSize,
                      ),
                    ),
                  ),
                ),
              ),
            ),
          ],
        ),
        SizedBox(height: logoSize / 2 + AppSpace.md),
        ContentFrame(
          child: SizedBox(
            width: double.infinity,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  brand.name,
                  style: theme.textTheme.headlineMedium?.copyWith(
                    fontWeight: FontWeight.w800,
                    letterSpacing: -0.6,
                  ),
                ),
                if (brand.tagline != null) ...[
                  const SizedBox(height: AppSpace.xxs),
                  Text(
                    brand.tagline!,
                    style: theme.textTheme.bodyLarge?.copyWith(color: tokens.textMuted),
                  ),
                ],
                const SizedBox(height: AppSpace.xs),
                Row(
                  children: [
                    Icon(Icons.place_outlined, size: 16, color: tokens.textMuted),
                    const SizedBox(width: AppSpace.xxs),
                    Flexible(
                      child: Text(
                        'customer.store.branch'.tr(args: [branch.name]),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: theme.textTheme.bodySmall?.copyWith(color: tokens.textMuted),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: AppSpace.lg),
                if (delivery.available) ...[
                  _FactStrip(
                    facts: [
                      if (delivery.etaMin != null)
                        (
                          Icons.schedule_rounded,
                          'customer.store.fact_time'.tr(),
                          'customer.common.minutes'.tr(args: ['${delivery.etaMin}']),
                          false,
                        ),
                      (
                        Icons.delivery_dining_rounded,
                        'customer.store.fact_fee'.tr(),
                        delivery.deliveryFee == 0
                            ? 'customer.store.free'.tr()
                            : moneyLabel(context, delivery.deliveryFee, store.currency),
                        delivery.deliveryFee == 0,
                      ),
                      if (delivery.minOrder > 0)
                        (
                          Icons.shopping_basket_outlined,
                          'customer.store.fact_min'.tr(),
                          moneyLabel(context, delivery.minOrder, store.currency),
                          false,
                        ),
                    ],
                  ),
                  const SizedBox(height: AppSpace.md),
                ],
                Wrap(spacing: AppSpace.sm, runSpacing: AppSpace.sm, children: chips),
                OffersStrip(brandSlug: brand.slug),
                if (!delivery.available) ...[
                  const SizedBox(height: AppSpace.md),
                  _DeliveryHint(hasPoint: hasPoint),
                ],
                const SizedBox(height: AppSpace.lg),
              ],
            ),
          ),
        ),
      ],
    );
  }
}

/// A round, frosted button that reads on any photo.
class _GlassButton extends StatelessWidget {
  const _GlassButton({required this.tooltip, required this.icon, required this.onPressed});

  final String tooltip;
  final IconData icon;
  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) {
    final tokens = AppTokens.of(context);
    return Tooltip(
      message: tooltip,
      child: Material(
        color: tokens.surfaceRaised.withValues(alpha: 0.92),
        shape: const CircleBorder(),
        elevation: 2,
        shadowColor: Colors.black26,
        child: InkWell(
          customBorder: const CircleBorder(),
          onTap: onPressed,
          child: SizedBox.square(
            dimension: 44,
            child: Icon(icon, size: 22, color: Theme.of(context).colorScheme.onSurface),
          ),
        ),
      ),
    );
  }
}

/// The three numbers people decide on (delivery time, fee, minimum), side
/// by side in one calm card instead of a cloud of chips.
class _FactStrip extends StatelessWidget {
  const _FactStrip({required this.facts});

  /// (icon, label, value, good news).
  final List<(IconData, String, String, bool)> facts;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    return DecoratedBox(
      decoration: BoxDecoration(
        color: tokens.surfaceRaised,
        borderRadius: AppRadius.lgAll,
        border: Border.all(color: tokens.border.withValues(alpha: 0.6)),
      ),
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: AppSpace.md),
        child: IntrinsicHeight(
          child: Row(
            children: [
              for (final (i, (icon, label, value, good)) in facts.indexed) ...[
                if (i > 0) VerticalDivider(width: 1, color: tokens.border.withValues(alpha: 0.7)),
                Expanded(
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Icon(icon, size: 18, color: good ? tokens.success : tokens.textMuted),
                      const SizedBox(height: AppSpace.xs),
                      Text(
                        value,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: theme.textTheme.titleSmall?.copyWith(
                          fontWeight: FontWeight.w800,
                          color: good ? tokens.success : null,
                        ),
                      ),
                      Text(
                        label,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: theme.textTheme.labelSmall?.copyWith(color: tokens.textMuted),
                      ),
                    ],
                  ),
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }
}

/// Explains why delivery is off: no point yet (pick one) or out of range.
class _DeliveryHint extends StatelessWidget {
  const _DeliveryHint({required this.hasPoint});

  final bool hasPoint;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    return DecoratedBox(
      decoration: BoxDecoration(color: tokens.infoSoft, borderRadius: AppRadius.mdAll),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: AppSpace.md, vertical: AppSpace.sm),
        child: Row(
          children: [
            Icon(Icons.location_on_outlined, color: tokens.info, size: 20),
            const SizedBox(width: AppSpace.sm),
            Expanded(
              child: Text(
                hasPoint
                    ? 'customer.store.out_of_range'.tr()
                    : 'customer.store.set_location'.tr(),
                style: theme.textTheme.bodyMedium,
              ),
            ),
            TextButton(
              onPressed: () => unawaited(showLocationPicker(context)),
              child: Text(
                hasPoint ? 'customer.store.change_location'.tr() : 'customer.store.pick'.tr(),
              ),
            ),
          ],
        ),
      ),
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
      old.extent != extent ||
      old.wide != wide ||
      old.activeId != activeId ||
      old.sections != sections;

  @override
  Widget build(BuildContext context, double shrinkOffset, bool overlapsContent) {
    final tokens = AppTokens.of(context);
    final field = _SearchField(controller: search, onChanged: onSearch);
    final tabs = _CategoryTabs(sections: sections, activeId: activeId, onTab: onTab);
    return Material(
      color: Theme.of(context).scaffoldBackgroundColor,
      elevation: overlapsContent || shrinkOffset > 0 ? 2 : 0,
      shadowColor: Colors.black26,
      child: DecoratedBox(
        decoration: BoxDecoration(
          border: Border(bottom: BorderSide(color: tokens.border.withValues(alpha: 0.6))),
        ),
        child: ContentFrame(
          child: Padding(
            padding: const EdgeInsets.symmetric(vertical: AppSpace.sm),
            child: wide
                ? Row(
                    children: [
                      Expanded(child: tabs),
                      const SizedBox(width: AppSpace.lg),
                      SizedBox(width: 300, child: field),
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
      ),
    );
  }
}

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
    final tokens = AppTokens.of(context);
    final hasText = widget.controller.text.isNotEmpty;
    return TextField(
      key: StorefrontKeys.search,
      controller: widget.controller,
      onChanged: widget.onChanged,
      textInputAction: TextInputAction.search,
      decoration: InputDecoration(
        isDense: true,
        filled: true,
        fillColor: tokens.surfaceSunken,
        hintText: 'customer.store.search_hint'.tr(),
        prefixIcon: const Icon(Icons.search_rounded),
        suffixIcon: hasText
            ? IconButton(
                tooltip: 'customer.store.clear_search'.tr(),
                onPressed: () {
                  widget.controller.clear();
                  widget.onChanged('');
                },
                icon: const Icon(Icons.close_rounded),
              )
            : null,
        border: const OutlineInputBorder(
          borderRadius: AppRadius.pillAll,
          borderSide: BorderSide.none,
        ),
      ),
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
    final theme = Theme.of(context);
    final primary = theme.colorScheme.primary;
    return ListView.separated(
      scrollDirection: Axis.horizontal,
      itemCount: widget.sections.length,
      separatorBuilder: (_, _) => const SizedBox(width: AppSpace.sm),
      itemBuilder: (context, index) {
        final category = widget.sections[index].category;
        final selected = category.id == widget.activeId;
        return Center(
          child: ChoiceChip(
            key: _chipKeys.putIfAbsent(category.id, AnchorKey.new),
            label: Text(
              category.name,
              key: StorefrontKeys.tab(category.id),
            ),
            selected: selected,
            showCheckmark: false,
            selectedColor: primary,
            labelStyle: theme.textTheme.labelLarge?.copyWith(
              color: selected ? theme.colorScheme.onPrimary : theme.colorScheme.onSurface,
            ),
            shape: const StadiumBorder(),
            materialTapTargetSize: MaterialTapTargetSize.padded,
            onSelected: (_) => widget.onTab(category.id),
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
  final ValueChanged<MenuProduct> onQuickAdd;

  @override
  Widget build(BuildContext context) {
    final popular = [
      for (final p in store.menu.products)
        if (p.isFeatured && p.available) p,
    ];
    if (popular.length < 2) return const SizedBox.shrink();
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final gutter = ContentFrame.gutterFor(MediaQuery.sizeOf(context).width);
    final ownCart = cart.brandId == store.brand.id;
    return Padding(
      key: StorefrontKeys.popular,
      padding: const EdgeInsets.only(top: AppSpace.xl),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          ContentFrame(
            child: Row(
              children: [
                const Icon(Icons.local_fire_department_rounded, color: AppPalette.gold, size: 22),
                const SizedBox(width: AppSpace.xs),
                Text(
                  'customer.store.popular_title'.tr(),
                  style: theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w800),
                ),
              ],
            ),
          ),
          const SizedBox(height: AppSpace.md),
          SizedBox(
            height: 232,
            child: Center(
              child: ConstrainedBox(
                constraints: const BoxConstraints(maxWidth: kContentMaxWidth),
                child: ListView.separated(
                  scrollDirection: Axis.horizontal,
                  padding: EdgeInsets.symmetric(horizontal: gutter),
                  itemCount: popular.length,
                  separatorBuilder: (_, _) => const SizedBox(width: AppSpace.md),
                  itemBuilder: (context, i) {
                    final product = popular[i];
                    final inCart = ownCart ? cart.quantityOf(product.id) : 0;
                    return SizedBox(
                      width: 176,
                      child: Material(
                        color: tokens.surfaceRaised,
                        clipBehavior: Clip.antiAlias,
                        shape: RoundedRectangleBorder(
                          borderRadius: AppRadius.lgAll,
                          side: BorderSide(
                            color: inCart > 0
                                ? theme.colorScheme.primary.withValues(alpha: 0.6)
                                : tokens.border.withValues(alpha: 0.6),
                          ),
                        ),
                        child: InkWell(
                          key: StorefrontKeys.popularItem(product.id),
                          onTap: () => onOpen(product),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.stretch,
                            children: [
                              SizedBox(
                                height: 132,
                                child: Stack(
                                  fit: StackFit.expand,
                                  children: [
                                    DishImage(name: product.name, url: product.imageUrl),
                                    if (inCart > 0)
                                      PositionedDirectional(
                                        top: AppSpace.sm,
                                        start: AppSpace.sm,
                                        child: StatusChip(
                                          tone: StatusTone.brand,
                                          icon: Icons.shopping_bag_outlined,
                                          label: '× $inCart',
                                        ),
                                      ),
                                    if (!product.hasOptions)
                                      PositionedDirectional(
                                        end: AppSpace.sm,
                                        bottom: AppSpace.sm,
                                        child: _QuickAddButton(
                                          onPressed: () => onQuickAdd(product),
                                        ),
                                      ),
                                  ],
                                ),
                              ),
                              Padding(
                                padding: const EdgeInsets.all(AppSpace.md),
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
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
                                    const SizedBox(height: AppSpace.xs),
                                    MoneyText(
                                      product.price,
                                      currency: store.currency,
                                      style: theme.textTheme.titleSmall?.copyWith(
                                        color: theme.colorScheme.primary,
                                        fontWeight: FontWeight.w800,
                                      ),
                                    ),
                                  ],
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
    required this.columns,
    required this.cart,
    required this.store,
    required this.onOpen,
    required this.onQuickAdd,
  });

  final StoreSection section;
  final int columns;
  final CartState cart;
  final Storefront store;
  final ValueChanged<MenuProduct> onOpen;
  final ValueChanged<MenuProduct> onQuickAdd;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final products = section.products;
    final rows = <List<MenuProduct>>[
      for (var i = 0; i < products.length; i += columns)
        products.sublist(i, math.min(i + columns, products.length)),
    ];
    final ownCart = cart.brandId == store.brand.id;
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
                child: Text(
                  section.category.name,
                  style: theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w800),
                ),
              ),
              Text(
                'customer.store.items'.plural(products.length),
                style: theme.textTheme.labelMedium?.copyWith(
                  color: AppTokens.of(context).textMuted,
                ),
              ),
            ],
          ),
          const SizedBox(height: AppSpace.md),
          for (final row in rows)
            Padding(
              padding: const EdgeInsets.only(bottom: AppSpace.md),
              child: IntrinsicHeight(
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    for (var i = 0; i < columns; i++) ...[
                      if (i > 0) const SizedBox(width: AppSpace.md),
                      Expanded(
                        child: i < row.length
                            ? _ProductTile(
                                product: row[i],
                                currency: store.currency,
                                inCart: ownCart ? cart.quantityOf(row[i].id) : 0,
                                onOpen: () => onOpen(row[i]),
                                onQuickAdd: row[i].hasOptions ? null : () => onQuickAdd(row[i]),
                              )
                            : const SizedBox.shrink(),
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

class _ProductTile extends StatelessWidget {
  const _ProductTile({
    required this.product,
    required this.currency,
    required this.inCart,
    required this.onOpen,
    required this.onQuickAdd,
  });

  final MenuProduct product;
  final String currency;
  final int inCart;
  final VoidCallback onOpen;
  final VoidCallback? onQuickAdd;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final primary = theme.colorScheme.primary;
    final available = product.available;
    final image = product.imageUrl;

    final tile = Material(
      color: tokens.surfaceRaised,
      shape: RoundedRectangleBorder(
        borderRadius: AppRadius.lgAll,
        side: BorderSide(
          color: inCart > 0 ? primary.withValues(alpha: 0.6) : tokens.border.withValues(alpha: 0.7),
        ),
      ),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        key: StorefrontKeys.product(product.id),
        onTap: available ? onOpen : null,
        child: Padding(
          padding: const EdgeInsets.all(AppSpace.md),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      product.name,
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700),
                    ),
                    if (product.description != null) ...[
                      const SizedBox(height: AppSpace.xs),
                      Text(
                        product.description!,
                        maxLines: 2,
                        overflow: TextOverflow.ellipsis,
                        style: theme.textTheme.bodySmall?.copyWith(color: tokens.textMuted),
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
                          style: theme.textTheme.titleSmall?.copyWith(
                            color: primary,
                            fontWeight: FontWeight.w800,
                          ),
                        ),
                        if (!available)
                          StatusChip(label: 'customer.store.sold_out'.tr())
                        else if (inCart > 0)
                          StatusChip(
                            tone: StatusTone.brand,
                            icon: Icons.shopping_bag_outlined,
                            label: '× $inCart',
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
              const SizedBox(width: AppSpace.md),
              SizedBox(
                width: 108,
                height: 108,
                child: Stack(
                  clipBehavior: Clip.none,
                  children: [
                    Positioned.fill(
                      child: ClipRRect(
                        borderRadius: AppRadius.mdAll,
                        child: DishImage(name: product.name, url: image),
                      ),
                    ),
                    if (onQuickAdd != null && available)
                      PositionedDirectional(
                        end: -6,
                        bottom: -6,
                        child: _QuickAddButton(
                          key: StorefrontKeys.quickAdd(product.id),
                          onPressed: onQuickAdd!,
                        ),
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
      enabled: available,
      child: AnimatedOpacity(
        duration: AppMotion.base,
        opacity: available ? 1 : 0.5,
        child: available ? tile : ColorFiltered(colorFilter: _greyscale, child: tile),
      ),
    );
  }
}

const ColorFilter _greyscale = ColorFilter.matrix(<double>[
  0.2126, 0.7152, 0.0722, 0, 0, //
  0.2126, 0.7152, 0.0722, 0, 0, //
  0.2126, 0.7152, 0.0722, 0, 0, //
  0, 0, 0, 1, 0, //
]);

class _QuickAddButton extends StatelessWidget {
  const _QuickAddButton({super.key, required this.onPressed});

  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final tokens = AppTokens.of(context);
    return Material(
      color: tokens.surfaceRaised,
      shape: CircleBorder(side: BorderSide(color: tokens.border.withValues(alpha: 0.6))),
      elevation: 3,
      shadowColor: Colors.black38,
      child: InkWell(
        customBorder: const CircleBorder(),
        onTap: onPressed,
        child: SizedBox.square(
          dimension: 44,
          child: Tooltip(
            message: 'customer.store.quick_add'.tr(),
            child: Icon(Icons.add_rounded, color: scheme.primary, size: 26),
          ),
        ),
      ),
    );
  }
}

class _CartBar extends StatelessWidget {
  const _CartBar({super.key, required this.cart, required this.minOrder, required this.onOpen});

  final CartState cart;
  final int minOrder;
  final VoidCallback onOpen;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final gap = minimumOrderGap(subtotal: cart.subtotal, minOrder: minOrder);
    return SafeArea(
      top: false,
      child: ContentFrame(
        child: Padding(
          padding: const EdgeInsets.only(bottom: AppSpace.lg, top: AppSpace.sm),
          child: Material(
            color: scheme.primary,
            borderRadius: AppRadius.lgAll,
            elevation: 6,
            shadowColor: scheme.primary.withValues(alpha: 0.4),
            child: InkWell(
              borderRadius: AppRadius.lgAll,
              onTap: onOpen,
              child: ConstrainedBox(
                constraints: const BoxConstraints(minHeight: 60),
                child: Padding(
                  padding: const EdgeInsets.symmetric(
                    horizontal: AppSpace.lg,
                    vertical: AppSpace.sm,
                  ),
                  child: Row(
                    children: [
                      DecoratedBox(
                        decoration: BoxDecoration(
                          color: scheme.onPrimary.withValues(alpha: 0.18),
                          borderRadius: AppRadius.smAll,
                        ),
                        child: Padding(
                          padding: const EdgeInsets.symmetric(
                            horizontal: AppSpace.sm,
                            vertical: AppSpace.xs,
                          ),
                          child: Text(
                            '${cart.itemCount}',
                            style: theme.textTheme.titleSmall?.copyWith(color: scheme.onPrimary),
                          ),
                        ),
                      ),
                      const SizedBox(width: AppSpace.md),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Text(
                              'customer.store.view_cart'.tr(),
                              style: theme.textTheme.titleMedium?.copyWith(
                                color: scheme.onPrimary,
                              ),
                            ),
                            if (gap > 0)
                              Text(
                                'customer.cart_drawer.min_gap'.tr(
                                  args: [moneyLabel(context, gap, cart.currency)],
                                ),
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: theme.textTheme.bodySmall?.copyWith(
                                  color: scheme.onPrimary.withValues(alpha: 0.85),
                                ),
                              ),
                          ],
                        ),
                      ),
                      MoneyText(
                        cart.subtotal,
                        currency: cart.currency,
                        style: theme.textTheme.titleMedium?.copyWith(color: scheme.onPrimary),
                      ),
                    ],
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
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
          const Skeleton(height: 148, radius: 0),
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
                  const Skeleton(height: 112, radius: AppRadius.lg),
                  const SizedBox(height: AppSpace.md),
                ],
              ],
            ),
          ),
        ],
      ),
    );
  }
}
