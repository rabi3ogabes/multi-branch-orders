import 'dart:async';
import 'dart:math' as math;

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_svg/flutter_svg.dart';
import 'package:ui_kit/ui_kit.dart';

import '../cart/cart_controller.dart';
import '../data/models.dart';
import '../shared/brand_theme.dart';
import 'builder_rules.dart';
import 'feature_kit.dart';
import 'item_rules.dart';

/// Stable keys for tests.
abstract final class DishBuilderKeys {
  static const add = ValueKey('builder.add');
  static const reset = ValueKey('builder.reset');
  static const canvas = ValueKey('builder.canvas');
  static const next = ValueKey('builder.next');
  static ValueKey<String> step(int groupId) => ValueKey('builder.step.$groupId');
  static ValueKey<String> option(int id) => ValueKey('builder.option.$id');
  static ValueKey<String> layer(String key) => ValueKey('builder.layer.$key');
}

/// Opens the visual builder for [product] of [store]: the dish is put
/// together step by step and drawn as it grows. Full screen on phones, a
/// large dialog on wide screens. Completes with true once it is in the cart.
Future<bool> showDishBuilder(
  BuildContext context, {
  required Storefront store,
  required MenuProduct product,
}) async {
  final content = BrandThemed(
    primaryColor: store.brand.primaryColor,
    child: DishBuilder(store: store, product: product),
  );
  final bool? added;
  if (isWideLayout(context)) {
    added = await showDialog<bool>(
      context: context,
      builder: (dialogContext) {
        final size = MediaQuery.sizeOf(dialogContext);
        return Dialog(
          clipBehavior: Clip.antiAlias,
          shape: const RoundedRectangleBorder(borderRadius: BorderRadius.all(Radius.circular(28))),
          insetPadding: const EdgeInsets.all(AppSpace.xl),
          child: SizedBox(
            width: math.min(1080.0, size.width - 2 * AppSpace.xl),
            height: math.min(780.0, size.height * 0.9),
            child: content,
          ),
        );
      },
    );
  } else {
    added = await Navigator.of(context).push<bool>(
      PageRouteBuilder<bool>(
        fullscreenDialog: true,
        transitionDuration: AppMotion.slow,
        reverseTransitionDuration: AppMotion.base,
        pageBuilder: (_, _, _) => content,
        transitionsBuilder: (routeContext, animation, _, child) {
          if (MediaQuery.disableAnimationsOf(routeContext)) return child;
          final curved = CurvedAnimation(parent: animation, curve: AppMotion.standard, reverseCurve: AppMotion.exit);
          return FadeTransition(
            opacity: curved,
            child: SlideTransition(
              position: Tween(begin: const Offset(0, 0.05), end: Offset.zero).animate(curved),
              child: child,
            ),
          );
        },
      ),
    );
  }
  return added ?? false;
}

/// The builder's content. Pops with true once added.
class DishBuilder extends ConsumerStatefulWidget {
  const DishBuilder({super.key, required this.store, required this.product});

  final Storefront store;
  final MenuProduct product;

  @override
  ConsumerState<DishBuilder> createState() => _DishBuilderState();
}

class _DishBuilderState extends ConsumerState<DishBuilder> {
  late OptionSelection _selection = OptionSelection.initial(widget.product);
  int _step = 0;
  int _quantity = 1;
  bool _adding = false;
  bool _showErrors = false;
  int? _limitGroupId;
  Timer? _advance;

  MenuProduct get _product => widget.product;
  List<OptionGroup> get _groups => _product.optionGroups;

  @override
  void dispose() {
    _advance?.cancel();
    super.dispose();
  }

  void _goTo(int step) {
    _advance?.cancel();
    setState(() {
      _step = step.clamp(0, _groups.length - 1);
      _limitGroupId = null;
    });
  }

  void _toggle(OptionGroup group, MenuOption option) {
    final (next, change) = _selection.toggle(group, option);
    _advance?.cancel();
    setState(() {
      _selection = next;
      _limitGroupId = change == SelectionChange.limitReached ? group.id : null;
    });
    unawaited(change == SelectionChange.limitReached ? AppHaptics.warning() : AppHaptics.tap());

    // A one-choice step moves on by itself, after a beat to see the layer land.
    final after = stepAfterChoice(_product, next, _step, change);
    if (after != _step) {
      final from = _step;
      _advance = Timer(const Duration(milliseconds: 520), () {
        if (mounted && _step == from) _goTo(after);
      });
    }
  }

