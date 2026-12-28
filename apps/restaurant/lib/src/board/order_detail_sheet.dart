import 'dart:async';

import 'package:core/core.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import '../accept/order_actions.dart';
import '../accept/order_flows.dart';
import '../data/data_providers.dart';
import '../data/models.dart';
import '../realtime/branch_event.dart';
import '../realtime/branch_feed.dart';
import '../shared/failure_text.dart';
import 'board_order_card.dart';
import 'drive_thru_line.dart';
import 'order_next_step.dart';
import 'order_summary.dart';

/// Opens the full order: the car for drive-thru, the kitchen's next step
/// (accept, reject, start preparing, ready, handed over, cancel), items with
/// options and notes, totals, customer, timeline, and reprint buttons.
abstract final class OrderDetailKeys {
  static const assignDriver = Key('order-detail-assign-driver');
}

Future<void> showOrderDetailSheet(BuildContext context, Order order) {
  return showAppSheet<void>(context, builder: (_) => OrderDetailSheet(order: order));
}

class OrderDetailSheet extends ConsumerStatefulWidget {
  const OrderDetailSheet({super.key, required this.order});

  /// The board's copy; the sheet loads the full order (with timeline) on open.
  final Order order;

  @override
  ConsumerState<OrderDetailSheet> createState() => _OrderDetailSheetState();
}

class _OrderDetailSheetState extends ConsumerState<OrderDetailSheet> {
  late Order _order = widget.order;
  AppFailure? _loadFailure;
  bool _loading = true;
  bool _printingKitchen = false;
  bool _printingReceipt = false;
  bool _moving = false;

  @override
  void initState() {
    super.initState();
    unawaited(_load());
    // Live: another tablet, the driver or the customer moved this order.
    ref.listenManual(boardEventsProvider, (_, next) {
      final code = switch (next.value) {
        OrderStatusChanged(:final code) || OrderRerouted(:final code) || CustomerCheckedIn(:final code) => code,
        _ => null,
      };
      if (code == _order.code && mounted) unawaited(_load());
    });
  }

  Future<void> _assignDriver() async {
    final updated = await startAssignDriver(context, ref, _order);
    if (updated != null && mounted) setState(() => _order = updated);
  }

  Future<void> _load() async {
    final result = await ref.read(restaurantApiProvider).order(widget.order.code);
    if (!mounted) return;
    setState(() {
      _loading = false;
      switch (result) {
        case Success(:final value):
          _order = value;
          _loadFailure = null;
        case Failure(:final failure):
          _loadFailure = failure;
      }
    });
  }

  Future<void> _reprint({required bool kitchen}) async {
    final notify = notifierFor(context);
    final actions = ref.read(orderActionsProvider);
    _setPrinting(kitchen: kitchen, busy: true);
    await actions.reprint(_order, kitchen: kitchen, receipt: !kitchen, notify: notify);
    if (!mounted) return;
    _setPrinting(kitchen: kitchen, busy: false);
  }

  /// Runs one of the order flows; once the order has moved (or the move is
  /// queued offline) the sheet closes and the board shows where it went.
  Future<void> _move(Future<bool> Function() flow) async {
    setState(() => _moving = true);
    final moved = await flow();
    if (!mounted) return;
    if (moved) {
      Navigator.of(context).pop();
      return;
    }
    setState(() => _moving = false);
  }

