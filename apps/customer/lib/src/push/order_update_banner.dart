import 'dart:async';

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import 'order_push.dart';

/// Stable keys for tests.
abstract final class OrderUpdateBannerKeys {
  static const banner = ValueKey<String>('order_update.banner');
}

/// Shows an order update over [child] when an `order.status` push arrives
/// while the app is open: tap it to open the order, or it leaves on its own
/// after [visibleFor]. A tapped system notification opens its link at once.
///
/// Updates about the page already on screen ([currentLocation]) only
/// refresh it; no banner.
class OrderUpdateBannerHost extends ConsumerStatefulWidget {
  const OrderUpdateBannerHost({
    super.key,
    required this.child,
    required this.onOpen,
    this.currentLocation,
    this.visibleFor = const Duration(seconds: 6),
  });

  final Widget child;

  /// Opens an app path, e.g. `/orders/BH7K2Q`.
  final ValueChanged<String> onOpen;

  /// The path on screen now.
  final String? currentLocation;
  final Duration visibleFor;

  @override
  ConsumerState<OrderUpdateBannerHost> createState() => _OrderUpdateBannerHostState();
}

class _OrderUpdateBannerHostState extends ConsumerState<OrderUpdateBannerHost> {
  OrderPushNotice? _shown;
  Timer? _timer;

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  void _onNotice(OrderPushNotice? previous, OrderPushNotice? next) {
    if (next == null || !mounted) return;
    final link = next.update.link;
    if (next.opened) {
      _hide();
      widget.onOpen(link);
      return;
    }
    if (widget.currentLocation == link) return;
    _timer?.cancel();
    _timer = Timer(widget.visibleFor, _hide);
    unawaited(AppHaptics.tap());
    setState(() => _shown = next);
  }

  void _hide() {
    _timer?.cancel();
    _timer = null;
    if (mounted && _shown != null) setState(() => _shown = null);
  }

  void _open(OrderPushNotice notice) {
    _hide();
    widget.onOpen(notice.update.link);
  }

  @override
  Widget build(BuildContext context) {
    ref.listen<OrderPushNotice?>(orderPushInboxProvider, _onNotice);
    final shown = _shown;
    final update = shown?.update;

    return Stack(
      fit: StackFit.expand,
      children: [
        widget.child,
        PositionedDirectional(
          top: 0,
          start: 0,
          end: 0,
          child: InAppBannerSlot(
            banner: shown == null || update == null
                ? null
                : KeyedSubtree(
                    key: ValueKey<int>(shown.id),
                    child: InAppBanner(
                      key: OrderUpdateBannerKeys.banner,
                      icon: Icons.delivery_dining_rounded,
                      title:
                          update.title ??
                          'customer.order_push.title_fallback'.tr(args: [update.orderCode]),
                      message: update.body ?? 'customer.order_push.body_fallback'.tr(),
                      dismissLabel: 'customer.order_push.dismiss'.tr(),
                      onTap: () => _open(shown),
                      onDismiss: _hide,
                    ),
                  ),
          ),
        ),
      ],
    );
  }
}
