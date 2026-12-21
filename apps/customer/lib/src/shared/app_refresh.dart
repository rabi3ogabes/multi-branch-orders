import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import '../theme/store_theme_controller.dart';

/// Whether pulling to refresh shows the Sufra mark. HQ switches it in the
/// admin (Everyday look); it rides on `GET /app-theme`, so it is on until
/// that answer says otherwise.
final brandedRefreshProvider = Provider<bool>(
  (ref) => ref.watch(storeThemeProvider).value?.brandedRefresh ?? true,
);

/// The app's pull to refresh: the Sufra mark ([SufraRefreshIndicator]) when
/// HQ has it on, the platform's standard [RefreshIndicator] when it is off.
/// Either way [onRefresh] runs and the page reloads the same.
class AppRefresh extends ConsumerWidget {
  const AppRefresh({super.key, required this.onRefresh, required this.child});

  final RefreshCallback onRefresh;
  final Widget child;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    if (ref.watch(brandedRefreshProvider)) {
      return SufraRefreshIndicator(onRefresh: onRefresh, child: child);
    }
    return RefreshIndicator(onRefresh: onRefresh, child: child);
  }
}
