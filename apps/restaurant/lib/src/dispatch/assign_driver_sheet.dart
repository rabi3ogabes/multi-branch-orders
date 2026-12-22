import 'dart:async';

import 'package:core/core.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/data_providers.dart';
import '../data/models.dart';
import '../shared/failure_text.dart';

abstract final class AssignDriverKeys {
  static ValueKey<String> driver(int id) => ValueKey('assign-driver-$id');
  static const refresh = Key('assign-driver-refresh');
}

/// Opens the driver picker for [order]. Returns the updated order once a
/// driver took it, or null when the sheet was closed.
Future<Order?> showAssignDriverSheet(BuildContext context, Order order) =>
    showAppSheet<Order>(context, builder: (_) => AssignDriverSheet(order: order));

/// Who is online right now and how many orders each one already carries,
/// the best pick first; one tap hands the order over.
class AssignDriverSheet extends ConsumerStatefulWidget {
  const AssignDriverSheet({super.key, required this.order});

  final Order order;

  @override
  ConsumerState<AssignDriverSheet> createState() => _AssignDriverSheetState();
}

class _AssignDriverSheetState extends ConsumerState<AssignDriverSheet> {
  List<BranchDriver>? _drivers;
  AppFailure? _failure;
  bool _loading = true;
  int? _assigning;

  @override
  void initState() {
    super.initState();
    unawaited(_load());
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    final result = await ref.read(restaurantApiProvider).branchDrivers(widget.order.branchId);
    if (!mounted) return;
    setState(() {
      _loading = false;
      switch (result) {
        case Success(:final value):
          _drivers = value;
          _failure = null;
        case Failure(:final failure):
          _failure = failure;
      }
    });
  }

  Future<void> _assign(BranchDriver driver) async {
    if (_assigning != null) return;
    final messenger = ScaffoldMessenger.maybeOf(context);
    final navigator = Navigator.of(context);
    setState(() => _assigning = driver.id);
    final result = await ref.read(restaurantApiProvider).assignDriver(widget.order.code, driver.id);
    if (!mounted) return;
    switch (result) {
      case Success(:final value):
        messenger
          ?..hideCurrentSnackBar()
          ..showSnackBar(
            SnackBar(
              content: Text('restaurant.assign.done'.tr(args: [driver.name, widget.order.code])),
              behavior: SnackBarBehavior.floating,
            ),
          );
        navigator.pop(value);
      case Failure(:final failure):
        setState(() => _assigning = null);
        messenger
          ?..hideCurrentSnackBar()
          ..showSnackBar(
            SnackBar(content: Text(failureText(failure)), behavior: SnackBarBehavior.floating),
          );
        unawaited(_load());
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final drivers = _drivers;

    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Row(
          children: [
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    'restaurant.assign.title'.tr(),
                    style: theme.textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w800),
                  ),
                  const SizedBox(height: AppSpace.xs),
                  Text(
                    'restaurant.assign.subtitle'.tr(args: [widget.order.code]),
                    style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
                  ),
                ],
              ),
            ),
            IconButton(
              key: AssignDriverKeys.refresh,
              tooltip: 'restaurant.assign.refresh'.tr(),
              onPressed: _loading ? null : () => unawaited(_load()),
              icon: _loading
                  ? const SizedBox.square(dimension: 20, child: CircularProgressIndicator(strokeWidth: 2.5))
                  : const Icon(Icons.refresh_rounded),
            ),
          ],
        ),
        const SizedBox(height: AppSpace.lg),
        if (drivers == null && _loading)
          const SkeletonScope(
            child: Column(
              children: [
                Skeleton.line(height: 72),
                SizedBox(height: AppSpace.md),
                Skeleton.line(height: 72),
                SizedBox(height: AppSpace.md),
                Skeleton.line(height: 72),
              ],
            ),
          )
        else if (drivers == null)
          ErrorState(
            title: 'restaurant.assign.error_title'.tr(),
            message: _failure == null ? null : failureText(_failure!),
            retryLabel: 'restaurant.assign.retry'.tr(),
            onRetry: () => unawaited(_load()),
          )
        else if (drivers.isEmpty)
          EmptyState(
            icon: Icons.two_wheeler_rounded,
            title: 'restaurant.assign.empty_title'.tr(),
            message: 'restaurant.assign.empty_message'.tr(),
          )
        else
          Flexible(
            child: ListView.separated(
              shrinkWrap: true,
              itemCount: drivers.length,
              separatorBuilder: (_, _) => const SizedBox(height: AppSpace.md),
              itemBuilder: (context, i) {
                final driver = drivers[i];
                return _DriverTile(
                  key: AssignDriverKeys.driver(driver.id),
                  driver: driver,
                  assigning: _assigning == driver.id,
                  locked: _assigning != null && _assigning != driver.id,
                  onAssign: driver.assignable ? () => unawaited(_assign(driver)) : null,
                );
              },
            ),
          ),
      ],
    );
  }
}

class _DriverTile extends StatelessWidget {
  const _DriverTile({
    super.key,
    required this.driver,
    required this.assigning,
    required this.locked,
    required this.onAssign,
  });

  final BranchDriver driver;
  final bool assigning;
  final bool locked;
  final VoidCallback? onAssign;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final tokens = AppTokens.of(context);
    final enabled = onAssign != null && !locked;