  void _setPrinting({required bool kitchen, required bool busy}) {
    setState(() {
      if (kitchen) {
        _printingKitchen = busy;
      } else {
        _printingReceipt = busy;
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final order = _order;
    final money = order.money;

    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Row(
          children: [
            Expanded(
              child: Text(
                order.code,
                style: theme.textTheme.headlineLarge?.copyWith(
                  fontWeight: FontWeight.w800,
                  fontFeatures: AppTypography.tabular,
                ),
              ),
            ),
            StatusChip(label: order.status.labelKey.tr(), tone: StatusTone.brand, large: true),
          ],
        ),
        const SizedBox(height: AppSpace.sm),
        Wrap(
          spacing: AppSpace.md,
          runSpacing: AppSpace.xs,
          children: [
            _Fact(icon: typeIcon(order.type), text: typeLabelKey(order.type).tr()),
            _Fact(icon: channelIcon(order.channel), text: channelLabelKey(order.channel).tr()),
            _Fact(
              icon: Icons.schedule_rounded,
              text: DateFormat.Hm().format(order.timing.placedAt.toLocal()),
            ),
          ],
        ),
        if (order.driveThru case final driveThru?) ...[
          const SizedBox(height: AppSpace.md),
          DriveThruLine(driveThru: driveThru, hold: DriveThruHold.of(order), large: true),
        ],
        if (OrderNextStep.hasStep(order)) ...[
          const SizedBox(height: AppSpace.lg),
          OrderNextStep(
            order: order,
            busy: _moving,
            onAccept: () => unawaited(_move(() => startAccept(context, ref, order))),
            onAcceptWithTime: () => unawaited(_move(() => startAcceptWithTime(context, ref, order))),
            onReject: () => unawaited(_move(() => startReject(context, ref, order))),
            onAdvance: (next) => unawaited(_move(() => startAdvance(context, ref, order, next))),
            onCancel: () => unawaited(_move(() => startCancel(context, ref, order))),
          ),
        ],
        const SizedBox(height: AppSpace.lg),
        Flexible(
          child: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (order.notes case final note?) ...[
                  OrderNoteBanner(note: note, large: true),
                  const SizedBox(height: AppSpace.lg),
                ],
                _Section(
                  title: 'restaurant.board.detail.items'.tr(),
                  child: Column(
                    children: [
                      for (final item in order.items)
                        _ItemRow(item: item, currency: money.currency),
                    ],
                  ),
                ),
                _Section(
                  title: 'restaurant.board.detail.totals'.tr(),
                  child: Column(
                    children: [
                      _MoneyRow(
                        label: 'restaurant.board.detail.subtotal'.tr(),
                        amount: money.subtotal,
                        currency: money.currency,
                      ),
                      if (money.deliveryFee != 0)
                        _MoneyRow(
                          label: 'restaurant.board.detail.delivery_fee'.tr(),
                          amount: money.deliveryFee,
                          currency: money.currency,
                        ),
                      if (money.discount != 0)
                        _MoneyRow(
                          label: 'restaurant.board.detail.discount'.tr(),
                          amount: -money.discount.abs(),
                          currency: money.currency,
                        ),
                      _MoneyRow(
                        label: 'restaurant.board.detail.total'.tr(),
                        amount: money.total,
                        currency: money.currency,
                        strong: true,
                      ),
                      const SizedBox(height: AppSpace.xs),
                      Align(
                        alignment: AlignmentDirectional.centerStart,
                        child: StatusChip(
                          label: [
                            'restaurant.board.detail.payment_method.${order.payment.method.wire}'
                                .tr(),
                            'restaurant.board.detail.payment_status.${order.payment.status}'.tr(),
                          ].join(' · '),
                          tone: order.payment.isPaid ? StatusTone.success : StatusTone.warning,
                          icon: order.payment.isCash
                              ? Icons.payments_rounded
                              : Icons.credit_card_rounded,
                        ),
                      ),
                    ],
                  ),
                ),
                _Section(
                  title: 'restaurant.board.detail.customer'.tr(),
                  child: _CustomerBlock(order: order),
                ),
                if (order.isDelivery)
                  _Section(
                    title: 'restaurant.board.detail.driver'.tr(),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        DriverLine(order: order),
                        if (order.canAssignDriver) ...[
                          const SizedBox(height: AppSpace.md),
                          AppButton(
                            key: OrderDetailKeys.assignDriver,
                            label: 'restaurant.assign.open'.tr(),
                            icon: Icons.person_add_alt_1_rounded,
                            variant: AppButtonVariant.secondary,
                            expand: true,
                            onPressed: () => unawaited(_assignDriver()),
                          ),
                        ],
                      ],
                    ),
                  ),
                _Section(
                  title: 'restaurant.board.detail.timeline'.tr(),
                  child: _loading
                      ? const SkeletonScope(
                          child: Column(
                            children: [
                              Skeleton.line(),
                              SizedBox(height: AppSpace.sm),
                              Skeleton.line(width: 180),
                            ],
                          ),
                        )
                      : order.timeline.isEmpty
                      ? Text(
                          _loadFailure == null
                              ? 'restaurant.board.detail.no_timeline'.tr()
                              : failureText(_loadFailure!),
                          style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
                        )
                      : Column(
                          children: [
                            for (final step in order.timeline) _TimelineRow(entry: step),
                          ],
                        ),
                ),
              ],
            ),
          ),
        ),
        const SizedBox(height: AppSpace.lg),
        Row(
          children: [
            Expanded(
              child: AppButton(
                label: 'restaurant.board.detail.reprint_kitchen'.tr(),
                icon: Icons.print_rounded,
                size: AppButtonSize.kitchen,
                variant: AppButtonVariant.secondary,
                isLoading: _printingKitchen,
                expand: true,
                onPressed: () => unawaited(_reprint(kitchen: true)),
              ),
            ),
            const SizedBox(width: AppSpace.md),
            Expanded(
              child: AppButton(
                label: 'restaurant.board.detail.print_receipt'.tr(),
                icon: Icons.receipt_long_rounded,
                size: AppButtonSize.kitchen,
                variant: AppButtonVariant.secondary,
                isLoading: _printingReceipt,
                expand: true,
                onPressed: () => unawaited(_reprint(kitchen: false)),
              ),
            ),
          ],
        ),
      ],
    );
  }
}

class _Section extends StatelessWidget {
  const _Section({required this.title, required this.child});

  final String title;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    return Padding(
      padding: const EdgeInsetsDirectional.only(bottom: AppSpace.xl),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(
            title.toUpperCase(),
            style: theme.textTheme.labelMedium?.copyWith(
              color: tokens.textMuted,
              letterSpacing: 1.1,
            ),
          ),
          const SizedBox(height: AppSpace.sm),
          child,
        ],
      ),
    );
  }
}

