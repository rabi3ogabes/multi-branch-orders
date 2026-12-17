import 'dart:async';

import 'package:core/core.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:permission_handler/permission_handler.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/data_providers.dart';
import '../data/models.dart';
import '../offline/offline_providers.dart';
import '../session/session_controller.dart';
import '../shared/ltr.dart';
import 'app_settings.dart';

/// Language, appearance, staying online in the background, and the account.
class SettingsScreen extends ConsumerStatefulWidget {
  const SettingsScreen({super.key});

  @override
  ConsumerState<SettingsScreen> createState() => _SettingsScreenState();
}

class _SettingsScreenState extends ConsumerState<SettingsScreen> {
  bool _signingOut = false;

  @override
  Widget build(BuildContext context) {
    final settings = ref.watch(settingsProvider);
    final controller = ref.read(settingsProvider.notifier);
    final user = ref.watch(currentUserProvider);
    final profile = ref.watch(driverProfileProvider).value;
    final identity = ref.watch(appIdentityProvider);
    final languageCode = context.locale.languageCode;

    return Align(
      alignment: AlignmentDirectional.topCenter,
      child: ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: 720),
        child: ListView(
          padding: const EdgeInsets.fromLTRB(AppSpace.lg, AppSpace.xl, AppSpace.lg, AppSpace.xxl),
          children: [
            Padding(
              padding: const EdgeInsetsDirectional.only(start: AppSpace.xs),
              child: Text(
                'driver.settings.title'.tr(),
                style: Theme.of(context).textTheme.headlineMedium,
              ),
            ),
            const SizedBox(height: AppSpace.xl),
            _Section(
              title: 'driver.settings.language'.tr(),
              children: [
                _ChoiceRow<String>(
                  selected: languageCode,
                  options: const [
                    (value: 'ar', label: 'العربية', icon: null),
                    (value: 'en', label: 'English', icon: null),
                  ],
                  onChanged: (code) => unawaited(
                    context.setLocale(code == 'ar' ? AppLocales.ar : AppLocales.en),
                  ),
                ),
              ],
            ),
            _Section(
              title: 'driver.settings.appearance'.tr(),
              children: [
                _ChoiceRow<ThemeMode>(
                  selected: settings.themeMode,
                  options: [
                    (
                      value: ThemeMode.dark,
                      label: 'driver.settings.theme_dark'.tr(),
                      icon: Icons.dark_mode_rounded,
                    ),
                    (
                      value: ThemeMode.light,
                      label: 'driver.settings.theme_light'.tr(),
                      icon: Icons.light_mode_rounded,
                    ),
                    (
                      value: ThemeMode.system,
                      label: 'driver.settings.theme_system'.tr(),
                      icon: Icons.brightness_auto_rounded,
                    ),
                  ],
                  onChanged: (mode) => unawaited(controller.setThemeMode(mode)),
                ),
                const SizedBox(height: AppSpace.sm),
                _SettingsTile(
                  icon: Icons.format_size_rounded,
                  title: 'driver.settings.large_text'.tr(),
                  subtitle: 'driver.settings.large_text_hint'.tr(),
                  trailing: Switch(
                    value: settings.largeText,
                    onChanged: (on) => unawaited(controller.setLargeText(enabled: on)),
                  ),
                  onTap: () => unawaited(controller.setLargeText(enabled: !settings.largeText)),
                ),
              ],
            ),
            const _BackgroundSection(),
            _Section(
              title: 'driver.settings.account'.tr(),
              children: [
                if (user != null)
                  _SettingsTile(
                    icon: Icons.person_rounded,
                    title: user.displayName,
                    subtitleWidget: Ltr(
                      child: Text(user.phone, style: Theme.of(context).textTheme.bodySmall),
                    ),
                  ),
                if (profile != null)
                  _SettingsTile(
                    icon: _vehicleIcon(profile.vehicle),
                    title: _vehicleLabel(profile.vehicle),
                    subtitle: 'driver.settings.rating'.tr(
                      args: [profile.rating.toStringAsFixed(1)],
                    ),
                  ),
                _SettingsTile(
                  icon: Icons.logout_rounded,
                  title: 'driver.settings.sign_out'.tr(),
                  destructive: true,
                  trailing: _signingOut
                      ? const SizedBox.square(
                          dimension: 22,
                          child: CircularProgressIndicator(strokeWidth: 2.4),
                        )
                      : null,
                  onTap: _signingOut ? null : _confirmSignOut,
                ),
              ],
            ),
            const SizedBox(height: AppSpace.sm),
            Center(
              child: Text(
                'shell.version'.tr(args: [identity.version]),
                style: Theme.of(context).textTheme.bodySmall,
              ),
            ),
          ],
        ),
      ),
    );
  }

  Future<void> _confirmSignOut() async {
    final pending = ref.read(pendingActionsProvider).length;
    final onTrip = ref.read(driverProfileProvider).value?.status == DriverStatus.onTrip;
    final message = onTrip
        ? 'driver.settings.sign_out_on_trip'.tr()
        : pending > 0
        ? 'driver.settings.sign_out_pending'.tr(args: ['$pending'])
        : 'driver.settings.sign_out_message'.tr();
    final confirmed = await showAppSheet<bool>(
      context,
      title: 'driver.settings.sign_out_title'.tr(),
      builder: (sheetContext) => Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(message, style: Theme.of(sheetContext).textTheme.bodyLarge),
          const SizedBox(height: AppSpace.xl),
          AppButton(
            label: 'driver.settings.sign_out'.tr(),
            icon: Icons.logout_rounded,
            variant: AppButtonVariant.destructive,
            size: AppButtonSize.kitchen,
            expand: true,
            onPressed: () => Navigator.of(sheetContext).pop(true),
          ),
          const SizedBox(height: AppSpace.sm),
          AppButton(
            label: 'actions.cancel'.tr(),
            variant: AppButtonVariant.secondary,
            size: AppButtonSize.kitchen,
            expand: true,
            onPressed: () => Navigator.of(sheetContext).pop(false),
          ),
        ],
      ),
    );
    if (confirmed != true || !mounted) return;
    setState(() => _signingOut = true);
    await ref.read(sessionControllerProvider.notifier).signOut();
    if (mounted) setState(() => _signingOut = false);
  }

  static IconData _vehicleIcon(String vehicle) => switch (vehicle) {
    'car' => Icons.directions_car_rounded,
    'bicycle' => Icons.pedal_bike_rounded,
    _ => Icons.two_wheeler_rounded,
  };

  static String _vehicleLabel(String vehicle) => switch (vehicle) {
    'car' => 'driver.vehicle.car'.tr(),
    'bicycle' => 'driver.vehicle.bicycle'.tr(),
    _ => 'driver.vehicle.motorbike'.tr(),
  };
}

