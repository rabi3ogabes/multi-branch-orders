import 'package:flutter_test/flutter_test.dart';
import 'package:restaurant/src/alarm/platform/alarm_push_event.dart';
import 'package:restaurant/src/printing/bluetooth_gateway.dart';
import 'package:restaurant/src/printing/escpos.dart';
import 'package:restaurant/src/printing/printer.dart';
import 'package:restaurant/src/printing/printer_settings.dart';
import 'package:restaurant/src/printing/ticket.dart';
import 'package:restaurant/src/printing/ticket_document.dart';

import 'fixtures.dart';

class FakeConnection implements PrinterConnection {
  FakeConnection({this.failOpen, this.failWrite});

  final PrinterException? failOpen;
  final PrinterException? failWrite;
  final List<int> written = <int>[];
  bool opened = false;
  bool closed = false;

  @override
  Future<void> open() async {
    if (failOpen != null) throw failOpen!;
    opened = true;
  }

  @override
  Future<void> write(List<int> bytes) async {
    if (failWrite != null) throw failWrite!;
    written.addAll(bytes);
  }

  @override
  Future<void> close() async {
    closed = true;
  }
}

class FakeGateway implements BluetoothGateway {
  FakeGateway({this.enabled = true, this.permission = true, this.connectOk = true});

  final bool enabled;
  final bool permission;
  final bool connectOk;
  final List<List<int>> chunks = <List<int>>[];
  String? connectedTo;

  @override
  Future<bool> isEnabled() async => enabled;

  @override
  Future<bool> isPermissionGranted() async => permission;

  @override
  Future<List<BluetoothDeviceInfo>> pairedDevices() async => const [];

  @override
  Future<bool> isConnected() async => connectedTo != null;

  @override
  Future<bool> connect(String mac) async {
    if (connectOk) connectedTo = mac;
    return connectOk;
  }

  @override
  Future<bool> write(List<int> bytes) async {
    chunks.add(bytes);
    return true;
  }

  @override
  Future<bool> disconnect() async {
    connectedTo = null;
    return true;
  }
}

const lan = PrinterSettings(
  type: PrinterType.lan,
  host: '192.168.1.50',
  paperWidth: PaperWidth.mm58,
);

