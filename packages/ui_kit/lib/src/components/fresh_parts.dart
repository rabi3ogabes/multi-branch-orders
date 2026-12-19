import 'dart:async';

import 'package:flutter/material.dart';

import '../motion/motion.dart';
import '../motion/odometer_text.dart';
import '../motion/sheen.dart';
import '../theme/fresh_style.dart';
import '../utils/app_haptics.dart';

/// Shrinks a little while pressed (110 ms) and springs back (340 ms), the
/// fresh look's touch response. Reduced motion keeps it still.
class Pressable extends StatefulWidget {
  const Pressable({
    super.key,
    required this.child,
    this.onTap,
    this.onLongPress,
    this.scale = 0.96,
    this.semanticLabel,
    this.haptic = true,
    this.borderRadius,
  });

  final Widget child;
  final VoidCallback? onTap;
  final VoidCallback? onLongPress;

  /// How far it shrinks: 0.96 for cards, about 0.88 for round buttons.
  final double scale;

  /// Read by screen readers; leave null when [child] already says it.
  final String? semanticLabel;
  final bool haptic;

  /// Clips the focus highlight to the child's shape.
  final BorderRadius? borderRadius;

  @override
  State<Pressable> createState() => _PressableState();
}

class _PressableState extends State<Pressable> with SingleTickerProviderStateMixin {
  late final AnimationController _c = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 110),
    reverseDuration: const Duration(milliseconds: 340),
  );
  late final Animation<double> _s = CurvedAnimation(
    parent: _c,
    curve: Curves.easeOut,
    // Springs back past its size and settles, like the kit's buttons.
    reverseCurve: Motion.settle.flipped,
  );

  // Read in didChangeDependencies: a press cancelled while the widget is
  // being removed must not look up the tree.
  bool _still = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _still = MediaQuery.maybeDisableAnimationsOf(context) ?? false;
  }

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  void _down() {
    if (!_still && widget.onTap != null) unawaited(_c.forward());
  }

  void _up() {
    if (mounted && !_still) unawaited(_c.reverse());
  }

  void _tap() {
    if (widget.haptic) unawaited(AppHaptics.tap());
    widget.onTap?.call();
  }

  @override
  Widget build(BuildContext context) {
    final enabled = widget.onTap != null || widget.onLongPress != null;
    return Semantics(
      button: enabled,
      enabled: enabled,
      label: widget.semanticLabel,
      child: FocusableActionDetector(
        enabled: enabled,
        mouseCursor: enabled ? SystemMouseCursors.click : MouseCursor.defer,
        actions: {
          ActivateIntent: CallbackAction<ActivateIntent>(onInvoke: (_) {
            if (widget.onTap != null) _tap();
            return null;
          }),
        },
        child: GestureDetector(
          behavior: HitTestBehavior.opaque,
          onTapDown: (_) => _down(),
          onTapUp: (_) => _up(),
          onTapCancel: _up,
          onTap: widget.onTap == null ? null : _tap,
          onLongPress: widget.onLongPress,
          child: AnimatedBuilder(
            animation: _s,
            builder: (context, child) => Transform.scale(scale: 1 - (1 - widget.scale) * _s.value, child: child),
            child: widget.child,
          ),
        ),
      ),
    );
  }
}

/// A round icon button: back, help, call, chat, heart, share.
class RoundIconButton extends StatelessWidget {
  const RoundIconButton({
    super.key,
    required this.icon,
    required this.tooltip,
    this.onTap,
    this.size = 44,
    this.iconSize = 22,
    this.fill,
    this.color,
    this.shadow = false,
  });

  final IconData icon;

  /// Spoken by screen readers and shown on long press.
  final String tooltip;
  final VoidCallback? onTap;
  final double size;
  final double iconSize;

  /// Defaults to the quiet tile colour; white over photos.
  final Color? fill;
  final Color? color;
  final bool shadow;

  @override
  Widget build(BuildContext context) {
    final fresh = FreshStyle.of(context);
    return Tooltip(
      message: tooltip,
      excludeFromSemantics: true,
      child: Pressable(
        onTap: onTap,
        scale: 0.88,
        semanticLabel: tooltip,
        child: Container(
          width: size,
          height: size,
          decoration: BoxDecoration(
            color: fill ?? fresh.tile,
            shape: BoxShape.circle,
            boxShadow: shadow ? fresh.cardShadow : null,
          ),
          alignment: Alignment.center,
          child: Icon(icon, size: iconSize, color: color ?? fresh.ink),
        ),
      ),
    );
  }
}

/// The round "+" on a menu row: the brand colour with a soft top light.
class PlusButton extends StatelessWidget {
  const PlusButton({super.key, required this.tooltip, this.onTap, this.size = 34, this.icon = Icons.add_rounded});

