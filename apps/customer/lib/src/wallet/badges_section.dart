import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/data_providers.dart';
import '../data/models.dart';
import '../session/session_controller.dart';
import '../shared/formatters.dart';
import '../shared/soft_section.dart';
import '../storefront/feature_kit.dart';

/// The signed-in customer's badges.
final badgesProvider = FutureProvider.autoDispose<BadgeBoard>((ref) {
  ref.watch(sessionControllerProvider.select((s) => s.signedIn));
  return ref.watch(customerApiProvider).badges();
}, retry: featureRetry);

/// Stable keys for tests.
abstract final class BadgeKeys {
  static const section = ValueKey('badges.section');
  static const sheet = ValueKey('badges.sheet');
  static ValueKey<String> badge(int id) => ValueKey('badges.badge.$id');
}

/// The icons HQ can pick for a badge, by the name the API sends.
IconData badgeIcon(String name) => switch (name) {
  'workspace_premium' => Icons.workspace_premium_rounded,
  'military_tech' => Icons.military_tech_rounded,
  'star' => Icons.star_rounded,
  'favorite' => Icons.favorite_rounded,
  'local_fire_department' => Icons.local_fire_department_rounded,
  'explore' => Icons.explore_rounded,
  'nightlight' => Icons.nightlight_round,
  'restaurant' => Icons.restaurant_rounded,
  'lunch_dining' => Icons.lunch_dining_rounded,
  'local_pizza' => Icons.local_pizza_rounded,
  'ramen_dining' => Icons.ramen_dining_rounded,
  'group_add' => Icons.group_add_rounded,
  'diamond' => Icons.diamond_rounded,
  _ => Icons.emoji_events_rounded,
};

/// "Badges": a grid of medals, earned ones in gold, the rest muted with a
/// ring that fills as the customer gets closer. A tap opens the details.
/// Hidden when the company runs no badges.
class BadgesSection extends ConsumerWidget {
  const BadgesSection({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final board = ref.watch(badgesProvider).value;
    if (board == null || board.isEmpty) return const SizedBox.shrink();
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    // Earned first, then the closest to earning.
    final badges = [...board.badges]
      ..sort((a, b) {
        if (a.earned != b.earned) return a.earned ? -1 : 1;
        return b.fraction.compareTo(a.fraction);
      });

    return Padding(
      padding: const EdgeInsets.only(top: AppSpace.lg),
      child: SoftSection(
        key: BadgeKeys.section,
        title: 'customer.badges.title'.tr(),
        icon: Icons.emoji_events_rounded,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    'customer.badges.subtitle'.tr(),
                    style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
                  ),
                ),
                const SizedBox(width: AppSpace.md),
                _CountPill(earned: board.earned, total: board.badges.length),
              ],
            ),
            const SizedBox(height: AppSpace.lg),
            LayoutBuilder(
              builder: (context, constraints) {
                const gap = AppSpace.md;
                final columns = constraints.maxWidth >= 520 ? 4 : 3;
                final width = (constraints.maxWidth - gap * (columns - 1)) / columns;
                return Wrap(
                  spacing: gap,
                  runSpacing: gap,
                  children: [
                    for (final (i, badge) in badges.indexed)
                      SizedBox(
                        width: width,
                        child: _BadgeTile(
                          badge: badge,
                          index: i,
                          currency: board.currency,
                          onTap: () => _showDetails(context, badge, board.currency),
                        ),
                      ),
                  ],
                );
              },
            ),
          ],
        ),
      ),
    );
  }

  void _showDetails(BuildContext context, LoyaltyBadge badge, String currency) {
    showModalBottomSheet<void>(
      context: context,
      showDragHandle: true,
      useSafeArea: true,
      builder: (_) => _BadgeSheet(badge: badge, currency: currency),
    );
  }
}

/// Each amount is its own direction run, so "94.00 ر.ق / 1,000.00 ر.ق"
/// keeps progress first in Arabic instead of reading goal first.
String _amount(BuildContext context, LoyaltyBadge badge, int value, String currency) => badge.isMoney
    ? isolated(formatMoney(value, currency, locale: Localizations.localeOf(context).languageCode))
    : '$value';

/// "progress / goal". A money badge lays its two amounts out as their own
/// texts, so progress comes first in reading order in both languages: an
/// amount and its currency inside one Arabic sentence otherwise read goal
/// first ("1,000.00 ر.ق / 94.00 ر.ق" from the right).
class _ProgressText extends StatelessWidget {
  const _ProgressText({required this.badge, required this.currency, this.style});

