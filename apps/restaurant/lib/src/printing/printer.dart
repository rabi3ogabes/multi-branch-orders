import 'dart:async';
import 'dart:io';

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'bluetooth_gateway.dart';
import 'escpos.dart';
import 'printer_settings.dart';
import 'raster.dart';
import 'ticket.dart';
import 'ticket_document.dart';

/// Why a print job failed. Each kind has a friendly, translated message.
enum PrintErrorKind {
  unreachable('unreachable'),
  timeout('timeout'),
  bluetoothOff('bluetooth_off'),
  permissionDenied('permission_denied'),
  connectFailed('connect_failed'),
  writeFailed('write_failed'),
  renderFailed('render_failed'),
  unknown('unknown');

  const PrintErrorKind(this.key);

  final String key;

  String get messageKey => 'restaurant.printing.error.$key';
}

/// Thrown by [PrinterConnection]s. [PrintService] turns it into a [PrintFailed].
class PrinterException implements Exception {
  const PrinterException(this.kind, [this.detail]);

  final PrintErrorKind kind;
  final String? detail;

  @override
  String toString() => 'PrinterException(${kind.name}${detail == null ? '' : ': $detail'})';
}

/// Result of a print job. [PrintService] never throws; it returns one of these.
sealed class PrintOutcome {
  const PrintOutcome();

  bool get isSuccess => this is PrintDone;

  /// Translation key for a message to show the user.
  String get messageKey;
}

/// Every document reached the printer.
final class PrintDone extends PrintOutcome {
  const PrintDone(this.documents);

  /// Documents sent, copies included.
  final int documents;

  @override
  String get messageKey => 'restaurant.printing.result.success';
}

/// Nothing was printed, on purpose.
enum PrintSkipReason { notConfigured, nothingToPrint }

final class PrintSkipped extends PrintOutcome {
  const PrintSkipped(this.reason);

  final PrintSkipReason reason;

  @override
  String get messageKey => switch (reason) {
    PrintSkipReason.notConfigured => 'restaurant.printing.result.not_configured',
    PrintSkipReason.nothingToPrint => 'restaurant.printing.result.nothing_to_print',
  };
}

final class PrintFailed extends PrintOutcome {
  const PrintFailed(this.kind, [this.detail]);

  final PrintErrorKind kind;

  /// Technical detail for logs; never shown raw to the user.
  final String? detail;

  @override
  String get messageKey => kind.messageKey;
}

/// A byte pipe to one printer: open, write, close.
abstract interface class PrinterConnection {
  /// Throws [PrinterException].
  Future<void> open();

  /// Throws [PrinterException].
  Future<void> write(List<int> bytes);

  /// Never throws.
  Future<void> close();
}

/// Network printer on raw TCP (JetDirect, port 9100).
class LanPrinter implements PrinterConnection {
  LanPrinter({
    required this.host,
    this.port = 9100,
    this.connectTimeout = const Duration(seconds: 5),
    this.writeTimeout = const Duration(seconds: 15),
  });

  final String host;
  final int port;
  final Duration connectTimeout;
  final Duration writeTimeout;

  Socket? _socket;

  @override
  Future<void> open() async {
    try {
      _socket = await Socket.connect(host, port, timeout: connectTimeout);
    } on SocketException catch (e) {
      throw PrinterException(PrintErrorKind.unreachable, e.message);
    } on Object catch (e) {
      throw PrinterException(PrintErrorKind.connectFailed, '$e');
    }
  }

  @override
  Future<void> write(List<int> bytes) async {
    if (_socket == null) throw const PrinterException(PrintErrorKind.connectFailed, 'not open');
    try {
      _socket!.add(bytes);
      await _socket!.flush().timeout(writeTimeout);
    } on TimeoutException {
      throw const PrinterException(PrintErrorKind.timeout);
    } on Object catch (e) {
      throw PrinterException(PrintErrorKind.writeFailed, '$e');
    }
  }

  @override
  Future<void> close() async {
    if (_socket == null) return;
    try {
      // Many printers never acknowledge the close: don't wait for long.
      await _socket!.close().timeout(const Duration(seconds: 2));
    } on Object {
      // Ignored: the bytes are already flushed.
    } finally {
      _socket?.destroy();
      _socket = null;
    }
  }
}

/// Paired Bluetooth (SPP) printer.
class BluetoothPrinter implements PrinterConnection {
  BluetoothPrinter({
    required this.mac,
    required this.gateway,
    this.chunkSize = 2048,
    this.connectTimeout = const Duration(seconds: 12),
  });

