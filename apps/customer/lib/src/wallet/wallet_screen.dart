import 'dart:async';

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/data_providers.dart';
import '../data/models.dart';
import '../session/otp_sheet.dart';
import '../session/session_controller.dart';
import '../shared/app_refresh.dart';
import '../shared/brand_theme.dart';
import '../shared/failure_text.dart';
import '../shared/formatters.dart';
import '../shared/ltr.dart';
import '../shared/soft_section.dart';
import '../shared/web_bridge.dart';
import '../storefront/feature_kit.dart';
import 'badges_section.dart';
import 'rewards_section.dart';
import 'stamps_section.dart';
import 'vouchers_section.dart';

/// C8 for the signed-in customer.
/// Reloads when the customer signs in or out.
final loyaltyProvider = FutureProvider.autoDispose<Loyalty>((ref) {
  ref.watch(sessionControllerProvider.select((s) => s.signedIn));
  return ref.watch(customerApiProvider).loyalty();
}, retry: featureRetry);

/// Stable keys for tests.
abstract final class WalletKeys {
  static const balance = ValueKey('wallet.balance');
  static const copy = ValueKey('wallet.copy');
  static const share = ValueKey('wallet.share');
  static const signIn = ValueKey('wallet.sign_in');
  static const tier = ValueKey('wallet.tier');
  static const tierProgress = ValueKey('wallet.tier.progress');
  static const expiring = ValueKey('wallet.expiring');
}

/// `/wallet`: points and what they're worth, points about to expire, the
/// loyalty tier with its perks and the way to the next one, the referral
/// code with copy and share, how referrals pay out, and the latest ledger
/// entries. Tier and expiry show only when the server sends them.
class WalletScreen extends ConsumerWidget {
  const WalletScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final signedIn = ref.watch(sessionControllerProvider.select((s) => s.signedIn));
    if (!signedIn) {
      return Scaffold(
        body: Center(
          child: EmptyState(
            key: WalletKeys.signIn,
            icon: Icons.account_balance_wallet_rounded,
            title: 'customer.wallet.signed_out_title'.tr(),
            message: 'customer.wallet.signed_out_body'.tr(),
            actionLabel: 'customer.common.sign_in'.tr(),
            onAction: () => unawaited(showOtpSheet(context)),
          ),
        ),
      );
    }

    // A badge given on this visit adds its bonus: show the new balance.
    ref.listen(badgesProvider, (_, next) {
      if ((next.value?.awardedNow ?? 0) > 0) ref.invalidate(loyaltyProvider);
    });
    final loyalty = ref.watch(loyaltyProvider);
    return Scaffold(
      body: AppRefresh(
        onRefresh: () async {
          ref
            ..invalidate(loyaltyProvider)
            ..invalidate(rewardsProvider)
            ..invalidate(stampsProvider)
            ..invalidate(badgesProvider)
            ..invalidate(myCouponsProvider);
          await ref.read(loyaltyProvider.future);
        },
        child: switch (loyalty) {
          AsyncData(:final value) => _WalletBody(
            loyalty: value,
            onRewardClaimed: () => ref.invalidate(loyaltyProvider),
          ),
          AsyncError(:final error) => ListView(
            children: [
              const SizedBox(height: AppSpace.huge),
              ErrorState(
                title: 'customer.wallet.error'.tr(),
                message: failureText(error),
                retryLabel: 'actions.retry'.tr(),
                onRetry: () => ref.invalidate(loyaltyProvider),
              ),
            ],
          ),
          _ => const _WalletSkeleton(),
        },
      ),
    );
  }
}

class _WalletBody extends StatelessWidget {
  const _WalletBody({required this.loyalty, required this.onRewardClaimed});

  final Loyalty loyalty;
  final VoidCallback onRewardClaimed;

