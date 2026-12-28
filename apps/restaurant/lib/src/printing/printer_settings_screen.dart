import 'dart:async';

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import 'bluetooth_gateway.dart';
import 'printer.dart';
import 'printer_settings.dart';
import 'ticket_document.dart';

/// Printer setup: connection, paper, auto-print and a big test button.
///
/// Route `/settings/printer`. Changes save automatically.
class PrinterSettingsScreen extends ConsumerStatefulWidget {
  const PrinterSettingsScreen({super.key});

  static const String routePath = '/settings/printer';

  @override
  ConsumerState<PrinterSettingsScreen> createState() => _PrinterSettingsScreenState();
}

enum _BtState { idle, loading, off, noPermission, ready, failed }

class _PrinterSettingsScreenState extends ConsumerState<PrinterSettingsScreen> {
  PrinterSettings? _draft;
  PrinterSettingsController? _controller;
  Timer? _saveTimer;
  bool _dirty = false;
  final TextEditingController _host = TextEditingController();
  final TextEditingController _port = TextEditingController();
  final TextEditingController _name = TextEditingController();

  _BtState _bt = _BtState.idle;
  List<BluetoothDeviceInfo> _devices = const [];

  bool _printing = false;
  PrintOutcome? _lastOutcome;

  @override
  void initState() {
    super.initState();
    unawaited(_load());
  }

  @override
  void dispose() {
    _saveTimer?.cancel();
    final draft = _draft;
    final controller = _controller;
    // Flush a pending text edit. The notifier outlives this screen.
    if (draft != null && controller != null && _dirty) unawaited(controller.save(draft));
    _host.dispose();
    _port.dispose();
    _name.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    _controller = ref.read(printerSettingsProvider.notifier);
    PrinterSettings settings;
    try {
      settings = await ref.read(printerSettingsProvider.future);
    } on Object {
      settings = const PrinterSettings();
    }
    if (!mounted) return;
    _host.text = settings.host;
    _port.text = '${settings.port}';
    _name.text = settings.name;
    setState(() => _draft = settings);
    if (settings.type == PrinterType.bluetooth) unawaited(_scan());
  }

  Future<void> _persist(PrinterSettings settings) async {
    _dirty = false;
    await _controller?.save(settings);
  }

  /// Updates the draft now; saves now, or shortly after for text fields.
  void _update(PrinterSettings next, {bool immediate = true}) {
    setState(() {
      _draft = next;
      _lastOutcome = null;
    });
    _saveTimer?.cancel();
    _dirty = true;
    if (immediate) {
      unawaited(_persist(next));
    } else {
      _saveTimer = Timer(const Duration(milliseconds: 500), () => unawaited(_persist(next)));
    }
  }

  void _selectType(PrinterType type) {
    final draft = _draft;
    if (draft == null || draft.type == type) return;
    unawaited(AppHaptics.tap());
    _update(draft.copyWith(type: type));
    if (type == PrinterType.bluetooth && _bt == _BtState.idle) unawaited(_scan());
  }

  Future<void> _scan() async {
    final gateway = ref.read(bluetoothGatewayProvider);
    setState(() => _bt = _BtState.loading);
    _BtState next;
    var devices = const <BluetoothDeviceInfo>[];
    try {
      // Permission first: it asks for "Nearby devices" on Android 12+, and
      // until that is allowed the plugin says Bluetooth is off.
      if (!await gateway.isPermissionGranted()) {
        next = _BtState.noPermission;
      } else if (!await gateway.isEnabled()) {
        next = _BtState.off;
      } else {
        devices = await gateway.pairedDevices();
        next = _BtState.ready;
      }
    } on Object {
      next = _BtState.failed;
    }
    if (!mounted) return;
    setState(() {
      _bt = next;
      _devices = devices;
    });
  }

  Future<void> _testPrint() async {
    final draft = _draft;
    if (draft == null || _printing) return;
    _saveTimer?.cancel();
    unawaited(_persist(draft));
    setState(() {
      _printing = true;
      _lastOutcome = null;
    });
    final outcome = await ref.read(printServiceProvider).printTest(using: draft);
    if (!mounted) return;
    unawaited(outcome.isSuccess ? AppHaptics.success() : AppHaptics.error());
    setState(() {
      _printing = false;
      _lastOutcome = outcome;
    });
  }