/// "Stay online in the background": location "all the time", unrestricted
/// battery, and the phone maker's own app settings. Statuses refresh when
/// the driver comes back from the system settings.
class _BackgroundSection extends StatefulWidget {
  const _BackgroundSection();

  @override
  State<_BackgroundSection> createState() => _BackgroundSectionState();
}

class _BackgroundSectionState extends State<_BackgroundSection> with WidgetsBindingObserver {
  PermissionStatus? _location;
  PermissionStatus? _battery;

  bool get _android => !kIsWeb && defaultTargetPlatform == TargetPlatform.android;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    unawaited(_load());
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) unawaited(_load());
  }

  Future<void> _load() async {
    try {
      final location = await Permission.locationAlways.status;
      final battery = _android ? await Permission.ignoreBatteryOptimizations.status : null;
      if (!mounted) return;
      setState(() {
        _location = location;
        _battery = battery;
      });
    } on Object catch (error) {
      debugPrint('Settings: permission status unavailable: $error');
    }
  }

  Future<void> _requestLocation() async {
    unawaited(AppHaptics.tap());
    try {
      final status = await Permission.locationAlways.request();
      if (status.isPermanentlyDenied || status.isRestricted) await openAppSettings();
    } on Object catch (error) {
      debugPrint('Settings: location request failed: $error');
      await openAppSettings();
    }
    await _load();
  }

  Future<void> _requestBattery() async {
    unawaited(AppHaptics.tap());
    try {
      final status = await Permission.ignoreBatteryOptimizations.request();
      if (!status.isGranted) await openAppSettings();
    } on Object catch (error) {
      debugPrint('Settings: battery request failed: $error');
      await openAppSettings();
    }
    await _load();
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final location = _location;
    final battery = _battery;

    return _Section(
      title: 'driver.settings.background'.tr(),
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(AppSpace.md, AppSpace.sm, AppSpace.md, AppSpace.xs),
          child: Text(
            'driver.settings.background_hint'.tr(),
            style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
          ),
        ),
        _SettingsTile(
          icon: Icons.my_location_rounded,
          title: 'driver.settings.location_always'.tr(),
          subtitle: 'driver.settings.location_always_hint'.tr(),
          trailing: _StatusPill(status: location),
          onTap: location?.isGranted ?? false ? null : () => unawaited(_requestLocation()),
        ),
        if (_android)
          _SettingsTile(
            icon: Icons.battery_charging_full_rounded,
            title: 'driver.settings.battery'.tr(),
            subtitle: 'driver.settings.battery_hint'.tr(),
            trailing: _StatusPill(status: battery),
            onTap: battery?.isGranted ?? false ? null : () => unawaited(_requestBattery()),
          ),
        if (_android)
          _SettingsTile(
            icon: Icons.phone_android_rounded,
            title: 'driver.settings.maker_settings'.tr(),
            subtitle: 'driver.settings.maker_settings_hint'.tr(),
            trailing: Icon(Icons.open_in_new_rounded, color: tokens.textMuted),
            onTap: () => unawaited(openAppSettings()),
          ),
      ],
    );
  }
}

/// Allowed / Needed, for a permission; nothing until the status is known.
class _StatusPill extends StatelessWidget {
  const _StatusPill({required this.status});

  final PermissionStatus? status;