  @override
  Widget build(BuildContext context) {
    final wide = isWideLayout(context);
    final tier = loyalty.tier;
    final expiring = loyalty.expiring;
    final summary = [
      _BalanceHero(loyalty: loyalty),
      if (expiring != null) ...[
        const SizedBox(height: AppSpace.md),
        ExpiringPointsNotice(expiring: expiring),
      ],
      if (tier != null) ...[
        const SizedBox(height: AppSpace.lg),
        LoyaltyTierCard(tier: tier),
      ],
      VouchersSection(currency: loyalty.currency),
      RewardsSection(onClaimed: onRewardClaimed),
      const StampsSection(),
      const BadgesSection(),
      const SizedBox(height: AppSpace.lg),
      _ReferralCard(loyalty: loyalty),
    ];
    final ledger = _LedgerCard(loyalty: loyalty);

    return ListView(
      padding: const EdgeInsets.only(top: AppSpace.lg, bottom: AppSpace.xxxl),
      children: [
        ContentFrame(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Semantics(
                header: true,
                child: Text(
                  'customer.wallet.title'.tr(),
                  style: Theme.of(context).textTheme.headlineLarge?.copyWith(
                    fontWeight: FontWeight.w800,
                    letterSpacing: -0.8,
                  ),
                ),
              ),
              const SizedBox(height: AppSpace.xl),
              if (wide)
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Expanded(
                      flex: 5,
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: summary,
                      ),
                    ),
                    const SizedBox(width: AppSpace.xl),
                    Expanded(flex: 6, child: ledger),
                  ],
                )
              else ...[
                ...summary,
                const SizedBox(height: AppSpace.lg),
                ledger,
              ],
            ],
          ),
        ),
      ],
    );
  }
}

/// The balance on a deep brand-colour card, the points in gold.
class _BalanceHero extends StatelessWidget {
  const _BalanceHero({required this.loyalty});

