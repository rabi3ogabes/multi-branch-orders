import 'package:core/core.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import 'startup/startup_screen.dart';

class CustomerApp extends ConsumerWidget {
  const CustomerApp({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final locale = context.locale;
    final arabic = AppLocales.isRtl(locale);
    // Keep the API's Accept-Language in step with the UI language.
    ref.read(apiClientProvider).language = locale.languageCode;

    return MaterialApp(
      onGenerateTitle: (_) => 'app.customer'.tr(),
      debugShowCheckedModeBanner: false,
      localizationsDelegates: context.localizationDelegates,
      supportedLocales: context.supportedLocales,
      locale: locale,
      // Follows the device theme.
      themeMode: ThemeMode.system,
      theme: AppTheme.light(BrandColors.company, arabic: arabic),
      darkTheme: AppTheme.dark(BrandColors.company, arabic: arabic),
      home: const StartupScreen(),
    );
  }
}
