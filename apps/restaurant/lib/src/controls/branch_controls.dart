/// Pure rules for the branch controls sheet (unit-tested).
library;

import '../data/models.dart';

/// The controls this user may use, in display order. `close_today` is for
/// branch managers and above only (the API answers 403 otherwise).
List<BranchControl> availableControls({required bool isManager}) => [
  for (final control in BranchControl.values)
    if (!control.managerOnly || isManager) control,
];

/// Whether [control] (with [minutes] for busy) is what the branch is doing now.
bool isControlActive(StaffBranch branch, BranchControl control, {int? minutes}) =>
    switch (control) {
      BranchControl.busy =>
        branch.status == BranchStatus.busy && branch.busyExtraMinutes == minutes,
      // A pause only reports its end time, not the length that was picked.
      BranchControl.pause => false,
      BranchControl.closeToday => branch.status == BranchStatus.closed,
      BranchControl.open => branch.status == BranchStatus.open,
    };

/// Translation key for the confirmation after [control] succeeded.
String controlDoneKey(BranchControl control) => switch (control) {
  BranchControl.busy => 'restaurant.controls.done_busy',
  BranchControl.pause => 'restaurant.controls.done_pause',
  BranchControl.closeToday => 'restaurant.controls.done_close',
  BranchControl.open => 'restaurant.controls.done_open',
};

/// Translation key for the line under the status headline.
String statusDescriptionKey(BranchStatus status) => switch (status) {
  BranchStatus.open => 'restaurant.controls.desc_open',
  BranchStatus.busy => 'restaurant.controls.desc_busy',
  BranchStatus.paused => 'restaurant.controls.desc_paused',
  BranchStatus.closed => 'restaurant.controls.desc_closed',
  BranchStatus.unknown => 'restaurant.controls.desc_unknown',
};
