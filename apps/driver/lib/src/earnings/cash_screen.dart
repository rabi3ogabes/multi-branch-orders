import 'package:core/core.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/models.dart';
import '../shared/failure_text.dart';
import '../shared/formatters.dart';
import '../shared/ltr.dart';
import 'earnings_providers.dart';

/// Cash collected from customers and not yet handed in, with the ledger of
/// the last 50 movements.
class CashScreen extends ConsumerWidget {
  const CashScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final cash = ref.watch(cashSummaryProvider);

    Future<void> refresh() async {
      try {
        ref.invalidate(cashSummaryProvider);
        await ref.read(cashSummaryProvider.future);
      } on Object {
        // The error state below shows it, with a retry.
      }
    }

    return Scaffold(
      appBar: AppBar(title: Text('driver.cash.title'.tr())),
      body: switch (cash) {
        AsyncValue(:final value?) => RefreshIndicator(
          onRefresh: refresh,
          child: ListView(
            padding: const EdgeInsets.fromLTRB(AppSpace.lg, AppSpace.sm, AppSpace.lg, AppSpace.xxl),
            children: [
              _InHandCard(cash: value),
              const SizedBox(height: AppSpace.xl),
              Text('driver.cash.ledger'.tr(), style: Theme.of(context).textTheme.titleMedium),
              const SizedBox(height: AppSpace.sm),
              if (value.ledger.isEmpty)
                EmptyState(
                  icon: Icons.receipt_long_rounded,
                  title: 'driver.cash.ledger_empty'.tr(),
                )
              else
                for (final entry in value.ledger) ...[
                  _LedgerRow(entry: entry, currency: value.currency),
                  const SizedBox(height: AppSpace.sm),
                ],
            ],
          ),
        ),
        AsyncValue(:final error?) => ErrorState(
          title: 'driver.cash.load_failed'.tr(),
          message: error is AppFailure ? failureText(error) : null,
          retryLabel: 'actions.retry'.tr(),
          onRetry: () => ref.invalidate(cashSummaryProvider),
        ),
        _ => const Center(child: CircularProgressIndicator()),
      },
    );
  }
}

class _InHandCard extends StatelessWidget {
  const _InHandCard({required this.cash});

  final CashSummary cash;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final usage = cash.limitUsage;
    final limit = cash.cashLimit;
    final accent = cash.overLimit ? tokens.danger : tokens.warning;

    return Container(
      padding: const EdgeInsets.all(AppSpace.xl),
      decoration: BoxDecoration(
        borderRadius: AppRadius.xlAll,
        color: cash.overLimit ? tokens.dangerSoft : tokens.warningSoft,
        border: Border.all(color: accent.withValues(alpha: 0.5)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text('driver.cash.in_hand'.tr(), style: theme.textTheme.titleSmall),
          const SizedBox(height: AppSpace.xs),
          FittedBox(
            fit: BoxFit.scaleDown,
            alignment: AlignmentDirectional.centerStart,
            child: MoneyText(
              cash.cashInHand,
              currency: cash.currency,
              style: theme.textTheme.displayMedium?.copyWith(color: accent),
            ),
          ),
          if (usage != null && limit != null) ...[
            const SizedBox(height: AppSpace.lg),
            ClipRRect(
              borderRadius: AppRadius.pillAll,
              child: LinearProgressIndicator(
                value: usage,
                minHeight: 8,
                backgroundColor: tokens.surfaceSunken,
                color: accent,
              ),
            ),
            const SizedBox(height: AppSpace.sm),
            Text(
              cash.overLimit
                  ? 'driver.cash.over_limit'.tr()
                  : 'driver.cash.limit'.tr(
                      args: [
                        formatMoney(limit, cash.currency, locale: Localizations.localeOf(context).languageCode),
                      ],
                    ),
              style: theme.textTheme.bodyMedium,
            ),
          ],
          const SizedBox(height: AppSpace.md),
          Text(
            'driver.cash.hand_in_hint'.tr(),
            style: theme.textTheme.bodySmall?.copyWith(color: tokens.textMuted),
          ),
        ],
      ),
    );
  }
}

class _LedgerRow extends StatelessWidget {
  const _LedgerRow({required this.entry, required this.currency});

  final CashEntry entry;
  final String currency;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final (IconData icon, Color color, String labelKey) = switch (entry.type) {
      'cod_collected' => (Icons.south_west_rounded, tokens.warning, 'driver.cash.type.cod_collected'),
      'handed_in' => (Icons.north_east_rounded, tokens.success, 'driver.cash.type.handed_in'),
      _ => (Icons.tune_rounded, tokens.info, 'driver.cash.type.adjustment'),
    };
    final locale = Localizations.localeOf(context).languageCode;
    final amount = formatMoney(entry.amount.abs(), currency, locale: locale);
    final code = entry.orderCode;

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: AppSpace.lg, vertical: AppSpace.md),
      decoration: BoxDecoration(
        color: tokens.surfaceRaised,
        borderRadius: AppRadius.lgAll,
        border: Border.all(color: tokens.border.withValues(alpha: 0.5)),
      ),
      child: Row(
        children: [
          Container(
            width: 40,
            height: 40,
            decoration: BoxDecoration(color: color.withValues(alpha: 0.14), shape: BoxShape.circle),
            child: Icon(icon, color: color, size: 20),
          ),
          const SizedBox(width: AppSpace.md),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(labelKey.tr(), style: theme.textTheme.titleSmall),
                const SizedBox(height: AppSpace.xxs),
                Row(
                  children: [
                    Text(
                      '${shortDate(entry.createdAt)} ${clockTime(entry.createdAt)}',
                      style: theme.textTheme.bodySmall,
                    ),
                    if (code != null) ...[
                      Text(' · ', style: theme.textTheme.bodySmall),
                      Ltr(child: Text(code, style: theme.textTheme.bodySmall)),
                    ],
                  ],
                ),
              ],
            ),
          ),
          Column(
            crossAxisAlignment: CrossAxisAlignment.end,
            children: [
              Ltr(
                child: Text(
                  '${entry.amount < 0 ? '−' : '+'}$amount',
                  style: theme.textTheme.titleMedium?.copyWith(
                    color: color,
                    fontFeatures: AppTypography.tabular,
                  ),
                ),
              ),
              Text(
                'driver.cash.balance_after'.tr(
                  args: [formatMoney(entry.balanceAfter, currency, locale: locale)],
                ),
                style: theme.textTheme.bodySmall,
              ),
            ],
          ),
        ],
      ),
    );
  }
}