  void _reset() {
    _advance?.cancel();
    setState(() {
      _selection = OptionSelection.initial(_product);
      _step = 0;
      _showErrors = false;
      _limitGroupId = null;
    });
    unawaited(AppHaptics.tap());
  }

  Future<void> _add() async {
    if (_adding) return;
    final unmet = _selection.unmetGroups(_product);
    if (unmet.isNotEmpty || !_product.available) {
      setState(() => _showErrors = true);
      unawaited(AppHaptics.warning());
      if (unmet.isNotEmpty) _goTo(_groups.indexOf(unmet.first));
      return;
    }
    setState(() => _adding = true);
    final added = await ref
        .read(cartControllerProvider.notifier)
        .add(_product, _quantity, _selection.options(_product), null, store: widget.store);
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
    final fresh = FreshStyle.of(context);
    final scene = _product.builderScene ?? BuilderScene.board;
    final layers = layersFor(_product, _selection);
    final chosen = _selection.options(_product);
    final summary = chosen.map((o) => o.name).join(' · ');
    final changed = _selection != OptionSelection.initial(_product);
    final group = _groups[_step.clamp(0, _groups.length - 1)];

    final header = _Header(
      title: _product.name,
      summary: summary.isEmpty ? (_product.description ?? '') : summary,
      canReset: changed,
      onReset: _reset,
      onClose: () => Navigator.of(context).pop(false),
    );
    final canvas = _DishCanvas(
      key: DishBuilderKeys.canvas,
      scene: scene,
      layers: layers,
      summary: summary,
    );
    final steps = _StepChips(
      groups: _groups,
      selection: _selection,
      current: _step,
      showErrors: _showErrors,
      onTap: _goTo,
    );
    final picker = _StepPicker(
      key: ValueKey('picker.${group.id}'),
      group: group,
      index: _step,
      count: _groups.length,
      scene: scene,
      selection: _selection,
      showErrors: _showErrors,
      limitHit: _limitGroupId == group.id,
      currency: widget.store.currency,
      next: _step < _groups.length - 1 ? _groups[_step + 1] : null,
      onToggle: (option) => _toggle(group, option),
      onBack: _step > 0 ? () => _goTo(_step - 1) : null,
      onNext: () => _goTo(_step + 1),
    );
    final bar = _AddBar(
      quantity: _quantity,
      total: _selection.unitPrice(_product) * _quantity,
      currency: widget.store.currency,
      available: _product.available,
      busy: _adding,
      onQuantity: (q) => setState(() => _quantity = clampQuantity(q, max: CartLine.maxQuantity)),
      onAdd: _add,
    );
    final still = MediaQuery.disableAnimationsOf(context);
    final pickerArea = AnimatedSwitcher(
      duration: still ? Duration.zero : AppMotion.base,
      switchInCurve: AppMotion.standard,
      switchOutCurve: AppMotion.exit,
      transitionBuilder: (child, animation) => FadeTransition(
        opacity: animation,
        child: SlideTransition(
          position: Tween(begin: const Offset(0, 0.03), end: Offset.zero).animate(animation),
          child: child,
        ),
      ),
      layoutBuilder: (current, previous) => Stack(
        alignment: AlignmentDirectional.topStart,
        children: [...previous, ?current],
      ),
      child: picker,
    );

    return Material(
      color: fresh.page,
      child: LayoutBuilder(
        builder: (context, constraints) {
          if (constraints.maxWidth >= 760) {
            return Row(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Expanded(
                  flex: 11,
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      header,
                      Expanded(
                        child: Padding(
                          padding: const EdgeInsets.fromLTRB(AppSpace.xl, 0, AppSpace.xl, AppSpace.xl),
                          child: canvas,
                        ),
                      ),
                    ],
                  ),
                ),
                VerticalDivider(width: 1, thickness: 1, color: fresh.line),
                Expanded(
                  flex: 9,
                  child: ColoredBox(
                    color: fresh.card,
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        const SizedBox(height: AppSpace.lg),
                        steps,
                        Expanded(child: SingleChildScrollView(child: pickerArea)),
                        bar,
                      ],
                    ),
                  ),
                ),
              ],
            );
          }
          final canvasHeight = math.min(constraints.maxWidth - 2 * AppSpace.lg, constraints.maxHeight * 0.4);
          return SafeArea(
            bottom: false,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                header,
                Padding(
                  padding: const EdgeInsets.symmetric(horizontal: AppSpace.lg),
                  child: SizedBox(height: canvasHeight, child: canvas),
                ),
                const SizedBox(height: AppSpace.md),
                steps,
                Expanded(child: SingleChildScrollView(child: pickerArea)),
                bar,
              ],
            ),
          );
        },
      ),
    );
  }
}

