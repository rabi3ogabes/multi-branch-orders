/// Small building blocks shared by the customer feature screens (food
/// court, storefront, checkout, tracking, orders, wallet): layout width,
/// money labels, the brand mark, cards, steppers and summary rows.
library;

import 'dart:async';
import 'dart:math' as math;

import 'package:core/core.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:ui_kit/ui_kit.dart';

import '../shared/formatters.dart';

/// Retry policy for the feature screens' data: a dropped connection or a
/// timeout retries three times (0.4 s, 0.8 s, 1.6 s); an answer from the
/// server (not found, validation…) shows at once instead of spinning.
Duration? featureRetry(int retryCount, Object error) {
  if (retryCount >= 3) return null;
  if (error is NetworkFailure || error is TimeoutFailure) {
    return Duration(milliseconds: 400 * (1 << retryCount));
  }
  return null;
}

/// A key that locates a widget for scrolling it into view.
typedef AnchorKey = GlobalKey<State<StatefulWidget>>;

/// From this width on, screens use two columns and the cart opens at the side.
const double kWideBreakpoint = 900;

bool isWideLayout(BuildContext context) => MediaQuery.sizeOf(context).width >= kWideBreakpoint;

/// `SAR 64.00` in the UI language (digits stay Western).
String moneyLabel(BuildContext context, int amountMinor, String currency) => formatMoney(
  amountMinor,
  currency,
  locale: Localizations.maybeLocaleOf(context)?.languageCode ?? 'en',
);

/// Goes back when there is somewhere to go, otherwise to [fallback].
void goBackOr(BuildContext context, String fallback) {
  if (context.canPop()) {
    context.pop();
  } else {
    context.go(fallback);
  }
}

/// The brand's logo in a soft rounded square, or its initials on the brand
/// colour when there is no logo (or it fails to load).
class BrandMark extends StatelessWidget {
  const BrandMark({super.key, required this.name, this.logoUrl, this.color, this.size = 48});

  final String name;
  final String? logoUrl;
  final Color? color;
  final double size;

  String get _initials {
    final words = name.trim().split(RegExp(r'\s+')).where((w) => w.isNotEmpty).toList();
    if (words.isEmpty) return '•';
    final first = String.fromCharCode(words.first.runes.first);
    if (words.length == 1) return first.toUpperCase();
    return (first + String.fromCharCode(words[1].runes.first)).toUpperCase();
  }

  @override
  Widget build(BuildContext context) {
    final background = color ?? Theme.of(context).colorScheme.primary;
    final fallback = ColoredBox(
      color: background,
      child: Center(
        child: Text(
          _initials,
          maxLines: 1,
          style: TextStyle(
            color: AppTheme.onColor(background),
            fontWeight: FontWeight.w700,
            fontSize: size * 0.36,
            height: 1,
          ),
        ),
      ),
    );
    final url = logoUrl;
    return ExcludeSemantics(
      child: ClipRRect(
        borderRadius: BorderRadius.circular(size * 0.28),
        child: SizedBox.square(
          dimension: size,
          child: url == null
              ? fallback
              : Image.network(
                  url,
                  fit: BoxFit.cover,
                  errorBuilder: (_, _, _) => fallback,
                ),
        ),
      ),
    );
  }
}

/// A network photo (a restaurant's cover) laid over whatever sits beneath
/// it, which is only ever a placeholder. It fades in once its first frame is
/// decoded, keeps that frame across rebuilds, and retries a failed load
/// twice (dropping the failed copy from the image cache first), so one lost
/// request never leaves the placeholder showing for good.
class CoverImage extends StatefulWidget {
  const CoverImage({super.key, required this.url, this.fit = BoxFit.cover, this.fallback});

  final String url;
  final BoxFit fit;

  /// Shown once every attempt has failed; nothing (the placeholder shows
  /// through) when null.
  final Widget? fallback;

  @override
  State<CoverImage> createState() => _CoverImageState();
}

class _CoverImageState extends State<CoverImage> {
  static const int _maxRetries = 2;

