import 'dart:async';

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import '../offer/offer_alert.dart';
import 'toast.dart';
import 'trip_controller.dart';

/// Whether the driver has the app in front of them. While it is away or the
/// screen is off, the push shows a system notification with its own sound.
bool isAppInFront() => switch (WidgetsBinding.instance.lifecycleState) {
  AppLifecycleState.paused || AppLifecycleState.hidden || AppLifecycleState.detached => false,
  AppLifecycleState.resumed || AppLifecycleState.inactive || null => true,
};

/// Tells the driver, once, that their trip changed without them: a new trip,
/// or the food is ready. [sound] adds the chime; [toast] is off where the
/// screen itself already shows it.
void tellTripNotice(
  BuildContext context,
  WidgetRef ref,
  TripNotice notice, {
  bool sound = true,
  bool toast = true,
}) {
  // Two screens can hear of it while one slides over the other.
  if (ref.read(tripControllerProvider).notice != notice) return;
  ref.read(tripControllerProvider.notifier).acknowledgeNotice();
  if (sound) unawaited(ref.read(offerAlertProvider).chime());
  unawaited(AppHaptics.success());
  if (toast) showToast(ScaffoldMessenger.maybeOf(context), notice.messageKey.tr());
}

/// Translation key for why dispatch took a trip away.
String tripWithdrawnKey(String reason) {
  const known = {'driver_offline', 'driver_stalled', 'cancelled', 'manual'};
  return 'driver.trip.withdrawn.${known.contains(reason) ? reason : 'manual'}';
}
