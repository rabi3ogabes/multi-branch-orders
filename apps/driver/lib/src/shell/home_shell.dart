import 'dart:async';

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/data_providers.dart';
import '../location/location_providers.dart';
import '../offline/action_queue.dart';
import '../offline/offline_providers.dart';
import '../offline/pending_action.dart';
import '../online/online_controller.dart';
import '../realtime/driver_event.dart';
import '../realtime/driver_feed.dart';
import '../shared/failure_text.dart';
import '../trip/toast.dart';
import '../trip/trip_controller.dart';
import '../trip/trip_notices.dart';
import 'alerts_bar.dart';
import 'app_routes.dart';
import 'app_update_bar.dart';
import 'connection_status.dart';

/// The signed-in frame around Home, Earnings and Settings: bottom
/// navigation and the connection banner.
///
/// It also keeps the driver feed alive, refreshes the profile when the app
/// returns to the front, the socket reconnects or a queued status change
/// syncs, and surfaces offline actions the server refused. Back in front it
/// reads the trip again and restarts location sharing that had failed, and it
/// tells the driver about a trip that came, changed or went without them.
class HomeShell extends ConsumerStatefulWidget {
  const HomeShell({super.key, required this.location, required this.child});

  /// Current route path, to highlight the destination.
  final String location;
  final Widget child;

  @override
  ConsumerState<HomeShell> createState() => _HomeShellState();
}

class _HomeShellState extends ConsumerState<HomeShell> with WidgetsBindingObserver {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state != AppLifecycleState.resumed) return;
    _refreshProfile();
    unawaited(ref.read(tripControllerProvider.notifier).refresh());
    unawaited(ref.read(locationUploaderProvider).restartIfFailed());
    // The push already rang for what happened meanwhile.
    final trip = ref.read(tripControllerProvider);
    if (trip.notice case final notice?) {
      tellTripNotice(context, ref, notice, sound: false, toast: notice == TripNotice.assigned);
    }
    _tellWithdrawn(trip.withdrawnReason);
  }

  /// The trip went away while another screen than the trip's own was open.
  void _tellWithdrawn(String? reason) {
    if (reason == null || ref.read(tripControllerProvider).withdrawnReason != reason) return;
    ref.read(tripControllerProvider.notifier).dismiss();
    unawaited(AppHaptics.error());
    showToast(ScaffoldMessenger.maybeOf(context), tripWithdrawnKey(reason).tr());
  }

  void _refreshProfile() => unawaited(ref.read(driverProfileProvider.notifier).refresh());

  @override
  Widget build(BuildContext context) {
    final status = ref.watch(connectionStatusProvider);
    // Keeps the realtime subscription open while the shell is on screen.
    ref.watch(driverFeedProvider);

    ref.listen<AsyncValue<int>>(feedConnectionsProvider, (_, next) {
      if (next case AsyncData(:final value) when value > 0) _refreshProfile();
    });
    ref.listen<AsyncValue<DriverEvent>>(driverEventsProvider, (_, next) {
      if (next case AsyncData(value: TripWithdrawn() || TripUpdated())) _refreshProfile();
    });
    ref.listen<AsyncValue<QueueEvent>>(actionQueueEventsProvider, (_, next) {
      if (next case AsyncData(:final value)) _onQueueEvent(value);
    });
    ref.listen<TripNotice?>(tripControllerProvider.select((state) => state.notice), (_, notice) {
      if (notice != null && isAppInFront()) tellTripNotice(context, ref, notice);
    });
    ref.listen<String?>(tripControllerProvider.select((state) => state.withdrawnReason), (
      _,
      reason,
    ) {
      if (isAppInFront()) _tellWithdrawn(reason);
    });
    // The server set the driver offline while the app showed online.
    ref.listen<bool>(
      onlineControllerProvider.select((state) => state.offlineByServer),
      (previous, next) {
        if (!next || previous == true) return;
        unawaited(AppHaptics.error());
        showToast(
          ScaffoldMessenger.maybeOf(context),
          'driver.online.offline_by_server_toast'.tr(),
        );
      },
    );

    final index = destinationIndexFor(widget.location);

    return Scaffold(
      body: ConnectionBanner(
        status: status,
        offlineMessage: 'connection.offline'.tr(),
        connectingMessage: 'connection.connecting'.tr(),
        child: SafeArea(
          bottom: false,
          child: Column(
            children: [
              const AlertsBar(),
              const AppUpdateBar(),
              Expanded(child: widget.child),
            ],
          ),
        ),
      ),
      bottomNavigationBar: NavigationBar(
        selectedIndex: index,
        onDestinationSelected: (i) {
          if (i == index && widget.location == shellDestinations[i].path) return;
          unawaited(AppHaptics.tap());
          context.go(shellDestinations[i].path);
        },
        height: 72,
        destinations: [
          for (final d in shellDestinations)
            NavigationDestination(
              icon: Icon(d.icon),
              selectedIcon: Icon(d.selectedIcon),
              label: d.labelKey.tr(),
            ),
        ],
      ),
    );
  }

  void _onQueueEvent(QueueEvent event) {
    if (event.action.kind == ActionKinds.driverStatus) _refreshProfile();
    final message = switch (event) {
      ActionSynced() => null,
      ActionConflicted() => 'driver.offline.conflict'.tr(),
      ActionDropped(:final failure) => 'driver.offline.dropped'.tr(args: [failureText(failure)]),
    };
    if (message == null) return;
    unawaited(AppHaptics.error());
    showToast(ScaffoldMessenger.maybeOf(context), message);
  }
}
