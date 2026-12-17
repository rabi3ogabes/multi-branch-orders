import 'dart:async';

import 'package:core/core.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import '../session/session_controller.dart';

/// Splash shown while the session restores. The router moves on as soon as
/// the session is known; if the server can't be reached and nothing is
/// cached, it offers a retry.
class StartupScreen extends ConsumerWidget {
  const StartupScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final session = ref.watch(sessionControllerProvider);
    final identity = ref.watch(appIdentityProvider);
    final arabic = AppLocales.isRtl(context.locale);
    final failure = session is SessionRestoring ? session.failure : null;
    final status = failure == null ? LaunchStatus.checking : LaunchStatus.down;

    return BrandLaunchView(
      appName: 'app.restaurant'.tr(),
      tagline: 'shell.tagline_restaurant'.tr(),
      icon: Icons.restaurant_menu_rounded,
      status: status,
      statusLabel: switch (status) {
        LaunchStatus.checking => 'connection.checking'.tr(),
        LaunchStatus.ok => 'connection.server_ok'.tr(),
        LaunchStatus.down =>
          failure is NetworkFailure || failure is TimeoutFailure
              ? 'connection.server_down'.tr()
              : failure?.serverMessage ?? 'connection.server_down'.tr(),
      },
      retryLabel: 'actions.retry'.tr(),
      onRetry: () => unawaited(ref.read(sessionControllerProvider.notifier).restore()),
      languageLabel: arabic ? 'English' : 'العربية',
      onToggleLanguage: () => unawaited(context.setLocale(arabic ? AppLocales.en : AppLocales.ar)),
      version: 'shell.version'.tr(args: [identity.version]),
    );
  }
}