class _Header extends StatelessWidget {
  const _Header({
    required this.title,
    required this.summary,
    required this.canReset,
    required this.onReset,
    required this.onClose,
  });

  final String title;
  final String summary;
  final bool canReset;
  final VoidCallback onReset;
  final VoidCallback onClose;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final still = MediaQuery.disableAnimationsOf(context);
    return Padding(
      padding: const EdgeInsets.fromLTRB(AppSpace.lg, AppSpace.md, AppSpace.lg, AppSpace.md),
      child: Row(
        children: [
          RoundIconButton(icon: Icons.close_rounded, tooltip: 'customer.common.close'.tr(), onTap: onClose),
          const SizedBox(width: AppSpace.md),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  title,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w800, color: fresh.ink),
                ),
                const SizedBox(height: AppSpace.xxs),
                AnimatedSwitcher(
                  duration: still ? Duration.zero : AppMotion.fast,
                  child: Text(
                    summary,
                    key: ValueKey(summary),
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                    style: theme.textTheme.bodySmall?.copyWith(color: fresh.sub),
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(width: AppSpace.md),
          AnimatedOpacity(
            opacity: canReset ? 1 : 0.4,
            duration: still ? Duration.zero : AppMotion.fast,
            child: RoundIconButton(
              key: DishBuilderKeys.reset,
              icon: Icons.restart_alt_rounded,
              tooltip: 'customer.builder.reset'.tr(),
              onTap: canReset ? onReset : null,
            ),
          ),
        ],
      ),
    );
  }
}

/// The dish as it is now, on its board, bowl or plate.
class _DishCanvas extends StatelessWidget {
  const _DishCanvas({super.key, required this.scene, required this.layers, required this.summary});

  final BuilderScene scene;
  final List<BuilderLayer> layers;
  final String summary;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final dark = theme.brightness == Brightness.dark;
    return Semantics(
      label: 'customer.builder.canvas'.tr(args: [if (summary.isEmpty) 'customer.builder.nothing_yet'.tr() else summary]),
      image: true,
      child: DecoratedBox(
        decoration: BoxDecoration(
          borderRadius: const BorderRadius.all(Radius.circular(28)),
          gradient: RadialGradient(
            center: const Alignment(0, -0.1),
            radius: 0.95,
            colors: dark
                ? const [Color(0xFF2E2621), Color(0xFF17120F)]
                : const [Color(0xFFF8F1E7), Color(0xFFE9DCCB)],
          ),
        ),
        child: ExcludeSemantics(
          child: Center(
            child: AspectRatio(
              aspectRatio: 1,
              child: LayoutBuilder(
                builder: (context, box) {
                  final size = box.maxWidth;
                  return Stack(
                    clipBehavior: Clip.none,
                    children: [
                      Positioned.fill(child: CustomPaint(painter: _ScenePainter(scene))),
                      if (scene.isStack)
                        ..._stacked(size)
                      else
                        for (final layer in layers)
                          Positioned.fill(
                            key: DishBuilderKeys.layer(layer.key),
                            child: _Appear(child: _LayerImage(art: layer.art, fit: BoxFit.contain)),
                          ),
                      if (layers.isEmpty)
                        Align(
                          alignment: const Alignment(0, 0.95),
                          child: _Hint(text: 'customer.builder.start'.tr()),
                        ),
                    ],
                  );
                },
              ),
            ),
          ),
        ),
      ),
    );
  }

  /// The layers of a side-view stack: each on the one below, the whole
  /// stack scaled down when it would outgrow the canvas.
  List<Widget> _stacked(double size) {
    final width = size * 0.8;
    final base = size * _ScenePainter.stackTop;
    final room = base - size * 0.05;
    final layout = stackLayout([for (final layer in layers) layer.art.aspect]);
    final scale = layout.height * width > room ? room / (layout.height * width) : 1.0;
    final w = width * scale;
    return [
      for (final (index, layer) in layers.indexed)
        AnimatedPositioned(
          key: DishBuilderKeys.layer(layer.key),
          duration: AppMotion.slow,
          curve: AppMotion.standard,
          left: (size - w) / 2,
          width: w,
          top: base - (layout.layers[index].bottom + layout.layers[index].height) * w,
          height: layout.layers[index].height * w,
          child: _Appear(drop: true, child: _LayerImage(art: layer.art, fit: BoxFit.fill)),
        ),
    ];
  }
}

