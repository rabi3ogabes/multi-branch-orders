import 'dart:async';

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:ui_kit/ui_kit.dart';

import '../accept/auto_accepted.dart';
import '../alarm/alarm_overlay.dart';
import '../alarm/alarm_providers.dart';
import '../alarm/notification_access.dart';
import '../board/board_controller.dart';
import '../controls/branch_controls_sheet.dart';
import '../data/models.dart';
import '../drive_thru/arrival_alerts.dart';
import '../manager/order_detail_sheet.dart' show showOrderDetailSheet;
import '../offline/action_queue.dart';
import '../offline/offline_providers.dart';
import '../push/manager_push_inbox.dart';
import '../realtime/branch_event.dart';
import '../realtime/branch_feed.dart';
import '../session/session_controller.dart';
import 'app_routes.dart';
import 'app_update_bar.dart';
import 'branch_status_pill.dart';
import 'connection_status.dart';

/// Tablets (≥ 840 dp wide) get a navigation rail, phones a bottom bar.
const double kRailBreakpoint = 840;

/// The signed-in frame around Board, Stock, Manager and Settings: navigation,
/// a top bar (branch, status, sync state) and the connection banner.
///
/// It also keeps the branch feed alive, applies `branch.status_changed` to
/// the session, surfaces offline actions the server refused, opens manager
/// pushes (`manager.alert` → the order, `manager.summary` → the manager
/// view), announces drive-thru cars at the window (and, quietly, cars
/// coming close) and orders the branch accepted by itself.
class HomeShell extends ConsumerWidget {
  const HomeShell({super.key, required this.location, required this.child});

  /// Current route path, to highlight the destination.
  final String location;
  final Widget child;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final branch = ref.watch(currentBranchProvider);
    final isManager = ref.watch(isManagerProvider);
    final status = ref.watch(connectionStatusProvider);
    // Keeps the realtime subscription open while the shell is on screen.
    ref.watch(branchFeedProvider);
    // Keeps the new-order alarm (and the board it listens to) alive on every tab.
    ref.watch(alarmControllerProvider);
    // Reloads the board every few seconds while the live feed is down.
    ref.watch(boardFallbackPollProvider);

    ref.listen<AsyncValue<BranchEvent>>(branchEventsProvider, (_, next) {
      if (next case AsyncData(value: final BranchStatusChanged event)) {
        _applyBranchStatus(ref, event);
      }
    });
    ref.listen<AsyncValue<QueueEvent>>(actionQueueEventsProvider, (_, next) {
      if (next case AsyncData(:final value)) _showQueueEvent(context, value);
    });
    ref.listen<ManagerPushNotice?>(managerPushInboxProvider, (_, next) {
      if (next != null) _onManagerPush(context, ref, next);
    });
    ref.listen<ArrivalNotice?>(arrivalAlertsProvider, (_, next) {
      if (next != null) _onArrival(context, ref, next, location: location);
    });
    ref.listen<AutoAcceptNotice?>(autoAcceptAlertsProvider, (_, next) {
      if (next != null) _onAutoAccepted(context, next, location: location);
    });

    final destinations = visibleDestinations(isManager: isManager);
    final index = destinationIndexFor(destinations, location);
    void select(int i) => context.go(destinations[i].path);

    final content = Column(
      children: [
        if (branch != null) _TopBar(branch: branch),
        // The takeover rings over Stock, Manager and Settings too, not only the board.
        Expanded(
          child: AlarmOverlay(
            child: Column(
              children: [
                const NotificationsBlockedBar(),
                const AppUpdateBar(),
                Expanded(child: TabFade(index: index, child: child)),
              ],
            ),
          ),
        ),
      ],
    );

