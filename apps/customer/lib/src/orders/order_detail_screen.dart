import 'dart:async';

import 'package:core/core.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/data_providers.dart';
import '../data/models.dart';
import '../drive_thru/car_parts.dart';
import '../location/address_plate.dart';
import '../shared/app_refresh.dart';
import '../shared/brand_theme.dart';
import '../shared/failure_text.dart';
import '../shared/formatters.dart';
import '../shared/ltr.dart';
import '../shared/soft_section.dart';
import '../shell/app_routes.dart';
import '../storefront/feature_kit.dart';
import 'order_live.dart';
import 'orders_providers.dart';
import 'orders_screen.dart';
import 'rating_sheet.dart';

/// Stable keys for tests.
abstract final class OrderDetailKeys {
  static const track = ValueKey('order.track');
  static const reorder = ValueKey('order.reorder');
  static const cancel = ValueKey('order.cancel');
  static const rate = ValueKey('order.rate');
}

/// `/orders/:code`: items, totals, timeline and the actions that apply
/// (track, cancel, rate, reorder).
///
/// [askToRate] (`?rate=1`, from the rating-request push) opens the rating
/// sheet by itself, once, when the order can still be rated.
class OrderDetailScreen extends ConsumerWidget {
  const OrderDetailScreen({super.key, required this.code, this.askToRate = false});

  final String code;
  final bool askToRate;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final async = ref.watch(orderDetailProvider(code));
    final order = async.value;
    if (order == null) {
      return Scaffold(
        body: Center(
          child: switch (async) {
            AsyncError(:final error) when error is NotFoundFailure => EmptyState(
              icon: Icons.search_off_rounded,
              title: 'customer.order.not_found'.tr(),
              actionLabel: 'customer.order.all_orders'.tr(),
              onAction: () => context.go(AppRoutes.orders),
            ),
            AsyncError(:final error) => ErrorState(
              title: 'customer.orders.error'.tr(),
              message: failureText(error),
              retryLabel: 'actions.retry'.tr(),
              onRetry: () => ref.invalidate(orderDetailProvider(code)),
            ),
            _ => const CircularProgressIndicator(),
          },
        ),
      );
    }
    // Live while it is moving: every status change shows up by itself.
    if (order.id case final id? when !order.isFinal) {
      ref.watch(orderLiveProvider((id: id, code: order.code)));
    }
    return Scaffold(
      body: AppRefresh(
        onRefresh: () async {
          ref.invalidate(orderDetailProvider(code));
          await ref.read(orderDetailProvider(code).future);
        },
        child: ListView(
          padding: const EdgeInsets.only(top: AppSpace.lg, bottom: AppSpace.xxxl),
          children: [
            ContentFrame(
              maxWidth: 760,
              child: _OrderBody(order: order, askToRate: askToRate),
            ),
          ],
        ),
      ),
    );
  }
}

class _OrderBody extends ConsumerStatefulWidget {
  const _OrderBody({required this.order, required this.askToRate});

  final CustomerOrder order;
  final bool askToRate;

  @override
  ConsumerState<_OrderBody> createState() => _OrderBodyState();
}

class _OrderBodyState extends ConsumerState<_OrderBody> {
  bool _cancelling = false;
  bool _reordering = false;

  CustomerOrder get order => widget.order;

  @override
  void initState() {
    super.initState();
    if (widget.askToRate) _askToRateOnce();
  }

  @override
  void didUpdateWidget(_OrderBody oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (widget.askToRate && !oldWidget.askToRate) _askToRateOnce();
  }

