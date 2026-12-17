import 'dart:async';

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import 'marketing_push.dart';
import 'order_push.dart';

/// Stable keys for tests.
abstract final class OrderUpdateBannerKeys {
  static const banner = ValueKey<String>('order_update.banner');
}

/// Shows a push over [child] when one arrives while the app is open (an
/// order update, a campaign, a request to rate): tap it to open its link,
/// or it leaves on its own after [visibleFor]. A tapped system notification
/// opens its link at once. Opening a campaign push records the open.
///
/// Order updates about the page already on screen ([currentLocation]) only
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
  PushNotice? _shown;
  Timer? _timer;

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  void _onNotice(PushNotice? previous, PushNotice? next) {
    if (next == null || !mounted) return;
    final link = next.link;
    if (next.opened) {
      // The inbox already recorded a tapped campaign push.
      _hide();
      widget.onOpen(link);
      return;
    }
    if (next is OrderPushNotice && widget.currentLocation == link) return;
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

  void _open(PushNotice notice) {
    _hide();
    if (notice is MarketingPushNotice) {
      unawaited(ref.read(marketingTrackerProvider).opened(notice.push.token));
    }
    widget.onOpen(notice.link);
  }

  static IconData _icon(PushNotice notice) => switch (notice) {
    OrderPushNotice() => Icons.delivery_dining_rounded,
    MarketingPushNotice(:final push) when push.isRatingRequest => Icons.star_rounded,
    MarketingPushNotice() => Icons.local_offer_rounded,
  };

  static String _title(PushNotice notice) =>
      notice.title ??
      switch (notice) {
        OrderPushNotice(:final update) =>
          'customer.order_push.title_fallback'.tr(args: [update.orderCode]),
        MarketingPushNotice(:final push) when push.isRatingRequest =>
          'customer.marketing_push.rating_title'.tr(),
        MarketingPushNotice() => 'customer.marketing_push.title_fallback'.tr(),
      };

  static String _body(PushNotice notice) =>
      notice.body ??
      switch (notice) {
        OrderPushNotice() => 'customer.order_push.body_fallback'.tr(),
        MarketingPushNotice(:final push) when push.isRatingRequest =>
          'customer.marketing_push.rating_body'.tr(),
        MarketingPushNotice() => 'customer.marketing_push.body_fallback'.tr(),
      };

  @override
  Widget build(BuildContext context) {
    ref.listen<PushNotice?>(pushInboxProvider, _onNotice);
    final shown = _shown;

    return Stack(
      fit: StackFit.expand,
      children: [
        widget.child,
        PositionedDirectional(
          top: 0,
          start: 0,
          end: 0,
          child: InAppBannerSlot(
            banner: shown == null
                ? null
                : KeyedSubtree(
                    key: ValueKey<int>(shown.id),
                    child: InAppBanner(
                      key: OrderUpdateBannerKeys.banner,
                      icon: _icon(shown),
                      title: _title(shown),
                      message: _body(shown),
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
