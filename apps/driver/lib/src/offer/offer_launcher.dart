import 'dart:async';

import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../online/online_controller.dart';
import '../shell/app_routes.dart';
import 'offer_controller.dart';

/// Opens `/offer/:id` full screen as soon as an offer arrives (push, socket
/// or the 15 s poll), and keeps the offer and online controllers alive.
///
/// Wrap any screen the driver can sit on while online. Several launchers can
/// be mounted at once: each offer still opens only once.
class OfferLauncher extends ConsumerStatefulWidget {
  const OfferLauncher({super.key, required this.child});

  final Widget child;

  @override
  ConsumerState<OfferLauncher> createState() => _OfferLauncherState();
}

class _OfferLauncherState extends ConsumerState<OfferLauncher> {
  /// Shared by every launcher, so one offer is pushed once.
  static int? _lastOpened;

  @override
  void initState() {
    super.initState();
    // An offer that arrived before this screen was built.
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      final id = ref.read(offerControllerProvider).offer?.id;
      if (id != null) _open(id);
    });
  }

  void _open(int offerId) {
    if (_lastOpened == offerId) return;
    final router = GoRouter.of(context);
    final path = AppRoutes.offerPath(offerId);
    if (router.routerDelegate.currentConfiguration.uri.path == path) return;
    _lastOpened = offerId;
    unawaited(router.push<void>(path));
  }

  @override
  Widget build(BuildContext context) {
    ref
      ..watch(onlineControllerProvider)
      ..listen<int?>(offerControllerProvider.select((state) => state.offer?.id), (previous, id) {
        if (id != null && id != previous) _open(id);
      });
    return widget.child;
  }
}