class _Fact extends StatelessWidget {
  const _Fact({required this.icon, required this.text});

  final IconData icon;
  final String text;

  @override
  Widget build(BuildContext context) {
    final tokens = AppTokens.of(context);
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Icon(icon, size: 18, color: tokens.textMuted),
        const SizedBox(width: AppSpace.xs),
        Text(text, style: Theme.of(context).textTheme.bodyMedium),
      ],
    );
  }
}

class _ItemRow extends StatelessWidget {
  const _ItemRow({required this.item, required this.currency});

  final OrderItem item;
  final String currency;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    return Padding(
      padding: const EdgeInsetsDirectional.only(bottom: AppSpace.md),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Container(
            constraints: const BoxConstraints(minWidth: 40),
            padding: const EdgeInsets.symmetric(horizontal: AppSpace.sm, vertical: AppSpace.xxs),
            decoration: BoxDecoration(color: tokens.surfaceSunken, borderRadius: AppRadius.smAll),
            child: Text(
              '${item.quantity}×',
              textAlign: TextAlign.center,
              style: theme.textTheme.titleMedium?.copyWith(fontFeatures: AppTypography.tabular),
            ),
          ),
          const SizedBox(width: AppSpace.md),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(item.name, style: theme.textTheme.titleMedium),
                for (final option in item.options)
                  Text(
                    option.group.isEmpty ? option.name : '${option.group}: ${option.name}',
                    style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
                  ),
                if (item.notes case final note?)
                  Padding(
                    padding: const EdgeInsetsDirectional.only(top: AppSpace.xs),
                    child: Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Icon(Icons.sticky_note_2_rounded, size: 16, color: tokens.warning),
                        const SizedBox(width: AppSpace.xs),
                        Expanded(
                          child: Text(
                            note,
                            style: theme.textTheme.bodyMedium?.copyWith(
                              color: tokens.warning,
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                        ),
                      ],
                    ),
                  ),
              ],
            ),
          ),
          const SizedBox(width: AppSpace.md),
          MoneyText(item.lineTotal, currency: currency, style: theme.textTheme.bodyLarge),
        ],
      ),
    );
  }
}

class _MoneyRow extends StatelessWidget {
  const _MoneyRow({
    required this.label,
    required this.amount,
    required this.currency,
    this.strong = false,
  });

  final String label;
  final int amount;
  final String currency;
  final bool strong;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final style = strong ? theme.textTheme.titleLarge : theme.textTheme.bodyLarge;
    return Padding(
      padding: const EdgeInsetsDirectional.only(bottom: AppSpace.xs),
      child: Row(
        children: [
          Expanded(child: Text(label, style: style)),
          MoneyText(amount, currency: currency, style: style),
        ],
      ),
    );
  }
}

class _CustomerBlock extends StatelessWidget {
  const _CustomerBlock({required this.order});

  final Order order;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final customer = order.customer;
    final address = order.delivery?.address;
    final where = address == null ? '' : addressLine(address);
    final muted = theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Wrap(
          spacing: AppSpace.sm,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            Text(
              customer?.name ?? 'restaurant.board.detail.guest'.tr(),
              style: theme.textTheme.titleMedium,
            ),
            if (customer?.phoneLast4 case final last4?)
              Text('••$last4', style: muted),
            if (customer != null && customer.ordersCount > 0)
              StatusChip(
                label: customer.ordersCount == 1
                    ? 'restaurant.board.first_order'.tr()
                    : 'restaurant.board.detail.orders_count'.tr(args: ['${customer.ordersCount}']),
                tone: customer.ordersCount == 1 ? StatusTone.brand : StatusTone.neutral,
              ),
          ],
        ),
        if (address != null) ...[
          const SizedBox(height: AppSpace.xs),
          if (where.isNotEmpty) Text(where, style: theme.textTheme.bodyLarge),
          if (address.directions case final directions?) Text(directions, style: muted),
          if (address.carPlate case final plate?)
            Text('restaurant.board.detail.car_plate'.tr(args: [plate]), style: muted),
        ],
      ],
    );
  }
}

class _TimelineRow extends StatelessWidget {
  const _TimelineRow({required this.entry});

  final OrderTimelineEntry entry;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final label = entry.label.isNotEmpty ? entry.label : entry.status.labelKey.tr();
    return Padding(
      padding: const EdgeInsetsDirectional.only(bottom: AppSpace.sm),
      child: Row(
        children: [
          Icon(Icons.circle, size: 10, color: theme.colorScheme.primary),
          const SizedBox(width: AppSpace.md),
          Expanded(child: Text(label, style: theme.textTheme.bodyLarge)),
          Text(
            DateFormat.Hm().format(entry.at.toLocal()),
            style: theme.textTheme.bodyMedium?.copyWith(
              color: tokens.textMuted,
              fontFeatures: AppTypography.tabular,
            ),
          ),
        ],
      ),
    );
  }
}