  final Loyalty loyalty;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final primary = scheme.primary;
    final gold = scheme.secondary;
    final deep = Color.lerp(primary, Colors.black, 0.45) ?? primary;
    final rich = Color.lerp(primary, Colors.black, 0.12) ?? primary;
    final onColor = AppTheme.onColor(deep);
    final still = MediaQuery.disableAnimationsOf(context);
    return Container(
      clipBehavior: Clip.antiAlias,
      decoration: BoxDecoration(
        borderRadius: const BorderRadius.all(Radius.circular(28)),
        gradient: LinearGradient(
          begin: AlignmentDirectional.topStart,
          end: AlignmentDirectional.bottomEnd,
          colors: [rich, deep],
        ),
        boxShadow: [
          BoxShadow(color: primary.withValues(alpha: 0.32), blurRadius: 28, offset: const Offset(0, 14)),
        ],
      ),
      child: Stack(
        children: [
          // Two soft rings of gold light in the corner.
          PositionedDirectional(
            top: -60,
            end: -40,
            child: _Glow(size: 200, color: gold.withValues(alpha: 0.16)),
          ),
          PositionedDirectional(
            bottom: -80,
            start: -50,
            child: _Glow(size: 180, color: onColor.withValues(alpha: 0.06)),
          ),
          Padding(
            padding: const EdgeInsets.all(AppSpace.xl),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    Container(
                      width: 36,
                      height: 36,
                      alignment: Alignment.center,
                      decoration: BoxDecoration(
                        color: gold.withValues(alpha: 0.2),
                        shape: BoxShape.circle,
                      ),
                      child: Icon(Icons.auto_awesome_rounded, size: 18, color: gold),
                    ),
                    const SizedBox(width: AppSpace.sm),
                    Flexible(
                      child: Text(
                        'customer.wallet.balance_label'.tr(),
                        style: theme.textTheme.titleSmall?.copyWith(
                          color: onColor.withValues(alpha: 0.85),
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: AppSpace.lg),
                Wrap(
                  crossAxisAlignment: WrapCrossAlignment.end,
                  spacing: AppSpace.sm,
                  children: [
                    TweenAnimationBuilder<double>(
                      tween: Tween<double>(
                        begin: still ? loyalty.balance.toDouble() : 0.0,
                        end: loyalty.balance.toDouble(),
                      ),
                      duration: AppMotion.emphasis,
                      curve: AppMotion.standard,
                      builder: (context, value, _) => Text(
                        formatCount(value.round()),
                        key: WalletKeys.balance,
                        style: theme.textTheme.displayMedium?.copyWith(
                          color: gold,
                          fontWeight: FontWeight.w800,
                          letterSpacing: -1.5,
                          height: 1,
                          fontFeatures: AppTypography.tabular,
                        ),
                      ),
                    ),
                    Padding(
                      padding: const EdgeInsets.only(bottom: AppSpace.xs),
                      child: Text(
                        'customer.wallet.points_label'.tr(),
                        style: theme.textTheme.titleMedium?.copyWith(
                          color: gold.withValues(alpha: 0.9),
                          fontWeight: FontWeight.w700,
                        ),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: AppSpace.sm),
                Text(
                  'customer.wallet.worth'.tr(
                    args: [moneyLabel(context, loyalty.value, loyalty.currency)],
                  ),
                  style: theme.textTheme.titleMedium?.copyWith(
                    color: onColor,
                    fontWeight: FontWeight.w700,
                  ),
                ),
                const SizedBox(height: AppSpace.lg),
                DecoratedBox(
                  decoration: BoxDecoration(
                    color: onColor.withValues(alpha: 0.1),
                    borderRadius: FreshStyle.pill,
                  ),
                  child: Padding(
                    padding: const EdgeInsets.symmetric(horizontal: AppSpace.md, vertical: AppSpace.xs),
                    child: Text(
                      'customer.wallet.earn_rate'.plural(
                        loyalty.pointsPerUnit,
                        args: [formatCount(loyalty.pointsPerUnit)],
                        namedArgs: {
                          'money': isolated(
                            MoneyText.unit(
                              currency: loyalty.currency,
                              locale: Localizations.maybeLocaleOf(context)?.languageCode ?? 'en',
                            ),
                          ),
                        },
                      ),
                      style: theme.textTheme.labelMedium?.copyWith(
                        color: onColor.withValues(alpha: 0.9),
                      ),
                    ),
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

/// A soft round light for the balance card.
class _Glow extends StatelessWidget {
  const _Glow({required this.size, required this.color});

  final double size;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return IgnorePointer(
      child: Container(
        width: size,
        height: size,
        decoration: BoxDecoration(
          shape: BoxShape.circle,
          gradient: RadialGradient(colors: [color, color.withValues(alpha: 0)]),
        ),
      ),
    );
  }
}

/// The tier's accent: metal colours for the usual tier keys, else the
/// brand colour.
Color tierColor(String key, Color fallback) => switch (key) {
  'bronze' => const Color(0xFFB0703C),
  'silver' => const Color(0xFF8C98A4),
  'gold' => const Color(0xFFC79A1E),
  'platinum' => const Color(0xFF5E7A94),
  'diamond' => const Color(0xFF2E9CC2),
  _ => fallback,
};

/// The customer's tier: its name and points multiplier, the way to the
/// next tier, and the perks it brings.
class LoyaltyTierCard extends StatelessWidget {
  const LoyaltyTierCard({super.key, required this.tier});

  final LoyaltyTier tier;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final accent = tierColor(tier.key, theme.colorScheme.primary);
    final next = tier.next;
    final progress = tier.progress;

    return SoftCard(
      key: WalletKeys.tier,
      padding: const EdgeInsets.all(AppSpace.xl),
      child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          mainAxisSize: MainAxisSize.min,
          children: [
            Row(
              children: [
                DecoratedBox(
                  decoration: BoxDecoration(
                    shape: BoxShape.circle,
                    gradient: LinearGradient(
                      begin: AlignmentDirectional.topStart,
                      end: AlignmentDirectional.bottomEnd,
                      colors: [
                        Color.lerp(accent, Colors.white, 0.25) ?? accent,
                        Color.lerp(accent, Colors.black, 0.2) ?? accent,
                      ],
                    ),
                  ),
                  child: SizedBox.square(
                    dimension: 48,
                    child: Icon(
                      Icons.workspace_premium_rounded,
                      color: AppTheme.onColor(accent),
                    ),
                  ),
                ),
                const SizedBox(width: AppSpace.md),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        'customer.wallet.tier_label'.tr(),
                        style: theme.textTheme.bodySmall?.copyWith(color: tokens.textMuted),
                      ),
                      Text(
                        tier.name,
                        style: theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w800),
                      ),
                    ],
                  ),
                ),
                if (tier.multiplier > 1) ...[
                  const SizedBox(width: AppSpace.sm),
                  DecoratedBox(
                    decoration: BoxDecoration(
                      color: accent.withValues(alpha: 0.14),
                      borderRadius: AppRadius.pillAll,
                    ),
                    child: Padding(
                      padding: const EdgeInsets.symmetric(
                        horizontal: AppSpace.md,
                        vertical: AppSpace.xs,
                      ),
                      child: Text(
                        'customer.wallet.multiplier'.tr(args: [tier.multiplierLabel]),
                        style: theme.textTheme.labelLarge?.copyWith(
                          fontWeight: FontWeight.w700,
                          fontFeatures: AppTypography.tabular,
                        ),
                      ),
                    ),
                  ),
                ],
              ],
            ),
            const SizedBox(height: AppSpace.lg),
            if (next != null) ...[
              if (progress != null) ...[
                TweenAnimationBuilder<double>(
                  key: WalletKeys.tierProgress,
                  tween: Tween(begin: 0, end: progress),
                  duration: AppMotion.emphasis,
                  curve: AppMotion.standard,
                  builder: (context, value, _) => ClipRRect(
                    borderRadius: AppRadius.pillAll,
                    child: LinearProgressIndicator(
                      value: value,
                      minHeight: 8,
                      color: accent,
                      backgroundColor: accent.withValues(alpha: 0.15),
                    ),
                  ),
                ),
                const SizedBox(height: AppSpace.sm),
              ],
              Text(
                'customer.wallet.tier_next'.tr(
                  args: [formatCount(next.pointsNeeded), next.name],
                ),
                style: theme.textTheme.bodyMedium,
              ),
            ] else
              Text('customer.wallet.tier_top'.tr(), style: theme.textTheme.bodyMedium),
            if (tier.perks.isNotEmpty) ...[
              const SizedBox(height: AppSpace.lg),
              Text('customer.wallet.perks_title'.tr(), style: theme.textTheme.titleSmall),
              const SizedBox(height: AppSpace.sm),
              for (final perk in tier.perks)
                Padding(
                  padding: const EdgeInsets.only(bottom: AppSpace.xs),
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Padding(
                        padding: const EdgeInsets.only(top: 2),
                        child: Icon(Icons.check_circle_rounded, size: 18, color: accent),
                      ),
                      const SizedBox(width: AppSpace.sm),
                      Expanded(child: Text(perk, style: theme.textTheme.bodyMedium)),
                    ],
                  ),
                ),
            ],
          ],
        ),
    );
  }
}

/// "120 points expire on 31/12/2026": a gentle nudge to use them.
class ExpiringPointsNotice extends StatelessWidget {
  const ExpiringPointsNotice({super.key, required this.expiring});

  final ExpiringPoints expiring;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    return DecoratedBox(
      key: WalletKeys.expiring,
      decoration: BoxDecoration(
        color: tokens.warningSoft,
        borderRadius: FreshStyle.cardRadius,
      ),
      child: Padding(
        padding: const EdgeInsets.all(AppSpace.lg),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            SoftIconDisc(icon: Icons.hourglass_bottom_rounded, size: 36, color: tokens.warning),
            const SizedBox(width: AppSpace.md),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    'customer.wallet.expiring_title'.tr(
                      args: [formatCount(expiring.points), shortDate(expiring.at)],
                    ),
                    style: theme.textTheme.titleSmall,
                  ),
                  const SizedBox(height: AppSpace.xxs),
                  Text(
                    'customer.wallet.expiring_body'.tr(),
                    style: theme.textTheme.bodySmall?.copyWith(color: tokens.textMuted),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _ReferralCard extends StatelessWidget {
  const _ReferralCard({required this.loyalty});

  final Loyalty loyalty;

  Future<void> _copy(BuildContext context) async {
    await Clipboard.setData(ClipboardData(text: loyalty.referralUrl));
    if (!context.mounted) return;
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text('customer.wallet.copied'.tr())));
  }

  Future<void> _share(BuildContext context) async {
    final outcome = await shareOrCopy(loyalty.referralUrl, 'customer.wallet.share_title'.tr());
    if (!context.mounted) return;
    final message = switch (outcome) {
      ShareOutcome.copied => 'customer.wallet.copied'.tr(),
      ShareOutcome.failed => 'customer.common.share_failed'.tr(),
      ShareOutcome.shared || ShareOutcome.dismissed => null,
    };
    if (message == null) return;
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text(message)));
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    return SoftSection(
      title: 'customer.wallet.referral_title'.tr(),
      icon: Icons.card_giftcard_rounded,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(
            'customer.wallet.referral_body'.tr(
              args: ['${loyalty.refereePoints}', '${loyalty.referrerPoints}'],
            ),
            style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
          ),
          const SizedBox(height: AppSpace.lg),
          DecoratedBox(
            decoration: BoxDecoration(
              color: FreshStyle.of(context).tileHi,
              borderRadius: FreshStyle.thumbRadius,
              border: Border.all(color: theme.colorScheme.primary.withValues(alpha: 0.18)),
            ),
            child: Padding(
              padding: const EdgeInsets.symmetric(vertical: AppSpace.lg),
              child: Ltr(
                child: SelectableText(
                  loyalty.referralCode,
                  textAlign: TextAlign.center,
                  style: theme.textTheme.headlineSmall?.copyWith(
                    letterSpacing: 4,
                    fontWeight: FontWeight.w700,
                    color: theme.colorScheme.primary,
                  ),
                ),
              ),
            ),
          ),
          const SizedBox(height: AppSpace.lg),
          Row(
            children: [
              Expanded(
                child: AppButton(
                  key: WalletKeys.copy,
                  label: 'customer.common.copy_link'.tr(),
                  icon: Icons.copy_rounded,
                  variant: AppButtonVariant.secondary,
                  expand: true,
                  onPressed: () => unawaited(_copy(context)),
                ),
              ),
              const SizedBox(width: AppSpace.md),
              Expanded(
                child: AppButton(
                  key: WalletKeys.share,
                  label: 'customer.common.share'.tr(),
                  icon: Icons.ios_share_rounded,
                  expand: true,
                  onPressed: () => unawaited(_share(context)),
                ),
              ),
            ],
          ),
          const SizedBox(height: AppSpace.lg),
          Row(
            children: [
              Expanded(
                child: _Stat(
                  value: '${loyalty.referees}',
                  label: 'customer.wallet.referees'.tr(),
                ),
              ),
              Expanded(
                child: _Stat(
                  value: formatCount(loyalty.earnedPoints),
                  label: 'customer.wallet.referral_points'.tr(),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
}

class _Stat extends StatelessWidget {
  const _Stat({required this.value, required this.label});

  final String value;
  final String label;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          value,
          style: theme.textTheme.titleLarge?.copyWith(
            fontWeight: FontWeight.w800,
            fontFeatures: AppTypography.tabular,
          ),
        ),
        Text(
          label,
          style: theme.textTheme.bodySmall?.copyWith(color: AppTokens.of(context).textMuted),
        ),
      ],
    );
  }
}

class _LedgerCard extends StatelessWidget {
  const _LedgerCard({required this.loyalty});

  final Loyalty loyalty;

  @override
  Widget build(BuildContext context) {
    return SoftSection(
      title: 'customer.wallet.ledger_title'.tr(),
      icon: Icons.receipt_long_rounded,
      padding: const EdgeInsets.fromLTRB(AppSpace.lg, AppSpace.lg, AppSpace.lg, AppSpace.xs),
      child: loyalty.ledger.isEmpty
          ? Padding(
              padding: const EdgeInsets.symmetric(vertical: AppSpace.xl),
              child: Text(
                'customer.wallet.ledger_empty'.tr(),
                textAlign: TextAlign.center,
                style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                  color: AppTokens.of(context).textMuted,
                ),
              ),
            )
          : Column(
              children: [
                for (final (index, entry) in loyalty.ledger.indexed) ...[
                  if (index > 0)
                    Divider(height: 1, indent: 52, color: FreshStyle.of(context).line),
                  _LedgerRow(entry: entry),
                ],
              ],
            ),
    );
  }
}

class _LedgerRow extends StatelessWidget {
  const _LedgerRow({required this.entry});

  final LoyaltyEntry entry;

  IconData get _icon => switch (entry.type) {
    'earn' => Icons.add_circle_outline_rounded,
    'redeem' => Icons.redeem_rounded,
    'referral_bonus' || 'welcome_bonus' => Icons.card_giftcard_rounded,
    'birthday_bonus' => Icons.cake_rounded,
    'reversal' => Icons.undo_rounded,
    'expire' => Icons.hourglass_bottom_rounded,
    'partner_earn' || 'partner_redeem' => Icons.directions_car_rounded,
    'reward_claim' => Icons.redeem_rounded,
    'badge_bonus' => Icons.emoji_events_rounded,
    _ => Icons.tune_rounded,
  };

  /// The row's label; a type this app version doesn't know yet reads as a
  /// plain "Points update" rather than a raw key.
  String get _label {
    final key = 'customer.wallet.type.${entry.type}';
    return key.tr() == key ? 'customer.wallet.type.other'.tr() : key.tr();
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final credit = entry.isCredit;
    final color = credit ? tokens.success : tokens.danger;
    final code = entry.orderCode;
    final subtitle = [
      dateTimeText(entry.createdAt),
      ?code,
    ].join(' · ');
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: AppSpace.md),
      child: Row(
        children: [
          SoftIconDisc(
            icon: _icon,
            color: color,
            background: credit ? tokens.successSoft : tokens.dangerSoft,
          ),
          const SizedBox(width: AppSpace.md),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  _label,
                  style: theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w600),
                ),
                Text(
                  subtitle,
                  style: theme.textTheme.bodySmall?.copyWith(color: tokens.textMuted),
                ),
              ],
            ),
          ),
          Ltr(
            child: Text(
              '${credit ? '+' : ''}${entry.points}',
              style: theme.textTheme.titleMedium?.copyWith(
                color: color,
                fontWeight: FontWeight.w800,
                fontFeatures: AppTypography.tabular,
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _WalletSkeleton extends StatelessWidget {
  const _WalletSkeleton();

  @override
  Widget build(BuildContext context) {
    return SkeletonScope(
      child: ListView(
        padding: const EdgeInsets.symmetric(vertical: AppSpace.xl),
        children: const [
          ContentFrame(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Skeleton.line(width: 160, height: 28),
                SizedBox(height: AppSpace.xl),
                Skeleton(height: 200, radius: 28),
                SizedBox(height: AppSpace.lg),
                Skeleton(height: 220, radius: 20),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
