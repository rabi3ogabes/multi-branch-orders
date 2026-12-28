import 'dart:async';

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import '../online/online_controller.dart';
import '../session/alerts_permission.dart';

/// Says that the phone blocks the app's notifications, with the way to allow
/// them. Gone as soon as the driver comes back with them allowed.
class AlertsBar extends ConsumerStatefulWidget {
  const AlertsBar({super.key});

  @override
  ConsumerState<AlertsBar> createState() => _AlertsBarState();
}

class _AlertsBarState extends ConsumerState<AlertsBar> with WidgetsBindingObserver {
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
    if (state == AppLifecycleState.resumed) {
      unawaited(ref.read(alertsBlockedProvider.notifier).check());
    }
  }

  @override
  Widget build(BuildContext context) => AlertsBlockedBar(
    visible: ref.watch(alertsBlockedProvider),
    title: 'driver.alerts.blocked_title'.tr(),
    message: 'driver.alerts.blocked_message'.tr(),
    actionLabel: 'driver.online.open_settings'.tr(),
    onAction: () => unawaited(ref.read(locationPermissionGateProvider).openAppSettings()),
  );
}
