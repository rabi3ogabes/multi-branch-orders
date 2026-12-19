/// Drive-thru "At a time I choose": the pickup times a branch offers,
/// grouped by day, and the labels that name a chosen time.
library;

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/data_providers.dart';
import '../data/models.dart';
import '../shared/failure_text.dart';
import '../shared/formatters.dart';
import '../shared/ltr.dart';
import '../shared/soft_section.dart';
import '../storefront/feature_kit.dart';

/// Stable keys for tests.
abstract final class PickupKeys {
  static const sheet = ValueKey('pickup.sheet');
  static const loading = ValueKey('pickup.loading');
  static const empty = ValueKey('pickup.empty');

  /// The chip for the pickup time [at].
  static ValueKey<String> time(DateTime at) =>
      ValueKey('pickup.time.${at.toUtc().toIso8601String()}');
}

/// The pickup times [branchId] offers, fetched each time the sheet opens
/// (they move on every quarter hour).
final pickupTimesProvider = FutureProvider.autoDispose.family<PickupTimes, int>(
  (ref, branchId) => ref.watch(customerApiProvider).pickupTimes(branchId),
  retry: featureRetry,
);

/// One day of pickup times: the local day (midnight) and its times.
typedef PickupDay = ({DateTime day, List<DateTime> times});

/// Days from [now]'s local date to [at]'s: 0 today, 1 tomorrow.
int pickupDayOffset(DateTime at, {DateTime? now}) {
  final local = at.toLocal();
  final today = (now ?? DateTime.now()).toLocal();
  // Calendar days, whatever daylight saving does to the hours between.
  return DateTime.utc(local.year, local.month, local.day)
      .difference(DateTime.utc(today.year, today.month, today.day))
      .inDays;
}

/// [times] grouped by their local day, in order. The branch's day and the
/// phone's are the same in practice (both on the branch's clock); a phone
/// elsewhere sees the times on its own clock.
List<PickupDay> pickupDays(List<DateTime> times) {
  final days = <PickupDay>[];
  for (final at in [...times]..sort()) {
    final local = at.toLocal();
    final day = DateTime(local.year, local.month, local.day);
    if (days.isEmpty || days.last.day != day) {
      days.add((day: day, times: <DateTime>[]));
    }
    days.last.times.add(at);
  }
  return days;
}

/// "Today", "Tomorrow", else the date, for the day of [at].
String pickupDayLabel(DateTime at, {DateTime? now}) => switch (pickupDayOffset(at, now: now)) {
  0 => 'customer.drive_thru.pickup_today'.tr(),
  1 => 'customer.drive_thru.pickup_tomorrow'.tr(),
  _ => shortDate(at),
};

/// "Today · 19:30": the day and the time of [at], on the phone's clock.
String pickupTimeLabel(DateTime at, {DateTime? now}) =>
    'customer.drive_thru.pickup_day_at'.tr(args: [pickupDayLabel(at, now: now), clockTime(at)]);

/// "Pickup time": [branchId]'s times as chips under "Today" and "Tomorrow",
/// [selected] highlighted. Returns the time tapped (UTC), or null when
/// dismissed.
Future<DateTime?> showPickupTimeSheet(
  BuildContext context, {
  required int branchId,
  DateTime? selected,
}) => showAppSheet<DateTime>(
  context,
  builder: (_) => _PickupTimeSheet(branchId: branchId, selected: selected),
);

class _PickupTimeSheet extends ConsumerWidget {
  const _PickupTimeSheet({required this.branchId, this.selected});

  final int branchId;
  final DateTime? selected;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final async = ref.watch(pickupTimesProvider(branchId));
    final offered = async.value;
    final now = DateTime.now();