  int _attempt = 0;
  Timer? _retry;

  @override
  void didUpdateWidget(CoverImage oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.url != widget.url) {
      _retry?.cancel();
      _attempt = 0;
    }
  }

  @override
  void dispose() {
    _retry?.cancel();
    super.dispose();
  }

  void _scheduleRetry() {
    if (_attempt >= _maxRetries || (_retry?.isActive ?? false)) return;
    _retry = Timer(Duration(milliseconds: 700 * (_attempt + 1)), () {
      if (!mounted) return;
      unawaited(NetworkImage(widget.url).evict());
      setState(() => _attempt++);
    });
  }

  @override
  Widget build(BuildContext context) {
    final still = MediaQuery.disableAnimationsOf(context);
    return Image.network(
      widget.url,
      // A new attempt is a new image element, so it loads afresh.
      key: ValueKey('${widget.url}#$_attempt'),
      fit: widget.fit,
      gaplessPlayback: true,
      filterQuality: FilterQuality.medium,
      frameBuilder: (context, child, frame, wasSynchronouslyLoaded) {
        if (wasSynchronouslyLoaded) return child;
        return AnimatedOpacity(
          opacity: frame == null ? 0 : 1,
          duration: still ? Duration.zero : const Duration(milliseconds: 280),
          curve: Curves.easeOut,
          child: child,
        );
      },
      errorBuilder: (context, error, stackTrace) {
        _scheduleRetry();
        return widget.fallback ?? const SizedBox.shrink();
      },
    );
  }
}

/// A lifted surface with an optional title row: the section container of
/// checkout, tracking and the wallet. No border, a soft shadow and 20 pt
/// corners, like every card in the fresh look.
class FeatureCard extends StatelessWidget {
  const FeatureCard({
    super.key,
    required this.child,
    this.title,
    this.icon,
    this.trailing,
    this.padding = const EdgeInsets.all(AppSpace.xl),
  });

  final Widget child;
  final String? title;
  final IconData? icon;
  final Widget? trailing;
  final EdgeInsetsGeometry padding;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final heading = title;
    return DecoratedBox(
      decoration: BoxDecoration(
        color: fresh.card,
        borderRadius: FreshStyle.cardRadius,
        boxShadow: fresh.cardShadow,
      ),
      child: Padding(
        padding: padding,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          mainAxisSize: MainAxisSize.min,
          children: [
            if (heading != null) ...[
              Row(
                children: [
                  if (icon != null) ...[
                    Icon(icon, size: 20, color: theme.colorScheme.primary),
                    const SizedBox(width: AppSpace.sm),
                  ],
                  Expanded(child: Text(heading, style: theme.textTheme.titleMedium)),
                  ?trailing,
                ],
              ),
              const SizedBox(height: AppSpace.lg),
            ],
            child,
          ],
        ),
      ),
    );
  }
}

/// − n + as two round buttons with the count between them: a quiet minus
/// and a brand-colour plus, each a 44 pt target. [min] 0 lets the minus
/// remove the line (it turns into a bin at 1).
class QtyStepper extends StatelessWidget {
  const QtyStepper({
    super.key,
    required this.value,
    required this.onChanged,
    this.min = 1,
    this.max = 50,
    this.compact = false,
  });

  final int value;
  final ValueChanged<int> onChanged;
  final int min;
  final int max;
  final bool compact;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final disc = compact ? 32.0 : 40.0;
    final still = MediaQuery.disableAnimationsOf(context);
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        _StepButton(
          icon: value <= 1 && min == 0 ? Icons.delete_outline_rounded : Icons.remove_rounded,
          tooltip: 'customer.common.decrease'.tr(),
          disc: disc,
          onTap: value > min ? () => onChanged(value - 1) : null,
        ),
        ConstrainedBox(
          constraints: BoxConstraints(minWidth: compact ? 22 : 30),
          child: AnimatedSwitcher(
            duration: still ? Duration.zero : AppMotion.fast,
            transitionBuilder: (child, animation) => FadeTransition(
              opacity: animation,
              child: ScaleTransition(scale: Tween(begin: 0.6, end: 1.0).animate(animation), child: child),
            ),
            child: Text(
              '$value',
              key: ValueKey(value),
              textAlign: TextAlign.center,
              style: (compact ? theme.textTheme.titleSmall : theme.textTheme.titleMedium)?.copyWith(
                fontWeight: FontWeight.w800,
                fontFeatures: AppTypography.tabular,
              ),
            ),
          ),
        ),
        _StepButton(
          icon: Icons.add_rounded,
          tooltip: 'customer.common.increase'.tr(),
          disc: disc,
          filled: true,
          onTap: value < max ? () => onChanged(value + 1) : null,
        ),
      ],
    );
  }
}

