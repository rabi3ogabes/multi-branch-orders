import 'dart:async';

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import '../cart/cart_controller.dart';
import '../data/models.dart';
import '../shared/brand_theme.dart';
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
/// with true when the item went into the cart.
Future<bool> showItemSheet(
  BuildContext context, {
  required Storefront store,
  required MenuProduct product,
}) async {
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
        shape: const RoundedRectangleBorder(borderRadius: AppRadius.xlAll),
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
    final tokens = AppTokens.of(context);
    final currency = widget.store.currency;
    final unit = _selection.unitPrice(_product);
    final image = _product.imageUrl;

    return Material(
      color: tokens.surfaceRaised,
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
                      aspectRatio: 16 / 9,
                      child: Stack(
                        fit: StackFit.expand,
                        children: [
                          DishImage(name: _product.name, url: image),
                          PositionedDirectional(
                            top: AppSpace.md,
                            end: AppSpace.md,
                            child: _CloseDisc(onPressed: () => Navigator.of(context).pop(false)),
                          ),
                        ],
                      ),
                    ),
                  ),
                SliverPadding(
                  padding: const EdgeInsets.fromLTRB(
                    AppSpace.xl,
                    AppSpace.xl,
                    AppSpace.xl,
                    AppSpace.lg,
                  ),
                  sliver: SliverList.list(
                    children: [
                      Row(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Expanded(
                            child: Text(
                              _product.name,
                              style: theme.textTheme.headlineSmall?.copyWith(
                                fontWeight: FontWeight.w800,
                                letterSpacing: -0.4,
                              ),
                            ),
                          ),
                          if (image == null)
                            IconButton(
                              tooltip: 'customer.common.close'.tr(),
                              onPressed: () => Navigator.of(context).pop(false),
                              icon: const Icon(Icons.close_rounded),
                            ),
                        ],
                      ),
                      if (_product.description != null) ...[
                        const SizedBox(height: AppSpace.xs),
                        Text(
                          _product.description!,
                          style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
                        ),
                      ],
                      const SizedBox(height: AppSpace.md),
                      Wrap(
                        spacing: AppSpace.sm,
                        runSpacing: AppSpace.sm,
                        crossAxisAlignment: WrapCrossAlignment.center,
                        children: [
                          MoneyText(
                            _product.price,
                            currency: currency,
                            style: theme.textTheme.titleMedium?.copyWith(
                              color: theme.colorScheme.primary,
                              fontWeight: FontWeight.w800,
                            ),
                          ),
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
                            StatusChip(
                              tone: StatusTone.danger,
                              label: 'customer.store.sold_out'.tr(),
                            ),
                        ],
                      ),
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
                          border: const OutlineInputBorder(borderRadius: AppRadius.mdAll),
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
    final tokens = AppTokens.of(context);
    return Padding(
      key: ItemSheetKeys.pairings,
      padding: const EdgeInsets.only(top: AppSpace.xl),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(
            'customer.item.pairings_title'.tr(),
            style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800),
          ),
          Text(
            'customer.item.pairings_body'.tr(),
            style: theme.textTheme.bodySmall?.copyWith(color: tokens.textMuted),
          ),
          const SizedBox(height: AppSpace.md),
          SizedBox(
            height: 182,
            child: ListView.separated(
              scrollDirection: Axis.horizontal,
              clipBehavior: Clip.none,
              itemCount: _picks.length,
              separatorBuilder: (_, _) => const SizedBox(width: AppSpace.md),
              itemBuilder: (context, i) {
                final pick = _picks[i];
                return _PairingCard(
                  key: ItemSheetKeys.pairing(pick.id),
                  product: pick,
                  currency: widget.store.currency,
                  added: _added.contains(pick.id),
                  onAdd: () => unawaited(_add(pick)),
                );
              },
            ),
          ),
        ],
      ),
    );
  }
}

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
    final tokens = AppTokens.of(context);
    final primary = theme.colorScheme.primary;
    return SizedBox(
      width: 124,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(
            height: 104,
            width: 124,
            child: Stack(
              clipBehavior: Clip.none,
              children: [
                Positioned.fill(
                  child: ClipRRect(
                    borderRadius: AppRadius.mdAll,
                    child: DishImage(name: product.name, url: product.imageUrl),
                  ),
                ),
                PositionedDirectional(
                  end: -4,
                  bottom: -4,
                  child: Tooltip(
                    message: added
                        ? 'customer.item.pairing_added'.tr()
                        : 'customer.item.pairing_add'.tr(args: [product.name]),
                    child: Material(
                      color: added ? tokens.success : tokens.surfaceRaised,
                      shape: CircleBorder(
                        side: BorderSide(color: tokens.border.withValues(alpha: 0.6)),
                      ),
                      elevation: 2,
                      shadowColor: Colors.black38,
                      child: InkWell(
                        customBorder: const CircleBorder(),
                        onTap: added ? null : onAdd,
                        child: SizedBox.square(
                          dimension: 40,
                          child: AnimatedSwitcher(
                            duration: AppMotion.base,
                            transitionBuilder: (child, animation) =>
                                ScaleTransition(scale: animation, child: child),
                            child: Icon(
                              added ? Icons.check_rounded : Icons.add_rounded,
                              key: ValueKey(added),
                              size: 24,
                              color: added ? Colors.white : primary,
                            ),
                          ),
                        ),
                      ),
                    ),
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(height: AppSpace.sm),
          Text(
            product.name,
            maxLines: 2,
            overflow: TextOverflow.ellipsis,
            style: theme.textTheme.labelLarge?.copyWith(fontWeight: FontWeight.w700),
          ),
          MoneyText(
            product.price,
            currency: currency,
            style: theme.textTheme.labelMedium?.copyWith(color: tokens.textMuted),
          ),
        ],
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
    final done = selection.countIn(group) >= group.minSelect;
    final hintColor = showError || limitHit ? tokens.danger : tokens.textMuted;
    return Padding(
      key: ItemSheetKeys.group(group.id),
      padding: const EdgeInsets.only(top: AppSpace.xl),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Expanded(child: Text(group.name, style: theme.textTheme.titleMedium)),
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
          const SizedBox(height: AppSpace.xs),
          AnimatedDefaultTextStyle(
            duration: AppMotion.fast,
            style: (theme.textTheme.bodySmall ?? const TextStyle()).copyWith(color: hintColor),
            child: Text(limitHit ? 'customer.item.limit'.tr(args: ['${group.maxSelect}']) : _hint()),
          ),
          const SizedBox(height: AppSpace.sm),
          DecoratedBox(
            decoration: BoxDecoration(
              borderRadius: AppRadius.mdAll,
              border: Border.all(
                color: showError ? tokens.danger : tokens.border.withValues(alpha: 0.7),
              ),
            ),
            child: Column(
              children: [
                for (final (index, option) in group.options.indexed) ...[
                  if (index > 0) const Divider(height: 1),
                  _OptionTile(
                    option: option,
                    single: group.isSingle,
                    selected: selection.isSelected(group, option),
                    currency: currency,
                    onTap: () => onTap(option),
                  ),
                ],
              ],
            ),
          ),
        ],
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
    final tokens = AppTokens.of(context);
    final primary = theme.colorScheme.primary;
    final available = option.available;
    final icon = single
        ? (selected ? Icons.radio_button_checked_rounded : Icons.radio_button_unchecked_rounded)
        : (selected ? Icons.check_box_rounded : Icons.check_box_outline_blank_rounded);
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
            padding: const EdgeInsets.symmetric(horizontal: AppSpace.md, vertical: AppSpace.sm),
            child: Row(
              children: [
                AnimatedSwitcher(
                  duration: AppMotion.fast,
                  child: Icon(
                    icon,
                    key: ValueKey(selected),
                    color: !available
                        ? tokens.textMuted.withValues(alpha: 0.5)
                        : (selected ? primary : tokens.textMuted),
                  ),
                ),
                const SizedBox(width: AppSpace.md),
                Expanded(
                  child: Text(
                    option.name,
                    style: theme.textTheme.bodyLarge?.copyWith(
                      color: available ? null : tokens.textMuted,
                      decoration: available ? null : TextDecoration.lineThrough,
                    ),
                  ),
                ),
                if (!available)
                  Text(
                    'customer.store.sold_out'.tr(),
                    style: theme.textTheme.labelMedium?.copyWith(color: tokens.textMuted),
                  )
                else if (option.priceDelta != 0)
                  Text(
                    '${option.priceDelta > 0 ? '+' : '−'}'
                    '${moneyLabel(context, option.priceDelta.abs(), currency)}',
                    style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
                  ),
              ],
            ),
          ),
        ),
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
    final tokens = AppTokens.of(context);
    return DecoratedBox(
      decoration: BoxDecoration(
        color: tokens.surfaceRaised,
        border: Border(top: BorderSide(color: tokens.border)),
      ),
      child: SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.all(AppSpace.lg),
          child: Row(
            children: [
              QtyStepper(
                value: quantity,
                max: CartLine.maxQuantity,
                onChanged: onQuantity,
              ),
              const SizedBox(width: AppSpace.md),
              Expanded(
                child: AppButton(
                  key: ItemSheetKeys.add,
                  label: enabled
                      ? 'customer.item.add'.tr(args: [moneyLabel(context, total, currency)])
                      : 'customer.store.sold_out'.tr(),
                  icon: Icons.add_shopping_cart_rounded,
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

/// A round, frosted close button that reads on any photo.
class _CloseDisc extends StatelessWidget {
  const _CloseDisc({required this.onPressed});

  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) {
    final tokens = AppTokens.of(context);
    return Tooltip(
      message: 'customer.common.close'.tr(),
      child: Material(
        color: tokens.surfaceRaised.withValues(alpha: 0.92),
        shape: const CircleBorder(),
        elevation: 2,
        shadowColor: Colors.black26,
        child: InkWell(
          customBorder: const CircleBorder(),
          onTap: onPressed,
          child: SizedBox.square(
            dimension: 40,
            child: Icon(
              Icons.close_rounded,
              size: 22,
              color: Theme.of(context).colorScheme.onSurface,
            ),
          ),
        ),
      ),
    );
  }
}