  final LoyaltyBadge badge;
  final String currency;
  final TextStyle? style;

  @override
  Widget build(BuildContext context) {
    final progress = _amount(context, badge, badge.progress, currency);
    final goal = _amount(context, badge, badge.threshold, currency);
    if (!badge.isMoney) {
      return Text('customer.badges.progress'.tr(args: [progress, goal]), maxLines: 1, style: style);
    }
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Text(progress, style: style),
        Text(' / ', style: style),
        Text(goal, style: style),
      ],
    );
  }
}

class _CountPill extends StatelessWidget {
  const _CountPill({required this.earned, required this.total});

  final int earned;
  final int total;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final gold = theme.colorScheme.secondary;
    return DecoratedBox(
      decoration: BoxDecoration(color: gold.withValues(alpha: 0.2), borderRadius: AppRadius.pillAll),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: AppSpace.md, vertical: AppSpace.xs),
        child: Text(
          'customer.badges.earned_count'.tr(args: ['$earned', '$total']),
          style: theme.textTheme.labelLarge?.copyWith(fontWeight: FontWeight.w800),
        ),
      ),
    );
  }
}

/// A medal and its name. Earned: a gold disc that pops in. Not yet: a
/// muted disc inside a ring showing the progress.
class _BadgeTile extends StatelessWidget {
  const _BadgeTile({required this.badge, required this.index, required this.currency, required this.onTap});

  final LoyaltyBadge badge;
  final int index;
  final String currency;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final fresh = FreshStyle.of(context);
    final caption = badge.earned
        ? (badge.bonusPoints > 0
              ? 'customer.badges.bonus'.tr(args: ['${badge.bonusPoints}'])
              : 'customer.badges.earned'.tr())
        : 'customer.badges.progress'.tr(
            args: [
              _amount(context, badge, badge.progress, currency),
              _amount(context, badge, badge.threshold, currency),
            ],
          );