  @override
  Widget build(BuildContext context) {
    final draft = _draft;
    return Scaffold(
      appBar: AppBar(title: Text('restaurant.printing.title'.tr())),
      body: draft == null
          ? const Center(child: CircularProgressIndicator())
          : SafeArea(
              top: false,
              child: Align(
                alignment: AlignmentDirectional.topCenter,
                child: ConstrainedBox(
                  constraints: const BoxConstraints(maxWidth: 760),
                  child: ListView(
                    padding: const EdgeInsetsDirectional.fromSTEB(
                      AppSpace.xl,
                      AppSpace.lg,
                      AppSpace.xl,
                      AppSpace.huge,
                    ),
                    children: [
                      _Section(
                        title: 'restaurant.printing.section_connection'.tr(),
                        child: _connection(draft),
                      ),
                      AnimatedSize(
                        duration: AppMotion.base,
                        curve: AppMotion.standard,
                        alignment: AlignmentDirectional.topStart,
                        child: switch (draft.type) {
                          PrinterType.lan => _lanFields(draft),
                          PrinterType.bluetooth => _bluetoothList(draft),
                          PrinterType.none => const SizedBox(width: double.infinity),
                        },
                      ),
                      _Section(
                        title: 'restaurant.printing.section_paper'.tr(),
                        child: _paper(draft),
                      ),
                      _Section(
                        title: 'restaurant.printing.section_auto'.tr(),
                        child: _autoPrint(draft),
                      ),
                      const SizedBox(height: AppSpace.xl),
                      _testArea(draft),
                    ],
                  ),
                ),
              ),
            ),
    );
  }