  @override
  Widget build(BuildContext context) {
    final status = this.status;
    if (status == null) return const SizedBox.shrink();
    final ok = status.isGranted;
    return StatusChip(
      label: ok ? 'driver.settings.status_on'.tr() : 'driver.settings.status_needed'.tr(),
      tone: ok ? StatusTone.success : StatusTone.warning,
      icon: ok ? Icons.check_circle_rounded : Icons.error_outline_rounded,
    );
  }
}

class _Section extends StatelessWidget {
  const _Section({required this.title, required this.children});

  final String title;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    return Padding(
      padding: const EdgeInsetsDirectional.only(bottom: AppSpace.xl),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsetsDirectional.only(start: AppSpace.xs, bottom: AppSpace.sm),
            child: Text(
              title.toUpperCase(),
              style: theme.textTheme.labelMedium?.copyWith(
                color: tokens.textMuted,
                letterSpacing: 0.8,
              ),
            ),
          ),
          DecoratedBox(
            decoration: BoxDecoration(
              color: tokens.surfaceRaised,
              borderRadius: AppRadius.lgAll,
              border: Border.all(color: tokens.border.withValues(alpha: 0.7)),
            ),
            child: Padding(
              padding: const EdgeInsets.all(AppSpace.sm),
              child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: children),
            ),
          ),
        ],
      ),
    );
  }
}

/// A full-width row with a ≥ 64 dp touch target.
class _SettingsTile extends StatelessWidget {
  const _SettingsTile({
    required this.icon,
    required this.title,
    this.subtitle,
    this.subtitleWidget,
    this.trailing,
    this.onTap,
    this.destructive = false,
  });

  final IconData icon;
  final String title;
  final String? subtitle;
  final Widget? subtitleWidget;
  final Widget? trailing;
  final VoidCallback? onTap;
  final bool destructive;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final color = destructive ? tokens.danger : theme.colorScheme.onSurface;
    final trailing = this.trailing;
    final subtitle = this.subtitle;
    final subtitleWidget = this.subtitleWidget;

    return Material(
      type: MaterialType.transparency,
      child: InkWell(
        onTap: onTap,
        borderRadius: AppRadius.mdAll,
        child: ConstrainedBox(
          constraints: const BoxConstraints(minHeight: AppTouch.kitchen),
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: AppSpace.md, vertical: AppSpace.sm),
            child: Row(
              children: [
                Icon(icon, color: destructive ? tokens.danger : tokens.textMuted),
                const SizedBox(width: AppSpace.lg),
                Expanded(
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(title, style: theme.textTheme.titleMedium?.copyWith(color: color)),
                      if (subtitleWidget != null) ...[
                        const SizedBox(height: AppSpace.xxs),
                        subtitleWidget,
                      ] else if (subtitle != null) ...[
                        const SizedBox(height: AppSpace.xxs),
                        Text(subtitle, style: theme.textTheme.bodySmall),
                      ],
                    ],
                  ),
                ),
                if (trailing != null) ...[const SizedBox(width: AppSpace.md), trailing],
              ],
            ),
          ),
        ),
      ),
    );
  }
}

typedef _Choice<T> = ({T value, String label, IconData? icon});

/// A calm segmented control with 56 dp segments.
class _ChoiceRow<T> extends StatelessWidget {
  const _ChoiceRow({required this.options, required this.selected, required this.onChanged});

  final List<_Choice<T>> options;
  final T selected;
  final ValueChanged<T> onChanged;

  @override
  Widget build(BuildContext context) {
    final tokens = AppTokens.of(context);
    return DecoratedBox(
      decoration: BoxDecoration(color: tokens.surfaceSunken, borderRadius: AppRadius.mdAll),
      child: Padding(
        padding: const EdgeInsets.all(AppSpace.xs),
        child: Row(
          children: [
            for (final option in options)
              Expanded(
                child: _ChoiceSegment(
                  label: option.label,
                  icon: option.icon,
                  selected: option.value == selected,
                  onTap: () {
                    if (option.value == selected) return;
                    unawaited(AppHaptics.tap());
                    onChanged(option.value);
                  },
                ),
              ),
          ],
        ),
      ),
    );
  }
}

class _ChoiceSegment extends StatelessWidget {
  const _ChoiceSegment({
    required this.label,
    required this.icon,
    required this.selected,
    required this.onTap,
  });

  final String label;
  final IconData? icon;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final fg = selected ? theme.colorScheme.onSurface : tokens.textMuted;
    final icon = this.icon;

    return Semantics(
      button: true,
      selected: selected,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: AnimatedContainer(
          duration: AppMotion.fast,
          curve: AppMotion.standard,
          constraints: const BoxConstraints(minHeight: 56),
          alignment: AlignmentDirectional.center,
          padding: const EdgeInsets.symmetric(horizontal: AppSpace.xs),
          decoration: BoxDecoration(
            color: selected ? tokens.surfaceRaised : tokens.surfaceSunken,
            borderRadius: AppRadius.smAll,
            boxShadow: selected ? AppShadows.sm : const [],
          ),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              if (icon != null) ...[
                Icon(icon, size: 20, color: fg),
                const SizedBox(width: AppSpace.sm),
              ],
              Flexible(
                child: Text(
                  label,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: theme.textTheme.labelLarge?.copyWith(color: fg),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
