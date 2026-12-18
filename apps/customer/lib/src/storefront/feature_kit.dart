/// Small building blocks shared by the customer feature screens (food
/// court, storefront, checkout, tracking, orders, wallet): layout width,
/// money labels, the brand mark, cards, steppers and summary rows.
library;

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

/// A raised surface with an optional title row: the section container of
/// checkout, tracking and the wallet.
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
    final tokens = AppTokens.of(context);
    final heading = title;
    return DecoratedBox(
      decoration: BoxDecoration(
        color: tokens.surfaceRaised,
        borderRadius: AppRadius.lgAll,
        border: Border.all(color: tokens.border.withValues(alpha: 0.7)),
        boxShadow: AppShadows.sm,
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

/// − n + with 48 px targets. [min] 0 lets the minus remove the line.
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
    final tokens = AppTokens.of(context);
    final size = compact ? 40.0 : AppTouch.min;
    Widget button(IconData icon, String tooltip, VoidCallback? onTap) => SizedBox.square(
      dimension: size,
      child: IconButton(
        tooltip: tooltip,
        onPressed: onTap,
        padding: EdgeInsets.zero,
        iconSize: compact ? 18 : 22,
        icon: Icon(icon),
      ),
    );
    return DecoratedBox(
      decoration: BoxDecoration(
        color: tokens.surfaceSunken,
        borderRadius: AppRadius.pillAll,
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          button(
            value <= 1 && min == 0 ? Icons.delete_outline_rounded : Icons.remove_rounded,
            'customer.common.decrease'.tr(),
            value > min ? () => onChanged(value - 1) : null,
          ),
          ConstrainedBox(
            constraints: const BoxConstraints(minWidth: 28),
            child: Text(
              '$value',
              textAlign: TextAlign.center,
              style: theme.textTheme.titleMedium?.copyWith(fontFeatures: AppTypography.tabular),
            ),
          ),
          button(
            Icons.add_rounded,
            'customer.common.increase'.tr(),
            value < max ? () => onChanged(value + 1) : null,
          ),
        ],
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
  });

  final String label;
  final int amount;
  final String currency;
  final bool emphasis;
  final bool negative;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final style = emphasis ? theme.textTheme.titleLarge : theme.textTheme.bodyLarge;
    final color = negative ? AppTokens.of(context).success : null;
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: AppSpace.xs),
      child: Row(
        children: [
          Expanded(child: Text(label, style: style?.copyWith(color: color))),
          if (negative) Text('−', style: style?.copyWith(color: color)),
          MoneyText(amount, currency: currency, style: style?.copyWith(color: color)),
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
    final trimmed = name.trim();
    final letter = trimmed.isEmpty ? '' : String.fromCharCode(trimmed.runes.first).toUpperCase();
    return ExcludeSemantics(
      child: DecoratedBox(
        decoration: BoxDecoration(
          gradient: LinearGradient(
            begin: AlignmentDirectional.topStart,
            end: AlignmentDirectional.bottomEnd,
            colors: [primary.withValues(alpha: 0.16), primary.withValues(alpha: 0.05)],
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