/// Paints the surface the dish is built on.
class _ScenePainter extends CustomPainter {
  const _ScenePainter(this.scene);

  final BuilderScene scene;

  /// Where a stack's bottom layer rests, as a share of the canvas height.
  static const stackTop = 0.86;

  @override
  void paint(Canvas canvas, Size size) {
    final s = size.width;
    final c = Offset(s / 2, s / 2);
    final shadow = Paint()
      ..color = const Color(0x38000000)
      ..maskFilter = const MaskFilter.blur(BlurStyle.normal, 14);
    void disc(double r, Color color) => canvas.drawCircle(c, s * r, Paint()..color = color);

    switch (scene) {
      case BuilderScene.board:
        canvas.drawCircle(c.translate(0, s * 0.02), s * 0.476, shadow);
        disc(0.477, const Color(0xFF38383B));
        canvas.drawCircle(
          c,
          s * 0.461,
          Paint()
            ..shader = const RadialGradient(
              center: Alignment(-0.3, -0.35),
              colors: [Color(0xFF55555A), Color(0xFF3F3F43)],
            ).createShader(Rect.fromCircle(center: c, radius: s * 0.461)),
        );
      case BuilderScene.bowl:
        canvas.drawCircle(c.translate(0, s * 0.02), s * 0.478, shadow);
        disc(0.48, const Color(0xFFF7F4EE));
        disc(0.418, const Color(0xFFE2DBCE));
        disc(0.396, const Color(0xFFEDE7DC));
      case BuilderScene.plate:
        canvas.drawCircle(c.translate(0, s * 0.02), s * 0.478, shadow);
        disc(0.48, const Color(0xFFFBF9F4));
        canvas.drawCircle(
          c,
          s * 0.39,
          Paint()
            ..color = const Color(0xFFE9E3D8)
            ..style = PaintingStyle.stroke
            ..strokeWidth = s * 0.006,
        );
        disc(0.387, const Color(0xFFF3EEE5));
      case BuilderScene.stack:
        final board = Rect.fromCenter(center: Offset(s / 2, s * (stackTop + 0.025)), width: s * 0.9, height: s * 0.13);
        canvas.drawOval(board.shift(Offset(0, s * 0.02)), shadow);
        canvas.drawOval(board, Paint()..color = const Color(0xFF38383B));
        canvas.drawOval(board.deflate(s * 0.012).shift(Offset(0, -s * 0.008)), Paint()..color = const Color(0xFF4A4A4E));
    }
  }

  @override
  bool shouldRepaint(_ScenePainter oldDelegate) => oldDelegate.scene != scene;
}

/// A layer arriving: it settles onto the dish (from above in a stack).
class _Appear extends StatelessWidget {
  const _Appear({required this.child, this.drop = false});

  final Widget child;
  final bool drop;

  @override
  Widget build(BuildContext context) {
    if (MediaQuery.disableAnimationsOf(context)) return child;
    return TweenAnimationBuilder<double>(
      tween: Tween(begin: 0, end: 1),
      duration: AppMotion.emphasis,
      curve: AppMotion.spring,
      child: child,
      builder: (context, t, child) => Opacity(
        opacity: t.clamp(0.0, 1.0),
        child: drop
            ? FractionalTranslation(translation: Offset(0, -(1 - t) * 1.2), child: child)
            : Transform.scale(scale: 1 + (1 - t) * 0.12, child: child),
      ),
    );
  }
}

/// One layer picture: SVG or a raster (PNG, WebP).
class _LayerImage extends StatelessWidget {
  const _LayerImage({required this.art, required this.fit});

  final LayerArt art;
  final BoxFit fit;

  @override
  Widget build(BuildContext context) {
    if (art.isSvg) {
      return SvgPicture.network(
        art.url,
        fit: fit,
        excludeFromSemantics: true,
        placeholderBuilder: (_) => const SizedBox.shrink(),
      );
    }
    return Image.network(
      art.url,
      fit: fit,
      gaplessPlayback: true,
      excludeFromSemantics: true,
      errorBuilder: (_, _, _) => const SizedBox.shrink(),
    );
  }
}

