import 'dart:async';

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/models.dart';
import '../shared/ltr.dart';

/// Keys for widget tests.
abstract final class PickupSheetKeys {
  static const confirm = ValueKey('pickup-confirm');

  static ValueKey<String> check(String orderCode) => ValueKey('pickup-check-$orderCode');
}

/// Asks the driver to tick every order code against the bags in hand.
/// Returns the codes once all are ticked and confirmed, or null.
Future<List<String>?> showPickupSheet(BuildContext context, Trip trip) =>
    showAppSheet<List<String>>(
      context,
      title: 'driver.pickup.title'.tr(),
      builder: (_) => PickupSheet(trip: trip),
    );

class PickupSheet extends StatefulWidget {
  const PickupSheet({super.key, required this.trip});

  final Trip trip;

  @override
  State<PickupSheet> createState() => _PickupSheetState();
}

class _PickupSheetState extends State<PickupSheet> {
  final Set<String> _checked = {};

  List<TripStop> get _stops => [
    for (final stop in widget.trip.stops)
      if (!stop.isFinal) stop,
  ];

  bool get _allChecked => _stops.every((stop) => _checked.contains(stop.orderCode));

  void _toggle(String code) {
    unawaited(AppHaptics.tap());
    setState(() {
      if (!_checked.remove(code)) _checked.add(code);
    });
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final stops = _stops;

    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(
          'driver.pickup.hint'.tr(),
          style: theme.textTheme.bodyLarge?.copyWith(color: tokens.textMuted),
        ),
        const SizedBox(height: AppSpace.lg),
        Flexible(
          child: ListView.separated(
            shrinkWrap: true,
            itemCount: stops.length,
            separatorBuilder: (_, _) => const SizedBox(height: AppSpace.sm),
            itemBuilder: (context, index) {
              final stop = stops[index];
              final checked = _checked.contains(stop.orderCode);
              return Material(
                color: checked ? tokens.successSoft : tokens.surfaceRaised,
                shape: RoundedRectangleBorder(
                  borderRadius: AppRadius.lgAll,
                  side: BorderSide(
                    color: checked ? tokens.success : tokens.border.withValues(alpha: 0.6),
                  ),
                ),
                clipBehavior: Clip.antiAlias,
                child: CheckboxListTile(
                  key: PickupSheetKeys.check(stop.orderCode),
                  value: checked,
                  onChanged: (_) => _toggle(stop.orderCode),
                  controlAffinity: ListTileControlAffinity.leading,
                  contentPadding: const EdgeInsetsDirectional.only(
                    start: AppSpace.sm,
                    end: AppSpace.lg,
                  ),
                  minVerticalPadding: AppSpace.md,
                  title: Ltr(
                    child: Text(
                      stop.orderCode,
                      textAlign: TextAlign.start,
                      style: theme.textTheme.headlineSmall?.copyWith(
                        fontFeatures: AppTypography.tabular,
                        letterSpacing: 1.2,
                      ),
                    ),
                  ),
                  subtitle: Text(
                    [
                      'driver.trip.items'.tr(args: ['${stop.itemsCount}']),
                      if (stop.notes != null) stop.notes!,
                    ].join(' · '),
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                  ),
                  secondary: stop.ready
                      ? null
                      : StatusChip(
                          label: 'driver.stop_status.preparing'.tr(),
                          tone: StatusTone.warning,
                        ),
                ),
              );
            },
          ),
        ),
        const SizedBox(height: AppSpace.xl),
        AppButton(
          key: PickupSheetKeys.confirm,
          label: _allChecked
              ? 'driver.pickup.confirm'.tr()
              : 'driver.pickup.remaining'.tr(
                  args: ['${stops.length - _checked.length}'],
                ),
          icon: Icons.shopping_bag_rounded,
          size: AppButtonSize.kitchen,
          expand: true,
          onPressed: _allChecked && stops.isNotEmpty
              // The server wants every code of the trip, exactly.
              ? () => Navigator.of(context).pop(widget.trip.orderCodes)
              : null,
        ),
      ],
    );
  }
}
