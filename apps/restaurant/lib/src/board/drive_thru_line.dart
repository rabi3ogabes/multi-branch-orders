import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/models.dart';
import '../shared/ltr.dart';
import '../shell/branch_status_pill.dart';
import 'order_summary.dart';

/// Keys the widget tests look for.
abstract final class DriveThruKeys {
  static const line = Key('drive-thru-line');
  static const plate = Key('drive-thru-plate');
  static const onTheWay = Key('drive-thru-on-the-way');
  static const distance = Key('drive-thru-distance');
  static const close = Key('drive-thru-close');
  static const arrived = Key('drive-thru-arrived');
  static const held = Key('drive-thru-held');
  static const scheduled = Key('drive-thru-scheduled');
  static const startNow = Key('drive-thru-start-now');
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

/// Whether the kitchen holds a drive-thru order until its car sets off
/// ("start when I set off") or until its pickup time's kitchen start ("at
/// a time I choose"). Pure, so the card and its tests agree.
enum DriveThruHold {
  /// Not held, or already cooking.
  none,

  /// Waiting for the car to set off: accept it, but don't cook yet.
  held,

  /// Waiting for the kitchen start of the customer's pickup time: accept
  /// it, but don't cook yet.
  scheduled,

  /// The car set off, or the pickup time's kitchen start came, and the
  /// order is accepted but not started: start it now.
  startNow;

  static DriveThruHold of(Order order) {
    if (order.isHeldForCar) return held;
    if (order.isWaitingForPickupTime) return scheduled;
    if (order.startsNow) return startNow;
    return none;
  }
}

/// The pickup-time pill's translation key and its times, in device local
/// time (`HH:mm`): "Pickup 19:30 · start 19:15", or "Pickup 19:30" until the
/// kitchen start is planned (on accepting). Null without a pickup time.
/// Pure, so it is unit tested.
({String key, List<String> args})? driveThruPickupText(DriveThru driveThru) {
  final pickupAt = driveThru.pickupAt;
  if (pickupAt == null) return null;
  return switch (driveThru.kitchenStartAt) {
    final startAt? => (
      key: 'restaurant.drive_thru.scheduled',
      args: [clockTime(pickupAt), clockTime(startAt)],
    ),
    null => (key: 'restaurant.drive_thru.scheduled_short', args: [clockTime(pickupAt)]),
  };
}

/// The hold pill's text: "Starts when the car sets off", "Pickup 19:30 ·
/// start 19:15" (waiting, or, on the solid pill, time to start it) or
/// "Start now · car on its way". Null when nothing is held.
String? driveThruHoldLabel(DriveThruHold hold, DriveThru driveThru) {
  final pickup = driveThruPickupText(driveThru);
  final pickupLabel = switch (pickup) {
    null => null,
    final p => p.key.tr(args: p.args),
  };
  return switch (hold) {
    DriveThruHold.held => 'restaurant.drive_thru.held'.tr(),
    DriveThruHold.scheduled => pickupLabel,
    DriveThruHold.startNow => pickupLabel ?? 'restaurant.drive_thru.start_now'.tr(),
    DriveThruHold.none => null,
  };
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
///
/// A held order ("start when I set off") adds a gold-outlined "Starts when
/// the car sets off"; once its car sets off, a solid "Start now · car on
/// its way" until the kitchen starts it. A pickup-time order ("at a time I
/// choose") shows the same gold outline with "Pickup 19:30 · start 19:15",
/// turning solid when its kitchen start comes.
class DriveThruLine extends StatelessWidget {
  const DriveThruLine({
    super.key,
    required this.driveThru,
    this.hold = DriveThruHold.none,
    this.large = false,
  });

  final DriveThru driveThru;

  /// Whether the kitchen is holding the order for the car, from
  /// [DriveThruHold.of] (it needs the order's status).
  final DriveThruHold hold;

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
    final holdLabel = driveThruHoldLabel(hold, driveThru);

    final semanticsLabel = [
      typeLabelKey(OrderType.driveThru).tr(),
      ?car,
      if (plate.isNotEmpty) plate,
      // The arrival pill already names the lane.
      if (!arrived) ?lane,
      ?stageLabel,
      ?distanceLabel,
      ?holdLabel,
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
          if (holdLabel != null)
            switch (hold) {
              DriveThruHold.startNow => _StartNowPill(
                key: DriveThruKeys.startNow,
                label: holdLabel,
                large: large,
              ),
              DriveThruHold.scheduled => _HeldPill(
                key: DriveThruKeys.scheduled,
                label: holdLabel,
                large: large,
              ),
              _ => _HeldPill(key: DriveThruKeys.held, label: holdLabel, large: large),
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

/// "Starts when the car sets off" (the kitchen holds the order until the
/// customer is on their way) or "Pickup 19:30 · start 19:15" (until the
/// kitchen start of the pickup time). An outline of the brand accent (gold
/// for Sufra), the quietest pill on the card: nothing to cook yet.
class _HeldPill extends StatelessWidget {
  const _HeldPill({super.key, required this.label, required this.large});

  final String label;
  final bool large;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final isDark = theme.brightness == Brightness.dark;
    // The accent as ink: as is on dark surfaces, deepened on light ones so
    // the label keeps its contrast.
    final ink = isDark ? scheme.secondary : Color.lerp(scheme.secondary, Colors.black, 0.4)!;
    return Container(
      padding: EdgeInsets.symmetric(
        horizontal: large ? AppSpace.md + AppSpace.xxs : AppSpace.sm + AppSpace.xxs,
        vertical: large ? AppSpace.xs + AppSpace.xxs : AppSpace.xs,
      ),
      decoration: BoxDecoration(
        borderRadius: AppRadius.pillAll,
        border: Border.all(color: scheme.secondary.withValues(alpha: 0.8), width: 1.5),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(Icons.schedule_rounded, size: large ? 18 : 16, color: ink),
          const SizedBox(width: AppSpace.xs),
          Flexible(
            child: Text(
              label,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: (large ? theme.textTheme.titleSmall : theme.textTheme.labelLarge)?.copyWith(
                color: ink,
                fontWeight: FontWeight.w700,
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// "Start now · car on its way": a held order's car set off (or a
/// pickup-time order's kitchen start came: "Pickup 19:30 · start 19:15")
/// and the kitchen hasn't started it. The brand colour (maroon for Sufra),
/// solid, until the order moves to preparing.
class _StartNowPill extends StatelessWidget {
  const _StartNowPill({super.key, required this.label, required this.large});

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
        color: scheme.primary,
        borderRadius: AppRadius.pillAll,
        boxShadow: AppShadows.sm,
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(Icons.local_fire_department_rounded, size: large ? 20 : 18, color: scheme.onPrimary),
          const SizedBox(width: AppSpace.xs),
          Flexible(
            child: Text(
              label,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: (large ? theme.textTheme.titleSmall : theme.textTheme.labelLarge)?.copyWith(
                color: scheme.onPrimary,
                fontWeight: FontWeight.w800,
              ),
            ),
          ),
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