    final Widget body;
    if (offered != null && offered.isEmpty) {
      body = Padding(
        key: PickupKeys.empty,
        padding: const EdgeInsets.symmetric(vertical: AppSpace.lg),
        child: EmptyState(
          icon: Icons.event_busy_rounded,
          title: 'customer.drive_thru.pickup_none'.tr(),
        ),
      );
    } else if (offered != null) {
      final days = pickupDays(offered.times);
      body = Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final (i, day) in days.indexed) ...[
            if (i > 0) const SizedBox(height: AppSpace.xl),
            Semantics(
              header: true,
              child: Text(
                pickupDayLabel(day.day, now: now),
                style: theme.textTheme.titleSmall?.copyWith(
                  color: FreshStyle.of(context).ink,
                  fontWeight: FontWeight.w800,
                ),
              ),
            ),
            const SizedBox(height: AppSpace.sm),
            Wrap(
              spacing: AppSpace.sm,
              runSpacing: AppSpace.sm,
              children: [
                for (final at in day.times)
                  _TimeChip(
                    key: PickupKeys.time(at),
                    at: at,
                    label: pickupTimeLabel(at, now: now),
                    selected: selected?.isAtSameMomentAs(at) ?? false,
                    onTap: () => Navigator.of(context).pop(at),
                  ),
              ],
            ),
          ],
        ],
      );
    } else if (async.hasError && !async.isLoading) {
      body = ErrorState(
        title: failureText(async.error!),
        retryLabel: 'actions.retry'.tr(),
        onRetry: () => ref.invalidate(pickupTimesProvider(branchId)),
      );
    } else {
      body = SkeletonScope(
        key: PickupKeys.loading,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Skeleton.line(width: 72),
            const SizedBox(height: AppSpace.sm),
            Wrap(
              spacing: AppSpace.sm,
              runSpacing: AppSpace.sm,
              children: [
                for (var i = 0; i < 8; i++)
                  const Skeleton(width: 84, height: 48, radius: AppRadius.pill),
              ],
            ),
          ],
        ),
      );
    }

    return SingleChildScrollView(
      key: PickupKeys.sheet,
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              const SoftIconDisc(icon: Icons.schedule_rounded, size: 48),
              const SizedBox(width: AppSpace.md),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Semantics(
                      header: true,
                      child: Text(
                        'customer.drive_thru.pickup_title'.tr(),
                        style: theme.textTheme.headlineSmall?.copyWith(
                          fontWeight: FontWeight.w800,
                          letterSpacing: -0.4,
                        ),
                      ),
                    ),
                    Text(
                      'customer.drive_thru.start_scheduled_hint'.tr(),
                      style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
                    ),
                  ],
                ),
              ),
            ],
          ),
          const SizedBox(height: AppSpace.xl),
          body,
        ],
      ),
    );
  }
}

/// One pickup time, "19:30": a pill the brand colour fills when chosen.
class _TimeChip extends StatelessWidget {
  const _TimeChip({
    super.key,
    required this.at,
    required this.label,
    required this.selected,
    required this.onTap,
  });

  final DateTime at;

  /// "Today · 19:30", for screen readers.
  final String label;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final primary = theme.colorScheme.primary;
    return Semantics(
      button: true,
      selected: selected,
      label: label,
      onTap: onTap,
      child: ExcludeSemantics(
        child: Material(
          color: selected ? primary : fresh.tileHi,
          shape: RoundedRectangleBorder(
            borderRadius: AppRadius.pillAll,
            side: BorderSide(color: selected ? primary : fresh.tileHi, width: 2),
          ),
          clipBehavior: Clip.antiAlias,
          child: InkWell(
            onTap: onTap,
            child: ConstrainedBox(
              constraints: const BoxConstraints(minWidth: 84, minHeight: 48),
              child: Padding(
                padding: const EdgeInsets.symmetric(horizontal: AppSpace.md),
                child: Center(
                  widthFactor: 1,
                  child: Ltr(
                    child: Text(
                      clockTime(at),
                      style: theme.textTheme.titleSmall?.copyWith(
                        color: selected ? theme.colorScheme.onPrimary : fresh.ink,
                        fontWeight: FontWeight.w700,
                        fontFeatures: AppTypography.tabular,
                      ),
                    ),
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