    return LayoutBuilder(
      builder: (context, constraints) {
        final wide = constraints.maxWidth >= kRailBreakpoint;
        final banner = ConnectionBanner(
          status: status,
          offlineMessage: 'connection.offline'.tr(),
          connectingMessage: 'connection.connecting'.tr(),
          child: wide
              ? SafeArea(
                  bottom: false,
                  child: Row(
                    children: [
                      _Rail(
                        destinations: destinations,
                        selectedIndex: index,
                        onSelected: select,
                        branch: branch,
                      ),
                      const VerticalDivider(width: 1),
                      Expanded(child: content),
                    ],
                  ),
                )
              : SafeArea(bottom: false, child: content),
        );
        return Scaffold(
          body: banner,
          bottomNavigationBar: wide
              ? null
              : NavigationBar(
                  selectedIndex: index,
                  onDestinationSelected: select,
                  height: 76,
                  destinations: [
                    for (final d in destinations)
                      NavigationDestination(
                        icon: Icon(d.icon),
                        selectedIcon: Icon(d.selectedIcon),
                        label: d.labelKey.tr(),
                      ),
                  ],
                ),
        );
      },
    );
  }

  static void _applyBranchStatus(WidgetRef ref, BranchStatusChanged event) {
    final branch = ref.read(currentBranchProvider);
    if (branch == null || branch.id != event.branchId) return;
    final controller = ref.read(sessionControllerProvider.notifier);
    controller.applyBranchUpdate(
      branch.copyWith(
        status: event.status,
        pausedUntil: event.pausedUntil,
        clearPausedUntil: event.pausedUntil == null,
        busyExtraMinutes: event.status == BranchStatus.busy ? null : 0,
      ),
    );
    // The event doesn't carry the busy minutes: fetch the full branch.
    unawaited(controller.refresh());
  }

  /// A tapped notification opens at once; a push that arrives while the app
  /// is in front is offered with an "Open" action instead of taking over.
  static void _onManagerPush(BuildContext context, WidgetRef ref, ManagerPushNotice notice) {
    if (notice.opened) {
      openManagerPush(context, ref, notice.push);
      return;
    }
    unawaited(AppHaptics.warning());
    ScaffoldMessenger.maybeOf(context)
      ?..hideCurrentSnackBar()
      ..showSnackBar(
        SnackBar(
          content: Text(managerPushText(notice.push)),
          duration: const Duration(seconds: 8),
          // With a button it would stay until someone taps it.
          persist: false,
          action: SnackBarAction(
            label: 'restaurant.push.open'.tr(),
            onPressed: () {
              if (context.mounted) openManagerPush(context, ref, notice.push);
            },
          ),
        ),
      );
  }

  /// A car at the window: a toast with the car to look for (the chime has
  /// already played), with a way to the board from other tabs. A tapped
  /// arrival notification opens the board. A held order whose car set off
  /// ("Start #K7Q4MZ · the car set off"), or a pickup-time order whose
  /// kitchen start came ("Start #K7Q4MZ · pickup at 19:30"), is told the
  /// same way: it chimed.
  ///
  /// A car coming close gets a softer toast: a light tap instead of the
  /// warning buzz, and it waits its turn instead of replacing a toast on
  /// screen (an arrival may be showing).
  static void _onArrival(
    BuildContext context,
    WidgetRef ref,
    ArrivalNotice notice, {
    required String location,
  }) {
    if (notice.opened) {
      context.go(AppRoutes.board);
      return;
    }
    final onBoard = location.startsWith(AppRoutes.board);
    final entry = ref.read(boardControllerProvider).entryFor(notice.orderCode);
    unawaited(notice.isClose ? AppHaptics.tap() : AppHaptics.warning());
    final messenger = ScaffoldMessenger.maybeOf(context);
    if (messenger == null) return;
    if (!notice.isClose) messenger.hideCurrentSnackBar();
    messenger.showSnackBar(
      SnackBar(
        content: ArrivalSnackContent(notice: notice, driveThru: entry?.order.driveThru),
        duration: Duration(seconds: notice.isClose ? 6 : 8),
        persist: false,
        action: onBoard
            ? null
            : SnackBarAction(
                label: 'restaurant.push.open'.tr(),
                onPressed: () {
                  if (context.mounted) context.go(AppRoutes.board);
                },
              ),
      ),
    );
  }

  /// An order went straight to the kitchen (it has chimed), or its ticket
  /// didn't print.
  static void _onAutoAccepted(
    BuildContext context,
    AutoAcceptNotice notice, {
    required String location,
  }) {
    final failed = notice.printError != null;
    unawaited(failed ? AppHaptics.error() : AppHaptics.warning());
    ScaffoldMessenger.maybeOf(context)
      ?..hideCurrentSnackBar()
      ..showSnackBar(
        SnackBar(
          content: Text(autoAcceptText(notice)),
          duration: const Duration(seconds: 8),
          // With a button it would stay until someone taps it.
          persist: false,
          action: location.startsWith(AppRoutes.board)
              ? null
              : SnackBarAction(
                  label: 'restaurant.push.open'.tr(),
                  onPressed: () {
                    if (context.mounted) context.go(AppRoutes.board);
                  },
                ),
        ),
      );
  }

  static void _showQueueEvent(BuildContext context, QueueEvent event) {
    final message = switch (event) {
      ActionSynced() => null,
      ActionConflicted() => 'restaurant.offline.conflict'.tr(),
      ActionDropped(:final failure) => 'restaurant.offline.dropped'.tr(
        args: [failure.serverMessage ?? failure.messageKey.tr()],
      ),
    };
    if (message == null) return;
    unawaited(AppHaptics.error());
    ScaffoldMessenger.maybeOf(context)?.showSnackBar(SnackBar(content: Text(message)));
  }
}

