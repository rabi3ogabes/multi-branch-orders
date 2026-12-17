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
            else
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
    final onBand = AppTheme.onColor(deep);
    final brand = store.brand;
    final branch = store.branch;
    final hasPoint = ref.watch(locationControllerProvider.select((l) => l != null));
    final cover = brand.coverUrl;
    final wide = isWideLayout(context);
    final logoSize = wide ? 88.0 : 72.0;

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
      if (store.delivery.available) ...[
        if (store.delivery.etaMin != null)
          StatusChip(
            icon: Icons.schedule_rounded,
            label: 'customer.common.minutes'.tr(args: ['${store.delivery.etaMin}']),
          ),
        StatusChip(
          icon: Icons.delivery_dining_rounded,
          label: store.delivery.deliveryFee == 0
              ? 'customer.store.free_delivery'.tr()
              : moneyLabel(context, store.delivery.deliveryFee, store.currency),
        ),
        if (store.delivery.minOrder > 0)
          StatusChip(
            icon: Icons.shopping_basket_outlined,
            label: 'customer.store.min_order'.tr(
              args: [moneyLabel(context, store.delivery.minOrder, store.currency)],
            ),
          ),
      ],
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
            Container(
              height: wide ? 200 : 148,
              decoration: BoxDecoration(
                gradient: LinearGradient(
                  begin: AlignmentDirectional.topStart,
                  end: AlignmentDirectional.bottomEnd,
                  colors: [primary, deep],
                ),
                image: cover == null
                    ? null
                    : DecorationImage(
                        image: NetworkImage(cover),
                        fit: BoxFit.cover,
                        colorFilter: ColorFilter.mode(
                          deep.withValues(alpha: 0.45),
                          BlendMode.darken,
                        ),
                        onError: (_, _) {},
                      ),
              ),
              child: ContentFrame(
                child: Align(
                  alignment: AlignmentDirectional.topStart,
                  child: Padding(
                    padding: const EdgeInsets.only(top: AppSpace.md),
                    child: IconButton(
                      tooltip: 'customer.store.all_brands'.tr(),
                      color: onBand,
                      onPressed: () => goBackOr(context, AppRoutes.foodCourt),
                      icon: const Icon(Icons.arrow_back_rounded),
                    ),
                  ),
                ),
              ),
            ),
            PositionedDirectional(
              start: 0,
              end: 0,
              bottom: -logoSize / 2,
              child: ContentFrame(
                child: Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: DecoratedBox(
                    decoration: BoxDecoration(
                      borderRadius: BorderRadius.circular(logoSize * 0.3),
                      border: Border.all(color: tokens.surfaceRaised, width: 4),
                      boxShadow: AppShadows.md,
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
          ],
        ),
        SizedBox(height: logoSize / 2 + AppSpace.md),
        ContentFrame(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(brand.name, style: theme.textTheme.headlineMedium),
              if (brand.tagline != null) ...[
                const SizedBox(height: AppSpace.xs),
                Text(
                  brand.tagline!,
                  style: theme.textTheme.bodyLarge?.copyWith(color: tokens.textMuted),
                ),
              ],
              const SizedBox(height: AppSpace.xs),
              Text(
                'customer.store.branch'.tr(args: [branch.name]),
                style: theme.textTheme.bodySmall?.copyWith(color: tokens.textMuted),
              ),
              const SizedBox(height: AppSpace.md),
              Wrap(spacing: AppSpace.sm, runSpacing: AppSpace.sm, children: chips),
              if (!store.delivery.available) ...[
                const SizedBox(height: AppSpace.md),
                _DeliveryHint(hasPoint: hasPoint),
              ],
              const SizedBox(height: AppSpace.md),
            ],
          ),
        ),
      ],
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
          Text(section.category.name, style: theme.textTheme.titleLarge),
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
                      style: theme.textTheme.titleSmall,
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
                          style: theme.textTheme.titleSmall?.copyWith(color: primary),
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
              if (image != null || onQuickAdd != null) ...[
                const SizedBox(width: AppSpace.md),
                SizedBox(
                  width: 96,
                  height: 96,
                  child: Stack(
                    clipBehavior: Clip.none,
                    children: [
                      if (image != null)
                        Positioned.fill(
                          child: ClipRRect(
                            borderRadius: AppRadius.mdAll,
                            child: Image.network(
                              image,
                              fit: BoxFit.cover,
                              errorBuilder: (_, _, _) => ColoredBox(color: tokens.surfaceSunken),
                            ),
                          ),
                        ),
                      if (onQuickAdd != null && available)
                        PositionedDirectional(
                          end: -4,
                          bottom: -4,
                          child: _QuickAddButton(
                            key: StorefrontKeys.quickAdd(product.id),
                            onPressed: onQuickAdd!,
                          ),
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
    return Material(
      color: scheme.primary,
      shape: const CircleBorder(),
      elevation: 3,
      child: InkWell(
        customBorder: const CircleBorder(),
        onTap: onPressed,
        child: SizedBox.square(
          dimension: 44,
          child: Tooltip(
            message: 'customer.store.quick_add'.tr(),
            child: Icon(Icons.add_rounded, color: scheme.onPrimary),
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