  /// Opens the rating sheet after the first frame, once per order.
  void _askToRateOnce() {
    if (!order.canRate || !ref.read(autoRatingPromptsProvider).add(order.code)) return;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) unawaited(_rate());
    });
  }

  Future<void> _cancel() async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text('customer.order.cancel_title'.tr()),
        content: Text('customer.order.cancel_body'.tr()),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(context).pop(false),
            child: Text('customer.order.keep'.tr()),
          ),
          FilledButton(
            onPressed: () => Navigator.of(context).pop(true),
            child: Text('customer.order.cancel'.tr()),
          ),
        ],
      ),
    );
    if (confirmed != true || !mounted) return;
    final messenger = ScaffoldMessenger.of(context);
    setState(() => _cancelling = true);
    try {
      await ref.read(customerApiProvider).cancel(order.code);
      ref
        ..invalidate(orderDetailProvider(order.code))
        ..invalidate(ordersHistoryProvider);
      messenger.showSnackBar(SnackBar(content: Text('customer.order.cancelled'.tr())));
    } on AppFailure catch (failure) {
      messenger.showSnackBar(SnackBar(content: Text(failureText(failure))));
    } finally {
      if (mounted) setState(() => _cancelling = false);
    }
  }

  Future<void> _rate() async {
    final rating = await showRatingSheet(
      context,
      code: order.code,
      withDelivery: order.type == OrderType.delivery && order.driver != null,
      brandName: order.brandName,
      currency: order.currency,
    );
    if (rating != null && mounted) ref.invalidate(orderDetailProvider(order.code));
  }

  Future<void> _reorder() async {
    setState(() => _reordering = true);
    await reorderAndOpen(context, ref, order);
    if (mounted) setState(() => _reordering = false);
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final track = order.trackingPath;
    final rating = order.rating;
    const gap = SizedBox(height: AppSpace.lg);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: RoundIconButton(
            icon: Icons.arrow_back_rounded,
            tooltip: 'customer.order.back'.tr(),
            onTap: () => goBackOr(context, AppRoutes.orders),
          ),
        ),
        const SizedBox(height: AppSpace.lg),
        Row(
          children: [
            BrandMark(
              name: order.brandName,
              logoUrl: order.brandLogoUrl,
              color: theme.colorScheme.primary,
              size: 60,
            ),
            const SizedBox(width: AppSpace.lg),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Semantics(
                    header: true,
                    child: Text(
                      order.brandName,
                      style: theme.textTheme.headlineSmall?.copyWith(
                        fontWeight: FontWeight.w800,
                        letterSpacing: -0.5,
                      ),
                    ),
                  ),
                  const SizedBox(height: AppSpace.xxs),
                  Wrap(
                    spacing: AppSpace.sm,
                    children: [
                      Ltr(
                        child: Text(
                          '#${order.code}',
                          style: theme.textTheme.bodySmall?.copyWith(
                            color: fresh.sub,
                            fontFeatures: AppTypography.tabular,
                          ),
                        ),
                      ),
                      Text(
                        dateTimeText(order.placedAt),
                        style: theme.textTheme.bodySmall?.copyWith(color: fresh.sub),
                      ),
                    ],
                  ),
                ],
              ),
            ),
          ],
        ),
        const SizedBox(height: AppSpace.md),
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: StatusChip(
            label: order.statusLabel,
            tone: orderTone(order),
            live: !order.isFinal,
            large: true,
          ),
        ),
        gap,
        Wrap(
          spacing: AppSpace.sm,
          runSpacing: AppSpace.sm,
          children: [
            if (!order.isFinal && track != null)
              AppButton(
                key: OrderDetailKeys.track,
                label: 'customer.orders.track'.tr(),
                icon: Icons.near_me_rounded,
                onPressed: () => context.go(track),
              ),
            if (order.canRate)
              AppButton(
                key: OrderDetailKeys.rate,
                label: 'customer.tracking.rate_action'.tr(),
                icon: Icons.star_outline_rounded,
                onPressed: () => unawaited(_rate()),
              ),
            AppButton(
              key: OrderDetailKeys.reorder,
              label: 'customer.orders.reorder'.tr(),
              icon: Icons.replay_rounded,
              variant: AppButtonVariant.secondary,
              isLoading: _reordering,
              onPressed: () => unawaited(_reorder()),
            ),
            if (order.canCancel)
              AppButton(
                key: OrderDetailKeys.cancel,
                label: 'customer.order.cancel'.tr(),
                icon: Icons.close_rounded,
                variant: AppButtonVariant.ghost,
                isLoading: _cancelling,
                onPressed: () => unawaited(_cancel()),
              ),
          ],
        ),
        gap,
        SoftSection(
          title: 'customer.order.items_title'.tr(),
          icon: Icons.restaurant_menu_rounded,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final item in order.items)
                Padding(
                  padding: const EdgeInsets.only(bottom: AppSpace.sm),
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Container(
                        constraints: const BoxConstraints(minWidth: 32),
                        height: 28,
                        alignment: Alignment.center,
                        margin: const EdgeInsetsDirectional.only(end: AppSpace.md),
                        padding: const EdgeInsets.symmetric(horizontal: AppSpace.sm),
                        decoration: BoxDecoration(color: fresh.tile, borderRadius: FreshStyle.pill),
                        child: Text(
                          '${item.quantity}×',
                          style: theme.textTheme.labelLarge?.copyWith(fontWeight: FontWeight.w700),
                        ),
                      ),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              item.name,
                              style: theme.textTheme.bodyLarge?.copyWith(fontWeight: FontWeight.w600),
                            ),
                            if (item.options.isNotEmpty)
                              Text(
                                listOf(item.options, Localizations.localeOf(context).languageCode),
                                style: theme.textTheme.bodySmall?.copyWith(
                                  color: fresh.sub,
                                ),
                              ),
                            if (item.notes != null && item.notes!.isNotEmpty)
                              Text(
                                item.notes!,
                                style: theme.textTheme.bodySmall?.copyWith(
                                  color: fresh.sub,
                                  fontStyle: FontStyle.italic,
                                ),
                              ),
                          ],
                        ),
                      ),
                      MoneyText(item.lineTotal, currency: order.currency),
                    ],
                  ),
                ),
              Divider(height: AppSpace.xl, color: fresh.line),
              SummaryRow(
                label: 'customer.cart_drawer.subtotal'.tr(),
                amount: order.subtotal,
                currency: order.currency,
              ),
              if (order.type == OrderType.delivery)
                SummaryRow(
                  label: 'customer.checkout.delivery_fee'.tr(),
                  amount: order.deliveryFee,
                  currency: order.currency,
                ),
              if (order.discount > 0)
                SummaryRow(
                  label: 'customer.checkout.discount'.tr(),
                  amount: order.discount,
                  currency: order.currency,
                  negative: true,
                ),
              const SizedBox(height: AppSpace.xs),
              SummaryRow(
                label: 'customer.checkout.total'.tr(),
                amount: order.total,
                currency: order.currency,
                emphasis: true,
              ),
              const SizedBox(height: AppSpace.sm),
              Text(
                [
                  if (order.paymentMethod == 'card')
                    'customer.checkout.pay_card'.tr()
                  else
                    'customer.checkout.pay_cash'.tr(),
                  if (order.pointsEarned > 0)
                    'customer.order.points_earned'.tr(args: ['${order.pointsEarned}']),
                ].join(' · '),
                style: theme.textTheme.bodySmall?.copyWith(color: fresh.sub),
              ),
            ],
          ),
        ),
        gap,
        SoftSection(
          title: switch (order.type) {
            OrderType.delivery => 'customer.order.deliver_to'.tr(),
            OrderType.pickup => 'customer.tracking.pickup_from'.tr(),
            OrderType.driveThru => 'customer.drive_thru.branch_title'.tr(),
          },
          icon: switch (order.type) {
            OrderType.delivery => Icons.place_outlined,
            OrderType.pickup => Icons.storefront_rounded,
            OrderType.driveThru => Icons.directions_car_rounded,
          },
          child: order.type == OrderType.delivery
              ? _DeliveredTo(address: order.deliveryAddress)
              : Text(order.branchName, style: theme.textTheme.bodyLarge),
        ),
        if (order.driveThru?.vehicle case final CarDetails car) ...[
          gap,
          SoftSection(
            title: 'customer.drive_thru.car_title'.tr(),
            icon: Icons.directions_car_filled_outlined,
            child: Align(
              alignment: AlignmentDirectional.centerStart,
              child: CarSummary(car: car),
            ),
          ),
        ],
        if (rating != null) ...[
          gap,
          SoftSection(
            title: 'customer.order.your_rating'.tr(),
            icon: Icons.star_rounded,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    for (var i = 1; i <= 5; i++)
                      Icon(
                        i <= rating.foodStars ? Icons.star_rounded : Icons.star_outline_rounded,
                        color: fresh.star,
                      ),
                  ],
                ),
                if (rating.comment != null && rating.comment!.isNotEmpty)
                  Padding(
                    padding: const EdgeInsets.only(top: AppSpace.sm),
                    child: Text(rating.comment!, style: theme.textTheme.bodyMedium),
                  ),
              ],
            ),
          ),
        ],
        if (order.timeline.isNotEmpty) ...[
          gap,
          SoftSection(
            title: 'customer.tracking.timeline_title'.tr(),
            icon: Icons.timeline_rounded,
            child: Column(
              children: [
                for (final entry in order.timeline.reversed)
                  Padding(
                    padding: const EdgeInsets.only(bottom: AppSpace.sm),
                    child: Row(
                      children: [
                        Icon(Icons.circle, size: 8, color: theme.colorScheme.primary),
                        const SizedBox(width: AppSpace.sm),
                        Expanded(child: Text(entry.label, style: theme.textTheme.bodyMedium)),
                        Ltr(
                          child: Text(
                            clockTime(entry.at),
                            style: theme.textTheme.bodySmall?.copyWith(
                              color: fresh.sub,
                              fontFeatures: AppTypography.tabular,
                            ),
                          ),
                        ),
                      ],
                    ),
                  ),
              ],
            ),
          ),
        ],
      ],
    );
  }
}