  final String tooltip;
  final VoidCallback? onTap;
  final double size;
  final IconData icon;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final top = Color.lerp(scheme.primary, Colors.white, 0.16)!;
    final bottom = Color.lerp(scheme.primary, Colors.black, 0.12)!;
    // A 44 pt target around the smaller disc.
    return Tooltip(
      message: tooltip,
      excludeFromSemantics: true,
      child: Pressable(
        onTap: onTap,
        scale: 0.86,
        semanticLabel: tooltip,
        child: SizedBox.square(
          dimension: size < 44 ? 44 : size,
          child: Center(
            child: Container(
              width: size,
              height: size,
              decoration: BoxDecoration(
                shape: BoxShape.circle,
                gradient: LinearGradient(begin: Alignment.topCenter, end: Alignment.bottomCenter, colors: [top, bottom]),
                boxShadow: [BoxShadow(color: scheme.primary.withValues(alpha: 0.32), blurRadius: 10, offset: const Offset(0, 4))],
              ),
              child: Icon(icon, size: size * 0.56, color: scheme.onPrimary),
            ),
          ),
        ),
      ),
    );
  }
}

/// A lifted card: no border, a soft shadow and 20 pt corners. Tappable when
/// [onTap] is set.
class SoftCard extends StatelessWidget {
  const SoftCard({
    super.key,
    required this.child,
    this.onTap,
    this.padding = const EdgeInsets.all(16),
    this.color,
    this.radius = FreshStyle.cardRadius,
    this.semanticLabel,
  });

  final Widget child;
  final VoidCallback? onTap;
  final EdgeInsetsGeometry padding;
  final Color? color;
  final BorderRadius radius;
  final String? semanticLabel;

  @override
  Widget build(BuildContext context) {
    final fresh = FreshStyle.of(context);
    final card = DecoratedBox(
      decoration: BoxDecoration(color: color ?? fresh.card, borderRadius: radius, boxShadow: fresh.cardShadow),
      child: ClipRRect(borderRadius: radius, child: Padding(padding: padding, child: child)),
    );
    if (onTap == null) return card;
    return Pressable(onTap: onTap, scale: 0.975, semanticLabel: semanticLabel, borderRadius: radius, child: card);
  }
}

/// "★ 4.8 (1.2k) · 25–35 min": a rating with optional details after it.
class RatingLine extends StatelessWidget {
  const RatingLine({super.key, this.rating, this.count, this.details = const [], this.style});

  final String? rating;
  final String? count;

  /// Shown after the rating, separated by middle dots.
  final List<String> details;
  final TextStyle? style;

  @override
  Widget build(BuildContext context) {
    final fresh = FreshStyle.of(context);
    final base = style ?? Theme.of(context).textTheme.bodyMedium?.copyWith(color: fresh.sub);
    final parts = <InlineSpan>[];
    if (rating != null) {
      parts
        ..add(WidgetSpan(
          alignment: PlaceholderAlignment.middle,
          child: Padding(
            padding: const EdgeInsetsDirectional.only(end: 3),
            child: Icon(Icons.star_rounded, size: (base?.fontSize ?? 14) + 3, color: fresh.star),
          ),
        ))
        ..add(TextSpan(text: rating, style: base?.copyWith(color: fresh.ink, fontWeight: FontWeight.w700)));
      if (count != null) parts.add(TextSpan(text: ' ($count)'));
    }
    for (final detail in details) {
      if (parts.isNotEmpty) parts.add(const TextSpan(text: '  ·  '));
      parts.add(TextSpan(text: detail));
    }
    return Text.rich(TextSpan(style: base, children: parts), maxLines: 1, overflow: TextOverflow.ellipsis);
  }
}

/// A section title with an optional "See all" on the far side.
class SectionHeader extends StatelessWidget {
  const SectionHeader({super.key, required this.title, this.action, this.onAction, this.subtitle});

  final String title;
  final String? subtitle;
  final String? action;
  final VoidCallback? onAction;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    return Row(
      crossAxisAlignment: CrossAxisAlignment.end,
      children: [
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Semantics(header: true, child: Text(title, style: theme.textTheme.headlineSmall)),
              if (subtitle != null) ...[
                const SizedBox(height: 2),
                Text(subtitle!, style: theme.textTheme.bodyMedium?.copyWith(color: fresh.sub)),
              ],
            ],
          ),
        ),
        if (action != null && onAction != null)
          TextButton(
            onPressed: onAction,
            style: TextButton.styleFrom(foregroundColor: theme.colorScheme.primary, visualDensity: VisualDensity.compact),
            child: Text(action!),
          ),
      ],
    );
  }
}

/// The floating pill at the bottom of the restaurant and basket: an icon
/// in a deeper circle, the label and total, and an arrow.
class FloatingTotalBar extends StatelessWidget {
  const FloatingTotalBar({
    super.key,
    required this.label,
    required this.total,
    required this.onTap,
    this.icon = Icons.shopping_bag_outlined,
    this.count,
    this.semanticLabel,
    this.bump = 0,
    this.iconTurn = 0,
    this.sheen = 0,
    this.iconKey,
  });

