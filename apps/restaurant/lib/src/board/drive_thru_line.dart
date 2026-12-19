import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/models.dart';
import '../shared/ltr.dart';
import 'order_summary.dart';

/// Keys the widget tests look for.
abstract final class DriveThruKeys {
  static const line = Key('drive-thru-line');
  static const plate = Key('drive-thru-plate');
  static const onTheWay = Key('drive-thru-on-the-way');
  static const arrived = Key('drive-thru-arrived');
}

/// What the drive-thru customer said last: nothing yet, "on my way", or
/// "I'm here". Pure, so the card and its tests agree.
enum DriveThruStage {
  waiting,
  onTheWay,
  arrived;

  static DriveThruStage of(DriveThru driveThru) {
    if (driveThru.hasArrived) return arrived;
    if (driveThru.isOnTheWay) return onTheWay;
    return waiting;
  }
}

/// The pill text for [driveThru]: "At the window · Lane 2", "At the
/// window" or "On the way". Null while the customer hasn't checked in.
String? driveThruStageLabel(DriveThru driveThru) => switch (DriveThruStage.of(driveThru)) {
  DriveThruStage.arrived => switch (driveThru.laneLabel) {
    final lane? => 'restaurant.drive_thru.arrived_lane'.tr(args: [lane]),
    null => 'restaurant.drive_thru.arrived'.tr(),
  },
  DriveThruStage.onTheWay => 'restaurant.drive_thru.on_way'.tr(),
  DriveThruStage.waiting => null,
};

/// A drive-thru order's car at a glance: colour and make, the plate as a
/// small number plate, the lane, and where the customer is. "On the way"
/// is a quiet pill; "At the window · Lane 2" is a strong one the kitchen
/// sees from across the room.
class DriveThruLine extends StatelessWidget {
  const DriveThruLine({super.key, required this.driveThru, this.large = false});

  final DriveThru driveThru;

  /// Bigger type, for the order sheet.
  final bool large;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final tokens = AppTokens.of(context);
    final vehicle = driveThru.vehicle;
    final car = vehicle == null ? null : vehicleSummary(vehicle);
    final plate = vehicle?.plate ?? '';
    final lane = driveThru.laneLabel;
    final stage = DriveThruStage.of(driveThru);
    final stageLabel = driveThruStageLabel(driveThru);
    final arrived = stage == DriveThruStage.arrived;

    final semanticsLabel = [
      typeLabelKey(OrderType.driveThru).tr(),
      ?car,
      if (plate.isNotEmpty) plate,
      // The arrival pill already names the lane.
      if (!arrived) ?lane,
      ?stageLabel,
    ].join(', ');

    return Semantics(
      key: DriveThruKeys.line,
      container: true,
      label: semanticsLabel,
      excludeSemantics: true,
      child: Wrap(
        spacing: AppSpace.sm,
        runSpacing: AppSpace.xs + AppSpace.xxs,
        crossAxisAlignment: WrapCrossAlignment.center,
        children: [
          Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Icon(
                Icons.directions_car_rounded,
                size: large ? 24 : 22,
                color: arrived ? scheme.primary : tokens.textMuted,
              ),
              if (car != null) ...[
                const SizedBox(width: AppSpace.xs + AppSpace.xxs),
                Flexible(
                  child: Text(
                    car,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: (large ? theme.textTheme.titleMedium : theme.textTheme.titleSmall)
                        ?.copyWith(fontWeight: FontWeight.w600),
                  ),
                ),
              ],
            ],
          ),
          if (plate.isNotEmpty) _PlateChip(plate: plate, large: large),
          if (lane != null && !arrived)
            Text(
              lane,
              style: (large ? theme.textTheme.bodyLarge : theme.textTheme.bodyMedium)?.copyWith(
                color: tokens.textMuted,
              ),
            ),
          if (stageLabel != null)
            switch (stage) {
              DriveThruStage.arrived => _ArrivedPill(
                key: DriveThruKeys.arrived,
                label: stageLabel,
                large: large,
              ),
              _ => StatusChip(
                key: DriveThruKeys.onTheWay,
                label: stageLabel,
                tone: StatusTone.info,
                live: true,
                large: large,
              ),
            },
        ],
      ),
    );
  }
}

/// The plate as a small bordered number plate. Always left to right, so
/// Arabic screens read it the way it is painted on the car.
class _PlateChip extends StatelessWidget {
  const _PlateChip({required this.plate, required this.large});

  final String plate;
  final bool large;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final tokens = AppTokens.of(context);
    return Ltr(
      child: Container(
        padding: EdgeInsets.symmetric(
          horizontal: large ? AppSpace.md : AppSpace.sm,
          vertical: AppSpace.xxs,
        ),
        decoration: BoxDecoration(
          color: tokens.surfaceRaised,
          borderRadius: AppRadius.smAll,
          border: Border.all(color: scheme.onSurface.withValues(alpha: 0.6), width: 1.5),
        ),
        child: Text(
          plate,
          key: DriveThruKeys.plate,
          maxLines: 1,
          style: (large ? theme.textTheme.titleMedium : theme.textTheme.titleSmall)?.copyWith(
            fontWeight: FontWeight.w800,
            letterSpacing: 1.8,
            height: 1.2,
            fontFeatures: AppTypography.tabular,
          ),
        ),
      ),
    );
  }
}

/// "At the window · Lane 2" on the brand accent (gold for Sufra): the
/// loudest thing on the card, because someone has to walk out now.
class _ArrivedPill extends StatelessWidget {
  const _ArrivedPill({super.key, required this.label, required this.large});

  final String label;
  final bool large;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    return Container(
      padding: EdgeInsets.symmetric(
        horizontal: large ? AppSpace.lg : AppSpace.md,
        vertical: large ? AppSpace.sm : AppSpace.xs + AppSpace.xxs,
      ),
      decoration: BoxDecoration(
        color: scheme.secondary,
        borderRadius: AppRadius.pillAll,
        boxShadow: AppShadows.sm,
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(Icons.where_to_vote_rounded, size: large ? 20 : 18, color: scheme.onSecondary),
          const SizedBox(width: AppSpace.xs),
          Flexible(
            child: Text(
              label,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: (large ? theme.textTheme.titleSmall : theme.textTheme.labelLarge)?.copyWith(
                color: scheme.onSecondary,
                fontWeight: FontWeight.w800,
              ),
            ),
          ),
        ],
      ),
    );
  }
}
