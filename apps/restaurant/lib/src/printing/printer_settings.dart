import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'ticket_document.dart';

/// How the tablet reaches its receipt printer.
enum PrinterType {
  none,

  /// Wi-Fi / Ethernet printer on raw TCP port 9100.
  lan,
  bluetooth;

  static PrinterType fromName(Object? name) =>
      PrinterType.values.firstWhere((t) => t.name == name, orElse: () => PrinterType.none);
}

/// The branch printer setup. Stored on the device (each tablet has its own printer).
@immutable
class PrinterSettings {
  const PrinterSettings({
    this.type = PrinterType.none,
    this.host = '',
    this.port = 9100,
    this.bluetoothMac = '',
    this.name = '',
    this.paperWidth = PaperWidth.mm80,
    this.autoPrintKitchen = true,
    this.autoPrintReceipt = false,
    this.copies = 1,
  });

  factory PrinterSettings.fromJson(Map<String, Object?> json) {
    int intOf(Object? v, int fallback) => v is int ? v : fallback;
    bool boolOf(Object? v, bool fallback) => v is bool ? v : fallback;
    String stringOf(Object? v) => v is String ? v : '';
    return PrinterSettings(
      type: PrinterType.fromName(json['type']),
      host: stringOf(json['host']),
      port: intOf(json['port'], 9100),
      bluetoothMac: stringOf(json['bluetooth_mac']),
      name: stringOf(json['name']),
      paperWidth: PaperWidth.fromName(stringOf(json['paper_width'])),
      autoPrintKitchen: boolOf(json['auto_print_kitchen'], true),
      autoPrintReceipt: boolOf(json['auto_print_receipt'], false),
      copies: intOf(json['copies'], 1).clamp(minCopies, maxCopies).toInt(),
    );
  }

  static const int minCopies = 1;
  static const int maxCopies = 5;

  final PrinterType type;

  /// LAN: IP address or host name.
  final String host;

  /// LAN: raw printing port, 9100 on almost every printer.
  final int port;

  /// Bluetooth: MAC address of the paired printer.
  final String bluetoothMac;

  /// Friendly name shown in the app (Bluetooth device name or "Kitchen").
  final String name;
  final PaperWidth paperWidth;

  /// Print the kitchen ticket as soon as an order is accepted.
  final bool autoPrintKitchen;

  /// Print the customer receipt as soon as an order is accepted.
  final bool autoPrintReceipt;

  /// Copies of each ticket (1..5).
  final int copies;

  /// Whether enough is filled in to try printing.
  bool get isConfigured => switch (type) {
    PrinterType.none => false,
    PrinterType.lan => host.trim().isNotEmpty && port > 0 && port < 65536,
    PrinterType.bluetooth => bluetoothMac.trim().isNotEmpty,
  };

  Map<String, Object?> toJson() => {
    'type': type.name,
    'host': host,
    'port': port,
    'bluetooth_mac': bluetoothMac,
    'name': name,
    'paper_width': paperWidth.name,
    'auto_print_kitchen': autoPrintKitchen,
    'auto_print_receipt': autoPrintReceipt,
    'copies': copies,
  };

  PrinterSettings copyWith({
    PrinterType? type,
    String? host,
    int? port,
    String? bluetoothMac,
    String? name,
    PaperWidth? paperWidth,
    bool? autoPrintKitchen,
    bool? autoPrintReceipt,
    int? copies,
  }) {
    return PrinterSettings(
      type: type ?? this.type,
      host: host ?? this.host,
      port: port ?? this.port,
      bluetoothMac: bluetoothMac ?? this.bluetoothMac,
      name: name ?? this.name,
      paperWidth: paperWidth ?? this.paperWidth,
      autoPrintKitchen: autoPrintKitchen ?? this.autoPrintKitchen,
      autoPrintReceipt: autoPrintReceipt ?? this.autoPrintReceipt,
      copies: copies ?? this.copies,
    );
  }

  @override
  bool operator ==(Object other) =>
      other is PrinterSettings && mapEquals(other.toJson(), toJson());

  @override
  int get hashCode => Object.hashAll(toJson().values);
}

/// Loads and saves [PrinterSettings].
abstract interface class PrinterSettingsStore {
  Future<PrinterSettings> load();

  Future<void> save(PrinterSettings settings);
}

/// [PrinterSettingsStore] in shared_preferences, as one JSON string.
class SharedPrefsPrinterSettingsStore implements PrinterSettingsStore {
  const SharedPrefsPrinterSettingsStore();

  static const String key = 'restaurant.printer.v1';

  @override
  Future<PrinterSettings> load() async {
    final prefs = await SharedPreferences.getInstance();
    final raw = prefs.getString(key);
    if (raw == null || raw.isEmpty) return const PrinterSettings();
    try {
      final decoded = jsonDecode(raw);
      if (decoded is Map<String, Object?>) return PrinterSettings.fromJson(decoded);
    } on FormatException {
      // Corrupt value: fall back to defaults rather than blocking the app.
    }
    return const PrinterSettings();
  }

  @override
  Future<void> save(PrinterSettings settings) async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(key, jsonEncode(settings.toJson()));
  }
}

/// In-memory store for tests and previews.
class MemoryPrinterSettingsStore implements PrinterSettingsStore {
  MemoryPrinterSettingsStore([this.value = const PrinterSettings()]);

  PrinterSettings value;

  @override
  Future<PrinterSettings> load() async => value;

  @override
  Future<void> save(PrinterSettings settings) async {
    value = settings;
  }
}
