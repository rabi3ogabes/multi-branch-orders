import 'dart:async';

import 'package:core/core.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:ui_kit/ui_kit.dart';

import '../offline/offline_providers.dart';
import '../session/session_controller.dart';
import '../shell/app_routes.dart';
import 'app_settings.dart';

/// Language, appearance, printer, branch and account.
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
    final session = ref.watch(sessionControllerProvider);
    final user = ref.watch(currentUserProvider);
    final identity = ref.watch(appIdentityProvider);
    final tokens = AppTokens.of(context);
    final languageCode = context.locale.languageCode;

    return Align(
      alignment: AlignmentDirectional.topCenter,
      child: ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: 720),
        child: ListView(
          padding: const EdgeInsets.all(AppSpace.xl),
          children: [
            Text(
              'restaurant.settings.title'.tr(),
              style: Theme.of(context).textTheme.headlineMedium,
            ),
            const SizedBox(height: AppSpace.xl),
            _Section(
              title: 'restaurant.settings.language'.tr(),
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
              title: 'restaurant.settings.appearance'.tr(),
              children: [
                _ChoiceRow<ThemeMode>(
                  selected: settings.themeMode,
                  options: [
                    (
                      value: ThemeMode.system,
                      label: 'restaurant.settings.theme_system'.tr(),
                      icon: Icons.brightness_auto_rounded,
                    ),
                    (
                      value: ThemeMode.dark,
                      label: 'restaurant.settings.theme_dark'.tr(),
                      icon: Icons.dark_mode_rounded,
                    ),
                    (
                      value: ThemeMode.light,
                      label: 'restaurant.settings.theme_light'.tr(),
                      icon: Icons.light_mode_rounded,
                    ),
                  ],
                  onChanged: (mode) => unawaited(controller.setThemeMode(mode)),
                ),
                const SizedBox(height: AppSpace.sm),
                _SettingsTile(
                  icon: Icons.format_size_rounded,
                  title: 'restaurant.settings.large_text'.tr(),
                  subtitle: 'restaurant.settings.large_text_hint'.tr(),
                  trailing: Switch(
                    value: settings.largeText,
                    onChanged: (on) => unawaited(controller.setLargeText(enabled: on)),
                  ),
                  onTap: () => unawaited(controller.setLargeText(enabled: !settings.largeText)),
                ),
              ],
            ),
            _Section(
              title: 'restaurant.settings.devices'.tr(),
              children: [
                _SettingsTile(
                  icon: Icons.print_rounded,
                  title: 'restaurant.settings.printer'.tr(),
                  subtitle: 'restaurant.settings.printer_hint'.tr(),
                  trailing: Icon(Icons.chevron_right_rounded, color: tokens.textMuted),
                  onTap: () => context.go(AppRoutes.printer),
                ),
              ],
            ),
            _Section(
              title: 'restaurant.settings.account'.tr(),
              children: [
                if (user != null)
                  _SettingsTile(
                    icon: Icons.person_rounded,
                    title: user.displayName,
                    subtitle: user.phone,
                  ),
                if (session is SessionSignedIn && session.canSwitchBranch)
                  _SettingsTile(
                    icon: Icons.swap_horiz_rounded,
                    title: 'restaurant.settings.switch_branch'.tr(),
                    subtitle: session.branch.name,
                    trailing: Icon(Icons.chevron_right_rounded, color: tokens.textMuted),
                    onTap: () => ref.read(sessionControllerProvider.notifier).switchBranch(),
                  ),
                _SettingsTile(
                  icon: Icons.logout_rounded,
                  title: 'restaurant.settings.sign_out'.tr(),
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
            const SizedBox(height: AppSpace.lg),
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
    final confirmed = await showAppSheet<bool>(
      context,
      title: 'restaurant.settings.sign_out_title'.tr(),
      builder: (sheetContext) => Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(
            pending > 0
                ? 'restaurant.settings.sign_out_pending'.tr(args: ['$pending'])
                : 'restaurant.settings.sign_out_message'.tr(),
            style: Theme.of(sheetContext).textTheme.bodyLarge,
          ),
          const SizedBox(height: AppSpace.xl),
          AppButton(
            label: 'restaurant.settings.sign_out'.tr(),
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
    this.trailing,
    this.onTap,
    this.destructive = false,
  });

  final IconData icon;
  final String title;
  final String? subtitle;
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
                      if (subtitle != null) ...[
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
          height: 56,
          alignment: AlignmentDirectional.center,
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