class _Hint extends StatelessWidget {
  const _Hint({required this.text});

  final String text;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    return DecoratedBox(
      decoration: BoxDecoration(
        color: fresh.card.withValues(alpha: 0.92),
        borderRadius: AppRadius.pillAll,
        boxShadow: const [BoxShadow(color: Color(0x1A000000), blurRadius: 12, offset: Offset(0, 4))],
      ),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: AppSpace.lg, vertical: AppSpace.sm),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(Icons.touch_app_rounded, size: 18, color: theme.colorScheme.primary),
            const SizedBox(width: AppSpace.sm),
            Flexible(
              child: Text(text, style: theme.textTheme.labelLarge?.copyWith(color: fresh.ink)),
            ),
          ],
        ),
      ),
    );
  }
}

/// The steps, as chips: what each holds, and which still needs a choice.
class _StepChips extends StatelessWidget {
  const _StepChips({
    required this.groups,
    required this.selection,
    required this.current,
    required this.showErrors,
    required this.onTap,
  });

  final List<OptionGroup> groups;
  final OptionSelection selection;
  final int current;
  final bool showErrors;
  final ValueChanged<int> onTap;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      height: 44,
      child: ListView.separated(
        scrollDirection: Axis.horizontal,
        padding: const EdgeInsets.symmetric(horizontal: AppSpace.lg),
        itemCount: groups.length,
        separatorBuilder: (_, _) => const SizedBox(width: AppSpace.sm),
        itemBuilder: (context, i) {
          final group = groups[i];
          return _StepChip(
            key: DishBuilderKeys.step(group.id),
            label: group.name,
            count: selection.countIn(group),
            done: group.isSingle && selection.countIn(group) == 1,
            missing: showErrors && selection.countIn(group) < group.minSelect,
            active: i == current,
            onTap: () => onTap(i),
          );
        },
      ),
    );
  }
}

class _StepChip extends StatelessWidget {
  const _StepChip({
    super.key,
    required this.label,
    required this.count,
    required this.done,
    required this.missing,
    required this.active,
    required this.onTap,
  });

  final String label;
  final int count;
  final bool done;
  final bool missing;
  final bool active;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final fresh = FreshStyle.of(context);
    final still = MediaQuery.disableAnimationsOf(context);
    final fg = active ? scheme.onPrimary : fresh.ink;
    final Widget? badge = count == 0
        ? null
        : Container(
            constraints: const BoxConstraints(minWidth: 20),
            height: 20,
            padding: const EdgeInsets.symmetric(horizontal: 5),
            alignment: Alignment.center,
            decoration: BoxDecoration(
              color: active ? scheme.onPrimary : scheme.primary,
              borderRadius: AppRadius.pillAll,
            ),
            child: done
                ? Icon(Icons.check_rounded, size: 14, color: active ? scheme.primary : scheme.onPrimary)
                : Text(
                    '$count',
                    style: theme.textTheme.labelSmall?.copyWith(
                      color: active ? scheme.primary : scheme.onPrimary,
                      fontWeight: FontWeight.w800,
                    ),
                  ),
          );
    return Semantics(
      button: true,
      selected: active,
      child: Pressable(
        onTap: onTap,
        scale: 0.94,
        child: AnimatedContainer(
          duration: still ? Duration.zero : AppMotion.fast,
          curve: AppMotion.standard,
          padding: const EdgeInsetsDirectional.fromSTEB(AppSpace.lg, 0, AppSpace.md, 0),
          decoration: BoxDecoration(
            color: active ? scheme.primary : fresh.tile,
            borderRadius: AppRadius.pillAll,
            border: Border.all(
              color: missing ? scheme.error : (active ? scheme.primary : fresh.line),
              width: missing ? 1.6 : 1,
            ),
          ),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Text(
                label,
                style: theme.textTheme.labelLarge?.copyWith(color: fg, fontWeight: FontWeight.w700),
              ),
              if (badge != null) ...[const SizedBox(width: AppSpace.sm), badge] else const SizedBox(width: AppSpace.xs),
            ],
          ),
        ),
      ),
    );
  }
}

