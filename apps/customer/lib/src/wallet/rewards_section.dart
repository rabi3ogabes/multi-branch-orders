import 'dart:async';

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:ui_kit/ui_kit.dart';

import '../cart/cart_controller.dart';
import '../data/data_providers.dart';
import '../data/models.dart';
import '../session/session_controller.dart';
import '../shared/failure_text.dart';
import '../shared/formatters.dart';
import '../shared/ltr.dart';
import '../shared/soft_section.dart';
import '../shell/app_routes.dart';
import '../storefront/feature_kit.dart';

/// The rewards wallet for the signed-in customer.
final rewardsProvider = FutureProvider.autoDispose<RewardsWallet>((ref) {
  ref.watch(sessionControllerProvider.select((s) => s.signedIn));
  return ref.watch(customerApiProvider).rewards();
}, retry: featureRetry);

/// Stable keys for tests.
abstract final class RewardKeys {
  static const section = ValueKey('rewards.section');
  static ValueKey<String> claim(int id) => ValueKey('rewards.claim.$id');
  static ValueKey<String> use(int id) => ValueKey('rewards.use.$id');
  static const confirm = ValueKey('rewards.confirm');
}

/// "Rewards": what the points buy, each with its price and a claim button,
/// then the codes the customer holds. A claim asks first, swaps the points
/// for a personal code and offers to use it straight away. Hidden when
/// the company lists no rewards and the customer holds no codes.
class RewardsSection extends ConsumerWidget {
  const RewardsSection({super.key, this.onClaimed});

  /// Called after a claim so the wallet's balance and ledger reload.
  final VoidCallback? onClaimed;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final wallet = ref.watch(rewardsProvider).value;
    if (wallet == null || (wallet.rewards.isEmpty && wallet.codes.isEmpty)) {
      return const SizedBox.shrink();
    }
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);

    return Padding(
      padding: const EdgeInsets.only(top: AppSpace.lg),
      child: _card(context, ref, wallet, theme, tokens),
    );
  }

  Widget _card(BuildContext context, WidgetRef ref, RewardsWallet wallet, ThemeData theme, AppTokens tokens) {
    return SoftSection(
      key: RewardKeys.section,
      title: 'customer.rewards.title'.tr(),
      icon: Icons.redeem_rounded,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (wallet.rewards.isNotEmpty) ...[
            Text(
              'customer.rewards.subtitle'.tr(),
              style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
            ),
            const SizedBox(height: AppSpace.lg),
            for (final (i, reward) in wallet.rewards.indexed) ...[
              if (i > 0) const SizedBox(height: AppSpace.md),
              _RewardTile(
                reward: reward,
                balance: wallet.balance,
                currency: wallet.currency,
                onClaim: () => unawaited(_claim(context, ref, reward, wallet.currency)),
              ),
            ],
          ],
          if (wallet.codes.isNotEmpty) ...[
            const SizedBox(height: AppSpace.xl),
            Text(
              'customer.rewards.my_codes'.tr(),
              style: theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700),
            ),
            const SizedBox(height: AppSpace.md),
            for (final (i, code) in wallet.codes.indexed) ...[
              if (i > 0) Divider(height: AppSpace.lg, color: FreshStyle.of(context).line),
              _CodeRow(code: code, onUse: () => _use(context, ref, code)),
            ],
          ],
        ],
      ),
    );
  }

  Future<void> _claim(BuildContext context, WidgetRef ref, Reward reward, String currency) async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(reward.name),
        content: Text(
          'customer.rewards.confirm_body'.tr(
            args: [formatCount(reward.points), '${reward.validDays}'],
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(context).pop(false),
            child: Text('actions.cancel'.tr()),
          ),
          FilledButton(
            key: RewardKeys.confirm,
            onPressed: () => Navigator.of(context).pop(true),
            child: Text('customer.rewards.claim'.tr()),
          ),
        ],
      ),
    );
    if (ok != true || !context.mounted) return;

    try {
      final code = await ref.read(customerApiProvider).claimReward(reward.id);
      ref.invalidate(rewardsProvider);
      onClaimed?.call();
      if (!context.mounted) return;
      unawaited(HapticFeedback.mediumImpact());
      await showModalBottomSheet<void>(
        context: context,
        showDragHandle: true,
        builder: (sheet) => _ClaimedSheet(code: code, onUse: () {
          Navigator.of(sheet).pop();
          _use(context, ref, code);
        }),
      );
    } on Object catch (error) {
      if (!context.mounted) return;
      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(SnackBar(content: Text(failureText(error))));
    }
  }

  /// Puts the code on the basket: straight to checkout when the basket has
  /// food, else to the restaurants with a note that it waits there.
  void _use(BuildContext context, WidgetRef ref, RewardCode code) {
    ref.read(cartControllerProvider.notifier).setCoupon(code.code);
    final hasFood = ref.read(cartControllerProvider).isNotEmpty;
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(
        SnackBar(
          content: Text(
            (hasFood ? 'customer.rewards.applied' : 'customer.rewards.saved_for_basket').tr(),
          ),
        ),
      );
    context.go(hasFood ? AppRoutes.checkout : AppRoutes.foodCourt);
  }
}