  Widget _connection(PrinterSettings draft) {
    Widget tile(PrinterType type, IconData icon, String label, String hint) => Expanded(
      child: _ChoiceTile(
        icon: icon,
        label: label,
        hint: hint,
        selected: draft.type == type,
        onTap: () => _selectType(type),
      ),
    );
    return IntrinsicHeight(
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          tile(
            PrinterType.lan,
            Icons.lan_rounded,
            'restaurant.printing.type_lan'.tr(),
            'restaurant.printing.type_lan_hint'.tr(),
          ),
          const SizedBox(width: AppSpace.md),
          tile(
            PrinterType.bluetooth,
            Icons.bluetooth_rounded,
            'restaurant.printing.type_bluetooth'.tr(),
            'restaurant.printing.type_bluetooth_hint'.tr(),
          ),
          const SizedBox(width: AppSpace.md),
          tile(
            PrinterType.none,
            Icons.print_disabled_rounded,
            'restaurant.printing.type_none'.tr(),
            'restaurant.printing.type_none_hint'.tr(),
          ),
        ],
      ),
    );
  }

  Widget _lanFields(PrinterSettings draft) {
    final hostMissing = draft.host.trim().isEmpty;
    return Padding(
      padding: const EdgeInsetsDirectional.only(top: AppSpace.lg),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(
                flex: 3,
                child: _Field(
                  controller: _host,
                  label: 'restaurant.printing.host_label'.tr(),
                  hint: '192.168.1.50',
                  keyboardType: TextInputType.url,
                  error: hostMissing ? 'restaurant.printing.host_required'.tr() : null,
                  onChanged: (v) => _update(draft.copyWith(host: v.trim()), immediate: false),
                ),
              ),
              const SizedBox(width: AppSpace.md),
              Expanded(
                child: _Field(
                  controller: _port,
                  label: 'restaurant.printing.port_label'.tr(),
                  hint: '9100',
                  keyboardType: TextInputType.number,
                  formatters: [
                    const LatinDigitsFormatter(),
                    FilteringTextInputFormatter.digitsOnly,
                    LengthLimitingTextInputFormatter(5),
                  ],
                  onChanged: (v) =>
                      _update(draft.copyWith(port: int.tryParse(v) ?? 9100), immediate: false),
                ),
              ),
            ],
          ),
          const SizedBox(height: AppSpace.md),
          _Field(
            controller: _name,
            label: 'restaurant.printing.name_label'.tr(),
            hint: 'restaurant.printing.name_hint'.tr(),
            onChanged: (v) => _update(draft.copyWith(name: v.trim()), immediate: false),
          ),
        ],
      ),
    );
  }

  Widget _bluetoothList(PrinterSettings draft) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);

    final Widget body = switch (_bt) {
      _BtState.idle || _BtState.loading => const Padding(
        padding: EdgeInsetsDirectional.all(AppSpace.xl),
        child: Center(child: CircularProgressIndicator()),
      ),
      _BtState.off => _Notice(
        icon: Icons.bluetooth_disabled_rounded,
        text: 'restaurant.printing.bt_off'.tr(),
        color: tokens.warning,
      ),
      _BtState.noPermission => _Notice(
        icon: Icons.lock_outline_rounded,
        text: 'restaurant.printing.bt_permission'.tr(),
        color: tokens.warning,
      ),
      _BtState.failed => _Notice(
        icon: Icons.error_outline_rounded,
        text: 'restaurant.printing.bt_failed'.tr(),
        color: tokens.danger,
      ),
      _BtState.ready when _devices.isEmpty => _Notice(
        icon: Icons.bluetooth_searching_rounded,
        text: 'restaurant.printing.bt_empty'.tr(),
        color: tokens.info,
      ),
      _BtState.ready => Column(
        children: [
          for (final device in _devices)
            _DeviceTile(
              device: device,
              selected: device.mac == draft.bluetoothMac,
              onTap: () {
                unawaited(AppHaptics.tap());
                _update(draft.copyWith(bluetoothMac: device.mac, name: device.name));
              },
            ),
        ],
      ),
    };

    return Padding(
      padding: const EdgeInsetsDirectional.only(top: AppSpace.lg),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  'restaurant.printing.bt_paired'.tr(),
                  style: theme.textTheme.titleMedium,
                ),
              ),
              AppButton(
                label: 'restaurant.printing.bt_refresh'.tr(),
                icon: Icons.refresh_rounded,
                variant: AppButtonVariant.ghost,
                size: AppButtonSize.large,
                isLoading: _bt == _BtState.loading,
                onPressed: () => unawaited(_scan()),
              ),
            ],
          ),
          const SizedBox(height: AppSpace.sm),
          body,
          const SizedBox(height: AppSpace.sm),
          Text('restaurant.printing.bt_pair_hint'.tr(), style: theme.textTheme.bodySmall),
        ],
      ),
    );
  }

  Widget _paper(PrinterSettings draft) {
    Widget tile(PaperWidth width) => Expanded(
      child: _ChoiceTile(
        icon: Icons.receipt_long_rounded,
        label: 'restaurant.printing.paper_${width.name.substring(2)}'.tr(),
        hint: 'restaurant.printing.paper_hint'.tr(namedArgs: {'chars': '${width.chars}'}),
        selected: draft.paperWidth == width,
        onTap: () {
          unawaited(AppHaptics.tap());
          _update(draft.copyWith(paperWidth: width));
        },
      ),
    );
    return IntrinsicHeight(
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          tile(PaperWidth.mm58),
          const SizedBox(width: AppSpace.md),
          tile(PaperWidth.mm80),
        ],
      ),
    );
  }

  Widget _autoPrint(PrinterSettings draft) {
    return _Card(
      child: Column(
        children: [
          _SwitchRow(
            icon: Icons.soup_kitchen_rounded,
            title: 'restaurant.printing.auto_kitchen'.tr(),
            subtitle: 'restaurant.printing.auto_kitchen_hint'.tr(),
            value: draft.autoPrintKitchen,
            onChanged: (v) => _update(draft.copyWith(autoPrintKitchen: v)),
          ),
          const Divider(height: 1),
          _SwitchRow(
            icon: Icons.receipt_rounded,
            title: 'restaurant.printing.auto_receipt'.tr(),
            subtitle: 'restaurant.printing.auto_receipt_hint'.tr(),
            value: draft.autoPrintReceipt,
            onChanged: (v) => _update(draft.copyWith(autoPrintReceipt: v)),
          ),
          const Divider(height: 1),
          _CopiesRow(
            value: draft.copies,
            onChanged: (v) {
              unawaited(AppHaptics.tap());
              _update(draft.copyWith(copies: v));
            },
          ),
        ],
      ),
    );
  }

  Widget _testArea(PrinterSettings draft) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final outcome = _lastOutcome;
    final ready = draft.isConfigured;

    Widget? banner;
    if (outcome != null) {
      final ok = outcome.isSuccess;
      final color = ok ? tokens.success : tokens.danger;
      banner = Container(
        key: ValueKey(outcome),
        margin: const EdgeInsetsDirectional.only(top: AppSpace.lg),
        padding: const EdgeInsetsDirectional.all(AppSpace.lg),
        decoration: BoxDecoration(
          color: ok ? tokens.successSoft : tokens.dangerSoft,
          borderRadius: AppRadius.lgAll,
          border: Border.all(color: color.withValues(alpha: 0.4)),
        ),
        child: Row(
          children: [
            Icon(ok ? Icons.check_circle_rounded : Icons.error_rounded, color: color, size: 32),
            const SizedBox(width: AppSpace.md),
            Expanded(
              child: Text(
                outcome.messageKey.tr(),
                style: theme.textTheme.titleMedium?.copyWith(color: color),
              ),
            ),
          ],
        ),
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        AppButton(
          label: 'restaurant.printing.test_print'.tr(),
          icon: Icons.print_rounded,
          size: AppButtonSize.kitchen,
          expand: true,
          isLoading: _printing,
          onPressed: ready ? () => unawaited(_testPrint()) : null,
        ),
        const SizedBox(height: AppSpace.sm),
        Text(
          ready
              ? 'restaurant.printing.test_print_hint'.tr()
              : 'restaurant.printing.result.not_configured'.tr(),
          textAlign: TextAlign.center,
          style: theme.textTheme.bodySmall,
        ),
        AnimatedSwitcher(
          duration: AppMotion.base,
          switchInCurve: AppMotion.standard,
          switchOutCurve: AppMotion.exit,
          child: banner ?? const SizedBox(key: ValueKey('none'), width: double.infinity),
        ),
      ],
    );
  }
}