  final String label;

  /// Rolls like an odometer when it changes.
  final String total;
  final VoidCallback? onTap;
  final IconData icon;

  /// A small badge on the icon (items in the basket).
  final int? count;
  final String? semanticLabel;

  /// Grows the bar by this share (an item landing in the basket).
  final double bump;

  /// Rocks the basket icon by this angle, in radians.
  final double iconTurn;

  /// A light sweeping across the bar, 0..1 (see [Sheen]).
  final double sheen;

  /// On the icon's circle, for a picture to fly into.
  final Key? iconKey;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final fresh = FreshStyle.of(context);
    final on = scheme.onPrimary;
    final deep = Color.lerp(scheme.primary, Colors.black, 0.22)!;
    final textStyle = theme.textTheme.titleMedium?.copyWith(color: on);
    final bar = Pressable(
      onTap: onTap,
      scale: 0.97,
      semanticLabel: semanticLabel ?? '$label $total',
      child: Container(
        height: 56,
        padding: const EdgeInsetsDirectional.only(start: 6, end: 18),
        decoration: BoxDecoration(
          color: scheme.primary,
          borderRadius: FreshStyle.pill,
          boxShadow: [
            BoxShadow(color: scheme.primary.withValues(alpha: 0.34), blurRadius: 22, offset: const Offset(0, 10)),
            ...fresh.cardShadow,
          ],
        ),
        child: ExcludeSemantics(
          child: Row(
            children: [
              Container(
                key: iconKey,
                width: 44,
                height: 44,
                decoration: BoxDecoration(color: deep, shape: BoxShape.circle),
                alignment: Alignment.center,
                child: Badge(
                  isLabelVisible: (count ?? 0) > 0,
                  label: Text('${count ?? 0}'),
                  backgroundColor: scheme.secondary,
                  textColor: scheme.onSecondary,
                  child: Transform.rotate(
                    angle: iconTurn,
                    alignment: Alignment.bottomCenter,
                    child: Icon(icon, color: on, size: 22),
                  ),
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Row(
                  children: [
                    Flexible(
                      child: Text('$label  ·  ', style: textStyle, maxLines: 1, overflow: TextOverflow.ellipsis),
                    ),
                    OdometerText(total, style: textStyle?.copyWith(fontWeight: FontWeight.w800)),
                  ],
                ),
              ),
              // Material's forward arrow mirrors itself in right-to-left
              // text, so it points the reading way in Arabic too.
              Icon(Icons.arrow_forward_rounded, color: on),
            ],
          ),
        ),
      ),
    );
    // One shape in every frame, so a press in progress is never lost.
    return Transform.scale(
      scale: 1 + bump,
      child: Stack(
        children: [
          bar,
          if (sheen > 0 && sheen < 1)
            Positioned.fill(
              child: IgnorePointer(
                child: ClipRRect(
                  borderRadius: FreshStyle.pill,
                  child: CustomPaint(
                    painter: SheenBandPainter(
                      progress: sheen,
                      rtl: Directionality.of(context) == TextDirection.rtl,
                    ),
                  ),
                ),
              ),
            ),
        ],
      ),
    );
  }
}

/// A category tile: a picture or icon on a quiet square, the name under it.
/// The selected tile floods with the brand colour.
class CategoryTile extends StatelessWidget {
  const CategoryTile({super.key, required this.label, required this.child, this.selected = false, this.onTap, this.size = 66});

  final String label;

  /// An image or icon, drawn inside the tile.
  final Widget child;
  final bool selected;
  final VoidCallback? onTap;
  final double size;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final scheme = theme.colorScheme;
    return Pressable(
      onTap: onTap,
      scale: 0.92,
      semanticLabel: label,
      child: Semantics(
        selected: selected,
        child: ExcludeSemantics(
          child: SizedBox(
            width: size + 8,
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                AnimatedContainer(
                  duration: const Duration(milliseconds: 240),
                  curve: Curves.easeOutCubic,
                  width: size,
                  height: size,
                  decoration: BoxDecoration(
                    color: selected ? scheme.primary : fresh.tile,
                    borderRadius: const BorderRadius.all(Radius.circular(20)),
                    boxShadow: selected
                        ? [BoxShadow(color: scheme.primary.withValues(alpha: 0.3), blurRadius: 14, offset: const Offset(0, 6))]
                        : null,
                  ),
                  alignment: Alignment.center,
                  child: IconTheme.merge(
                    data: IconThemeData(color: selected ? scheme.onPrimary : fresh.ink, size: size * 0.42),
                    child: child,
                  ),
                ),
                const SizedBox(height: 8),
                Text(
                  label,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  textAlign: TextAlign.center,
                  style: theme.textTheme.labelMedium?.copyWith(
                    color: selected ? scheme.primary : fresh.ink,
                    fontWeight: selected ? FontWeight.w700 : FontWeight.w500,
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