    final facts = <String>[
      if (driver.distanceKm case final km?) 'restaurant.assign.distance'.tr(args: [km.toStringAsFixed(1)]),
      if (driver.live)
        'restaurant.assign.online'.tr()
      else if (driver.lastSeenAt case final seen?)
        'restaurant.assign.last_seen'.tr(args: [_ago(seen)])
      else
        'restaurant.assign.not_seen'.tr(),
    ];

    return AnimatedOpacity(
      duration: AppMotion.base,
      opacity: driver.assignable && !locked ? 1 : 0.55,
      child: Material(
        color: tokens.surfaceRaised,
        shape: RoundedRectangleBorder(
          borderRadius: AppRadius.lgAll,
          side: BorderSide(color: assigning ? scheme.primary : tokens.border, width: assigning ? 2 : 1),
        ),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: enabled ? onAssign : null,
          child: Padding(
            padding: const EdgeInsetsDirectional.symmetric(horizontal: AppSpace.lg, vertical: AppSpace.md),
            child: Row(
              children: [
                _Avatar(name: driver.name, live: driver.live, vehicle: driver.vehicle),
                const SizedBox(width: AppSpace.md),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        driver.name,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700),
                      ),
                      const SizedBox(height: 2),
                      Text(
                        facts.join('  ·  '),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: theme.textTheme.bodyMedium?.copyWith(
                          color: driver.live ? tokens.success : tokens.textMuted,
                        ),
                      ),
                      if (driver.busy case final busy?) ...[
                        const SizedBox(height: AppSpace.xs),
                        StatusChip(
                          label: 'restaurant.assign.busy_${busy.wire}'.tr(),
                          tone: StatusTone.warning,
                          icon: busy == DriverBusy.notReporting
                              ? Icons.location_disabled_rounded
                              : Icons.route_rounded,
                        ),
                      ] else if (driver.here && driver.activeOrders > 0) ...[
                        const SizedBox(height: AppSpace.xs),
                        StatusChip(
                          label: 'restaurant.assign.collecting_here'.tr(),
                          tone: StatusTone.info,
                          icon: Icons.storefront_rounded,
                        ),
                      ],
                    ],
                  ),
                ),
                const SizedBox(width: AppSpace.md),
                _OrdersCount(count: driver.activeOrders),
                if (driver.assignable) ...[
                  const SizedBox(width: AppSpace.md),
                  SizedBox(
                    height: 48,
                    child: FilledButton(
                      onPressed: enabled ? onAssign : null,
                      child: assigning
                          ? SizedBox.square(
                              dimension: 20,
                              child: CircularProgressIndicator(strokeWidth: 2.5, color: scheme.onPrimary),
                            )
                          : Text('restaurant.assign.action'.tr()),
                    ),
                  ),
                ],
              ],
            ),
          ),
        ),
      ),
    );
  }

  static String _ago(DateTime at) {
    final minutes = DateTime.now().difference(at.toLocal()).inMinutes;
    if (minutes < 60) return 'restaurant.assign.minutes'.tr(args: ['${minutes < 1 ? 1 : minutes}']);
    return 'restaurant.assign.hours'.tr(args: ['${minutes ~/ 60}']);
  }
}

/// The driver's initial with a green dot while their phone is live.
class _Avatar extends StatelessWidget {
  const _Avatar({required this.name, required this.live, this.vehicle});

  final String name;
  final bool live;
  final String? vehicle;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final tokens = AppTokens.of(context);
    final initial = name.trim().isEmpty ? '?' : name.trim().characters.first.toUpperCase();
    return SizedBox.square(
      dimension: 48,
      child: Stack(
        clipBehavior: Clip.none,
        children: [
          CircleAvatar(
            radius: 24,
            backgroundColor: scheme.primaryContainer,
            foregroundColor: scheme.onPrimaryContainer,
            child: Text(initial, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 20)),
          ),
          PositionedDirectional(
            end: -2,
            bottom: -2,
            child: Container(
              padding: const EdgeInsets.all(3),
              decoration: BoxDecoration(
                color: tokens.surfaceRaised,
                shape: BoxShape.circle,
              ),
              child: Icon(
                vehicle == 'car' ? Icons.directions_car_rounded : Icons.two_wheeler_rounded,
                size: 14,
                color: live ? tokens.success : tokens.textMuted,
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// How many orders the driver carries now: green when free, amber when
/// they already have some.
class _OrdersCount extends StatelessWidget {
  const _OrdersCount({required this.count});

  final int count;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final free = count == 0;
    final (Color bg, Color fg) = free ? (tokens.successSoft, tokens.success) : (tokens.warningSoft, tokens.warning);
    return Semantics(
      label: 'restaurant.assign.orders'.plural(count),
      excludeSemantics: true,
      child: Container(
        constraints: const BoxConstraints(minWidth: 64),
        padding: const EdgeInsetsDirectional.symmetric(horizontal: AppSpace.sm, vertical: AppSpace.xs),
        decoration: BoxDecoration(color: bg, borderRadius: AppRadius.mdAll),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(
              '$count',
              style: theme.textTheme.titleLarge?.copyWith(
                color: fg,
                fontWeight: FontWeight.w800,
                fontFeatures: AppTypography.tabular,
              ),
            ),
            Text(
              free ? 'restaurant.assign.free'.tr() : 'restaurant.assign.orders_label'.plural(count),
              style: theme.textTheme.labelSmall?.copyWith(color: fg),
            ),
          ],
        ),
      ),
    );
  }
}