class _Section extends StatelessWidget {
  const _Section({required this.title, required this.child});

  final String title;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Padding(
      padding: const EdgeInsetsDirectional.only(top: AppSpace.xl),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsetsDirectional.only(start: AppSpace.xs, bottom: AppSpace.md),
            child: Text(
              title.toUpperCase(),
              style: theme.textTheme.labelMedium?.copyWith(
                color: AppTokens.of(context).textMuted,
                letterSpacing: 1.2,
              ),
            ),
          ),
          child,
        ],
      ),
    );
  }
}

class _Card extends StatelessWidget {
  const _Card({required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) {
    final tokens = AppTokens.of(context);
    return DecoratedBox(
      decoration: BoxDecoration(
        color: tokens.surfaceRaised,
        borderRadius: AppRadius.lgAll,
        border: Border.all(color: tokens.border),
      ),
      child: ClipRRect(borderRadius: AppRadius.lgAll, child: child),
    );
  }
}

/// A large selectable card (kitchen-proof: at least 96 dp tall).
class _ChoiceTile extends StatelessWidget {
  const _ChoiceTile({
    required this.icon,
    required this.label,
    required this.hint,
    required this.selected,
    required this.onTap,
  });

  final IconData icon;
  final String label;
  final String hint;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final tokens = AppTokens.of(context);
    return Semantics(
      selected: selected,
      button: true,
      child: AnimatedContainer(
        duration: AppMotion.fast,
        curve: AppMotion.standard,
        constraints: const BoxConstraints(minHeight: 96),
        decoration: BoxDecoration(
          color: selected ? scheme.primary.withValues(alpha: 0.12) : tokens.surfaceRaised,
          borderRadius: AppRadius.lgAll,
          border: Border.all(
            color: selected ? scheme.primary : tokens.border,
            width: selected ? 2 : 1,
          ),
        ),
        child: Material(
          type: MaterialType.transparency,
          child: InkWell(
            borderRadius: AppRadius.lgAll,
            onTap: onTap,
            child: Padding(
              padding: const EdgeInsetsDirectional.all(AppSpace.lg),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Icon(icon, size: 28, color: selected ? scheme.primary : tokens.textMuted),
                      const Spacer(),
                      AnimatedOpacity(
                        opacity: selected ? 1 : 0,
                        duration: AppMotion.fast,
                        child: Icon(Icons.check_circle_rounded, color: scheme.primary, size: 22),
                      ),
                    ],
                  ),
                  const SizedBox(height: AppSpace.md),
                  Text(label, style: theme.textTheme.titleMedium),
                  const SizedBox(height: AppSpace.xxs),
                  Text(hint, style: theme.textTheme.bodySmall),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class _Field extends StatelessWidget {
  const _Field({
    required this.controller,
    required this.label,
    required this.hint,
    required this.onChanged,
    this.keyboardType,
    this.formatters,
    this.error,
  });

  final TextEditingController controller;
  final String label;
  final String hint;
  final ValueChanged<String> onChanged;
  final TextInputType? keyboardType;
  final List<TextInputFormatter>? formatters;
  final String? error;

  @override
  Widget build(BuildContext context) {
    return TextField(
      controller: controller,
      keyboardType: keyboardType,
      inputFormatters: formatters,
      onChanged: onChanged,
      autocorrect: false,
      style: Theme.of(context).textTheme.titleMedium,
      decoration: InputDecoration(
        labelText: label,
        hintText: hint,
        errorText: error,
        constraints: const BoxConstraints(minHeight: 64),
        contentPadding: const EdgeInsets.all(AppSpace.lg),
        border: const OutlineInputBorder(borderRadius: AppRadius.mdAll),
      ),
    );
  }
}

class _SwitchRow extends StatelessWidget {
  const _SwitchRow({
    required this.icon,
    required this.title,
    required this.subtitle,
    required this.value,
    required this.onChanged,
  });

  final IconData icon;
  final String title;
  final String subtitle;
  final bool value;
  final ValueChanged<bool> onChanged;

  @override
  Widget build(BuildContext context) {
    return SwitchListTile(
      value: value,
      onChanged: onChanged,
      secondary: Icon(icon, size: 28),
      title: Text(title, style: Theme.of(context).textTheme.titleMedium),
      subtitle: Text(subtitle),
      contentPadding: const EdgeInsets.symmetric(horizontal: AppSpace.lg, vertical: AppSpace.xs),
    );
  }
}

class _CopiesRow extends StatelessWidget {
  const _CopiesRow({required this.value, required this.onChanged});

  final int value;
  final ValueChanged<int> onChanged;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return ConstrainedBox(
      constraints: const BoxConstraints(minHeight: 80),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: AppSpace.lg),
        child: Row(
          children: [
            const Icon(Icons.copy_all_rounded, size: 28),
            const SizedBox(width: AppSpace.lg),
            Expanded(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text('restaurant.printing.copies'.tr(), style: theme.textTheme.titleMedium),
                  Text('restaurant.printing.copies_hint'.tr(), style: theme.textTheme.bodySmall),
                ],
              ),
            ),
            _StepButton(
              icon: Icons.remove_rounded,
              label: 'restaurant.printing.copies_less'.tr(),
              onPressed: value > PrinterSettings.minCopies ? () => onChanged(value - 1) : null,
            ),
            SizedBox(
              width: 56,
              child: Text(
                '$value',
                textAlign: TextAlign.center,
                style: theme.textTheme.headlineMedium?.copyWith(
                  fontFeatures: AppTypography.tabular,
                ),
              ),
            ),
            _StepButton(
              icon: Icons.add_rounded,
              label: 'restaurant.printing.copies_more'.tr(),
              onPressed: value < PrinterSettings.maxCopies ? () => onChanged(value + 1) : null,
            ),
          ],
        ),
      ),
    );
  }
}