  final String mac;
  final BluetoothGateway gateway;

  /// Large raster tickets are written in chunks so the plugin's buffer never overflows.
  final int chunkSize;
  final Duration connectTimeout;

  @override
  Future<void> open() async {
    try {
      // Permission first: it asks for "Nearby devices" on Android 12+, and
      // until that is allowed the plugin says Bluetooth is off.
      if (!await gateway.isPermissionGranted()) {
        throw const PrinterException(PrintErrorKind.permissionDenied);
      }
      if (!await gateway.isEnabled()) throw const PrinterException(PrintErrorKind.bluetoothOff);
      // The plugin keeps one link; reset it so we always talk to the chosen printer.
      if (await gateway.isConnected()) await gateway.disconnect();
      final ok = await gateway.connect(mac).timeout(connectTimeout);
      if (!ok) throw PrinterException(PrintErrorKind.connectFailed, mac);
    } on PrinterException {
      rethrow;
    } on TimeoutException {
      throw const PrinterException(PrintErrorKind.timeout);
    } on Object catch (e) {
      throw PrinterException(PrintErrorKind.connectFailed, '$e');
    }
  }

  @override
  Future<void> write(List<int> bytes) async {
    try {
      for (var start = 0; start < bytes.length; start += chunkSize) {
        final end = start + chunkSize > bytes.length ? bytes.length : start + chunkSize;
        final ok = await gateway.write(bytes.sublist(start, end));
        if (!ok) throw const PrinterException(PrintErrorKind.writeFailed);
      }
    } on PrinterException {
      rethrow;
    } on Object catch (e) {
      throw PrinterException(PrintErrorKind.writeFailed, '$e');
    }
  }

  @override
  Future<void> close() async {
    try {
      await gateway.disconnect();
    } on Object {
      // Ignored: nothing useful to do if the link is already gone.
    }
  }
}

/// Builds the connection for the configured printer.
typedef PrinterConnectionFactory = PrinterConnection Function(PrinterSettings settings);

/// Prints tickets. Jobs run one at a time (a printer handles one stream),
/// and every failure comes back as a [PrintFailed], never as an exception.
class PrintService {
  PrintService({
    required Future<PrinterSettings> Function() settings,
    required TicketEncoder encoder,
    required PrinterConnectionFactory connect,
    TicketLabels Function()? labels,
  }) : _settings = settings,
       _encoder = encoder,
       _connect = connect,
       _labels = labels ?? (() => const TicketLabels());

  final Future<PrinterSettings> Function() _settings;
  final TicketEncoder _encoder;
  final PrinterConnectionFactory _connect;
  final TicketLabels Function() _labels;
  Future<void> _queue = Future<void>.value();

  /// The default connection for [settings].
  static PrinterConnection defaultConnection(PrinterSettings settings, BluetoothGateway gateway) {
    return switch (settings.type) {
      PrinterType.bluetooth => BluetoothPrinter(mac: settings.bluetoothMac, gateway: gateway),
      PrinterType.lan || PrinterType.none => LanPrinter(host: settings.host, port: settings.port),
    };
  }

  /// Prints the kitchen ticket and/or the customer receipt for [ticket].
  ///
  /// [using] overrides the saved settings (e.g. unsaved changes on the settings screen).
  Future<PrintOutcome> printOrder(
    TicketData ticket, {
    bool kitchen = true,
    bool receipt = false,
    PrinterSettings? using,
  }) {
    final labels = _labels();
    return printDocuments([
      if (kitchen) TicketLayouts.kitchen(ticket, labels: labels),
      if (receipt) TicketLayouts.receipt(ticket, labels: labels),
    ], using: using);
  }

  /// Called right after an order is accepted: prints what the auto-print
  /// switches ask for. Returns [PrintSkipped] when both are off.
  Future<PrintOutcome> printOnAccept(TicketData ticket) async {
    final PrinterSettings settings;
    try {
      settings = await _settings();
    } on Object catch (e) {
      return PrintFailed(PrintErrorKind.unknown, '$e');
    }
    if (!settings.autoPrintKitchen && !settings.autoPrintReceipt) {
      return const PrintSkipped(PrintSkipReason.nothingToPrint);
    }
    return printOrder(
      ticket,
      kitchen: settings.autoPrintKitchen,
      receipt: settings.autoPrintReceipt,
      using: settings,
    );
  }