void main() {
  late FakeConnection connection;

  PrintService service(PrinterSettings settings, {FakeConnection? using}) {
    connection = using ?? FakeConnection();
    return PrintService(
      settings: () async => settings,
      encoder: TicketEncoder(rasterizer: FakeRasterizer()),
      connect: (_) => connection,
    );
  }

  final ticket = TicketData.fromOrderJson(sampleOrderJson(), brandName: 'Burger House');

  group('PrintService', () {
    test('skips when no printer is configured', () async {
      final outcome = await service(const PrinterSettings()).printOrder(ticket);
      expect(outcome, isA<PrintSkipped>());
      expect((outcome as PrintSkipped).reason, PrintSkipReason.notConfigured);
      expect(connection.opened, isFalse);
    });

    test('prints the kitchen ticket over the connection and closes it', () async {
      final outcome = await service(lan).printOrder(ticket);
      expect(outcome, isA<PrintDone>());
      expect((outcome as PrintDone).documents, 1);
      expect(connection.opened, isTrue);
      expect(connection.closed, isTrue);
      expect(indexOfBytes(connection.written, 'K7Q4MZ'.codeUnits), greaterThan(0));
      expect(indexOfBytes(connection.written, 'SAR'.codeUnits), -1);
    });

    test('prints each document once per copy', () async {
      final outcome = await service(
        lan.copyWith(copies: 2),
      ).printOrder(ticket, receipt: true);
      expect((outcome as PrintDone).documents, 4);
      var cuts = 0;
      final w = connection.written;
      for (var i = 0; i + 3 < w.length; i++) {
        if (w[i] == 0x1D && w[i + 1] == 0x56 && w[i + 2] == 66 && w[i + 3] == 0) cuts++;
      }
      expect(cuts, 4);
    });

    test('turns connection errors into PrintFailed and still closes', () async {
      final failing = FakeConnection(
        failOpen: const PrinterException(PrintErrorKind.unreachable, 'no route'),
      );
      final outcome = await service(lan, using: failing).printOrder(ticket);
      expect(outcome, isA<PrintFailed>());
      expect((outcome as PrintFailed).kind, PrintErrorKind.unreachable);
      expect(outcome.messageKey, 'restaurant.printing.error.unreachable');
      expect(failing.closed, isTrue);
    });

    test('write errors become PrintFailed', () async {
      final failing = FakeConnection(failWrite: const PrinterException(PrintErrorKind.timeout));
      final outcome = await service(lan, using: failing).printOrder(ticket);
      expect((outcome as PrintFailed).kind, PrintErrorKind.timeout);
    });

    test('printOnAccept follows the auto-print switches', () async {
      final off = await service(
        lan.copyWith(autoPrintKitchen: false),
      ).printOnAccept(ticket);
      expect((off as PrintSkipped).reason, PrintSkipReason.nothingToPrint);

      final both = await service(lan.copyWith(autoPrintReceipt: true)).printOnAccept(ticket);
      expect((both as PrintDone).documents, 2);
      expect(indexOfBytes(connection.written, 'SAR 62.00'.codeUnits), greaterThan(0));
    });

    test('test page prints one copy with the unsaved settings', () async {
      final outcome = await service(const PrinterSettings()).printTest(
        using: lan.copyWith(copies: 3),
      );
      expect((outcome as PrintDone).documents, 1);
      expect(indexOfBytes(connection.written, 'TEST PRINT'.codeUnits), greaterThan(0));
    });

    test('jobs never overlap', () async {
      final s = service(lan);
      final results = await Future.wait([s.printOrder(ticket), s.printOrder(ticket)]);
      expect(results.every((r) => r.isSuccess), isTrue);
    });
  });

  group('BluetoothPrinter', () {
    test('connects, writes in chunks and disconnects', () async {
      final gateway = FakeGateway();
      final printer = BluetoothPrinter(mac: 'AA:BB', gateway: gateway, chunkSize: 4);
      await printer.open();
      expect(gateway.connectedTo, 'AA:BB');
      await printer.write(List<int>.generate(10, (i) => i));
      expect(gateway.chunks.map((c) => c.length), [4, 4, 2]);
      await printer.close();
      expect(gateway.connectedTo, isNull);
    });

    test('reports Bluetooth off and missing permission', () async {
      await expectLater(
        BluetoothPrinter(mac: 'AA', gateway: FakeGateway(enabled: false)).open(),
        throwsA(
          isA<PrinterException>().having((e) => e.kind, 'kind', PrintErrorKind.bluetoothOff),
        ),
      );
      await expectLater(
        BluetoothPrinter(mac: 'AA', gateway: FakeGateway(permission: false)).open(),
        throwsA(
          isA<PrinterException>().having((e) => e.kind, 'kind', PrintErrorKind.permissionDenied),
        ),
      );
      await expectLater(
        BluetoothPrinter(mac: 'AA', gateway: FakeGateway(connectOk: false)).open(),
        throwsA(
          isA<PrinterException>().having((e) => e.kind, 'kind', PrintErrorKind.connectFailed),
        ),
      );
    });
  });

  test('Bluetooth asks for "Nearby devices" before it looks whether Bluetooth is on', () async {
    // Android 12+: until it is allowed the plugin also says Bluetooth is off.
    await expectLater(
      BluetoothPrinter(mac: 'AA', gateway: FakeGateway(enabled: false, permission: false)).open(),
      throwsA(
        isA<PrinterException>().having((e) => e.kind, 'kind', PrintErrorKind.permissionDenied),
      ),
    );
  });

  group('PrinterSettings', () {
    test('round-trips through JSON', () {
      const settings = PrinterSettings(
        type: PrinterType.bluetooth,
        bluetoothMac: '00:11:22:33:44:55',
        name: 'Kitchen',
        paperWidth: PaperWidth.mm58,
        autoPrintReceipt: true,
        copies: 2,
      );
      expect(PrinterSettings.fromJson(settings.toJson()), settings);
    });

    test('defaults safely on bad data', () {
      final settings = PrinterSettings.fromJson(const {'type': 'fax', 'copies': 99, 'port': 'x'});
      expect(settings.type, PrinterType.none);
      expect(settings.copies, PrinterSettings.maxCopies);
      expect(settings.port, 9100);
      expect(settings.isConfigured, isFalse);
    });

    test('isConfigured needs a host for LAN and a MAC for Bluetooth', () {
      expect(lan.isConfigured, isTrue);
      expect(lan.copyWith(host: ' ').isConfigured, isFalse);
      expect(const PrinterSettings(type: PrinterType.bluetooth).isConfigured, isFalse);
    });

    test('memory store saves and loads', () async {
      final store = MemoryPrinterSettingsStore();
      await store.save(lan);
      expect(await store.load(), lan);
    });
  });

  group('AlarmPushEvent', () {
    test('parses an order.new data message', () {
      final event = AlarmPushEvent.tryParse(const {
        'type': 'order.new',
        'order_code': 'K7Q4MZ',
        'branch_id': '3',
        'level': '0',
        'title': 'New order #K7Q4MZ',
        'body': '2 items · SAR 62.00',
      });
      expect(event, isNotNull);
      expect(event!.type, AlarmPushType.newOrder);
      expect(event.type.rings, isTrue);
      expect(event.branchId, 3);
      expect(event.level, 0);
      expect(event.title, 'New order #K7Q4MZ');
    });

    test('escalation rings and cancellation stops', () {
      final escalated = AlarmPushEvent.tryParse(const {
        'type': 'order.escalated',
        'order_code': 'K7Q4MZ',
        'level': '2',
      });
      expect(escalated!.level, 2);
      expect(escalated.type.rings, isTrue);
      final cancelled = AlarmPushEvent.tryParse(const {
        'type': 'order.cancelled',
        'order_code': 'K7Q4MZ',
      });
      expect(cancelled!.type.rings, isFalse);
    });

    test('a drive-thru arrival wakes the tablet but never starts the alarm', () {
      final arrived = AlarmPushEvent.tryParse(const {
        'type': 'order.customer_arrived',
        'order_code': 'DT42KQ',
        'branch_id': '3',
        'level': '0',
        'title': 'Car at the window · #DT42KQ',
        'body': 'White Land Cruiser · 123456 · Lane 2',
      });
      expect(arrived!.type, AlarmPushType.customerArrived);
      expect(arrived.type.rings, isFalse);
      expect(arrived.orderCode, 'DT42KQ');
      expect(arrived.branchId, 3);
      expect(arrived.body, 'White Land Cruiser · 123456 · Lane 2');
      expect(arrivalNotificationId('DT42KQ'), isNot(alarmNotificationId('DT42KQ')));
      expect(arrived.type.chimes, isTrue);
    });

    test('a held drive-thru order whose car set off chimes once, never the alarm', () {
      final start = AlarmPushEvent.tryParse(const {
        'type': 'order.start_now',
        'order_code': 'DT42KQ',
        'branch_id': '3',
        'level': '0',
        'title': 'Start #DT42KQ · the car set off',
        'body': 'White Land Cruiser · 123456',
      });
      expect(start!.type, AlarmPushType.startNow);
      expect(start.type.rings, isFalse);
      expect(start.type.chimes, isTrue);
      expect(start.orderCode, 'DT42KQ');
      expect(start.branchId, 3);
      expect(start.title, 'Start #DT42KQ · the car set off');
      expect(start.body, 'White Land Cruiser · 123456');
      // Its own notification: it never replaces the alarm or the arrival.
      expect(startNowNotificationId('DT42KQ'), isNot(alarmNotificationId('DT42KQ')));
      expect(startNowNotificationId('DT42KQ'), isNot(arrivalNotificationId('DT42KQ')));
    });

    test('an order accepted automatically wakes the tablet, never the alarm', () {
      final accepted = AlarmPushEvent.tryParse(const {
        'type': 'order.auto_accepted',
        'order_code': 'K7Q4MZ',
        'branch_id': '3',
        'level': '0',
        'title': 'New order #K7Q4MZ · accepted automatically',
        'body': '2 items · SAR 62.00',
      });
      expect(accepted!.type, AlarmPushType.autoAccepted);
      expect(accepted.type.rings, isFalse);
      expect(accepted.branchId, 3);
      // Its own notification: "stop ringing" for the order leaves it alone.
      expect(autoAcceptedNotificationId('K7Q4MZ'), isNot(alarmNotificationId('K7Q4MZ')));
      expect(autoAcceptedNotificationId('K7Q4MZ'), isNot(startNowNotificationId('K7Q4MZ')));
    });

    test('only drive-thru pushes chime', () {
      expect(AlarmPushType.newOrder.chimes, isFalse);
      expect(AlarmPushType.autoAccepted.chimes, isFalse);
      expect(AlarmPushType.escalated.chimes, isFalse);
      expect(AlarmPushType.cancelled.chimes, isFalse);
    });

    test('ignores other pushes', () {
      expect(AlarmPushEvent.tryParse(const {'type': 'promo', 'order_code': 'X'}), isNull);
      expect(AlarmPushEvent.tryParse(const {'type': 'order.new'}), isNull);
    });

    test('notification ids are stable and distinct', () {
      expect(alarmNotificationId('K7Q4MZ'), alarmNotificationId('K7Q4MZ'));
      expect(alarmNotificationId('K7Q4MZ'), isNot(alarmNotificationId('K7Q4MY')));
      expect(alarmNotificationId('K7Q4MZ'), greaterThanOrEqualTo(1000));
    });
  });
}
