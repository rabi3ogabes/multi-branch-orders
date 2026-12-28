import 'dart:async';

import 'package:core/core.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

/// Offers the newer version of the app while this phone runs an older one.
/// Never over a ringing order.
class AppUpdateBar extends ConsumerWidget {
  const AppUpdateBar({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final release = ref.watch(appUpdateProvider);
    return UpdateBar(
      visible: release != null,
      title: 'update.title'.tr(args: [release?.version ?? '']),
      message: 'update.message'.tr(),
      updateLabel: 'update.action'.tr(),
      laterLabel: 'update.later'.tr(),
      onUpdate: () {
        if (release != null) unawaited(_download(context, ref, release));
      },
      onLater: () => ref.read(appUpdateProvider.notifier).later(),
    );
  }

  /// The browser downloads the app; Android then asks to install it.
  static Future<void> _download(BuildContext context, WidgetRef ref, AppRelease release) async {
    final messenger = ScaffoldMessenger.maybeOf(context);
    final opened = await ref.read(linkOpenerProvider)(release.url);
    messenger
      ?..hideCurrentSnackBar()
      ..showSnackBar(
        SnackBar(
          content: Text((opened ? 'update.opened' : 'update.failed').tr()),
          duration: const Duration(seconds: 8),
        ),
      );
  }
}
