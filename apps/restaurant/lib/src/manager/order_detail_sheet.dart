import 'package:core/core.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/models.dart';
import '../shared/failure_text.dart';
import '../shared/ltr.dart';
import '../shell/branch_status_pill.dart';
import 'manager_logic.dart';
import 'manager_providers.dart';

/// Opens a read-only order: items, notes, money, payment and timeline.
Future<void> showOrderDetailSheet(BuildContext context, {required String code}) =>
    showAppSheet<void>(
      context,
      title: 'restaurant.manager.detail_title'.tr(args: [code]),
      builder: (_) => OrderDetailSheet(code: code),
    );

class OrderDetailSheet extends ConsumerWidget {
  const OrderDetailSheet({super.key, required this.code});

  final String code;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final detail = ref.watch(orderDetailProvider(code));
    final result = detail.value;
    if (result == null) {
      if (detail.hasError) {
        return ErrorState(
          title: 'restaurant.manager.detail_error'.tr(),
          retryLabel: 'actions.retry'.tr(),
          onRetry: () => ref.invalidate(orderDetailProvider(code)),
        );
      }
      return const SizedBox(
        height: 240,
        child: Center(child: CircularProgressIndicator()),
      );
    }
    return switch (result) {
      Success(value: final order) => SingleChildScrollView(child: _OrderDetail(order: order)),
      Failure(:final failure) => ErrorState(
        title: 'restaurant.manager.detail_error'.tr(),
        message: failureText(failure),
        retryLabel: 'actions.retry'.tr(),
        onRetry: () => ref.invalidate(orderDetailProvider(code)),
      ),
    };
  }
}

/// Colour family for an order status pill.
StatusTone orderStatusTone(OrderStatus status) {
  if (status == OrderStatus.delivered) return StatusTone.success;
  if (status == OrderStatus.refunded) return StatusTone.warning;
  if (status.isCancellation || status == OrderStatus.failedDelivery) return StatusTone.danger;
  return StatusTone.info;
}

/// "16 Dec · 13:04" in the current language (digits of the time stay Latin).
String orderDateTime(BuildContext context, DateTime time) {
  final local = time.toLocal();
  return '${MaterialLocalizations.of(context).formatShortMonthDay(local)} · ${clockTime(local)}';
}

/// Why an order ended, in the reader's language. The server keeps a code
/// (`too_busy`); a reason written by hand is shown as it is.
String cancelReasonText(String reason, {bool rejected = false}) {
  if (!_reasonCode.hasMatch(reason)) return reason;
  // "Too busy" is worded for a reject and for a cancel; the other list has
  // the codes only it knows.
  final groups = rejected ? const ['reject', 'cancel'] : const ['cancel', 'reject'];
  for (final group in groups) {
    final key = 'restaurant.${group}_reasons.$reason';
    final translated = key.tr();
    // A missing key comes back as itself.
    if (translated != key) return translated;
  }
  return reason;
}

final RegExp _reasonCode = RegExp(r'^[a-z_]+$');

class _OrderDetail extends StatelessWidget {
  const _OrderDetail({required this.order});

  final Order order;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final money = order.money;
    final customer = order.customer;
    final notes = order.notes;
    final cancelReason = order.cancelReason;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Wrap(
          spacing: AppSpace.sm,
          runSpacing: AppSpace.sm,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            StatusChip(
              label: order.statusLabel,
              tone: orderStatusTone(order.status),
              large: true,
            ),
            StatusChip(
              label: orderTypeLabelKey(order.type).tr(),
              icon: switch (order.type) {
                OrderType.delivery => Icons.delivery_dining_rounded,
                OrderType.driveThru => Icons.directions_car_rounded,
                OrderType.pickup || OrderType.unknown => Icons.storefront_rounded,
              },
              large: true,
            ),
            Text(
              orderDateTime(context, order.timing.placedAt),
              style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
            ),
          ],
        ),
        if (customer != null && customer.name != null) ...[
          const SizedBox(height: AppSpace.lg),
          _Line(
            icon: Icons.person_rounded,
            label: customer.name!,
            trailing: customer.isFirstOrder
                ? 'restaurant.manager.first_order'.tr()
                : 'restaurant.manager.orders_count'.tr(args: ['${customer.ordersCount}']),
          ),
        ],
        const SizedBox(height: AppSpace.xl),
        _Heading('restaurant.manager.items'.tr()),
        for (final item in order.items) _ItemLine(item: item, currency: money.currency),
        if (notes != null) ...[
          const SizedBox(height: AppSpace.md),
          _Callout(
            icon: Icons.sticky_note_2_rounded,
            title: 'restaurant.manager.notes'.tr(),
            text: notes,
            color: tokens.warning,
            background: tokens.warningSoft,
          ),
        ],
        if (cancelReason != null) ...[
          const SizedBox(height: AppSpace.md),
          _Callout(
            icon: Icons.cancel_rounded,
            title: 'restaurant.manager.cancel_reason'.tr(),
            text: cancelReasonText(cancelReason, rejected: order.status == OrderStatus.rejected),
            color: tokens.danger,
            background: tokens.dangerSoft,
          ),
        ],
        const SizedBox(height: AppSpace.xl),
        _Heading('restaurant.manager.payment'.tr()),
        _AmountRow(label: 'restaurant.manager.subtotal'.tr(), amount: money.subtotal, currency: money.currency),
        if (money.deliveryFee > 0)
          _AmountRow(
            label: 'restaurant.manager.delivery_fee'.tr(),
            amount: money.deliveryFee,
            currency: money.currency,
          ),
        if (money.discount > 0)
          _AmountRow(
            label: 'restaurant.manager.discount'.tr(),
            amount: -money.discount,
            currency: money.currency,
          ),
        const Divider(height: AppSpace.xl),
        _AmountRow(
          label: 'restaurant.manager.total'.tr(),
          amount: money.total,
          currency: money.currency,
          emphasis: true,
        ),
        const SizedBox(height: AppSpace.sm),
        _Line(
          icon: order.payment.isCash ? Icons.payments_rounded : Icons.credit_card_rounded,
          label: order.payment.isCash
              ? 'restaurant.manager.pay_cash'.tr()
              : 'restaurant.manager.pay_card'.tr(),
          trailing: 'restaurant.manager.payment_${order.payment.status}'.tr(),
        ),
        if (order.timeline.isNotEmpty) ...[
          const SizedBox(height: AppSpace.xl),
          _Heading('restaurant.manager.timeline'.tr()),
          for (final entry in order.timeline)
            _Line(
              icon: Icons.circle,
              iconSize: 10,
              label: entry.label.isEmpty ? entry.status.labelKey.tr() : entry.label,
              trailing: orderDateTime(context, entry.at),
            ),
        ],
      ],
    );
  }
}