/// What a manager push says: the server's title and body, or a fallback
/// built from the order code.
String managerPushText(ManagerPush push) {
  final title = push.title;
  if (title != null) {
    final body = push.body;
    return body == null ? title : '$title\n$body';
  }
  return switch (push) {
    ManagerAlertPush(kind: ManagerAlertKind.unaccepted, :final orderCode) =>
      'restaurant.push.unaccepted'.tr(args: [orderCode]),
    ManagerAlertPush(kind: ManagerAlertKind.lowRating, :final orderCode) =>
      'restaurant.push.low_rating'.tr(args: [orderCode]),
    ManagerAlertPush(kind: ManagerAlertKind.carWaiting, :final orderCode) =>
      'restaurant.push.car_waiting'.tr(args: [orderCode]),
    ManagerAlertPush(kind: ManagerAlertKind.lateDelivery, :final orderCode) =>
      'restaurant.push.late_delivery'.tr(args: [orderCode]),
    ManagerAlertPush(:final orderCode) => 'restaurant.push.sla_breach'.tr(args: [orderCode]),
    ManagerAnomalyPush() => 'restaurant.push.anomaly'.tr(),
    ManagerSummaryPush() => 'restaurant.push.summary'.tr(),
  };
}

/// Opens what [push] is about: its order on the board (the alarm takeover
/// while it still rings, else the order's details) or the manager view.
/// A push for another branch only says so.
void openManagerPush(BuildContext context, WidgetRef ref, ManagerPush push) {
  final session = ref.read(sessionControllerProvider);
  final target = managerPushTarget(
    push,
    currentBranchId: ref.read(currentBranchProvider)?.id,
    isManager: ref.read(isManagerProvider),
  );
  switch (target) {
    case OtherBranchPush(:final branchId):
      String? name;
      if (session is SessionSignedIn) {
        for (final branch in session.branches) {
          if (branch.id == branchId) name = branch.name;
        }
      }
      ScaffoldMessenger.maybeOf(context)
        ?..hideCurrentSnackBar()
        ..showSnackBar(
          SnackBar(
            content: Text(
              'restaurant.push.other_branch'.tr(
                args: [name ?? 'restaurant.push.another_branch'.tr()],
              ),
            ),
          ),
        );
    case OpenManagerPush(:final path, :final orderCode):
      context.go(path);
      if (orderCode == null) return;
      final alarm = ref.read(alarmControllerProvider);
      if (alarm.snapshot.ringingCodes.contains(orderCode)) {
        alarm.focus(orderCode);
        return;
      }
      // After the route change, so the sheet opens over the new screen.
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (context.mounted) unawaited(showOrderDetailSheet(context, code: orderCode));
      });
  }
}

/// A quick fade and lift each time the tab changes. The tab's widget tree is
/// never rebuilt for it, so every tab keeps its state.
class TabFade extends StatefulWidget {
  const TabFade({super.key, required this.index, required this.child});

  final int index;
  final Widget child;

  @override
  State<TabFade> createState() => _TabFadeState();
}

class _TabFadeState extends State<TabFade> with SingleTickerProviderStateMixin {
  late final AnimationController _controller = AnimationController(
    vsync: this,
    duration: AppMotion.base,
    value: 1,
  );
  late final Animation<double> _fade = CurvedAnimation(parent: _controller, curve: AppMotion.standard);
  late final Animation<Offset> _lift = Tween<Offset>(
    begin: const Offset(0, 0.012),
    end: Offset.zero,
  ).animate(_fade);

  @override
  void didUpdateWidget(TabFade oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.index != widget.index && !MediaQuery.disableAnimationsOf(context)) {
      unawaited(_controller.forward(from: 0.35));
    }
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => FadeTransition(
    opacity: _fade,
    child: SlideTransition(position: _lift, child: widget.child),
  );
}

class _Rail extends StatelessWidget {
  const _Rail({
    required this.destinations,
    required this.selectedIndex,
    required this.onSelected,
    required this.branch,
  });

