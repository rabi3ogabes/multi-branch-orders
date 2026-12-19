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
  static const distance = Key('drive-thru-distance');
  static const close = Key('drive-thru-close');
  static const arrived = Key('drive-thru-arrived');
}

/// Where the drive-thru customer is: nothing yet, "on my way", close to the
/// branch (by their shared location), or "I'm here". Pure, so the card and
/// its tests agree.
enum DriveThruStage {
  waiting,
  onTheWay,
  close,
  arrived;

  static DriveThruStage of(DriveThru driveThru) {
    if (driveThru.hasArrived) return arrived;
    if (driveThru.isClose) return close;
    if (driveThru.isOnTheWay) return onTheWay;
    return waiting;
  }
}

/// [meters] as the number and unit the card shows: metres rounded to 10 m
/// under a kilometre, kilometres with one decimal under 10 km, whole
/// kilometres beyond. Pure, so it is unit tested.
({String value, bool km}) driveThruDistanceParts(int meters) {
  final metres = meters < 0 ? 0 : meters;
  final rounded = (metres / 10).round() * 10;
  if (rounded < 1000) return (value: '$rounded', km: false);
  final km = metres / 1000;
  final value = km < 9.95 ? km.toStringAsFixed(1) : '${km.round()}';
  return (value: value, km: true);
}

/// "850 m" or "2.4 km".
String formatDriveThruDistance(int meters) {
  final parts = driveThruDistanceParts(meters);
  final key = parts.km ? 'restaurant.drive_thru.km' : 'restaurant.drive_thru.m';
  return key.tr(args: [parts.value]);
}

/// "2.4 km away" for a car on the road with a known distance. Null when
/// the distance is unknown, the car is close (its pill shows the distance)
/// or it is at the window.
String? driveThruDistanceLabel(DriveThru driveThru) {
  final distance = driveThru.distanceM;
  if (distance == null || !driveThru.hasDistance || driveThru.isClose) return null;
  return 'restaurant.drive_thru.away'.tr(args: [formatDriveThruDistance(distance)]);
}

/// The pill text for [driveThru]: "At the window · Lane 2", "At the
/// window", "Close by · 850 m" or "On the way". Null while the customer
/// hasn't checked in.
String? driveThruStageLabel(DriveThru driveThru) => switch (DriveThruStage.of(driveThru)) {
  DriveThruStage.arrived => switch (driveThru.laneLabel) {
    final lane? => 'restaurant.drive_thru.arrived_lane'.tr(args: [lane]),
    null => 'restaurant.drive_thru.arrived'.tr(),
  },
  DriveThruStage.close => [
    'restaurant.drive_thru.close'.tr(),
    if (driveThru.distanceM case final distance?) formatDriveThruDistance(distance),
  ].join(' · '),
  DriveThruStage.onTheWay => 'restaurant.drive_thru.on_way'.tr(),
  DriveThruStage.waiting => null,
};

/// A drive-thru order's car at a glance: colour and make, the plate as a
/// small number plate, the lane, and where the customer is. "On the way"
/// is a quiet pill with the live distance beside it; "Close by · 850 m" a
/// warm one (start the bag); "At the window · Lane 2" a strong one the
/// kitchen sees from across the room.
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
    final distanceLabel = driveThruDistanceLabel(driveThru);
    final distance = driveThru.distanceM;
    final arrived = stage == DriveThruStage.arrived;

    final semanticsLabel = [
      typeLabelKey(OrderType.driveThru).tr(),
      ?car,
      if (plate.isNotEmpty) plate,
      // The arrival pill already names the lane.
      if (!arrived) ?lane,
      ?stageLabel,
      ?distanceLabel,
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
              DriveThruStage.close => _CloseByPill(
                key: DriveThruKeys.close,
                distance: distance == null ? null : formatDriveThruDistance(distance),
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
          if (distanceLabel != null)
            _DistanceTag(key: DriveThruKeys.distance, label: distanceLabel, large: large),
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

/// "Close by · 850 m": the car is inside the branch's approach distance,
/// so the bag should be on its way to the window. A tint of the brand
/// accent, clearly quieter than the solid "At the window" pill.
class _CloseByPill extends StatelessWidget {
  const _CloseByPill({super.key, required this.distance, required this.large});

  /// "850 m", when known.
  final String? distance;
  final bool large;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final isDark = theme.brightness == Brightness.dark;
    // The accent as ink: as is on dark surfaces, deepened on light ones so
    // the label keeps its contrast on the pale tint.
    final ink = isDark ? scheme.secondary : Color.lerp(scheme.secondary, Colors.black, 0.4)!;
    final labelStyle = large ? theme.textTheme.titleSmall : theme.textTheme.labelLarge;
    return Container(
      padding: EdgeInsets.symmetric(
        horizontal: large ? AppSpace.md + AppSpace.xxs : AppSpace.sm + AppSpace.xxs,
        vertical: large ? AppSpace.xs + AppSpace.xxs : AppSpace.xs,
      ),
      decoration: BoxDecoration(
        color: scheme.secondary.withValues(alpha: isDark ? 0.16 : 0.18),
        borderRadius: AppRadius.pillAll,
        border: Border.all(color: scheme.secondary.withValues(alpha: 0.55)),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(Icons.near_me_rounded, size: large ? 18 : 16, color: ink),
          const SizedBox(width: AppSpace.xs),
          Flexible(
            child: Text(
              'restaurant.drive_thru.close'.tr(),
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: labelStyle?.copyWith(color: ink, fontWeight: FontWeight.w800),
            ),
          ),
          if (distance case final text?) ...[
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: AppSpace.xs + AppSpace.xxs),
              child: Text('·', style: labelStyle?.copyWith(color: ink)),
            ),
            // Both labels give way on a narrow card instead of overflowing.
            Flexible(
              child: Text(
                text,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: labelStyle?.copyWith(
                  color: scheme.onSurface,
                  fontWeight: FontWeight.w700,
                  fontFeatures: AppTypography.tabular,
                ),
              ),
            ),
          ],
        ],
      ),
    );
  }
}

/// "2.4 km away" beside the "On the way" pill: how far the car still is,
/// from the customer's shared location.
class _DistanceTag extends StatelessWidget {
  const _DistanceTag({super.key, required this.label, required this.large});

  final String label;
  final bool large;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Icon(Icons.near_me_rounded, size: large ? 16 : 14, color: tokens.info),
        const SizedBox(width: AppSpace.xs),
        Flexible(
          child: Text(
            label,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: (large ? theme.textTheme.bodyLarge : theme.textTheme.bodyMedium)?.copyWith(
              color: tokens.textMuted,
              fontWeight: FontWeight.w600,
              fontFeatures: AppTypography.tabular,
            ),
          ),
        ),
      ],
    );
  }
}
