import 'package:core/core.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import 'startup_status.dart';

/// Launch screen: shows the brand and confirms the server is reachable.
/// Later phases replace the "ok" state with sign-in and the main screens.
class StartupScreen extends ConsumerWidget {
  const StartupScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final status = launchStatusOf(ref.watch(healthCheckProvider));
    final identity = ref.watch(appIdentityProvider);
    final arabic = AppLocales.isRtl(context.locale);

    return BrandLaunchView(
      appName: 'app.restaurant'.tr(),
      tagline: 'shell.tagline_restaurant'.tr(),
      icon: Icons.restaurant_menu_rounded,
      status: status,
      statusLabel: switch (status) {
        LaunchStatus.checking => 'connection.checking'.tr(),
        LaunchStatus.ok => 'connection.server_ok'.tr(),
        LaunchStatus.down => 'connection.server_down'.tr(),
      },
      retryLabel: 'actions.retry'.tr(),
      onRetry: () => ref.invalidate(healthCheckProvider),
      languageLabel: arabic ? 'English' : 'العربية',
      onToggleLanguage: () => context.setLocale(arabic ? AppLocales.en : AppLocales.ar),
      version: 'shell.version'.tr(args: [identity.version]),
    );
  }
}
