import 'dart:async';

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/models.dart';
import '../session/otp_sheet.dart';
import '../session/session_controller.dart';
import '../shared/brand_theme.dart';
import '../shared/failure_text.dart';
import '../shared/formatters.dart';
import '../shared/ltr.dart';
import '../shell/app_routes.dart';
import '../storefront/feature_kit.dart';
import 'orders_providers.dart';

/// Stable keys for tests.
abstract final class OrdersKeys {
  static const signIn = ValueKey('orders.sign_in');
  static const empty = ValueKey('orders.empty');
  static const more = ValueKey('orders.more');
  static ValueKey<String> order(String code) => ValueKey('orders.order.$code');
  static ValueKey<String> reorder(String code) => ValueKey('orders.reorder.$code');
}

/// `/orders`: orders in progress first, then the history, each with a
/// one-tap reorder.
class OrdersScreen extends ConsumerWidget {
  const OrdersScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final signedIn = ref.watch(sessionControllerProvider.select((s) => s.signedIn));
    if (!signedIn) {
      return Scaffold(
        body: Center(
          child: EmptyState(
            key: OrdersKeys.signIn,
            icon: Icons.receipt_long_rounded,
            title: 'customer.orders.signed_out_title'.tr(),
            message: 'customer.orders.signed_out_body'.tr(),
            actionLabel: 'customer.common.sign_in'.tr(),
            onAction: () => unawaited(showOtpSheet(context)),
          ),
        ),
      );
    }

    final async = ref.watch(ordersHistoryProvider);
    final page = async.value;
    final theme = Theme.of(context);

