import 'dart:async';
import 'dart:math' as math;

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import '../cart/cart_controller.dart';
import '../data/models.dart';
import '../foodcourt/store_intro.dart';
import '../shared/brand_theme.dart';
import 'dish_builder.dart';
import 'feature_kit.dart';
import 'item_rules.dart';

/// Stable keys for tests.
abstract final class ItemSheetKeys {
  static const add = ValueKey('item.add');
  static const notes = ValueKey('item.notes');
  static const pairings = ValueKey('item.pairings');
  static ValueKey<String> pairing(int productId) => ValueKey('item.pairing.$productId');
  static ValueKey<String> option(int id) => ValueKey('item.option.$id');
  static ValueKey<String> group(int id) => ValueKey('item.group.$id');
}

/// Opens [product] of [store]: options with their min/max rules, quantity
/// and notes. A dialog on wide screens, a bottom sheet on phones. Completes
/// with true when the item went into the cart. A dish the admin set to the
/// visual builder opens the builder instead.
Future<bool> showItemSheet(
  BuildContext context, {
  required Storefront store,
  required MenuProduct product,
}) async {
  if (product.isBuilder) return showDishBuilder(context, store: store, product: product);
  final content = BrandThemed(
    primaryColor: store.brand.primaryColor,
    child: ItemSheet(store: store, product: product),
  );
  final bool? added;
  if (isWideLayout(context)) {
    added = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => Dialog(
        clipBehavior: Clip.antiAlias,
        shape: const RoundedRectangleBorder(borderRadius: BorderRadius.all(Radius.circular(28))),
        insetPadding: const EdgeInsets.all(AppSpace.xl),
        child: ConstrainedBox(
          constraints: BoxConstraints(
            maxWidth: 560,
            maxHeight: MediaQuery.sizeOf(dialogContext).height * 0.88,
          ),
          child: content,
        ),
      ),
    );
  } else {
    added = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      showDragHandle: false,
      clipBehavior: Clip.antiAlias,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
      constraints: BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * 0.92),
      builder: (sheetContext) => Padding(
        padding: EdgeInsets.only(bottom: MediaQuery.viewInsetsOf(sheetContext).bottom),
        child: content,
      ),
    );
  }
  return added ?? false;
}

/// The item sheet's content. Pops with true once added.
class ItemSheet extends ConsumerStatefulWidget {
  const ItemSheet({super.key, required this.store, required this.product});

  final Storefront store;
  final MenuProduct product;

  @override
  ConsumerState<ItemSheet> createState() => _ItemSheetState();
}

class _ItemSheetState extends ConsumerState<ItemSheet> {
  final _notes = TextEditingController();
  final Map<int, AnchorKey> _groupKeys = {};
  late OptionSelection _selection = OptionSelection.initial(widget.product);
  int _quantity = 1;
  bool _showErrors = false;
  bool _adding = false;
  int? _limitGroupId;

  MenuProduct get _product => widget.product;

  @override
  void dispose() {
    _notes.dispose();
    super.dispose();
  }

  void _toggle(OptionGroup group, MenuOption option) {
    final (next, change) = _selection.toggle(group, option);
    setState(() {
      _selection = next;
      _limitGroupId = change == SelectionChange.limitReached ? group.id : null;
    });
    unawaited(
      change == SelectionChange.limitReached ? AppHaptics.warning() : AppHaptics.tap(),
    );
  }

