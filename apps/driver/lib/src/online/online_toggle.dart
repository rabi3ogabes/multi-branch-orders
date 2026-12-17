import 'dart:async';

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:ui_kit/ui_kit.dart';

/// The giant online / offline switch on the home screen: a 128 px card the
/// whole of which is the target, so it works one-handed and with gloves.
class OnlineToggle extends StatelessWidget {
  const OnlineToggle({
    super.key,
    required this.online,
    required this.onChanged,
    this.busy = false,
    this.queued = false,
  });

  /// Minimum height; grows with large text.
  static const double height = 128;

  final bool online;

  /// Null disables the toggle (e.g. while the profile loads).
  final ValueChanged<bool>? onChanged;
  final bool busy;

  /// The change was saved offline and will sync.
  final bool queued;

  void _tap() {
    if (busy) return;
    unawaited(AppHaptics.success());
    onChanged?.call(!online);
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final enabled = onChanged != null && !busy;
    final accent = online ? tokens.success : tokens.textMuted;
    final title = online ? 'driver.online.on_title'.tr() : 'driver.online.off_title'.tr();
    final subtitle = queued
        ? 'driver.online.queued'.tr()
        : online
        ? 'driver.online.on_subtitle'.tr()
        : 'driver.online.off_subtitle'.tr();

    return Semantics(
      toggled: online,
      enabled: enabled,
      button: true,
      label: title,
      hint: online ? 'driver.online.hint_off'.tr() : 'driver.online.hint_on'.tr(),
      excludeSemantics: true,
      child: AnimatedContainer(
        duration: AppMotion.slow,
        curve: AppMotion.standard,
        constraints: const BoxConstraints(minHeight: height),
        decoration: BoxDecoration(
          borderRadius: AppRadius.xlAll,
          gradient: LinearGradient(
            begin: AlignmentDirectional.topStart,
            end: AlignmentDirectional.bottomEnd,
            colors: online
                ? [tokens.success.withValues(alpha: 0.28), tokens.success.withValues(alpha: 0.08)]
                : [tokens.surfaceRaised, tokens.surfaceRaised],
          ),
          border: Border.all(
            color: online ? tokens.success.withValues(alpha: 0.7) : tokens.border,
            width: online ? 2 : 1,
          ),
          boxShadow: online
              ? [
                  BoxShadow(
                    color: tokens.success.withValues(alpha: 0.25),
                    blurRadius: 32,
                    offset: const Offset(0, 12),
                  ),
                ]
              : AppShadows.sm,
        ),
        child: Material(
          type: MaterialType.transparency,
          child: InkWell(
            onTap: enabled ? _tap : null,
            borderRadius: AppRadius.xlAll,
            child: Padding(
              padding: const EdgeInsets.all(AppSpace.xl),
              child: Row(
                children: [
                  Expanded(
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        AnimatedSwitcher(
                          duration: AppMotion.base,
                          child: Text(
                            title,
                            key: ValueKey(online),
                            style: theme.textTheme.headlineMedium,
                          ),
                        ),
                        const SizedBox(height: AppSpace.xs),
                        Text(
                          subtitle,
                          style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(width: AppSpace.lg),
                  _Knob(online: online, busy: busy, accent: accent),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// A large track with a sliding power knob.
class _Knob extends StatelessWidget {
  const _Knob({required this.online, required this.busy, required this.accent});

  final bool online;
  final bool busy;
  final Color accent;

  @override
  Widget build(BuildContext context) {
    final tokens = AppTokens.of(context);
    const width = 96.0;
    const knob = 52.0;
    const inset = 4.0;
    return AnimatedContainer(
      duration: AppMotion.slow,
      curve: AppMotion.standard,
      width: width,
      height: knob + inset * 2,
      decoration: BoxDecoration(
        color: online ? tokens.success : tokens.surfaceSunken,
        borderRadius: AppRadius.pillAll,
        border: Border.all(color: online ? tokens.success : tokens.border),
      ),
      child: AnimatedAlign(
        duration: AppMotion.slow,
        curve: AppMotion.spring,
        alignment: online ? AlignmentDirectional.centerEnd : AlignmentDirectional.centerStart,
        child: Padding(
          padding: const EdgeInsets.all(inset),
          child: Container(
            width: knob,
            height: knob,
            decoration: BoxDecoration(
              color: online ? tokens.onSuccess : tokens.surfaceRaised,
              shape: BoxShape.circle,
              boxShadow: AppShadows.md,
            ),
            child: busy
                ? Padding(
                    padding: const EdgeInsets.all(15),
                    child: CircularProgressIndicator(strokeWidth: 2.6, color: accent),
                  )
                : Icon(Icons.power_settings_new_rounded, color: accent, size: 28),
          ),
        ),
      ),
    );
  }
}