    final Widget body;
    if (page == null) {
      body = async.hasError
          ? ErrorState(
              title: 'customer.orders.error'.tr(),
              message: failureText(async.error!),
              retryLabel: 'actions.retry'.tr(),
              onRetry: () => ref.invalidate(ordersHistoryProvider),
            )
          : const _OrdersSkeleton();
    } else if (page.orders.isEmpty) {
      body = EmptyState(
        key: OrdersKeys.empty,
        icon: Icons.ramen_dining_rounded,
        title: 'customer.orders.empty_title'.tr(),
        message: 'customer.orders.empty_body'.tr(),
        actionLabel: 'customer.store.all_brands'.tr(),
        onAction: () => context.go(AppRoutes.foodCourt),
      );
    } else {
      final active = page.active;
      final past = page.past;
      body = Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (active.isNotEmpty) ...[
            _SectionTitle(text: 'customer.orders.active'.tr()),
            for (final order in active) _OrderTile(order: order),
            const SizedBox(height: AppSpace.lg),
          ],
          if (past.isNotEmpty) ...[
            _SectionTitle(text: 'customer.orders.past'.tr()),
            for (final order in past) _OrderTile(order: order),
          ],
          if (page.hasMore)
            Padding(
              padding: const EdgeInsets.only(top: AppSpace.md),
              child: Center(
                child: AppButton(
                  key: OrdersKeys.more,
                  label: 'customer.orders.load_more'.tr(),
                  variant: AppButtonVariant.ghost,
                  isLoading: page.loadingMore,
                  onPressed: () =>
                      unawaited(ref.read(ordersHistoryProvider.notifier).loadMore()),
                ),
              ),
            ),
        ],
      );
    }

    return Scaffold(
      body: RefreshIndicator(
        onRefresh: () async {
          ref.invalidate(ordersHistoryProvider);
          await ref.read(ordersHistoryProvider.future);
        },
        child: ListView(
          padding: const EdgeInsets.only(top: AppSpace.xl, bottom: AppSpace.xxxl),
          children: [
            ContentFrame(
              maxWidth: 760,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text('customer.orders.title'.tr(), style: theme.textTheme.headlineMedium),
                  const SizedBox(height: AppSpace.lg),
                  body,
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _SectionTitle extends StatelessWidget {
  const _SectionTitle({required this.text});

  final String text;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Padding(
      padding: const EdgeInsets.only(bottom: AppSpace.sm),
      child: Text(
        text.toUpperCase(),
        style: theme.textTheme.labelLarge?.copyWith(
          color: AppTokens.of(context).textMuted,
          letterSpacing: 0.8,
        ),
      ),
    );
  }
}

/// The tone a status chip takes for an order.
StatusTone orderTone(CustomerOrder order) {
  if (order.isDelivered) return StatusTone.success;
  if (order.isFinal) return StatusTone.danger;
  return StatusTone.brand;
}

class _OrderTile extends ConsumerStatefulWidget {
  const _OrderTile({required this.order});

  final CustomerOrder order;

  @override
  ConsumerState<_OrderTile> createState() => _OrderTileState();
}

class _OrderTileState extends ConsumerState<_OrderTile> {
  bool _reordering = false;

  Future<void> _reorder() async {
    setState(() => _reordering = true);
    await reorderAndOpen(context, ref, widget.order);
    if (mounted) setState(() => _reordering = false);
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final order = widget.order;
    final track = order.trackingPath;
    final names = order.items.map((i) => '${i.quantity}× ${i.name}').join(' · ');

    return Padding(
      padding: const EdgeInsets.only(bottom: AppSpace.md),
      child: Material(
        color: tokens.surfaceRaised,
        shape: RoundedRectangleBorder(
          borderRadius: AppRadius.lgAll,
          side: BorderSide(color: tokens.border.withValues(alpha: 0.7)),
        ),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          key: OrdersKeys.order(order.code),
          onTap: () => context.go(AppRoutes.orderPath(order.code)),
          child: Padding(
            padding: const EdgeInsets.all(AppSpace.lg),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Row(
                  children: [
                    BrandMark(
                      name: order.brandName,
                      logoUrl: order.brandLogoUrl,
                      color: theme.colorScheme.primary,
                      size: 40,
                    ),
                    const SizedBox(width: AppSpace.md),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(order.brandName, style: theme.textTheme.titleMedium),
                          Text(
                            shortDate(order.placedAt),
                            style: theme.textTheme.bodySmall?.copyWith(color: tokens.textMuted),
                          ),
                        ],
                      ),
                    ),
                    StatusChip(
                      label: order.statusLabel,
                      tone: orderTone(order),
                      live: !order.isFinal,
                    ),
                  ],
                ),
                const SizedBox(height: AppSpace.md),
                Text(
                  names,
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  style: theme.textTheme.bodyMedium,
                ),
                const SizedBox(height: AppSpace.md),
                Row(
                  children: [
                    Expanded(
                      child: Wrap(
                        spacing: AppSpace.sm,
                        crossAxisAlignment: WrapCrossAlignment.center,
                        children: [
                          Ltr(
                            child: Text(
                              '#${order.code}',
                              style: theme.textTheme.bodySmall?.copyWith(
                                color: tokens.textMuted,
                                fontFeatures: AppTypography.tabular,
                              ),
                            ),
                          ),
                          MoneyText(
                            order.total,
                            currency: order.currency,
                            style: theme.textTheme.titleSmall,
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(width: AppSpace.sm),
                    Flexible(
                      child: !order.isFinal && track != null
                          ? AppButton(
                              label: 'customer.orders.track'.tr(),
                              icon: Icons.near_me_rounded,
                              onPressed: () => context.go(track),
                            )
                          : AppButton(
                              key: OrdersKeys.reorder(order.code),
                              label: 'customer.orders.reorder'.tr(),
                              icon: Icons.replay_rounded,
                              variant: AppButtonVariant.secondary,
                              isLoading: _reordering,
                              onPressed: () => unawaited(_reorder()),
                            ),
                    ),
                  ],
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _OrdersSkeleton extends StatelessWidget {
  const _OrdersSkeleton();

  @override
  Widget build(BuildContext context) {
    return SkeletonScope(
      child: Column(
        children: [
          for (var i = 0; i < 4; i++) ...[
            const Skeleton(height: 148, radius: AppRadius.lg),
            const SizedBox(height: AppSpace.md),
          ],
        ],
      ),
    );
  }
}