/// One of the stepper's round buttons: a [disc] inside a 44 pt target.
class _StepButton extends StatelessWidget {
  const _StepButton({
    required this.icon,
    required this.tooltip,
    required this.disc,
    required this.onTap,
    this.filled = false,
  });

  final IconData icon;
  final String tooltip;
  final double disc;
  final VoidCallback? onTap;
  final bool filled;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final fresh = FreshStyle.of(context);
    final enabled = onTap != null;
    final fill = filled ? scheme.primary : fresh.tile;
    final ink = filled ? scheme.onPrimary : fresh.ink;
    return Tooltip(
      message: tooltip,
      excludeFromSemantics: true,
      child: Pressable(
        onTap: onTap,
        scale: 0.86,
        semanticLabel: tooltip,
        child: SizedBox.square(
          dimension: math.max(44, disc),
          child: Center(
            child: AnimatedOpacity(
              duration: AppMotion.fast,
              opacity: enabled ? 1 : 0.4,
              child: Container(
                width: disc,
                height: disc,
                decoration: BoxDecoration(
                  color: fill,
                  shape: BoxShape.circle,
                  boxShadow: filled && enabled
                      ? [BoxShadow(color: scheme.primary.withValues(alpha: 0.28), blurRadius: 8, offset: const Offset(0, 3))]
                      : null,
                ),
                child: Icon(icon, size: disc * 0.56, color: ink),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// A thin label/value row of a money summary.
class SummaryRow extends StatelessWidget {
  const SummaryRow({
    super.key,
    required this.label,
    required this.amount,
    required this.currency,
    this.emphasis = false,
    this.negative = false,
    this.animate = false,
  });

  final String label;
  final int amount;
  final String currency;
  final bool emphasis;
  final bool negative;

  /// Cross-fades the amount when it changes (the basket total).
  final bool animate;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final style = emphasis ? theme.textTheme.titleLarge : theme.textTheme.bodyLarge;
    final color = negative ? AppTokens.of(context).success : null;
    final money = MoneyText(
      amount,
      key: ValueKey(amount),
      currency: currency,
      style: style?.copyWith(color: color, fontWeight: emphasis ? FontWeight.w800 : null),
    );
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: AppSpace.xs),
      child: Row(
        children: [
          Expanded(child: Text(label, style: style?.copyWith(color: color))),
          if (negative) Text('−', style: style?.copyWith(color: color)),
          if (animate) AmountSwitcher(child: money) else money,
        ],
      ),
    );
  }
}

/// A dish's photo, or, when it has none (or it fails to load), the dish's
/// first letter, large and quiet, on a soft wash of the brand's colour, so
/// rows with and without photos line up. Fills the space it is given.
class DishImage extends StatelessWidget {
  const DishImage({super.key, required this.name, this.url});

  final String name;
  final String? url;

  @override
  Widget build(BuildContext context) {
    final src = url;
    if (src == null) return _DishMonogram(name: name);
    return Image.network(
      src,
      fit: BoxFit.cover,
      errorBuilder: (_, _, _) => _DishMonogram(name: name),
    );
  }
}

class _DishMonogram extends StatelessWidget {
  const _DishMonogram({required this.name});

  final String name;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final primary = theme.colorScheme.primary;
    final fresh = FreshStyle.of(context);
    final trimmed = name.trim();
    final letter = trimmed.isEmpty ? '' : String.fromCharCode(trimmed.runes.first).toUpperCase();
    return ExcludeSemantics(
      child: DecoratedBox(
        decoration: BoxDecoration(
          gradient: LinearGradient(
            begin: AlignmentDirectional.topStart,
            end: AlignmentDirectional.bottomEnd,
            colors: [Color.alphaBlend(primary.withValues(alpha: 0.08), fresh.tile), fresh.tileHi],
          ),
        ),
        child: Center(
          child: FittedBox(
            child: Padding(
              padding: const EdgeInsets.all(AppSpace.sm),
              child: Text(
                letter,
                style: theme.textTheme.displaySmall?.copyWith(
                  color: primary.withValues(alpha: 0.55),
                  fontWeight: FontWeight.w800,
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// Cross-fades and lifts a changing amount (a basket total) so the eye
/// catches the change. Give [child] a key that changes with the amount.
class AmountSwitcher extends StatelessWidget {
  const AmountSwitcher({super.key, required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) {
    final still = MediaQuery.disableAnimationsOf(context);
    return AnimatedSwitcher(
      duration: still ? Duration.zero : AppMotion.base,
      switchInCurve: AppMotion.standard,
      switchOutCurve: AppMotion.exit,
      layoutBuilder: (current, previous) => Stack(
        alignment: AlignmentDirectional.centerEnd,
        children: [...previous, ?current],
      ),
      transitionBuilder: (child, animation) => FadeTransition(
        opacity: animation,
        child: SlideTransition(
          position: Tween(begin: const Offset(0, 0.35), end: Offset.zero).animate(animation),
          child: child,
        ),
      ),
      child: child,
    );
  }
}

/// Fades [child] in and lifts it a little on first build, [index] beats
/// after the first, so a run of cards arrives one after another. Reduced
/// motion shows it at once. Runs on its own controller, so no timer is left
/// behind when the screen closes early.
class StaggerIn extends StatefulWidget {
  const StaggerIn({super.key, required this.child, this.index = 0, this.offset = 18});

  final Widget child;

  /// Position in the run; beats after the sixth all start together.
  final int index;

  /// How far below its place it starts, in points.
  final double offset;

  @override
  State<StaggerIn> createState() => _StaggerInState();
}

class _StaggerInState extends State<StaggerIn> with SingleTickerProviderStateMixin {
  static const int _beatMs = 60;
  static const int _runMs = 380;
  static const int _maxBeats = 6;

  late final int _delayMs = math.min(math.max(widget.index, 0), _maxBeats) * _beatMs;
  late final AnimationController _controller = AnimationController(
    vsync: this,
    duration: Duration(milliseconds: _delayMs + _runMs),
  );
  late final Animation<double> _t = CurvedAnimation(
    parent: _controller,
    curve: Interval(_delayMs / (_delayMs + _runMs), 1, curve: Curves.easeOutCubic),
  );

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_controller.status != AnimationStatus.dismissed) return;
    if (MediaQuery.maybeDisableAnimationsOf(context) ?? false) {
      _controller.value = 1;
    } else {
      unawaited(_controller.forward());
    }
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return FadeTransition(
      opacity: _t,
      child: AnimatedBuilder(
        animation: _t,
        builder: (context, child) =>
            Transform.translate(offset: Offset(0, widget.offset * (1 - _t.value)), child: child),
        child: widget.child,
      ),
    );
  }
}

/// A search field as a lifted white pill (home and menu search). Shows a
/// clear button while [controller] has text; the caller rebuilds on change.
class FreshSearchField extends StatelessWidget {
  const FreshSearchField({
    super.key,
    required this.controller,
    required this.hint,
    required this.clearTooltip,
    required this.onChanged,
    required this.onClear,
    this.fieldKey,
    this.dense = false,
    this.iconTurn = 0,
    this.iconScale = 1,
  });

  final TextEditingController controller;
  final String hint;
  final String clearTooltip;
  final ValueChanged<String> onChanged;
  final VoidCallback onClear;

  /// The key on the text field itself (tests type into it).
  final Key? fieldKey;

  /// 44 pt tall instead of 52.
  final bool dense;

  /// The search icon's turn (radians) and size, for the home's launch.
  final double iconTurn;
  final double iconScale;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final fresh = FreshStyle.of(context);
    const none = OutlineInputBorder(borderRadius: FreshStyle.pill, borderSide: BorderSide.none);
    return DecoratedBox(
      decoration: BoxDecoration(borderRadius: FreshStyle.pill, boxShadow: fresh.cardShadow),
      child: TextField(
        key: fieldKey,
        controller: controller,
        onChanged: onChanged,
        textInputAction: TextInputAction.search,
        decoration: InputDecoration(
          isDense: dense,
          filled: true,
          fillColor: fresh.field,
          hintText: hint,
          contentPadding: EdgeInsets.symmetric(horizontal: AppSpace.lg, vertical: dense ? 12 : 16),
          prefixIcon: Transform.rotate(
            angle: iconTurn,
            child: Transform.scale(scale: iconScale, child: Icon(Icons.search_rounded, color: fresh.ink)),
          ),
          suffixIcon: controller.text.isEmpty
              ? null
              : IconButton(tooltip: clearTooltip, onPressed: onClear, icon: const Icon(Icons.close_rounded)),
          border: none,
          enabledBorder: none,
          focusedBorder: OutlineInputBorder(
            borderRadius: FreshStyle.pill,
            borderSide: BorderSide(color: scheme.primary, width: 1.6),
          ),
        ),
      ),
    );
  }
}

/// A pill chip: white with a hairline at rest, the brand colour with a soft
/// glow when selected. A 44 pt target around a 40 pt pill.
class FreshPill extends StatelessWidget {
  const FreshPill({
    super.key,
    required this.child,
    required this.selected,
    required this.onTap,
    this.icon,
    this.iconColor,
    this.trailingIcon,
  });

  /// Usually a [Text]; styled here.
  final Widget child;
  final bool selected;
  final VoidCallback onTap;
  final IconData? icon;

  /// The leading icon's colour at rest (selected pills use the on-brand
  /// colour).
  final Color? iconColor;
  final IconData? trailingIcon;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final fresh = FreshStyle.of(context);
    final fg = selected ? scheme.onPrimary : fresh.ink;
    final icon = this.icon;
    final trailingIcon = this.trailingIcon;
    return Semantics(
      selected: selected,
      child: Pressable(
        onTap: onTap,
        scale: 0.94,
        child: SizedBox(
          height: 44,
          child: Center(
            child: AnimatedContainer(
              duration: AppMotion.fast,
              curve: AppMotion.standard,
              height: 40,
              padding: EdgeInsetsDirectional.only(
                start: icon == null ? AppSpace.lg : AppSpace.md,
                end: trailingIcon == null ? AppSpace.lg : AppSpace.sm,
              ),
              decoration: BoxDecoration(
                color: selected ? scheme.primary : fresh.card,
                borderRadius: FreshStyle.pill,
                border: Border.all(color: selected ? scheme.primary : fresh.line, width: 1.1),
                boxShadow: selected
                    ? [BoxShadow(color: scheme.primary.withValues(alpha: 0.28), blurRadius: 10, offset: const Offset(0, 3))]
                    : null,
              ),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  if (icon != null) ...[
                    Icon(icon, size: 18, color: selected ? fg : (iconColor ?? scheme.primary)),
                    const SizedBox(width: AppSpace.xs),
                  ],
                  DefaultTextStyle.merge(
                    style: theme.textTheme.labelLarge?.copyWith(
                      color: fg,
                      fontWeight: selected ? FontWeight.w700 : FontWeight.w600,
                    ),
                    maxLines: 1,
                    child: child,
                  ),
                  if (trailingIcon != null) ...[
                    const SizedBox(width: AppSpace.xxs),
                    Icon(trailingIcon, size: 18, color: fg),
                  ],
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}