IconData _kindIcon(String kind) => switch (kind) {
  'percent' => Icons.percent_rounded,
  'free_delivery' => Icons.delivery_dining_rounded,
  'free_item' => Icons.restaurant_rounded,
  _ => Icons.local_offer_rounded,
};

class _RewardTile extends StatelessWidget {
  const _RewardTile({
    required this.reward,
    required this.balance,
    required this.currency,
    required this.onClaim,
  });

  final Reward reward;
  final int balance;
  final String currency;
  final VoidCallback onClaim;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final primary = theme.colorScheme.primary;
    final short = reward.points - balance;
    final detail = [
      if (reward.description != null) reward.description!,
      if (reward.brandName != null) reward.brandName!,
      if (reward.minSubtotal > 0)
        'customer.rewards.min_order'.tr(
          args: [formatMoney(reward.minSubtotal, currency, locale: context.locale.languageCode)],
        ),
    ].join(' · ');
    final progress = (balance / (reward.points == 0 ? 1 : reward.points)).clamp(0.0, 1.0);

    final fresh = FreshStyle.of(context);
    return DecoratedBox(
      decoration: BoxDecoration(color: fresh.tileHi, borderRadius: FreshStyle.cardRadius),
      child: Padding(
        padding: const EdgeInsets.all(AppSpace.lg),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              children: [
                SoftIconDisc(icon: _kindIcon(reward.kind), size: 46, color: primary),
                const SizedBox(width: AppSpace.md),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        reward.name,
                        style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700),
                      ),
                      if (detail.isNotEmpty)
                        Text(
                          detail,
                          maxLines: 2,
                          overflow: TextOverflow.ellipsis,
                          style: theme.textTheme.bodySmall?.copyWith(color: tokens.textMuted),
                        ),
                    ],
                  ),
                ),
                const SizedBox(width: AppSpace.sm),
                _PointsPill(points: reward.points),
              ],
            ),
            const SizedBox(height: AppSpace.md),
            if (reward.canClaim)
              AppButton(
                key: RewardKeys.claim(reward.id),
                label: 'customer.rewards.claim'.tr(),
                icon: Icons.redeem_rounded,
                expand: true,
                onPressed: onClaim,
              )
            else ...[
              ClipRRect(
                borderRadius: AppRadius.pillAll,
                child: LinearProgressIndicator(
                  value: progress,
                  minHeight: 6,
                  color: primary,
                  backgroundColor: fresh.tile,
                ),
              ),
              const SizedBox(height: AppSpace.sm),
              Text(
                short > 0
                    ? 'customer.rewards.points_to_go'.tr(args: [formatCount(short)])
                    : 'customer.rewards.claimed_all'.tr(),
                style: theme.textTheme.bodySmall?.copyWith(color: tokens.textMuted),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

class _PointsPill extends StatelessWidget {
  const _PointsPill({required this.points});

  final int points;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final gold = theme.colorScheme.secondary;
    return DecoratedBox(
      decoration: BoxDecoration(
        color: gold.withValues(alpha: 0.2),
        borderRadius: AppRadius.pillAll,
      ),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: AppSpace.md, vertical: AppSpace.xs),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(Icons.auto_awesome_rounded, size: 14, color: Color.lerp(gold, Colors.black, 0.3)),
            const SizedBox(width: AppSpace.xs),
            Text(
              'customer.rewards.points'.tr(args: [formatCount(points)]),
              style: theme.textTheme.labelLarge?.copyWith(fontWeight: FontWeight.w800),
            ),
          ],
        ),
      ),
    );
  }
}

