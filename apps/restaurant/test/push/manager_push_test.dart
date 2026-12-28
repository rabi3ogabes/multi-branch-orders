import 'package:core/core.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:restaurant/src/push/manager_push_inbox.dart';
import 'package:restaurant/src/session/push_registrar.dart';
import 'package:restaurant/src/shell/app_routes.dart';

/// Hands the inbox pushes the test sends.
class _FakeRegistrar implements PushRegistrar {
  final relay = PushMessageRelay();

  @override
  Stream<PushMessage> get messages => relay.stream;

  @override
  Future<void> start(Future<Result<void>> Function(String token) onToken) async {}

  @override
  Future<void> stop() async {}
}

PushMessage _alert({
  String kind = 'unaccepted',
  String? code = 'BH7K2Q',
  String branchId = '3',
  bool opened = false,
}) => PushMessage(
  data: {
    'type': 'manager.alert',
    'kind': kind,
    'order_id': '41',
    'order_code': code,
    'branch_id': branchId,
  },
  title: 'Order #BH7K2Q is waiting',
  body: 'Nobody has accepted it for 3 minutes.',
  opened: opened,
);

const _summary = PushMessage(
  data: {'type': 'manager.summary', 'branch_id': '3', 'date': '2026-12-16'},
  title: 'Yesterday at Olaya',
  opened: true,
);

const _anomaly = PushMessage(
  data: {
    'type': 'manager.alert',
    'kind': 'anomaly',
    'anomaly': 'rejection_spike',
    'company_id': '1',
    'branch_id': '3',
  },
  title: 'Olaya is rejecting many orders',
  body: '6 of the last 20 orders.',
);

