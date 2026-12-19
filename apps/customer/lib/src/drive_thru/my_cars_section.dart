import 'dart:async';

import 'package:core/core.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/data_providers.dart';
import '../data/models.dart';
import '../shared/failure_text.dart';
import '../shared/soft_section.dart';
import 'car_parts.dart';

/// "My cars" on the account page: the saved cars (the default marked),
/// "Add a car" through the same sheet as checkout, and remove.
class MyCarsCard extends ConsumerWidget {
  const MyCarsCard({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final fresh = FreshStyle.of(context);
    final vehicles = ref.watch(vehiclesProvider);

    final Widget list = switch (vehicles) {
      AsyncData(:final value) when value.isEmpty => Padding(
        key: CarKeys.empty,
        padding: const EdgeInsets.all(AppSpace.lg),
        child: Text(
          'customer.drive_thru.cars_empty'.tr(),
          style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
        ),
      ),
      AsyncData(:final value) => Column(
        children: [
          for (final vehicle in value) ...[
            _CarRow(
              vehicle: vehicle,
              onRemove: () => unawaited(_remove(context, ref, vehicle)),
            ),
            Divider(height: 1, thickness: 1, indent: AppSpace.lg, color: fresh.line),
          ],
        ],
      ),
      AsyncError(:final error) => Padding(
        padding: const EdgeInsets.all(AppSpace.lg),
        child: Text(
          failureText(error),
          style: theme.textTheme.bodyMedium?.copyWith(color: tokens.danger),
        ),
      ),
      _ => const Padding(padding: EdgeInsets.all(AppSpace.lg), child: Skeleton.line()),
    };

    return SoftCard(
      key: CarKeys.section,
      padding: EdgeInsets.zero,
      child: Material(
        type: MaterialType.transparency,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            list,
            SoftTile(
              key: CarKeys.add,
              icon: Icons.directions_car_filled_rounded,
              title: 'customer.drive_thru.add_car'.tr(),
              onTap: () => unawaited(_add(context, ref)),
              trailing: Icon(Icons.add_rounded, color: theme.colorScheme.primary),
            ),
          ],
        ),
      ),
    );
  }

  static Future<void> _add(BuildContext context, WidgetRef ref) async {
    final saved = await showSaveCarSheet(context, ref.read(customerApiProvider));
    if (saved != null) ref.invalidate(vehiclesProvider);
  }

  static Future<void> _remove(BuildContext context, WidgetRef ref, Vehicle vehicle) async {
    final messenger = ScaffoldMessenger.of(context);
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: Text('customer.drive_thru.remove_car'.tr()),
        content: Text(carDescription(vehicle.car)),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(false),
            child: Text('actions.cancel'.tr()),
          ),
          FilledButton(
            key: CarKeys.confirmRemove,
            onPressed: () => Navigator.of(dialogContext).pop(true),
            child: Text('customer.drive_thru.remove_car'.tr()),
          ),
        ],
      ),
    );
    if (confirmed != true) return;
    try {
      await ref.read(customerApiProvider).deleteVehicle(vehicle.id);
      ref.invalidate(vehiclesProvider);
    } on AppFailure catch (failure) {
      messenger.showSnackBar(SnackBar(content: Text(failureText(failure))));
    }
  }
}

/// One saved car: plate, colour and make, "Default" when it is, and remove.
class _CarRow extends StatelessWidget {
  const _CarRow({required this.vehicle, required this.onRemove});

  final Vehicle vehicle;
  final VoidCallback onRemove;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    return Padding(
      key: CarKeys.car(vehicle.id),
      padding: const EdgeInsetsDirectional.fromSTEB(
        AppSpace.lg,
        AppSpace.md,
        AppSpace.xs,
        AppSpace.md,
      ),
      child: Row(
        children: [
          Expanded(child: CarSummary(car: vehicle.car)),
          if (vehicle.isDefault) ...[
            const SizedBox(width: AppSpace.sm),
            Container(
              padding: const EdgeInsets.symmetric(horizontal: AppSpace.sm, vertical: AppSpace.xxs),
              decoration: BoxDecoration(
                color: theme.colorScheme.primary.withValues(alpha: 0.08),
                borderRadius: AppRadius.pillAll,
              ),
              child: Text(
                'customer.drive_thru.default'.tr(),
                style: theme.textTheme.labelSmall?.copyWith(
                  color: theme.colorScheme.primary,
                  fontWeight: FontWeight.w700,
                ),
              ),
            ),
          ],
          IconButton(
            key: CarKeys.remove(vehicle.id),
            tooltip: 'customer.drive_thru.remove_car'.tr(),
            onPressed: onRemove,
            icon: Icon(Icons.delete_outline_rounded, color: tokens.textMuted),
          ),
        ],
      ),
    );
  }
}
