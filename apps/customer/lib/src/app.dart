import 'dart:async';

import 'package:core/core.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'cart/cart_sync.dart';
import 'data/data_providers.dart';
import 'data/models.dart';
import 'push/web_push.dart';
import 'settings/app_settings.dart';
import 'shared/brand_theme.dart';
import 'shared/web_bridge.dart';
import 'shell/router.dart';
import 'theme/store_theme_controller.dart';

/// The customer web app: path URLs, AR/EN with RTL, light by default.
class CustomerApp extends ConsumerStatefulWidget {
  const CustomerApp({super.key});

  @override
  ConsumerState<CustomerApp> createState() => _CustomerAppState();
}

class _CustomerAppState extends ConsumerState<CustomerApp> {
  @override
  void initState() {
    super.initState();
    // Starts web push re-registration for returning customers.
    ref.read(webPushProvider);
    // Mirrors a signed-in customer's cart for abandoned-cart reminders.
    ref.read(cartSyncProvider);
    // The web shell removes its server-rendered SEO block on this signal.
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) ref.read(appReadyProvider).signal();
    });
  }

  @override
  Widget build(BuildContext context) {
    final locale = context.locale;
    final arabic = AppLocales.isRtl(locale);
    // Keep the API's Accept-Language in step with the UI language, and load
    // what was fetched in the old one again (a `?lang=` link switches only
    // after the first screen has asked for its data).
    ref.read(apiClientProvider).language = locale.languageCode;
    if (ref.read(contentLanguageProvider) != locale.languageCode) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted) ref.read(contentLanguageProvider.notifier).set(locale.languageCode);
      });
    }

    // A `?lang=` link switches the language once.
    ref.listen<String?>(localeRequestProvider, (_, next) {
      if (next == null) return;
      ref.read(localeRequestProvider.notifier).done();
      if (next != context.locale.languageCode) unawaited(context.setLocale(Locale(next)));
    });

    final settings = ref.watch(settingsProvider);
    final storeTheme = ref.watch(storeThemeProvider).value;
    final colors = storeColors(storeTheme);
    ref.listen<AsyncValue<StoreTheme?>>(storeThemeProvider, (_, next) {
      final icon = next.value?.icon;
      if (icon != null) unawaited(AppIconSwitcher.apply(icon));
    });
    final router = ref.watch(routerProvider);

    return MaterialApp.router(
      routerConfig: router,
      onGenerateTitle: (_) => 'app.customer'.tr(),
      debugShowCheckedModeBanner: false,
      localizationsDelegates: context.localizationDelegates,
      supportedLocales: context.supportedLocales,
      locale: locale,
      themeMode: settings.themeMode,
      theme: brandThemeData(colors: colors, arabic: arabic),
      darkTheme: brandThemeData(
        colors: colors,
        brightness: Brightness.dark,
        arabic: arabic,
      ),
    );
  }
}