class _Heading extends StatelessWidget {
  const _Heading(this.text);

  final String text;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: AppSpace.sm),
      child: Semantics(
        header: true,
        child: Text(text, style: Theme.of(context).textTheme.titleMedium),
      ),
    );
  }
}

class _ItemLine extends StatelessWidget {
  const _ItemLine({required this.item, required this.currency});

  final OrderItem item;
  final String currency;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final notes = item.notes;
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: AppSpace.sm),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Container(
            constraints: const BoxConstraints(minWidth: 36),
            padding: const EdgeInsets.symmetric(horizontal: AppSpace.sm, vertical: AppSpace.xxs),
            decoration: BoxDecoration(color: tokens.surfaceSunken, borderRadius: AppRadius.smAll),
            child: Text(
              '${item.quantity}×',
              textAlign: TextAlign.center,
              style: theme.textTheme.labelLarge?.copyWith(fontFeatures: AppTypography.tabular),
            ),
          ),
          const SizedBox(width: AppSpace.md),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(item.name, style: theme.textTheme.bodyLarge),
                for (final option in item.options)
                  Text(
                    option.group.isEmpty ? option.name : '${option.group}: ${option.name}',
                    style: theme.textTheme.bodySmall,
                  ),
                if (notes != null)
                  Text(
                    notes,
                    style: theme.textTheme.bodySmall?.copyWith(color: tokens.warning),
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

class _AmountRow extends StatelessWidget {
  const _AmountRow({
    required this.label,
    required this.amount,
    required this.currency,
    this.emphasis = false,
  });

  final String label;
  final int amount;
  final String currency;
  final bool emphasis;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final style = emphasis ? theme.textTheme.titleLarge : theme.textTheme.bodyLarge;
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: AppSpace.xs),
      child: Row(
        children: [
          Expanded(child: Text(label, style: style)),
          MoneyText(amount, currency: currency, style: style),
        ],
      ),
    );
  }
}

class _Line extends StatelessWidget {
  const _Line({required this.icon, required this.label, this.trailing, this.iconSize = 20});

  final IconData icon;
  final String label;
  final String? trailing;
  final double iconSize;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final trailingText = trailing;
    return ConstrainedBox(
      constraints: const BoxConstraints(minHeight: 40),
      child: Row(
        children: [
          SizedBox(
            width: 24,
            child: Icon(icon, size: iconSize, color: tokens.textMuted),
          ),
          const SizedBox(width: AppSpace.md),
          Expanded(child: Text(label, style: theme.textTheme.bodyLarge)),
          if (trailingText != null)
            Ltr(
              child: Text(
                trailingText,
                style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
              ),
            ),
        ],
      ),
    );
  }
}

class _Callout extends StatelessWidget {
  const _Callout({
    required this.icon,
    required this.title,
    required this.text,
    required this.color,
    required this.background,
  });

  final IconData icon;
  final String title;
  final String text;
  final Color color;
  final Color background;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Container(
      padding: const EdgeInsets.all(AppSpace.md),
      decoration: BoxDecoration(color: background, borderRadius: AppRadius.mdAll),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(icon, color: color),
          const SizedBox(width: AppSpace.md),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(title, style: theme.textTheme.labelLarge?.copyWith(color: color)),
                const SizedBox(height: AppSpace.xxs),
                Text(text, style: theme.textTheme.bodyLarge),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