  /// Prints a one-off test page (one copy, whatever the copies setting).
  Future<PrintOutcome> printTest({PrinterSettings? using}) async {
    final PrinterSettings settings;
    try {
      settings = using ?? await _settings();
    } on Object catch (e) {
      return PrintFailed(PrintErrorKind.unknown, '$e');
    }
    final page = TicketLayouts.testPage(
      paper: settings.paperWidth,
      printerName: settings.name.isNotEmpty ? settings.name : settings.host,
      labels: _labels(),
    );
    return printDocuments([page], using: settings.copyWith(copies: 1));
  }

  /// Sends [documents] (each repeated `copies` times) as one job.
  Future<PrintOutcome> printDocuments(List<TicketDocument> documents, {PrinterSettings? using}) {
    return _enqueue(() => _run(documents, using));
  }

  Future<PrintOutcome> _enqueue(Future<PrintOutcome> Function() job) {
    final result = _queue.then<PrintOutcome>((_) => job());
    _queue = result.then<void>((_) {}, onError: (Object _) {});
    return result;
  }

  Future<PrintOutcome> _run(List<TicketDocument> documents, PrinterSettings? using) async {
    if (documents.isEmpty) return const PrintSkipped(PrintSkipReason.nothingToPrint);
    final PrinterSettings settings;
    try {
      settings = using ?? await _settings();
    } on Object catch (e) {
      return PrintFailed(PrintErrorKind.unknown, '$e');
    }
    if (!settings.isConfigured) return const PrintSkipped(PrintSkipReason.notConfigured);

    final copies = settings.copies.clamp(PrinterSettings.minCopies, PrinterSettings.maxCopies);
    final all = [
      for (final document in documents)
        for (var i = 0; i < copies; i++) document,
    ];

    final List<int> bytes;
    try {
      bytes = await _encoder.encode(all, settings.paperWidth);
    } on Object catch (e) {
      return PrintFailed(PrintErrorKind.renderFailed, '$e');
    }

    final PrinterConnection connection;
    try {
      connection = _connect(settings);
    } on Object catch (e) {
      return PrintFailed(PrintErrorKind.unknown, '$e');
    }
    try {
      await connection.open();
      await connection.write(bytes);
      return PrintDone(all.length);
    } on PrinterException catch (e) {
      debugPrint('Print failed: $e');
      return PrintFailed(e.kind, e.detail);
    } on Object catch (e) {
      debugPrint('Print failed: $e');
      return PrintFailed(PrintErrorKind.unknown, '$e');
    } finally {
      await connection.close();
    }
  }
}

/// Where printer settings are stored. Override in tests with
/// [MemoryPrinterSettingsStore].
final printerSettingsStoreProvider = Provider<PrinterSettingsStore>(
  (ref) => const SharedPrefsPrinterSettingsStore(),
);

/// The Bluetooth plugin wrapper. Override in tests.
final bluetoothGatewayProvider = Provider<BluetoothGateway>(
  (ref) => const PluginBluetoothGateway(),
);

/// Draws Arabic tickets. Override in tests.
final ticketRasterizerProvider = Provider<TicketRasterizer>(
  (ref) => const FlutterTicketRasterizer(),
);

/// Loads, holds and saves the printer settings.
class PrinterSettingsController extends AsyncNotifier<PrinterSettings> {
  @override
  Future<PrinterSettings> build() => ref.watch(printerSettingsStoreProvider).load();

  /// Saves [next] and makes it current immediately.
  Future<void> save(PrinterSettings next) async {
    state = AsyncData(next);
    await ref.read(printerSettingsStoreProvider).save(next);
  }

  /// Applies [transform] to the current settings and saves the result.
  Future<void> change(PrinterSettings Function(PrinterSettings current) transform) async {
    final current = await future;
    await save(transform(current));
  }
}

/// The saved printer settings.
final printerSettingsProvider = AsyncNotifierProvider<PrinterSettingsController, PrinterSettings>(
  PrinterSettingsController.new,
);

/// The app-wide print service. The board calls
/// `ref.read(printServiceProvider).printOnAccept(TicketData.fromOrderJson(json))`.
final printServiceProvider = Provider<PrintService>((ref) {
  return PrintService(
    settings: () => ref.read(printerSettingsProvider.future),
    encoder: TicketEncoder(rasterizer: ref.watch(ticketRasterizerProvider)),
    connect: (settings) =>
        PrintService.defaultConnection(settings, ref.read(bluetoothGatewayProvider)),
    labels: () => TicketLabels.localized((key) => key.tr()),
  );
});
