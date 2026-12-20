import 'dart:async';

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/models.dart';
import '../shared/formatters.dart';
import 'storefront_controller.dart';

/// Keys for tests.
abstract final class BranchPickerKeys {
  static const card = ValueKey('branch-picker-card');
  static const change = ValueKey('branch-picker-change');
  static const sheet = ValueKey('branch-picker-sheet');
  static const nearest = ValueKey('branch-picker-nearest');
  static ValueKey<String> option(int id) => ValueKey('branch-picker-option-$id');
}

/// "Nearest branch · West Bay · 2.1 km   Change": which branch serves this
/// brand page and why, and a way to pick another one.
class BranchPickerCard extends ConsumerWidget {
  const BranchPickerCard({required this.store, super.key});

  final Storefront store;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final primary = theme.colorScheme.primary;
    final branch = store.branch;
    final canChange = store.branches.length > 1;
    final reason = switch (store.picked) {
      BranchPick.delivery => 'customer.store.picked_delivery'.tr(),
      BranchPick.nearest => 'customer.store.picked_nearest'.tr(),
      BranchPick.chosen => 'customer.store.picked_chosen'.tr(),
      BranchPick.first => 'customer.store.picked_first'.tr(),
    };
    final km = branch.distanceKm;

    return Semantics(
      button: canChange,
      label: '$reason, ${branch.name}',
      child: Material(
        key: BranchPickerKeys.card,
        color: primary.withValues(alpha: 0.06),
        borderRadius: BorderRadius.circular(AppRadius.lg),
        child: InkWell(
          borderRadius: BorderRadius.circular(AppRadius.lg),
          onTap: canChange ? () => unawaited(_change(context, ref)) : null,
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: AppSpace.md, vertical: AppSpace.sm + 2),
            child: Row(
              children: [
                Container(
                  width: 36,
                  height: 36,
                  decoration: BoxDecoration(color: primary.withValues(alpha: 0.12), shape: BoxShape.circle),
                  child: Icon(Icons.near_me_rounded, size: 18, color: primary),
                ),
                const SizedBox(width: AppSpace.md),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Text(
                        reason,
                        style: theme.textTheme.labelMedium?.copyWith(color: fresh.sub, fontWeight: FontWeight.w600),
                      ),
                      const SizedBox(height: 2),
                      Text(
                        km == null ? branch.name : '${isolated(branch.name)}  ·  ${'customer.common.km'.tr(args: [formatKm(km)])}',
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700),
                      ),
                    ],
                  ),
                ),
                if (canChange)
                  TextButton(
                    key: BranchPickerKeys.change,
                    onPressed: () => unawaited(_change(context, ref)),
                    child: Text('customer.store.change_branch'.tr()),
                  ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Future<void> _change(BuildContext context, WidgetRef ref) async {
    final slug = store.brand.slug;
    final chosen = ref.read(chosenBranchProvider(slug));
    final pick = await showAppSheet<({int? id})>(
      context,
      builder: (context) => _BranchSheet(store: store, chosenId: chosen),
    );
    if (pick == null) return;
    ref.read(chosenBranchProvider(slug).notifier).choose(pick.id);
  }
}

/// The brand's branches, nearest first. Returns `(id: null)` for "let the
/// app pick", or the branch chosen.
class _BranchSheet extends StatelessWidget {
  const _BranchSheet({required this.store, required this.chosenId});

  final Storefront store;
  final int? chosenId;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);

    return Column(
      key: BranchPickerKeys.sheet,
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Semantics(
          header: true,
          child: Text(
            'customer.store.choose_branch'.tr(),
            style: theme.textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w800, letterSpacing: -0.4),
          ),
        ),
        const SizedBox(height: AppSpace.xs),
        Text('customer.store.choose_branch_hint'.tr(), style: theme.textTheme.bodyMedium?.copyWith(color: fresh.sub)),
        const SizedBox(height: AppSpace.lg),
        Flexible(
          child: ListView(
            shrinkWrap: true,
            children: [
              _Tile(
                key: BranchPickerKeys.nearest,
                icon: Icons.my_location_rounded,
                title: 'customer.store.auto_branch'.tr(),
                subtitle: 'customer.store.auto_branch_hint'.tr(),
                selected: chosenId == null,
                onTap: () => Navigator.of(context).pop((id: null)),
              ),
              for (final option in store.branches)
                _Tile(
                  key: BranchPickerKeys.option(option.id),
                  icon: Icons.storefront_rounded,
                  title: option.name,
                  subtitle: _details(option),
                  open: option.isOpen,
                  driveThru: option.driveThru,
                  selected: chosenId == option.id,
                  onTap: () => Navigator.of(context).pop((id: option.id)),
                ),
            ],
          ),
        ),
      ],
    );
  }

  /// "2.1 km · Open now · Delivers to you".
  String _details(BranchOption option) => [
    if (option.distanceKm != null) 'customer.common.km'.tr(args: [formatKm(option.distanceKm!)]),
    if (option.isOpen)
      'customer.store.open'.tr()
    else if (option.opensAt != null)
      'customer.store.opens_at'.tr(args: [clockTime(option.opensAt!)])
    else
      'customer.store.closed'.tr(),
    if (option.delivers) 'customer.store.delivers_to_you'.tr(),
  ].join('  ·  ');
}

class _Tile extends StatelessWidget {
  const _Tile({
    required this.icon,
    required this.title,
    required this.subtitle,
    required this.selected,
    required this.onTap,
    this.open = true,
    this.driveThru = false,
    super.key,
  });

  final IconData icon;
  final String title;
  final String subtitle;
  final bool selected;
  final bool open;
  final bool driveThru;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final primary = theme.colorScheme.primary;

    return Padding(
      padding: const EdgeInsets.only(bottom: AppSpace.sm),
      child: Material(
        color: selected ? primary.withValues(alpha: 0.08) : theme.colorScheme.surfaceContainerLow,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(AppRadius.lg),
          side: BorderSide(color: selected ? primary : Colors.transparent, width: 1.5),
        ),
        child: InkWell(
          borderRadius: BorderRadius.circular(AppRadius.lg),
          onTap: onTap,
          child: Padding(
            padding: const EdgeInsets.all(AppSpace.md),
            child: Row(
              children: [
                Icon(icon, color: open ? primary : fresh.sub),
                const SizedBox(width: AppSpace.md),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          Flexible(
                            child: Text(
                              title,
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700),
                            ),
                          ),
                          if (driveThru) ...[
                            const SizedBox(width: 6),
                            Tooltip(
                              message: 'customer.drive_thru.type'.tr(),
                              child: Icon(Icons.directions_car_rounded, size: 16, color: fresh.sub),
                            ),
                          ],
                        ],
                      ),
                      const SizedBox(height: 2),
                      Text(subtitle, style: theme.textTheme.bodySmall?.copyWith(color: fresh.sub)),
                    ],
                  ),
                ),
                if (selected) Icon(Icons.check_circle_rounded, color: primary),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
