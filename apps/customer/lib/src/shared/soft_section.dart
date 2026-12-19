import 'package:flutter/material.dart';
import 'package:ui_kit/ui_kit.dart';

/// A round disc with an icon on a soft wash of its colour: the leading mark
/// of fresh section headers, settings rows and ledger lines.
class SoftIconDisc extends StatelessWidget {
  const SoftIconDisc({super.key, required this.icon, this.size = 40, this.color, this.background});

  final IconData icon;
  final double size;

  /// The icon colour; the brand colour when null.
  final Color? color;

  /// The disc's fill; a soft wash of [color] when null.
  final Color? background;

  @override
  Widget build(BuildContext context) {
    final tint = color ?? Theme.of(context).colorScheme.primary;
    return Container(
      width: size,
      height: size,
      alignment: Alignment.center,
      decoration: BoxDecoration(
        color: background ?? tint.withValues(alpha: 0.1),
        shape: BoxShape.circle,
      ),
      child: Icon(icon, size: size * 0.5, color: tint),
    );
  }
}

/// A section of a fresh screen: a [SoftCard] with a round icon, a title,
/// an optional line under it and the section's content.
class SoftSection extends StatelessWidget {
  const SoftSection({
    super.key,
    required this.child,
    this.title,
    this.subtitle,
    this.icon,
    this.trailing,
    this.padding = const EdgeInsets.all(AppSpace.lg),
  });

  final Widget child;
  final String? title;
  final String? subtitle;
  final IconData? icon;
  final Widget? trailing;
  final EdgeInsetsGeometry padding;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final heading = title;
    final icon = this.icon;
    final subtitle = this.subtitle;
    return SoftCard(
      padding: padding,
      // Ink from list tiles and buttons inside paints on the card.
      child: Material(
        type: MaterialType.transparency,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          mainAxisSize: MainAxisSize.min,
          children: [
            if (heading != null) ...[
              Row(
                children: [
                  if (icon != null) ...[
                    SoftIconDisc(icon: icon, size: 36),
                    const SizedBox(width: AppSpace.md),
                  ],
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Semantics(
                          header: true,
                          child: Text(
                            heading,
                            style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700),
                          ),
                        ),
                        if (subtitle != null)
                          Text(subtitle, style: theme.textTheme.bodySmall?.copyWith(color: fresh.sub)),
                      ],
                    ),
                  ),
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

/// A grouped list in a [SoftCard]: rows split by hairlines that start after
/// the leading disc.
class SoftGroup extends StatelessWidget {
  const SoftGroup({super.key, required this.children});

  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    final fresh = FreshStyle.of(context);
    return SoftCard(
      padding: EdgeInsets.zero,
      child: Material(
        type: MaterialType.transparency,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          mainAxisSize: MainAxisSize.min,
          children: [
            for (final (index, child) in children.indexed) ...[
              if (index > 0) Divider(height: 1, thickness: 1, indent: 72, color: fresh.line),
              child,
            ],
          ],
        ),
      ),
    );
  }
}

/// A settings row: a round leading icon, a title, an optional line under
/// it and a chevron when it opens something.
class SoftTile extends StatelessWidget {
  const SoftTile({
    super.key,
    required this.icon,
    required this.title,
    this.subtitle,
    this.trailing,
    this.onTap,
    this.iconColor,
  });

  final IconData icon;
  final String title;
  final String? subtitle;
  final Widget? trailing;
  final VoidCallback? onTap;

  /// The disc's colour; the brand colour when null.
  final Color? iconColor;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final subtitle = this.subtitle;
    return ListTile(
      minTileHeight: 64,
      contentPadding: const EdgeInsetsDirectional.only(start: AppSpace.lg, end: AppSpace.md),
      leading: SoftIconDisc(icon: icon, color: iconColor),
      title: Text(title, style: theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w600)),
      subtitle: subtitle == null
          ? null
          : Text(subtitle, style: theme.textTheme.bodySmall?.copyWith(color: fresh.sub)),
      trailing: trailing ?? (onTap == null ? null : Icon(Icons.chevron_right_rounded, color: fresh.sub)),
      onTap: onTap,
    );
  }
}
