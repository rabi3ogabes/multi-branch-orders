import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/models.dart';

/// Open / busy / paused / closed, with the extra minutes or the end time.
class BranchStatusPill extends StatelessWidget {
  const BranchStatusPill({super.key, required this.branch, this.large = true});

  final StaffBranch branch;
  final bool large;

  @override
  Widget build(BuildContext context) {
    final status = branch.status;
    final tone = switch (status) {
      BranchStatus.open => StatusTone.success,
      BranchStatus.busy => StatusTone.warning,
      BranchStatus.paused => StatusTone.info,
      BranchStatus.closed => StatusTone.danger,
      BranchStatus.unknown => StatusTone.neutral,
    };
    final icon = switch (status) {
      BranchStatus.open => Icons.check_circle_rounded,
      BranchStatus.busy => Icons.local_fire_department_rounded,
      BranchStatus.paused => Icons.pause_circle_rounded,
      BranchStatus.closed => Icons.do_not_disturb_on_rounded,
      BranchStatus.unknown => Icons.help_outline_rounded,
    };
    return StatusChip(
      label: branchStatusLabel(branch),
      tone: tone,
      icon: icon,
      live: status == BranchStatus.open,
      large: large,
    );
  }
}

/// "Busy · +20 min", "Paused until 14:30", "Open"… in the current language.
String branchStatusLabel(StaffBranch branch) {
  final status = branch.status;
  final base = status.labelKey.tr();
  if (status == BranchStatus.busy && branch.busyExtraMinutes > 0) {
    return 'restaurant.branch_status.busy_extra'.tr(args: ['${branch.busyExtraMinutes}']);
  }
  final until = branch.pausedUntil;
  if ((status == BranchStatus.paused || status == BranchStatus.closed) && until != null) {
    return 'restaurant.branch_status.until'.tr(args: [base, clockTime(until)]);
  }
  return base;
}

/// `HH:mm` in device local time (digits stay Latin, as on kitchen screens).
String clockTime(DateTime time) {
  final local = time.toLocal();
  final h = local.hour.toString().padLeft(2, '0');
  final m = local.minute.toString().padLeft(2, '0');
  return '$h:$m';
}
