import 'dart:async';

import 'package:core/core.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../data/data_providers.dart';
import '../data/models.dart';
import '../location/location_controller.dart';
import 'check_in_controller.dart';

/// Where sharing the location of a drive-thru order stands.
enum LocationShareStatus {
  /// Not sharing (never started, stopped, or the order no longer needs it).
  idle,

  /// Following the device and sending its position.
  sharing,

  /// Location is refused or off: the customer taps "I'm here" instead.
  off,
}

/// Shares the customer's position for drive-thru order [code] while they
/// drive over, so the kitchen hears they are close and the window checks
/// them in when they pull up.
///
/// Sends at most one position every [interval], always the newest, and puts
/// the order the server returns into [checkInProvider]. Stops by itself once
/// the customer has arrived, when the order is closed, and when nobody
/// watches it any more (the tracking page went away). Only the distance is
/// kept by the server; the app keeps nothing.
class LocationShare extends Notifier<LocationShareStatus> {
  LocationShare(this.code);

  final String code;

  /// The shortest gap between two sends. The server ignores pings under
  /// 10 s apart and allows 15 a minute.
  static const interval = Duration(seconds: 20);

  StreamSubscription<GeoPoint>? _positions;

  /// Running from a send until the next one may go.
  Timer? _cooldown;

  /// The newest position not sent yet.
  GeoPoint? _pending;

  bool _sending = false;

  @override
  LocationShareStatus build() {
    ref.onDispose(_halt);
    // Arrived (by hand or by the server) or closed: nothing left to share.
    ref.listen(checkInProvider(code), (_, next) {
      final order = next.value;
      if (next.isLoading || order == null || _needed(order)) return;
      if (state == LocationShareStatus.sharing) stop();
    });
    return LocationShareStatus.idle;
  }

  /// Starts following the device, asking for permission the first time.
  /// Does nothing while already sharing or once the order no longer needs
  /// it.
  void start() {
    if (state == LocationShareStatus.sharing) return;
    final order = ref.read(checkInProvider(code)).value;
    if (order != null && !_needed(order)) return;
    _halt();
    state = LocationShareStatus.sharing;
    _positions = ref
        .read(positionSourceProvider)
        .watch()
        .listen(_onPosition, onError: _onError, onDone: stop, cancelOnError: true);
  }

  /// Stops following the device. Nothing more is sent.
  void stop() {
    _halt();
    if (ref.mounted) state = LocationShareStatus.idle;
  }

  /// An open drive-thru order whose customer hasn't arrived yet.
  static bool _needed(CustomerOrder order) {
    final info = order.driveThru;
    return info != null && !order.isFinal && !info.hasArrived;
  }

  void _onPosition(GeoPoint position) {
    _pending = position;
    _flush();
  }

  void _onError(Object error) {
    if (error is! LocationIssue) debugPrint('LocationShare: position failed: $error');
    _halt();
    if (ref.mounted) state = LocationShareStatus.off;
  }

  /// Sends the newest position unless a send is running or the last one was
  /// under [interval] ago; the cooldown sends it when it ends.
  void _flush() {
    final position = _pending;
    if (position == null || _sending || _cooldown != null) return;
    if (!ref.mounted || state != LocationShareStatus.sharing) return;
    _pending = null;
    _cooldown = Timer(interval, () {
      _cooldown = null;
      _flush();
    });
    unawaited(_send(position));
  }

  Future<void> _send(GeoPoint position) async {
    _sending = true;
    try {
      final order = await ref
          .read(customerApiProvider)
          .shareLocation(code, lat: position.lat, lng: position.lng);
      if (ref.mounted) ref.read(checkInProvider(code).notifier).apply(order);
    } on ConflictFailure {
      // Not drive-thru any more, or closed: nothing left to share.
      stop();
    } on AppFailure catch (failure) {
      // Offline or throttled: the next position tries again.
      debugPrint('LocationShare: send failed: $failure');
    } finally {
      _sending = false;
      _flush();
    }
  }

  void _halt() {
    unawaited(_positions?.cancel());
    _positions = null;
    _cooldown?.cancel();
    _cooldown = null;
    _pending = null;
  }
}

final locationShareProvider = NotifierProvider.autoDispose
    .family<LocationShare, LocationShareStatus, String>(LocationShare.new);
