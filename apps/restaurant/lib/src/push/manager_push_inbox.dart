import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../session/push_registrar.dart';
import 'manager_push.dart';

export 'manager_push.dart';

/// A manager push for the UI: offer it (in front) or open it at once
/// ([opened]: staff tapped the notification). Each push is a new notice.
@immutable
class ManagerPushNotice {
  const ManagerPushNotice({required this.id, required this.push, required this.opened});

  final int id;
  final ManagerPush push;
  final bool opened;
}

/// Turns `manager.alert` and `manager.summary` pushes into
/// [ManagerPushNotice]s. The home shell listens and navigates.
class ManagerPushInbox extends Notifier<ManagerPushNotice?> {
  int _count = 0;

  @override
  ManagerPushNotice? build() {
    final subscription = ref.watch(pushRegistrarProvider).messages.listen(_receive);
    ref.onDispose(() => unawaited(subscription.cancel()));
    return null;
  }

  void _receive(PushMessage message) {
    final push = ManagerPush.tryParse(message);
    if (push == null || !ref.mounted) return;
    state = ManagerPushNotice(id: ++_count, push: push, opened: message.opened);
  }
}

final managerPushInboxProvider = NotifierProvider<ManagerPushInbox, ManagerPushNotice?>(
  ManagerPushInbox.new,
);