class _StepButton extends StatelessWidget {
  const _StepButton({required this.icon, required this.label, required this.onPressed});

  final IconData icon;
  final String label;
  final VoidCallback? onPressed;

  @override
  Widget build(BuildContext context) {
    return IconButton.filledTonal(
      onPressed: onPressed,
      tooltip: label,
      iconSize: 28,
      constraints: const BoxConstraints.tightFor(width: 56, height: 56),
      icon: Icon(icon),
    );
  }
}

class _DeviceTile extends StatelessWidget {
  const _DeviceTile({required this.device, required this.selected, required this.onTap});

  final BluetoothDeviceInfo device;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final tokens = AppTokens.of(context);
    return Padding(
      padding: const EdgeInsetsDirectional.only(bottom: AppSpace.sm),
      child: Material(
        color: selected ? scheme.primary.withValues(alpha: 0.12) : tokens.surfaceRaised,
        shape: RoundedRectangleBorder(
          borderRadius: AppRadius.mdAll,
          side: BorderSide(
            color: selected ? scheme.primary : tokens.border,
            width: selected ? 2 : 1,
          ),
        ),
        child: ListTile(
          onTap: onTap,
          selected: selected,
          minTileHeight: 64,
          shape: const RoundedRectangleBorder(borderRadius: AppRadius.mdAll),
          leading: const Icon(Icons.print_rounded, size: 28),
          title: Text(
            device.name.isEmpty ? device.mac : device.name,
            style: theme.textTheme.titleMedium,
          ),
          subtitle: Text(device.mac, style: theme.textTheme.bodySmall),
          trailing: selected ? Icon(Icons.check_circle_rounded, color: scheme.primary) : null,
        ),
      ),
    );
  }
}

class _Notice extends StatelessWidget {
  const _Notice({required this.icon, required this.text, required this.color});

  final IconData icon;
  final String text;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsetsDirectional.all(AppSpace.lg),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.12),
        borderRadius: AppRadius.mdAll,
      ),
      child: Row(
        children: [
          Icon(icon, color: color, size: 28),
          const SizedBox(width: AppSpace.md),
          Expanded(child: Text(text, style: Theme.of(context).textTheme.bodyLarge)),
        ],
      ),
    );
  }
}
