import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/models.dart';
import '../shared/formatters.dart';
import '../shared/ltr.dart';
import 'address_text.dart';

/// The label key and tone for a stop's order status.
(String, StatusTone) stopStatusOf(TripStop stop) => switch (stop.status) {
  'delivered' => ('driver.stop_status.delivered', StatusTone.success),
  'failed_delivery' => ('driver.stop_status.failed', StatusTone.danger),
  'arrived' => ('driver.stop_status.arrived', StatusTone.info),
  'picked_up' || 'on_the_way' => ('driver.stop_status.on_the_way', StatusTone.brand),
  _ when stop.isFinal => ('driver.stop_status.cancelled', StatusTone.neutral),
  _ when stop.ready => ('driver.stop_status.ready', StatusTone.success),
  _ => ('driver.stop_status.preparing', StatusTone.warning),
};

/// The ordered stops of a trip (a batch shows several). The current stop is
/// highlighted; finished ones are dimmed.
class StopsList extends StatelessWidget {
  const StopsList({
    super.key,
    required this.trip,
    this.showReadiness = false,
    this.onTapStop,
  });

  final Trip trip;

  /// Before pickup: a ready badge per order instead of the delivery status.
  final bool showReadiness;
  final ValueChanged<TripStop>? onTapStop;

  @override
  Widget build(BuildContext context) {
    final current = trip.currentStop;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final (index, stop) in trip.stops.indexed) ...[
          if (index > 0) const SizedBox(height: AppSpace.sm),
          _StopTile(
            key: ValueKey('stop-${stop.orderCode}'),
            stop: stop,
            currency: trip.currency,
            isCurrent: !showReadiness && stop.orderCode == current?.orderCode,
            showReadiness: showReadiness,
            onTap: onTapStop == null ? null : () => onTapStop!(stop),
          ),
        ],
      ],
    );
  }
}

class _StopTile extends StatelessWidget {
  const _StopTile({
    super.key,
    required this.stop,
    required this.currency,
    required this.isCurrent,
    required this.showReadiness,
    this.onTap,
  });

  final TripStop stop;
  final String currency;
  final bool isCurrent;
  final bool showReadiness;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final scheme = theme.colorScheme;
    final (statusKey, tone) = showReadiness
        ? (stop.ready
              ? ('driver.stop_status.ready', StatusTone.success)
              : ('driver.stop_status.preparing', StatusTone.warning))
        : stopStatusOf(stop);
    final place = stop.address.area ?? addressPlace(stop.address);

    return Opacity(
      opacity: stop.isFinal && !showReadiness ? 0.55 : 1,
      child: Material(
        color: tokens.surfaceRaised,
        shape: RoundedRectangleBorder(
          borderRadius: AppRadius.lgAll,
          side: BorderSide(
            color: isCurrent ? scheme.primary : tokens.border.withValues(alpha: 0.6),
            width: isCurrent ? 2 : 1,
          ),
        ),
        child: InkWell(
          onTap: onTap,
          borderRadius: AppRadius.lgAll,
          child: Padding(
            padding: const EdgeInsets.all(AppSpace.md),
            child: Row(
              children: [
                _SequenceBadge(sequence: stop.sequence, active: isCurrent),
                const SizedBox(width: AppSpace.md),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Wrap(
                        spacing: AppSpace.sm,
                        runSpacing: AppSpace.xs,
                        crossAxisAlignment: WrapCrossAlignment.center,
                        children: [
                          Ltr(
                            child: Text(
                              stop.orderCode,
                              style: theme.textTheme.titleMedium?.copyWith(
                                fontFeatures: AppTypography.tabular,
                              ),
                            ),
                          ),
                          StatusChip(label: statusKey.tr(), tone: tone),
                        ],
                      ),
                      if (place.isNotEmpty) ...[
                        const SizedBox(height: AppSpace.xxs),
                        Text(
                          place,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
                        ),
                      ],
                    ],
                  ),
                ),
                const SizedBox(width: AppSpace.sm),
                Column(
                  crossAxisAlignment: CrossAxisAlignment.end,
                  children: [
                    if (stop.isCash)
                      Text(
                        formatMoney(
                          stop.cashToCollect,
                          currency,
                          locale: Localizations.localeOf(context).languageCode,
                        ),
                        style: theme.textTheme.titleSmall?.copyWith(
                          color: tokens.warning,
                          fontFeatures: AppTypography.tabular,
                        ),
                      )
                    else
                      Text(
                        'driver.trip.paid'.tr(),
                        style: theme.textTheme.labelMedium?.copyWith(color: tokens.success),
                      ),
                    const SizedBox(height: AppSpace.xxs),
                    Text(
                      'driver.trip.items'.tr(args: ['${stop.itemsCount}']),
                      style: theme.textTheme.bodySmall,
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

class _SequenceBadge extends StatelessWidget {
  const _SequenceBadge({required this.sequence, required this.active});

  final int sequence;
  final bool active;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final tokens = AppTokens.of(context);
    final bg = active ? scheme.primary : tokens.surfaceSunken;
    final fg = active ? scheme.onPrimary : scheme.onSurface;
    return Container(
      width: 36,
      height: 36,
      alignment: Alignment.center,
      decoration: BoxDecoration(color: bg, shape: BoxShape.circle),
      child: Text(
        '$sequence',
        style: Theme.of(context).textTheme.titleMedium?.copyWith(color: fg),
      ),
    );
  }
}
