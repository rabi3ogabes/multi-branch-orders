import 'package:flutter/foundation.dart';
import 'package:print_bluetooth_thermal/print_bluetooth_thermal.dart';

/// A paired Bluetooth printer.
@immutable
class BluetoothDeviceInfo {
  const BluetoothDeviceInfo({required this.name, required this.mac});

  final String name;
  final String mac;

  @override
  bool operator ==(Object other) => other is BluetoothDeviceInfo && other.mac == mac;

  @override
  int get hashCode => mac.hashCode;
}

/// The only place that talks to the Bluetooth plugin. Everything else
/// depends on this interface, so it is easy to fake in tests.
abstract interface class BluetoothGateway {
  Future<bool> isEnabled();

  /// Android 12+: BLUETOOTH_CONNECT granted.
  Future<bool> isPermissionGranted();

  /// Printers already paired in the system Bluetooth settings.
  Future<List<BluetoothDeviceInfo>> pairedDevices();

  Future<bool> isConnected();

  Future<bool> connect(String mac);

  Future<bool> write(List<int> bytes);

  Future<bool> disconnect();
}

/// [BluetoothGateway] backed by `print_bluetooth_thermal` (Android / iOS).
class PluginBluetoothGateway implements BluetoothGateway {
  const PluginBluetoothGateway();

  @override
  Future<bool> isEnabled() => PrintBluetoothThermal.bluetoothEnabled;

  @override
  Future<bool> isPermissionGranted() => PrintBluetoothThermal.isPermissionBluetoothGranted;

  @override
  Future<List<BluetoothDeviceInfo>> pairedDevices() async {
    final devices = await PrintBluetoothThermal.pairedBluetooths;
    return [for (final d in devices) BluetoothDeviceInfo(name: d.name, mac: d.macAdress)];
  }

  @override
  Future<bool> isConnected() => PrintBluetoothThermal.connectionStatus;

  @override
  Future<bool> connect(String mac) => PrintBluetoothThermal.connect(macPrinterAddress: mac);

  @override
  Future<bool> write(List<int> bytes) => PrintBluetoothThermal.writeBytes(bytes);

  @override
  Future<bool> disconnect() => PrintBluetoothThermal.disconnect;
}
