import 'dart:async';

import 'package:flutter/foundation.dart';

import '../shell/app_routes.dart';

/// A push the running app saw: its `data`, the notification's title and
/// body (already localised by the server), and whether staff tapped the
/// notification to get here.
@immutable
class PushMessage {
  const PushMessage({required this.data, this.title, this.body, this.opened = false});

  final Map<String, Object?> data;
  final String? title;
  final String? body;

  /// True for a tapped notification; false for a push that arrived while
  /// the app was in front.
  final bool opened;
}

/// Passes pushes on to whoever listens. A tapped notification that arrives
/// before anyone listens (the tap that launched the app, while the board is
/// still loading) is kept and handed to the first listener.
class PushMessageRelay {
  late final StreamController<PushMessage> _controller = StreamController<PushMessage>.broadcast(
    onListen: _flush,
  );
  PushMessage? _pending;

  Stream<PushMessage> get stream => _controller.stream;

  void add(PushMessage message) {
    if (_controller.isClosed) return;
    if (_controller.hasListener) {
      _controller.add(message);
    } else if (message.opened) {
      _pending = message;
    }
  }

  Future<void> close() => _controller.close();

  void _flush() {
    final pending = _pending;
    _pending = null;
    if (pending != null && !_controller.isClosed) _controller.add(pending);
  }
}

/// Why the backend alerted the manager about an order.
enum ManagerAlertKind {
  /// Nobody accepted the order in time.
  unaccepted('unaccepted'),

  /// The order is past its promised time.
  slaBreach('sla_breach'),

  /// A drive-thru car checked in at the window and is still waiting.
  carWaiting('car_waiting'),

  /// A delivery out of the kitchen is well past its promised time.
  lateDelivery('late_delivery'),

  /// A customer rated the order low; the details are in the push text.
  lowRating('low_rating');

  const ManagerAlertKind(this.wire);

  final String wire;

  static ManagerAlertKind? parse(Object? value) {
    for (final kind in values) {
      if (kind.wire == value) return kind;
    }
    return null;
  }
}

/// A push for the branch manager (`manager.alert` or `manager.summary`).
sealed class ManagerPush {
  const ManagerPush({this.branchId, this.title, this.body});

  /// Reads `RemoteMessage.data` (FCM sends every value as a string). Null
  /// for any other push, and for an alert without an order code or with a
  /// kind this app doesn't know.
  static ManagerPush? tryParse(PushMessage message) {
    final data = message.data;
    final branchId = int.tryParse(data['branch_id']?.toString() ?? '');
    final title = _text(message.title);
    final body = _text(message.body);
    switch (data['type']?.toString()) {
      case ManagerAlertPush.wireType:
        if (data['kind']?.toString() == ManagerAnomalyPush.wireKind) {
          return ManagerAnomalyPush(branchId: branchId, title: title, body: body);
        }
        final kind = ManagerAlertKind.parse(data['kind']?.toString());
        final code = data['order_code']?.toString().trim() ?? '';
        if (kind == null || code.isEmpty) return null;
        return ManagerAlertPush(
          kind: kind,
          orderCode: code,
          orderId: int.tryParse(data['order_id']?.toString() ?? ''),
          branchId: branchId,
          title: title,
          body: body,
        );
      case ManagerSummaryPush.wireType:
        return ManagerSummaryPush(
          date: DateTime.tryParse(data['date']?.toString() ?? ''),
          branchId: branchId,
          title: title,
          body: body,
        );
    }
    return null;
  }

  /// The branch the push is about, when it says.
  final int? branchId;
  final String? title;
  final String? body;

  static String? _text(String? value) {
    final text = value?.trim();
    return (text == null || text.isEmpty) ? null : text;
  }
}

/// `manager.alert`: an order needs the manager (see [kind]).
final class ManagerAlertPush extends ManagerPush {
  const ManagerAlertPush({
    required this.kind,
    required this.orderCode,
    this.orderId,
    super.branchId,
    super.title,
    super.body,
  });

  static const wireType = 'manager.alert';

  final ManagerAlertKind kind;
  final String orderCode;
  final int? orderId;
}

/// `manager.alert` of kind `anomaly`: an unusual pattern (many rejections,
/// falling ratings, late drivers). About the branch or the brand, never one
/// order.
final class ManagerAnomalyPush extends ManagerPush {
  const ManagerAnomalyPush({super.branchId, super.title, super.body});

  static const wireKind = 'anomaly';
}

/// `manager.summary`: the daily summary is ready.
final class ManagerSummaryPush extends ManagerPush {
  const ManagerSummaryPush({this.date, super.branchId, super.title, super.body});

  static const wireType = 'manager.summary';

  /// The day it covers, when the push says.
  final DateTime? date;
}

/// Where opening a [ManagerPush] leads.
sealed class ManagerPushTarget {
  const ManagerPushTarget();
}

/// Go to [path], then bring [orderCode] forward (the alarm takeover when it
/// still rings, else its details).
final class OpenManagerPush extends ManagerPushTarget {
  const OpenManagerPush(this.path, {this.orderCode});

  final String path;
  final String? orderCode;
}

/// The push is about [branchId], not the branch on screen: nothing to open
/// here until staff switch branch.
final class OtherBranchPush extends ManagerPushTarget {
  const OtherBranchPush(this.branchId);

  final int branchId;
}

/// Alerts open their order on the board; the summary and an unusual pattern
/// open the manager view (the board for staff without it). Pure, so it is
/// unit tested.
ManagerPushTarget managerPushTarget(
  ManagerPush push, {
  required int? currentBranchId,
  required bool isManager,
}) {
  final branchId = push.branchId;
  if (branchId != null && currentBranchId != null && branchId != currentBranchId) {
    return OtherBranchPush(branchId);
  }
  return switch (push) {
    ManagerAlertPush(:final orderCode) => OpenManagerPush(AppRoutes.board, orderCode: orderCode),
    ManagerSummaryPush() ||
    ManagerAnomalyPush() => OpenManagerPush(isManager ? AppRoutes.manager : AppRoutes.board),
  };
}