  final List<ShellDestination> destinations;
  final int selectedIndex;
  final ValueChanged<int> onSelected;
  final StaffBranch? branch;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final tokens = AppTokens.of(context);
    return NavigationRail(
      selectedIndex: selectedIndex,
      onDestinationSelected: onSelected,
      labelType: NavigationRailLabelType.all,
      minWidth: 96,
      groupAlignment: -0.9,
      backgroundColor: tokens.surfaceRaised,
      indicatorColor: scheme.primary.withValues(alpha: 0.16),
      selectedIconTheme: IconThemeData(size: 28, color: scheme.primary),
      unselectedIconTheme: IconThemeData(size: 28, color: tokens.textMuted),
      leading: Padding(
        padding: const EdgeInsetsDirectional.only(top: AppSpace.lg, bottom: AppSpace.xl),
        child: BrandMark(name: branch?.brand.name ?? 'app.restaurant'.tr()),
      ),
      destinations: [
        for (final d in destinations)
          NavigationRailDestination(
            icon: Icon(d.icon),
            selectedIcon: Icon(d.selectedIcon),
            label: Text(d.labelKey.tr()),
          ),
      ],
    );
  }
}

/// The brand's initial on its colour: a quiet identity mark for the rail.
class BrandMark extends StatelessWidget {
  const BrandMark({super.key, required this.name, this.size = 48});

  final String name;
  final double size;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final initial = name.trim().isEmpty ? '•' : name.trim().characters.first.toUpperCase();
    return Semantics(
      label: name,
      excludeSemantics: true,
      child: Container(
        width: size,
        height: size,
        alignment: AlignmentDirectional.center,
        decoration: BoxDecoration(
          color: scheme.primary,
          borderRadius: AppRadius.mdAll,
          boxShadow: AppShadows.sm,
        ),
        child: Text(
          initial,
          style: Theme.of(context).textTheme.titleLarge?.copyWith(color: scheme.onPrimary),
        ),
      ),
    );
  }
}

class _TopBar extends ConsumerWidget {
  const _TopBar({required this.branch});

  final StaffBranch branch;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final session = ref.watch(sessionControllerProvider);
    final canSwitch = session is SessionSignedIn && session.canSwitchBranch;
    final pending = ref.watch(pendingActionsProvider).length;
    final compact = MediaQuery.sizeOf(context).width < 600;

    return DecoratedBox(
      decoration: BoxDecoration(
        color: theme.colorScheme.surface,
        border: Border(bottom: BorderSide(color: tokens.border)),
      ),
      child: Padding(
        padding: const EdgeInsetsDirectional.fromSTEB(
          AppSpace.lg,
          AppSpace.sm,
          AppSpace.lg,
          AppSpace.sm,
        ),
        child: SizedBox(
          height: AppTouch.kitchen,
          child: Row(
            children: [
              Expanded(
                child: Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: _BranchTitle(
                    branch: branch,
                    showBrand: !compact,
                    onTap: canSwitch
                        ? () => ref.read(sessionControllerProvider.notifier).switchBranch()
                        : null,
                  ),
                ),
              ),
              if (pending > 0) ...[
                StatusChip(
                  label: compact
                      ? '$pending'
                      : 'restaurant.offline.pending'.tr(args: ['$pending']),
                  tone: StatusTone.warning,
                  icon: Icons.cloud_upload_rounded,
                  large: !compact,
                ),
                const SizedBox(width: AppSpace.sm),
              ],
              Semantics(
                button: true,
                hint: 'restaurant.controls.title'.tr(),
                child: InkWell(
                  borderRadius: AppRadius.pillAll,
                  onTap: () => unawaited(showBranchControlsSheet(context)),
                  child: ConstrainedBox(
                    constraints: const BoxConstraints(minHeight: AppTouch.min),
                    child: Center(child: BranchStatusPill(branch: branch, large: !compact)),
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _BranchTitle extends StatelessWidget {
  const _BranchTitle({required this.branch, required this.showBrand, this.onTap});

  final StaffBranch branch;
  final bool showBrand;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final text = Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          branch.name,
          maxLines: 1,
          overflow: TextOverflow.ellipsis,
          style: theme.textTheme.titleLarge,
        ),
        if (showBrand)
          Text(
            branch.brand.name,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: theme.textTheme.bodySmall?.copyWith(color: tokens.textMuted),
          ),
      ],
    );

    return Semantics(
      button: onTap != null,
      hint: onTap == null ? null : 'restaurant.shell.switch_branch'.tr(),
      child: InkWell(
        onTap: onTap,
        borderRadius: AppRadius.mdAll,
        child: ConstrainedBox(
          constraints: const BoxConstraints(minHeight: AppTouch.kitchen - AppSpace.sm),
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: AppSpace.sm),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                Flexible(child: text),
                if (onTap != null) ...[
                  const SizedBox(width: AppSpace.xs),
                  Icon(Icons.unfold_more_rounded, color: tokens.textMuted),
                ],
              ],
            ),
          ),
        ),
      ),
    );
  }
}