    return Semantics(
      button: true,
      label: '${badge.name}, ${badge.earned ? 'customer.badges.earned'.tr() : caption}',
      child: ExcludeSemantics(
        child: Material(
          color: fresh.tileHi,
          borderRadius: FreshStyle.cardRadius,
          clipBehavior: Clip.antiAlias,
          child: InkWell(
            key: BadgeKeys.badge(badge.id),
            onTap: onTap,
            child: Padding(
              padding: const EdgeInsets.fromLTRB(AppSpace.sm, AppSpace.lg, AppSpace.sm, AppSpace.md),
              child: Column(
                children: [
                  _Medal(badge: badge, index: index, size: 62),
                  const SizedBox(height: AppSpace.md),
                  Text(
                    badge.name,
                    textAlign: TextAlign.center,
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                    style: theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700, height: 1.2),
                  ),
                  const SizedBox(height: AppSpace.xxs),
                  FittedBox(
                    fit: BoxFit.scaleDown,
                    child: badge.earned
                        ? Text(
                            caption,
                            maxLines: 1,
                            style: theme.textTheme.labelMedium?.copyWith(
                              color: theme.colorScheme.primary,
                              fontWeight: FontWeight.w700,
                            ),
                          )
                        : _ProgressText(
                            badge: badge,
                            currency: currency,
                            style: theme.textTheme.labelMedium?.copyWith(
                              color: tokens.textMuted,
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class _Medal extends StatelessWidget {
  const _Medal({required this.badge, required this.size, this.index = 0});

  final LoyaltyBadge badge;
  final double size;
  final int index;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final gold = theme.colorScheme.secondary;
    final fresh = FreshStyle.of(context);
    final tokens = AppTokens.of(context);
    final icon = badgeIcon(badge.icon);

    if (!badge.earned) {
      return SizedBox(
        width: size,
        height: size,
        child: Stack(
          alignment: Alignment.center,
          children: [
            SizedBox.expand(
              child: CircularProgressIndicator(
                value: badge.fraction,
                strokeWidth: 3.5,
                strokeCap: StrokeCap.round,
                color: theme.colorScheme.primary,
                backgroundColor: fresh.line,
              ),
            ),
            Container(
              width: size - 14,
              height: size - 14,
              decoration: BoxDecoration(shape: BoxShape.circle, color: fresh.card),
              child: Icon(icon, size: size * 0.4, color: tokens.textMuted.withValues(alpha: 0.75)),
            ),
          ],
        ),
      );
    }

    final medal = Container(
      width: size,
      height: size,
      decoration: BoxDecoration(
        shape: BoxShape.circle,
        gradient: LinearGradient(
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
          colors: [Color.lerp(gold, Colors.white, 0.35)!, gold, Color.lerp(gold, Colors.black, 0.18)!],
        ),
        boxShadow: [BoxShadow(color: gold.withValues(alpha: 0.35), blurRadius: 14, offset: const Offset(0, 6))],
        border: Border.all(color: Colors.white.withValues(alpha: 0.7), width: 2),
      ),
      child: Icon(icon, size: size * 0.46, color: Colors.white),
    );
    if (MediaQuery.disableAnimationsOf(context)) return medal;

    return TweenAnimationBuilder<double>(
      tween: Tween(begin: 0, end: 1),
      duration: Duration(milliseconds: 420 + 60 * index),
      curve: Interval((60 * index) / (420 + 60 * index), 1, curve: Curves.easeOutBack),
      builder: (context, t, child) => Transform.scale(
        scale: 0.7 + 0.3 * t,
        child: Opacity(opacity: t.clamp(0.0, 1.0), child: child),
      ),
      child: medal,
    );
  }
}

/// The badge's details: what it is for, how far along, and its bonus.
class _BadgeSheet extends StatelessWidget {
  const _BadgeSheet({required this.badge, required this.currency});

  final LoyaltyBadge badge;
  final String currency;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final earnedAt = badge.earnedAt;
    final toGo = (badge.threshold - badge.progress).clamp(0, badge.threshold);
    final rule = 'customer.badges.rule.${badge.rule}'.tr();

    return Padding(
      key: BadgeKeys.sheet,
      padding: const EdgeInsets.fromLTRB(AppSpace.xl, 0, AppSpace.xl, AppSpace.xl),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Center(child: _Medal(badge: badge, size: 96)),
          const SizedBox(height: AppSpace.lg),
          Text(
            badge.name,
            textAlign: TextAlign.center,
            style: theme.textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w800, letterSpacing: -0.4),
          ),
          if (badge.description != null) ...[
            const SizedBox(height: AppSpace.xs),
            Text(
              badge.description!,
              textAlign: TextAlign.center,
              style: theme.textTheme.bodyLarge?.copyWith(color: tokens.textMuted),
            ),
          ],
          const SizedBox(height: AppSpace.xl),
          if (badge.earned)
            Text(
              earnedAt == null
                  ? 'customer.badges.earned'.tr()
                  : 'customer.badges.earned_on'.tr(args: [shortDate(earnedAt)]),
              textAlign: TextAlign.center,
              style: theme.textTheme.titleMedium?.copyWith(
                color: theme.colorScheme.primary,
                fontWeight: FontWeight.w700,
              ),
            )
          else ...[
            Row(
              children: [
                Expanded(
                  child: Text(
                    badge.brandName == null ? rule : '$rule · ${'customer.badges.at_brand'.tr(args: [badge.brandName!])}',
                    style: theme.textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w600),
                  ),
                ),
                _ProgressText(
                  badge: badge,
                  currency: currency,
                  style: theme.textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w800),
                ),
              ],
            ),
            const SizedBox(height: AppSpace.sm),
            ClipRRect(
              borderRadius: AppRadius.pillAll,
              child: LinearProgressIndicator(
                value: badge.fraction,
                minHeight: 8,
                color: theme.colorScheme.primary,
                backgroundColor: FreshStyle.of(context).line,
              ),
            ),
            const SizedBox(height: AppSpace.sm),
            Text(
              'customer.badges.to_go'.tr(args: [_amount(context, badge, toGo, currency)]),
              style: theme.textTheme.bodySmall?.copyWith(color: tokens.textMuted),
            ),
          ],
          if (badge.bonusPoints > 0) ...[
            const SizedBox(height: AppSpace.lg),
            Text(
              (badge.earned ? 'customer.badges.bonus_got' : 'customer.badges.bonus_line').tr(
                args: ['${badge.bonusPoints}'],
              ),
              textAlign: TextAlign.center,
              style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
            ),
          ],
          const SizedBox(height: AppSpace.xl),
          AppButton(
            label: 'customer.badges.close'.tr(),
            variant: AppButtonVariant.secondary,
            onPressed: () => Navigator.of(context).pop(),
          ),
        ],
      ),
    );
  }
}