class _CodeRow extends StatelessWidget {
  const _CodeRow({required this.code, required this.onUse});

  final RewardCode code;
  final VoidCallback onUse;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final muted = !code.isAvailable;
    final expires = code.expiresAt;
    final status = switch (code.status) {
      'used' => 'customer.rewards.status_used'.tr(),
      'expired' => 'customer.rewards.status_expired'.tr(),
      _ => expires == null
          ? ''
          : 'customer.rewards.valid_until'.tr(
              args: [shortDate(expires.toLocal())],
            ),
    };

    return Opacity(
      opacity: muted ? 0.55 : 1,
      child: Row(
        children: [
          SoftIconDisc(
            icon: _kindIcon(code.kind),
            color: muted ? tokens.textMuted : theme.colorScheme.primary,
          ),
          const SizedBox(width: AppSpace.md),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  code.name,
                  style: theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700),
                ),
                Ltr(
                  child: SelectableText(
                    code.code,
                    style: theme.textTheme.bodyMedium?.copyWith(
                      fontWeight: FontWeight.w700,
                      letterSpacing: 1.2,
                    ),
                  ),
                ),
                if (status.isNotEmpty)
                  Text(status, style: theme.textTheme.bodySmall?.copyWith(color: tokens.textMuted)),
              ],
            ),
          ),
          if (code.isAvailable)
            AppButton(
              key: RewardKeys.use(code.id),
              label: 'customer.rewards.use'.tr(),
              variant: AppButtonVariant.secondary,
              onPressed: onUse,
            ),
        ],
      ),
    );
  }
}

class _ClaimedSheet extends StatelessWidget {
  const _ClaimedSheet({required this.code, required this.onUse});

  final RewardCode code;
  final VoidCallback onUse;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final primary = theme.colorScheme.primary;
    return SafeArea(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(AppSpace.xl, 0, AppSpace.xl, AppSpace.xl),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Center(
              child: SoftIconDisc(
                icon: Icons.celebration_rounded,
                size: 72,
                color: Color.lerp(theme.colorScheme.secondary, Colors.black, 0.2),
                background: theme.colorScheme.secondary.withValues(alpha: 0.2),
              ),
            ),
            const SizedBox(height: AppSpace.md),
            Text(
              'customer.rewards.claimed_title'.tr(),
              textAlign: TextAlign.center,
              style: theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w800),
            ),
            const SizedBox(height: AppSpace.xs),
            Text(code.name, textAlign: TextAlign.center, style: theme.textTheme.bodyLarge),
            const SizedBox(height: AppSpace.lg),
            DecoratedBox(
              decoration: BoxDecoration(
                color: FreshStyle.of(context).tileHi,
                borderRadius: FreshStyle.thumbRadius,
                border: Border.all(color: primary.withValues(alpha: 0.18)),
              ),
              child: Padding(
                padding: const EdgeInsets.symmetric(vertical: AppSpace.lg),
                child: Ltr(
                  child: SelectableText(
                    code.code,
                    textAlign: TextAlign.center,
                    style: theme.textTheme.headlineSmall?.copyWith(
                      letterSpacing: 3,
                      fontWeight: FontWeight.w700,
                      color: primary,
                    ),
                  ),
                ),
              ),
            ),
            const SizedBox(height: AppSpace.lg),
            AppButton(
              label: 'customer.rewards.use_now'.tr(),
              icon: Icons.shopping_bag_rounded,
              size: AppButtonSize.large,
              expand: true,
              onPressed: onUse,
            ),
            const SizedBox(height: AppSpace.sm),
            AppButton(
              label: 'customer.rewards.later'.tr(),
              variant: AppButtonVariant.ghost,
              expand: true,
              onPressed: () => Navigator.of(context).pop(),
            ),
          ],
        ),
      ),
    );
  }
}