void main() {
  group('ManagerPush.tryParse', () {
    test('reads an unaccepted-order alert', () {
      final push = ManagerPush.tryParse(_alert())! as ManagerAlertPush;
      expect(push.kind, ManagerAlertKind.unaccepted);
      expect(push.orderCode, 'BH7K2Q');
      expect(push.orderId, 41);
      expect(push.branchId, 3);
      expect(push.title, 'Order #BH7K2Q is waiting');
      expect(push.body, 'Nobody has accepted it for 3 minutes.');
    });

    test('reads an SLA breach', () {
      final push = ManagerPush.tryParse(_alert(kind: 'sla_breach'))! as ManagerAlertPush;
      expect(push.kind, ManagerAlertKind.slaBreach);
    });

    test('reads a car kept waiting at the drive-thru window', () {
      final push = ManagerPush.tryParse(_alert(kind: 'car_waiting'))! as ManagerAlertPush;
      expect(push.kind, ManagerAlertKind.carWaiting);
    });

    test('reads a late delivery', () {
      final push = ManagerPush.tryParse(_alert(kind: 'late_delivery'))! as ManagerAlertPush;
      expect(push.kind, ManagerAlertKind.lateDelivery);
    });

    test('reads a low rating', () {
      final push = ManagerPush.tryParse(_alert(kind: 'low_rating'))! as ManagerAlertPush;
      expect(push.kind, ManagerAlertKind.lowRating);
    });

    test('reads an unusual pattern, which is about no single order', () {
      final push = ManagerPush.tryParse(_anomaly)! as ManagerAnomalyPush;
      expect(push.branchId, 3);
      expect(push.title, 'Olaya is rejecting many orders');
    });

    test('reads the daily summary', () {
      final push = ManagerPush.tryParse(_summary)! as ManagerSummaryPush;
      expect(push.branchId, 3);
      expect(push.date, DateTime(2026, 12, 16));
      expect(push.body, isNull);
    });

    test('ignores other pushes, unknown kinds and alerts without an order', () {
      expect(ManagerPush.tryParse(const PushMessage(data: {'type': 'order.status'})), isNull);
      expect(ManagerPush.tryParse(_alert(kind: 'mystery')), isNull);
      expect(ManagerPush.tryParse(_alert(code: null)), isNull);
      expect(ManagerPush.tryParse(_alert(code: '  ')), isNull);
    });
  });

  group('managerPushTarget', () {
    final alert = ManagerPush.tryParse(_alert())!;
    final summary = ManagerPush.tryParse(_summary)!;

    test('an alert opens its order on the board', () {
      final target = managerPushTarget(alert, currentBranchId: 3, isManager: true);
      expect(target, isA<OpenManagerPush>());
      final open = target as OpenManagerPush;
      expect(open.path, AppRoutes.board);
      expect(open.orderCode, 'BH7K2Q');
    });

    test('the summary opens the manager view for managers', () {
      final target = managerPushTarget(summary, currentBranchId: 3, isManager: true);
      final open = target as OpenManagerPush;
      expect(open.path, AppRoutes.manager);
      expect(open.orderCode, isNull);
    });

    test('the summary opens the board for staff without the manager view', () {
      final target = managerPushTarget(summary, currentBranchId: 3, isManager: false);
      expect((target as OpenManagerPush).path, AppRoutes.board);
    });

    test('an unusual pattern opens the manager view', () {
      final push = ManagerPush.tryParse(_anomaly)!;
      final open =
          managerPushTarget(push, currentBranchId: 3, isManager: true) as OpenManagerPush;
      expect(open.path, AppRoutes.manager);
      expect(open.orderCode, isNull);
    });

    test('a push for another branch opens nothing', () {
      final target = managerPushTarget(alert, currentBranchId: 9, isManager: true);
      expect(target, isA<OtherBranchPush>());
      expect((target as OtherBranchPush).branchId, 3);
    });

    test('a push without a branch, or before one is picked, still opens', () {
      final noBranch = ManagerPush.tryParse(_alert(branchId: ''))!;
      expect(
        managerPushTarget(noBranch, currentBranchId: 9, isManager: true),
        isA<OpenManagerPush>(),
      );
      expect(
        managerPushTarget(alert, currentBranchId: null, isManager: true),
        isA<OpenManagerPush>(),
      );
    });
  });

  group('PushMessageRelay', () {
    test('keeps the tap that launched the app for the first listener', () async {
      final relay = PushMessageRelay();
      addTearDown(relay.close);
      relay
        ..add(_alert())
        ..add(_alert(opened: true));

      final got = <PushMessage>[];
      final subscription = relay.stream.listen(got.add);
      addTearDown(subscription.cancel);
      await Future<void>.delayed(Duration.zero);

      expect(got, hasLength(1));
      expect(got.single.opened, isTrue);

      relay.add(_alert());
      await Future<void>.delayed(Duration.zero);
      expect(got, hasLength(2));
    });
  });

  group('ManagerPushInbox', () {
    test('turns manager pushes into notices', () async {
      final registrar = _FakeRegistrar();
      final container = ProviderContainer(
        overrides: [pushRegistrarProvider.overrideWithValue(registrar)],
      );
      addTearDown(() async {
        container.dispose();
        await registrar.relay.close();
      });
      final notices = <ManagerPushNotice?>[];
      container.listen(managerPushInboxProvider, (_, next) => notices.add(next));

      registrar.relay
        ..add(const PushMessage(data: {'type': 'order.status'}))
        ..add(_alert())
        ..add(_summary);
      await Future<void>.delayed(Duration.zero);

      expect(notices, hasLength(2));
      expect(notices.first!.push, isA<ManagerAlertPush>());
      expect(notices.first!.opened, isFalse);
      expect(notices.last!.push, isA<ManagerSummaryPush>());
      expect(notices.last!.opened, isTrue);
      expect(notices.first!.id, isNot(notices.last!.id));
    });

    test('the no-op registrar sends nothing', () async {
      final container = ProviderContainer(
        overrides: [pushRegistrarProvider.overrideWithValue(const NoopPushRegistrar())],
      );
      addTearDown(container.dispose);
      final notices = <ManagerPushNotice?>[];
      container.listen(managerPushInboxProvider, (_, next) => notices.add(next));
      await Future<void>.delayed(Duration.zero);

      expect(notices, isEmpty);
      expect(container.read(managerPushInboxProvider), isNull);
    });
  });
}