/// One step: its rule, its choices as ingredient tiles, and the way on.
class _StepPicker extends StatelessWidget {
  const _StepPicker({
    super.key,
    required this.group,
    required this.index,
    required this.count,
    required this.scene,
    required this.selection,
    required this.showErrors,
    required this.limitHit,
    required this.currency,
    required this.next,
    required this.onToggle,
    required this.onBack,
    required this.onNext,
  });

  final OptionGroup group;
  final int index;
  final int count;
  final BuilderScene scene;
  final OptionSelection selection;
  final bool showErrors;
  final bool limitHit;
  final String currency;
  final OptionGroup? next;
  final ValueChanged<MenuOption> onToggle;
  final VoidCallback? onBack;
  final VoidCallback onNext;

  String _rule() {
    final rule = groupRule(group);
    return switch (rule.rule) {
      GroupRule.pickOne => 'customer.item.rule.pick_one'.tr(),
      GroupRule.pickExactly => 'customer.item.rule.pick_exactly'.tr(args: ['${rule.min}']),
      GroupRule.pickAtLeast => 'customer.item.rule.pick_at_least'.tr(args: ['${rule.min}']),
      GroupRule.pickBetween => 'customer.item.rule.pick_between'.tr(args: ['${rule.min}', '${rule.max}']),
      GroupRule.upTo => 'customer.item.rule.up_to'.tr(args: ['${rule.max}']),
      GroupRule.any => 'customer.item.rule.any'.tr(),
    };
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final missing = showErrors && selection.countIn(group) < group.minSelect;
    final following = next;
    return Padding(
      padding: const EdgeInsets.fromLTRB(AppSpace.lg, AppSpace.lg, AppSpace.lg, AppSpace.lg),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(
            'customer.builder.step'.tr(args: ['${index + 1}', '$count']).toUpperCase(),
            style: theme.textTheme.labelSmall?.copyWith(color: fresh.sub, letterSpacing: 1.1, fontWeight: FontWeight.w700),
          ),
          const SizedBox(height: AppSpace.xs),
          Row(
            children: [
              Expanded(
                child: Text(
                  group.name,
                  style: theme.textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w800, color: fresh.ink),
                ),
              ),
              if (group.required)
                StatusChip(
                  label: 'customer.item.required'.tr(),
                  tone: missing ? StatusTone.danger : StatusTone.brand,
                )
              else
                StatusChip(label: 'customer.item.optional'.tr()),
            ],
          ),
          const SizedBox(height: AppSpace.xxs),
          Text(
            limitHit
                ? 'customer.item.limit'.tr(args: ['${group.maxSelect}'])
                : (missing ? 'customer.builder.finish'.tr(args: [group.name]) : _rule()),
            style: theme.textTheme.bodyMedium?.copyWith(
              color: limitHit || missing ? theme.colorScheme.error : fresh.sub,
            ),
          ),
          const SizedBox(height: AppSpace.lg),
          LayoutBuilder(
            builder: (context, box) {
              const gap = AppSpace.md;
              final columns = math.max(3, ((box.maxWidth + gap) / (112 + gap)).floor());
              final width = (box.maxWidth - gap * (columns - 1)) / columns;
              return Wrap(
                spacing: gap,
                runSpacing: AppSpace.lg,
                children: [
                  for (final option in group.options)
                    SizedBox(
                      width: width,
                      child: _IngredientTile(
                        key: DishBuilderKeys.option(option.id),
                        option: option,
                        scene: scene,
                        selected: selection.isSelected(group, option),
                        currency: currency,
                        onTap: () => onToggle(option),
                      ),
                    ),
                ],
              );
            },
          ),
          const SizedBox(height: AppSpace.xl),
          Row(
            children: [
              if (onBack != null) ...[
                RoundIconButton(
                  icon: Icons.arrow_back_rounded,
                  tooltip: 'customer.builder.back'.tr(),
                  onTap: onBack,
                ),
                const SizedBox(width: AppSpace.sm),
              ],
              Expanded(
                child: Align(
                  alignment: AlignmentDirectional.centerEnd,
                  child: following == null
                      ? const SizedBox.shrink()
                      : AppButton(
                          key: DishBuilderKeys.next,
                          label: 'customer.builder.next'.tr(args: [following.name]),
                          icon: Icons.arrow_forward_rounded,
                          variant: AppButtonVariant.secondary,
                          onPressed: onNext,
                        ),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
}

/// A choice as an ingredient: its picture in a disc, its name and price.
class _IngredientTile extends StatelessWidget {
  const _IngredientTile({
    super.key,
    required this.option,
    required this.scene,
    required this.selected,
    required this.currency,
    required this.onTap,
  });

  final MenuOption option;
  final BuilderScene scene;
  final bool selected;
  final String currency;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final fresh = FreshStyle.of(context);
    final still = MediaQuery.disableAnimationsOf(context);
    final art = option.layer;
    final price = option.priceDelta == 0 ? null : '+${moneyLabel(context, option.priceDelta, currency)}';

    final Widget picture = switch (art) {
      null => Center(
        child: Text(
          option.name.trim().isEmpty ? '' : String.fromCharCode(option.name.trim().runes.first).toUpperCase(),
          style: theme.textTheme.headlineMedium?.copyWith(color: scheme.primary.withValues(alpha: 0.6), fontWeight: FontWeight.w800),
        ),
      ),
      // A stack layer is a wide slice: shown whole. A layer seen from
      // above covers the dish: shown close up.
      LayerArt layer when scene.isStack => Padding(
        padding: const EdgeInsets.all(AppSpace.sm),
        child: Center(child: _LayerImage(art: layer, fit: BoxFit.contain)),
      ),
      LayerArt layer => Transform.scale(scale: 1.9, child: _LayerImage(art: layer, fit: BoxFit.contain)),
    };

    return Semantics(
      button: true,
      selected: selected,
      enabled: option.available,
      label: [option.name, ?price, if (!option.available) 'customer.store.sold_out'.tr()].join(', '),
      excludeSemantics: true,
      child: Opacity(
        opacity: option.available ? 1 : 0.45,
        child: Pressable(
          onTap: option.available ? onTap : null,
          scale: 0.93,
          // The builder gives its own feedback: a tap, or a warning at the limit.
          haptic: false,
          child: Column(
            children: [
              AspectRatio(
                aspectRatio: 1,
                child: Stack(
                  clipBehavior: Clip.none,
                  children: [
                    Positioned.fill(
                      child: AnimatedContainer(
                        duration: still ? Duration.zero : AppMotion.fast,
                        curve: AppMotion.standard,
                        decoration: BoxDecoration(
                          shape: BoxShape.circle,
                          color: fresh.tile,
                          border: Border.all(
                            color: selected ? scheme.primary : fresh.line,
                            width: selected ? 3 : 1,
                          ),
                          boxShadow: selected
                              ? [BoxShadow(color: scheme.primary.withValues(alpha: 0.22), blurRadius: 14, offset: const Offset(0, 6))]
                              : const [],
                        ),
                        child: ClipOval(child: picture),
                      ),
                    ),
                    PositionedDirectional(
                      top: 0,
                      end: 0,
                      child: AnimatedScale(
                        scale: selected ? 1 : 0,
                        duration: still ? Duration.zero : AppMotion.base,
                        curve: AppMotion.spring,
                        child: Container(
                          width: 26,
                          height: 26,
                          decoration: BoxDecoration(
                            color: scheme.primary,
                            shape: BoxShape.circle,
                            border: Border.all(color: fresh.card, width: 2),
                          ),
                          child: Icon(Icons.check_rounded, size: 16, color: scheme.onPrimary),
                        ),
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: AppSpace.sm),
              Text(
                option.name,
                maxLines: 2,
                textAlign: TextAlign.center,
                overflow: TextOverflow.ellipsis,
                style: theme.textTheme.labelLarge?.copyWith(
                  color: fresh.ink,
                  fontWeight: selected ? FontWeight.w800 : FontWeight.w600,
                  height: 1.2,
                ),
              ),
              if (!option.available || price != null) ...[
                const SizedBox(height: AppSpace.xxs),
                Text(
                  option.available ? price ?? '' : 'customer.store.sold_out'.tr(),
                  style: theme.textTheme.labelMedium?.copyWith(color: fresh.sub),
                ),
              ],
            ],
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
    required this.available,
    required this.busy,
    required this.onQuantity,
    required this.onAdd,
  });

  final int quantity;
  final int total;
  final String currency;
  final bool available;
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
                  key: DishBuilderKeys.add,
                  label: available
                      ? 'customer.item.add'.tr(args: [moneyLabel(context, total, currency)])
                      : 'customer.store.sold_out'.tr(),
                  icon: Icons.shopping_bag_outlined,
                  size: AppButtonSize.large,
                  expand: true,
                  isLoading: busy,
                  onPressed: available ? onAdd : null,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