/// Where the order goes: the address's name, its blue plate, and the door.
class _DeliveredTo extends StatelessWidget {
  const _DeliveredTo({required this.address});

  /// Null for a bare point on the map.
  final OrderAddress? address;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final muted = theme.textTheme.bodyMedium?.copyWith(color: FreshStyle.of(context).sub);
    final address = this.address;
    if (address == null) {
      return Text('customer.location.pinned'.tr(), style: theme.textTheme.bodyLarge);
    }
    final label = address.label;
    final directions = address.directions;
    final door = [
      if (address.floor case final String floor) '${'customer.checkout.detail.floor'.tr()} $floor',
      if (address.apartment case final String apartment)
        '${'customer.checkout.detail.apartment'.tr()} $apartment',
    ].join(' · ');
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (label != null) Text(label, style: theme.textTheme.bodyLarge),
        if (address.hasPlate) ...[
          if (label != null) const SizedBox(height: AppSpace.sm),
          AddressPlate(zone: address.zone, street: address.street, building: address.building),
        ],
        if (door.isNotEmpty) ...[
          const SizedBox(height: AppSpace.xs),
          Text(door, style: muted),
        ],
        if (directions != null) ...[
          const SizedBox(height: AppSpace.xs),
          Text(directions, style: muted),
        ],
      ],
    );
  }
}
