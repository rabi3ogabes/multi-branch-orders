import 'dart:async';

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/models.dart';
import '../session/otp_sheet.dart';
import '../session/session_controller.dart';
import '../shared/app_refresh.dart';
import '../shared/brand_theme.dart';
import '../shared/failure_text.dart';
import '../shared/formatters.dart';
import '../shared/ltr.dart';
import '../shell/app_routes.dart';
import '../storefront/feature_kit.dart';
import 'order_live.dart';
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
      // Orders in progress update by themselves while the list is open.
      for (final order in active) {
        if (order.id case final id?) ref.watch(orderLiveProvider((id: id, code: order.code)));
      }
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
      body: AppRefresh(
        onRefresh: () async {
          ref.invalidate(ordersHistoryProvider);
          await ref.read(ordersHistoryProvider.future);
        },
        child: ListView(
          padding: const EdgeInsets.only(top: AppSpace.lg, bottom: AppSpace.xxxl),
          children: [
            ContentFrame(
              maxWidth: 760,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Semantics(
                    header: true,
                    child: Text(
                      'customer.orders.title'.tr(),
                      style: theme.textTheme.headlineLarge?.copyWith(
                        fontWeight: FontWeight.w800,
                        letterSpacing: -0.8,
                      ),
                    ),
                  ),
                  const SizedBox(height: AppSpace.xl),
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
      padding: const EdgeInsetsDirectional.only(start: AppSpace.xxs, bottom: AppSpace.md),
      child: Semantics(
        header: true,
        child: Text(
          text,
          style: theme.textTheme.titleMedium?.copyWith(
            fontWeight: FontWeight.w800,
            color: FreshStyle.of(context).ink,
          ),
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
    final fresh = FreshStyle.of(context);
    final order = widget.order;
    final track = order.trackingPath;
    final names = order.items.map((i) => '${i.quantity}× ${i.name}').join(' · ');

    return Padding(
      padding: const EdgeInsets.only(bottom: AppSpace.md),
      child: SoftCard(
        key: OrdersKeys.order(order.code),
        semanticLabel: order.brandName,
        onTap: () => context.go(AppRoutes.orderPath(order.code)),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              children: [
                BrandMark(
                  name: order.brandName,
                  logoUrl: order.brandLogoUrl,
                  color: theme.colorScheme.primary,
                  size: 52,
                ),
                const SizedBox(width: AppSpace.md),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        order.brandName,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700),
                      ),
                      const SizedBox(height: AppSpace.xxs),
                      Wrap(
                        spacing: AppSpace.sm,
                        children: [
                          Text(
                            shortDate(order.placedAt),
                            style: theme.textTheme.bodySmall?.copyWith(color: fresh.sub),
                          ),
                          Ltr(
                            child: Text(
                              '#${order.code}',
                              style: theme.textTheme.bodySmall?.copyWith(
                                color: fresh.sub,
                                fontFeatures: AppTypography.tabular,
                              ),
                            ),
                          ),
                        ],
                      ),
                    ],
                  ),
                ),
                const SizedBox(width: AppSpace.sm),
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
              style: theme.textTheme.bodyMedium?.copyWith(color: fresh.sub),
            ),
            const SizedBox(height: AppSpace.md),
            Divider(height: 1, color: fresh.line),
            const SizedBox(height: AppSpace.md),
            Row(
              children: [
                Expanded(
                  child: MoneyText(
                    order.total,
                    currency: order.currency,
                    style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800),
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
            const Skeleton(height: 168, radius: 20),
            const SizedBox(height: AppSpace.md),
          ],
        ],
      ),
    );
  }
}
