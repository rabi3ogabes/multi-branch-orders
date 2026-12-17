import 'dart:math' as math;

import 'package:core/core.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import 'settings/app_settings.dart';
import 'shell/router.dart';

class DriverApp extends ConsumerWidget {
  const DriverApp({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final locale = context.locale;
    final arabic = AppLocales.isRtl(locale);
    // Keep the API's Accept-Language in step with the UI language.
    ref.read(apiClientProvider).language = locale.languageCode;

    final settings = ref.watch(settingsProvider);
    final router = ref.watch(routerProvider);

    return MaterialApp.router(
      routerConfig: router,
      onGenerateTitle: (_) => 'app.driver'.tr(),
      debugShowCheckedModeBanner: false,
      localizationsDelegates: context.localizationDelegates,
      supportedLocales: context.supportedLocales,
      locale: locale,
      // Dark by default: less glare at night, and it saves battery.
      themeMode: settings.themeMode,
      theme: AppTheme.light(BrandColors.company, arabic: arabic),
      darkTheme: AppTheme.dark(BrandColors.company, arabic: arabic),
      builder: (context, child) => _TextScale(
        large: settings.largeText,
        child: child ?? const SizedBox.shrink(),
      ),
    );
  }
}

/// Applies the large-text setting on top of the system text size.
class _TextScale extends StatelessWidget {
  const _TextScale({required this.large, required this.child});

  final bool large;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    if (!large) return child;
    final media = MediaQuery.of(context);
    final system = media.textScaler.scale(16) / 16;
    final scale = math.min(math.max(system * AppSettings.largeTextScale, 1), 2).toDouble();
    return MediaQuery(
      data: media.copyWith(textScaler: TextScaler.linear(scale)),
      child: child,
    );
  }
}
