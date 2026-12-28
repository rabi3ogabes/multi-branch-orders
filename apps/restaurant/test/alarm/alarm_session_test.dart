import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:restaurant/src/alarm/alarm_providers.dart';
import 'package:restaurant/src/alarm/platform/alarm_notifications.dart';
import 'package:restaurant/src/alarm/platform/alarm_sound.dart';
import 'package:restaurant/src/board/board_controller.dart';
import 'package:restaurant/src/data/models.dart';
import 'package:restaurant/src/realtime/branch_event.dart';
import 'package:restaurant/src/realtime/branch_feed.dart';
import 'package:restaurant/src/session/session_controller.dart';

import '../board/fixtures.dart';

const _user = SessionUser(id: 1, name: 'Huda', phone: '+966500000001');
const _branch = StaffBranch(
  id: 3,
  name: 'Olaya',
  brand: BranchBrand(id: 1, name: 'Burger House', primaryColor: '#C8102E'),
  status: BranchStatus.open,
  role: StaffRole.branchStaff,
);
const _signedIn = SessionSignedIn(user: _user, branch: _branch, branches: [_branch]);

class _FakeSession extends SessionController {
  @override
  SessionState build() => _signedIn;

  void go(SessionState next) => state = next;
}

class _RingingBoard extends BoardController {
  @override
  BoardState build() => BoardState(
    entries: [BoardEntry(order: testOrder('A'), receivedAt: t0)],
    syncedAt: t0,
  );
}

class _FakeNotifications extends AlarmNotifications {
  int cleared = 0;

  @override
  Future<void> init({
    String channelName = 'New orders',
    String channelDescription = 'Rings until a new order is accepted or rejected',
    String? managerChannelName,
    String? managerChannelDescription,
    void Function(String? code)? onTap,
  }) async {}

  @override
  Future<String?> launchOrderCode() async => null;

  @override
  Future<void> cancelOrder(String orderCode) async {}

  @override
  Future<void> cancelAll() async {
    cleared++;
  }
}

void main() {
  late SilentAlarmSound sound;
  late _FakeNotifications notifications;
  late ProviderContainer container;
  late AlarmController alarm;

  setUp(() {
    sound = SilentAlarmSound();
    notifications = _FakeNotifications();
    container = ProviderContainer.test(
      overrides: [
        sessionControllerProvider.overrideWith(_FakeSession.new),
        boardControllerProvider.overrideWith(_RingingBoard.new),
        boardEventsProvider.overrideWith((ref) => const Stream<BranchEvent>.empty()),
        alarmSoundProvider.overrideWithValue(sound),
        alarmNotificationsProvider.overrideWithValue(notifications),
      ],
    );
    container.listen(alarmControllerProvider, (_, _) {});
    alarm = container.read(alarmControllerProvider);
  });

  Future<void> go(SessionState next) async {
    (container.read(sessionControllerProvider.notifier) as _FakeSession).go(next);
    await Future<void>.delayed(Duration.zero);
  }

  for (final (name, next) in [
    ('signing out (or an expired session)', const SessionSignedOut()),
    (
      'going back to the branch picker',
      const SessionChoosingBranch(user: _user, branches: [_branch]),
    ),
  ]) {
    test('$name stops the alarm and clears its notifications', () async {
      expect(sound.isPlaying, isTrue);

      await go(next);
      expect(alarm.snapshot.isRinging, isFalse);
      expect(sound.isPlaying, isFalse);
      expect(notifications.cleared, 1);
    });
  }

  test('the branch changing its status does not touch the alarm', () async {
    await go(
      SessionSignedIn(
        user: _user,
        branch: _branch.copyWith(status: BranchStatus.busy),
        branches: const [_branch],
      ),
    );
    expect(alarm.snapshot.isRinging, isTrue);
    expect(sound.isPlaying, isTrue);
    expect(notifications.cleared, 0);
  });
}