  Future<void> _add() async {
    if (_adding) return;
    final unmet = _selection.unmetGroups(_product);
    if (unmet.isNotEmpty || !_product.available) {
      setState(() => _showErrors = true);
      unawaited(AppHaptics.warning());
      final target = unmet.isEmpty ? null : _groupKeys[unmet.first.id]?.currentContext;
      if (target != null) {
        await Scrollable.ensureVisible(
          target,
          duration: AppMotion.base,
          curve: AppMotion.standard,
          alignment: 0.1,
        );
      }
      return;
    }
    setState(() => _adding = true);
    final added = await ref
        .read(cartControllerProvider.notifier)
        .add(
          _product,
          _quantity,
          _selection.options(_product),
          _notes.text,
          store: widget.store,
        );
    if (!mounted) return;
    if (added) {
      unawaited(AppHaptics.success());
      Navigator.of(context).pop(true);
    } else {
      setState(() => _adding = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final currency = widget.store.currency;
    final unit = _selection.unitPrice(_product);
    final image = _product.imageUrl;
    void close() => Navigator.of(context).pop(false);

    return Material(
      color: fresh.card,
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Flexible(
            child: CustomScrollView(
              shrinkWrap: true,
              slivers: [
                if (image != null)
                  SliverToBoxAdapter(
                    child: AspectRatio(
                      aspectRatio: 4 / 3,
                      child: Stack(
                        fit: StackFit.expand,
                        children: [
                          DishImage(name: _product.name, url: image),
                          // A soft shade so the handle and close button read.
                          const DecoratedBox(
                            decoration: BoxDecoration(
                              gradient: LinearGradient(
                                begin: Alignment.topCenter,
                                end: Alignment.center,
                                colors: [Color(0x40000000), Color(0x00000000)],
                              ),
                            ),
                          ),
                          if (!isWideLayout(context))
                            const PositionedDirectional(
                              top: AppSpace.sm,
                              start: 0,
                              end: 0,
                              child: Center(child: _Handle(color: Color(0xCCFFFFFF))),
                            ),
                          PositionedDirectional(
                            top: AppSpace.md,
                            end: AppSpace.md,
                            child: RoundIconButton(
                              icon: Icons.close_rounded,
                              tooltip: 'customer.common.close'.tr(),
                              fill: fresh.card,
                              shadow: true,
                              onTap: close,
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                SliverPadding(
                  padding: EdgeInsets.fromLTRB(
                    AppSpace.xl,
                    image == null ? AppSpace.md : AppSpace.xl,
                    AppSpace.xl,
                    AppSpace.lg,
                  ),
                  sliver: SliverList.list(
                    children: [
                      if (image == null && !isWideLayout(context)) ...[
                        Center(child: _Handle(color: fresh.line)),
                        const SizedBox(height: AppSpace.md),
                      ],
                      Row(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Expanded(
                            child: Text(
                              _product.name,
                              style: theme.textTheme.headlineLarge?.copyWith(height: 1.12),
                            ),
                          ),
                          if (image == null) ...[
                            const SizedBox(width: AppSpace.sm),
                            RoundIconButton(
                              icon: Icons.close_rounded,
                              tooltip: 'customer.common.close'.tr(),
                              onTap: close,
                            ),
                          ],
                        ],
                      ),
                      const SizedBox(height: AppSpace.sm),
                      MoneyText(
                        _product.price,
                        currency: currency,
                        style: theme.textTheme.titleLarge?.copyWith(
                          color: theme.colorScheme.primary,
                          fontWeight: FontWeight.w800,
                        ),
                      ),
                      if (_product.description case final description?) ...[
                        const SizedBox(height: AppSpace.sm),
                        Text(
                          description,
                          style: theme.textTheme.bodyMedium?.copyWith(color: fresh.sub, height: 1.45),
                        ),
                      ],
                      OfferHint(
                        brandSlug: widget.store.brand.slug,
                        padding: const EdgeInsets.only(top: AppSpace.md),
                      ),
                      if (_product.prepMinutes != null ||
                          _product.calories != null ||
                          !_product.available) ...[
                        const SizedBox(height: AppSpace.md),
                        Wrap(
                          spacing: AppSpace.sm,
                          runSpacing: AppSpace.sm,
                          children: [
                            if (_product.prepMinutes != null)
                              StatusChip(
                                icon: Icons.schedule_rounded,
                                label: 'customer.item.prep'.tr(args: ['${_product.prepMinutes}']),
                              ),
                            if (_product.calories != null)
                              StatusChip(
                                icon: Icons.local_fire_department_outlined,
                                label: 'customer.item.calories'.tr(args: ['${_product.calories}']),
                              ),
                            if (!_product.available)
                              StatusChip(tone: StatusTone.danger, label: 'customer.store.sold_out'.tr()),
                          ],
                        ),
                      ],
                      for (final group in _product.optionGroups)
                        _GroupBlock(
                          key: _groupKeys.putIfAbsent(group.id, AnchorKey.new),
                          group: group,
                          selection: _selection,
                          currency: currency,
                          showError: _showErrors && _selection.countIn(group) < group.minSelect,
                          limitHit: _limitGroupId == group.id,
                          onTap: (option) => _toggle(group, option),
                        ),
                      _Pairings(store: widget.store, product: _product),
                      const SizedBox(height: AppSpace.xl),
                      TextField(
                        key: ItemSheetKeys.notes,
                        controller: _notes,
                        maxLength: 200,
                        minLines: 1,
                        maxLines: 3,
                        decoration: InputDecoration(
                          labelText: 'customer.item.notes'.tr(),
                          hintText: 'customer.item.notes_hint'.tr(),
                          prefixIcon: const Icon(Icons.edit_note_rounded),
                          fillColor: fresh.tileHi,
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
          _AddBar(
            quantity: _quantity,
            total: unit * _quantity,
            currency: currency,
            enabled: _product.available,
            busy: _adding,
            onQuantity: (q) => setState(() => _quantity = clampQuantity(q)),
            onAdd: () => unawaited(_add()),
          ),
        ],
      ),
    );
  }
}

/// The sheet's grab handle.
class _Handle extends StatelessWidget {
  const _Handle({required this.color});

  final Color color;

  @override
  Widget build(BuildContext context) {
    return ExcludeSemantics(
      child: Container(
        width: 40,
        height: 4,
        decoration: BoxDecoration(color: color, borderRadius: FreshStyle.pill),
      ),
    );
  }
}

/// "Goes well with": dishes from the menu's other sections that go into
/// the cart with one tap, each turning into a tick once added. Hidden when
/// the menu has nothing to suggest.
class _Pairings extends ConsumerStatefulWidget {
  const _Pairings({required this.store, required this.product});

  final Storefront store;
  final MenuProduct product;

  @override
  ConsumerState<_Pairings> createState() => _PairingsState();
}

class _PairingsState extends ConsumerState<_Pairings> {
  late final List<MenuProduct> _picks = pairingsFor(widget.store.menu, widget.product);
  final Set<int> _added = {};

  Future<void> _add(MenuProduct pick) async {
    if (_added.contains(pick.id)) return;
    final added = await ref
        .read(cartControllerProvider.notifier)
        .add(pick, 1, const [], null, store: widget.store);
    if (!mounted || !added) return;
    unawaited(AppHaptics.success());
    setState(() => _added.add(pick.id));
  }

  @override
  Widget build(BuildContext context) {
    if (_picks.isEmpty) return const SizedBox.shrink();
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final scale = math.max(1.0, MediaQuery.textScalerOf(context).scale(16) / 16);
    return Padding(
      key: ItemSheetKeys.pairings,
      padding: const EdgeInsets.only(top: AppSpace.xl),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text('customer.item.pairings_title'.tr(), style: theme.textTheme.headlineSmall),
          Text(
            'customer.item.pairings_body'.tr(),
            style: theme.textTheme.bodySmall?.copyWith(color: fresh.sub),
          ),
          SizedBox(
            height: 206 + (scale - 1) * 56,
            child: ListView.separated(
              scrollDirection: Axis.horizontal,
              clipBehavior: Clip.none,
              padding: const EdgeInsets.only(top: AppSpace.md, bottom: AppSpace.md),
              itemCount: _picks.length,
              separatorBuilder: (_, _) => const SizedBox(width: AppSpace.md),
              itemBuilder: (context, i) {
                final pick = _picks[i];
                return StaggerIn(
                  index: i,
                  offset: 12,
                  child: _PairingCard(
                    key: ItemSheetKeys.pairing(pick.id),
                    product: pick,
                    currency: widget.store.currency,
                    added: _added.contains(pick.id),
                    onAdd: () => unawaited(_add(pick)),
                  ),
                );
              },
            ),
          ),
        ],
      ),
    );
  }
}

/// A small card: the dish photo, its name and price, and a round "+" that
/// turns into a tick once it is in the cart.
class _PairingCard extends StatelessWidget {
  const _PairingCard({
    super.key,
    required this.product,
    required this.currency,
    required this.added,
    required this.onAdd,
  });

  final MenuProduct product;
  final String currency;
  final bool added;
  final VoidCallback onAdd;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final still = MediaQuery.disableAnimationsOf(context);
    return SizedBox(
      width: 136,
      child: DecoratedBox(
        decoration: BoxDecoration(
          color: fresh.card,
          borderRadius: const BorderRadius.all(Radius.circular(18)),
          boxShadow: fresh.cardShadow,
        ),
        child: ClipRRect(
          borderRadius: const BorderRadius.all(Radius.circular(18)),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              SizedBox(height: 92, child: DishImage(name: product.name, url: product.imageUrl)),
              Expanded(
                child: Padding(
                  padding: const EdgeInsetsDirectional.fromSTEB(AppSpace.sm + 2, AppSpace.sm, 0, AppSpace.xs),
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
                              style: theme.textTheme.labelLarge?.copyWith(fontWeight: FontWeight.w700, height: 1.2),
                            ),
                            Padding(
                              padding: const EdgeInsets.only(bottom: AppSpace.xs),
                              child: FittedBox(
                                fit: BoxFit.scaleDown,
                                alignment: AlignmentDirectional.centerStart,
                                child: MoneyText(
                                  product.price,
                                  currency: currency,
                                  style: theme.textTheme.labelLarge?.copyWith(
                                    color: fresh.ink,
                                    fontWeight: FontWeight.w800,
                                  ),
                                ),
                              ),
                            ),
                          ],
                        ),
                      ),
                      AnimatedSwitcher(
                        duration: still ? Duration.zero : AppMotion.base,
                        transitionBuilder: (child, animation) => ScaleTransition(scale: animation, child: child),
                        child: PlusButton(
                          key: ValueKey(added),
                          size: 30,
                          icon: added ? Icons.check_rounded : Icons.add_rounded,
                          tooltip: added
                              ? 'customer.item.pairing_added'.tr()
                              : 'customer.item.pairing_add'.tr(args: [product.name]),
                          onTap: added ? null : onAdd,
                        ),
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
  }
}

class _GroupBlock extends StatelessWidget {
  const _GroupBlock({
    super.key,
    required this.group,
    required this.selection,
    required this.currency,
    required this.showError,
    required this.limitHit,
    required this.onTap,
  });

  final OptionGroup group;
  final OptionSelection selection;
  final String currency;
  final bool showError;
  final bool limitHit;
  final ValueChanged<MenuOption> onTap;

  String _hint() {
    final rule = groupRule(group);
    return switch (rule.rule) {
      GroupRule.pickOne => 'customer.item.rule.pick_one'.tr(),
      GroupRule.pickExactly => 'customer.item.rule.pick_exactly'.tr(args: ['${rule.min}']),
      GroupRule.pickAtLeast => 'customer.item.rule.pick_at_least'.tr(args: ['${rule.min}']),
      GroupRule.pickBetween => 'customer.item.rule.pick_between'.tr(
        args: ['${rule.min}', '${rule.max}'],
      ),
      GroupRule.upTo => 'customer.item.rule.up_to'.tr(args: ['${rule.max}']),
      GroupRule.any => 'customer.item.rule.any'.tr(),
    };
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final fresh = FreshStyle.of(context);
    final done = selection.countIn(group) >= group.minSelect;
    final hintColor = showError || limitHit ? tokens.danger : fresh.sub;
    return Padding(
      key: ItemSheetKeys.group(group.id),
      padding: const EdgeInsets.only(top: AppSpace.xl),
      child: AnimatedContainer(
        duration: AppMotion.fast,
        decoration: BoxDecoration(
          color: fresh.card,
          borderRadius: FreshStyle.cardRadius,
          boxShadow: fresh.cardShadow,
          border: Border.all(color: showError ? tokens.danger : fresh.card, width: 1.5),
        ),
        child: ClipRRect(
          borderRadius: FreshStyle.cardRadius,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Padding(
                padding: const EdgeInsetsDirectional.fromSTEB(AppSpace.lg, AppSpace.lg, AppSpace.md, AppSpace.sm),
                child: Row(
                  children: [
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(group.name, style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800)),
                          const SizedBox(height: 2),
                          AnimatedDefaultTextStyle(
                            duration: AppMotion.fast,
                            style: (theme.textTheme.bodySmall ?? const TextStyle()).copyWith(color: hintColor),
                            child: Text(limitHit ? 'customer.item.limit'.tr(args: ['${group.maxSelect}']) : _hint()),
                          ),
                        ],
                      ),
                    ),
                    if (group.required)
                      StatusChip(
                        tone: done ? StatusTone.success : (showError ? StatusTone.danger : StatusTone.brand),
                        icon: done ? Icons.check_rounded : null,
                        label: 'customer.item.required'.tr(),
                      )
                    else
                      StatusChip(label: 'customer.item.optional'.tr()),
                  ],
                ),
              ),
              for (final (index, option) in group.options.indexed) ...[
                if (index > 0)
                  Divider(height: 1, thickness: 1, indent: AppSpace.lg, endIndent: AppSpace.lg, color: fresh.line),
                _OptionTile(
                  option: option,
                  single: group.isSingle,
                  selected: selection.isSelected(group, option),
                  currency: currency,
                  onTap: () => onTap(option),
                ),
              ],
              const SizedBox(height: AppSpace.xs),
            ],
          ),
        ),
      ),
    );
  }
}

class _OptionTile extends StatelessWidget {
  const _OptionTile({
    required this.option,
    required this.single,
    required this.selected,
    required this.currency,
    required this.onTap,
  });

  final MenuOption option;
  final bool single;
  final bool selected;
  final String currency;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final primary = theme.colorScheme.primary;
    final available = option.available;
    return Semantics(
      selected: selected,
      enabled: available,
      button: true,
      child: InkWell(
        key: ItemSheetKeys.option(option.id),
        onTap: available ? onTap : null,
        child: ConstrainedBox(
          constraints: const BoxConstraints(minHeight: 52),
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: AppSpace.lg, vertical: AppSpace.sm),
            child: Row(
              children: [
                _SelectMark(single: single, selected: selected, enabled: available),
                const SizedBox(width: AppSpace.md),
                Expanded(
                  child: Text(
                    option.name,
                    style: theme.textTheme.bodyLarge?.copyWith(
                      color: available ? fresh.ink : fresh.sub,
                      fontWeight: selected ? FontWeight.w600 : null,
                      decoration: available ? null : TextDecoration.lineThrough,
                    ),
                  ),
                ),
                if (!available)
                  Text(
                    'customer.store.sold_out'.tr(),
                    style: theme.textTheme.labelMedium?.copyWith(color: fresh.sub),
                  )
                else if (option.priceDelta != 0)
                  Text(
                    '${option.priceDelta > 0 ? '+' : '−'}'
                    '${moneyLabel(context, option.priceDelta.abs(), currency)}',
                    style: theme.textTheme.bodyMedium?.copyWith(
                      color: selected ? primary : fresh.sub,
                      fontWeight: selected ? FontWeight.w700 : null,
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

/// A round radio (pick one) or a rounded box (pick many) that fills with
/// the brand colour when chosen.
class _SelectMark extends StatelessWidget {
  const _SelectMark({required this.single, required this.selected, required this.enabled});

  final bool single;
  final bool selected;
  final bool enabled;

  @override
  Widget build(BuildContext context) {
    final primary = Theme.of(context).colorScheme.primary;
    final onPrimary = Theme.of(context).colorScheme.onPrimary;
    final fresh = FreshStyle.of(context);
    final radius = single ? FreshStyle.pill : const BorderRadius.all(Radius.circular(7));
    return AnimatedContainer(
      duration: AppMotion.fast,
      curve: AppMotion.standard,
      width: 24,
      height: 24,
      decoration: BoxDecoration(
        color: selected ? primary : fresh.card,
        borderRadius: radius,
        border: Border.all(
          color: selected ? primary : (enabled ? fresh.sub.withValues(alpha: 0.6) : fresh.line),
          width: 1.8,
        ),
      ),
      alignment: Alignment.center,
      child: AnimatedScale(
        duration: AppMotion.fast,
        scale: selected ? 1 : 0,
        child: single
            ? Container(
                width: 9,
                height: 9,
                decoration: BoxDecoration(color: onPrimary, shape: BoxShape.circle),
              )
            : Icon(Icons.check_rounded, size: 16, color: onPrimary),
      ),
    );
  }
}

class _AddBar extends StatelessWidget {
  const _AddBar({
    required this.quantity,
    required this.total,
    required this.currency,
    required this.enabled,
    required this.busy,
    required this.onQuantity,
    required this.onAdd,
  });

  final int quantity;
  final int total;
  final String currency;
  final bool enabled;
  final bool busy;
  final ValueChanged<int> onQuantity;
  final VoidCallback onAdd;

  @override
  Widget build(BuildContext context) {
    final fresh = FreshStyle.of(context);
    return DecoratedBox(
      decoration: BoxDecoration(
        color: fresh.card,
        border: Border(top: BorderSide(color: fresh.line)),
      ),
      child: SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(AppSpace.md, AppSpace.md, AppSpace.lg, AppSpace.md),
          child: Row(
            children: [
              QtyStepper(value: quantity, max: CartLine.maxQuantity, onChanged: onQuantity),
              const SizedBox(width: AppSpace.sm),
              Expanded(
                child: AppButton(
                  key: ItemSheetKeys.add,
                  label: enabled
                      ? 'customer.item.add'.tr(args: [moneyLabel(context, total, currency)])
                      : 'customer.store.sold_out'.tr(),
                  icon: Icons.shopping_bag_outlined,
                  size: AppButtonSize.large,
                  expand: true,
                  isLoading: busy,
                  onPressed: enabled ? onAdd : null,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
