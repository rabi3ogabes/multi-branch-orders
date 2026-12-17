import 'dart:async';

import 'package:core/core.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_map/flutter_map.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:latlong2/latlong.dart';
import 'package:ui_kit/ui_kit.dart';
import 'package:url_launcher/url_launcher.dart';

import '../checkout/checkout_controller.dart';
import '../data/models.dart';
import '../orders/orders_providers.dart';
import '../orders/rating_sheet.dart';
import '../push/web_push.dart';
import '../session/session_controller.dart';
import '../shared/brand_theme.dart';
import '../shared/failure_text.dart';
import '../shared/formatters.dart';
import '../shared/ltr.dart';
import '../shared/map_tiles.dart';
import '../shared/web_bridge.dart';
import '../shell/app_routes.dart';
import '../storefront/feature_kit.dart';
import 'tracking_controller.dart';

/// Stable keys for tests.
abstract final class TrackingKeys {
  static const map = ValueKey('tracking.map');
  static const eta = ValueKey('tracking.eta');
  static const code = ValueKey('tracking.delivery_code');
  static const callDriver = ValueKey('tracking.call_driver');
  static const callBranch = ValueKey('tracking.call_branch');
  static const share = ValueKey('tracking.share');
  static const rate = ValueKey('tracking.rate');
  static const pushOffer = ValueKey('tracking.push_offer');
  static const timeline = ValueKey('tracking.timeline');
}

/// `/t/:code?k=token`: public live tracking. Works for anyone with the
/// link (no sign-in): status timeline, a map with the branch, the
/// destination and the moving driver, an ETA countdown, call buttons, the
/// delivery code shown big, and share.
class TrackingScreen extends ConsumerWidget {
  const TrackingScreen({super.key, required this.code, required this.token});

  final String code;
  final String token;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    if (code.isEmpty || token.isEmpty) {
      return const Scaffold(body: _TrackingMissing());
    }
    final key = (code: code, token: token);
    final async = ref.watch(trackingControllerProvider(key));
    final tracking = async.value;

    if (tracking == null) {
      return Scaffold(
        body: switch (async) {
          AsyncError(:final error) when error is NotFoundFailure => const _TrackingMissing(),
          AsyncError(:final error) => Center(
            child: ErrorState(
              title: 'customer.tracking.error'.tr(),
              message: failureText(error),
              retryLabel: 'actions.retry'.tr(),
              onRetry: () => ref.invalidate(trackingControllerProvider(key)),
            ),
          ),
          _ => const _TrackingSkeleton(),
        },
      );
    }

    return BrandThemed(
      primaryColor: tracking.primaryColor,
      child: _TrackingView(tracking: tracking, trackingKey: key),
    );
  }
}

class _TrackingView extends ConsumerWidget {
  const _TrackingView({required this.tracking, required this.trackingKey});

  final Tracking tracking;
  final TrackingKey trackingKey;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final wide = isWideLayout(context);
    final map = _TrackingMap(tracking: tracking);
    final panel = _TrackingPanel(tracking: tracking, trackingKey: trackingKey);

    Future<void> refresh() =>
        ref.read(trackingControllerProvider(trackingKey).notifier).refresh();

    if (wide) {
      return Scaffold(
        body: ContentFrame(
          child: Padding(
            padding: const EdgeInsets.symmetric(vertical: AppSpace.xl),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Expanded(
                  flex: 6,
                  child: ClipRRect(borderRadius: AppRadius.xlAll, child: map),
                ),
                const SizedBox(width: AppSpace.xl),
                Expanded(
                  flex: 5,
                  child: RefreshIndicator(
                    onRefresh: refresh,
                    child: ListView(children: [panel]),
                  ),
                ),
              ],
            ),
          ),
        ),
      );
    }

    return Scaffold(
      body: RefreshIndicator(
        onRefresh: refresh,
        child: ListView(
          padding: const EdgeInsets.only(bottom: AppSpace.xxxl),
          children: [
            SizedBox(height: 280, child: map),
            Transform.translate(
              offset: const Offset(0, -AppSpace.xl),
              child: ContentFrame(child: panel),
            ),
          ],
        ),
      ),
    );
  }
}

class _TrackingPanel extends ConsumerWidget {
  const _TrackingPanel({required this.tracking, required this.trackingKey});

  final Tracking tracking;
  final TrackingKey trackingKey;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final signedIn = ref.watch(sessionControllerProvider.select((s) => s.signedIn));
    final pushFor = ref.watch(pushOfferProvider);
    final driver = tracking.driver;
    final delivery = tracking.type == OrderType.delivery;
    const gap = SizedBox(height: AppSpace.lg);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _StatusCard(tracking: tracking, trackingKey: trackingKey),
        if (pushFor == tracking.code) ...[gap, _PushOfferCard(code: tracking.code)],
        if (tracking.isDelivered && signedIn) ...[gap, _RatePrompt(tracking: tracking)],
        if (tracking.deliveryCode != null && delivery) ...[
          gap,
          _DeliveryCodeCard(code: tracking.deliveryCode!),
        ],
        if (driver != null && !tracking.isFinal) ...[gap, _DriverCard(driver: driver)],
        if (!delivery || driver == null) ...[gap, _BranchCard(tracking: tracking)],
        gap,
        _TimelineCard(tracking: tracking),
        gap,
        _OrderFacts(tracking: tracking),
      ],
    );
  }
}

class _StatusCard extends StatelessWidget {
  const _StatusCard({required this.tracking, required this.trackingKey});

  final Tracking tracking;
  final TrackingKey trackingKey;

  Future<void> _share(BuildContext context) async {
    final url = Uri.base
        .replace(
          path: '/t/${Uri.encodeComponent(tracking.code)}',
          queryParameters: {'k': trackingKey.token},
          fragment: '',
        )
        .toString()
        .replaceFirst(RegExp(r'#$'), '');
    final outcome = await shareOrCopy(
      url,
      'customer.tracking.share_title'.tr(args: [tracking.brandName]),
    );
    if (!context.mounted) return;
    final message = switch (outcome) {
      ShareOutcome.copied => 'customer.tracking.link_copied'.tr(),
      ShareOutcome.failed => 'customer.common.share_failed'.tr(),
      ShareOutcome.shared || ShareOutcome.dismissed => null,
    };
    if (message == null) return;
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text(message)));
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final failed = failedStatuses.contains(tracking.status);
    final promised = tracking.promisedAt;
    final tone = failed
        ? StatusTone.danger
        : (tracking.isDelivered ? StatusTone.success : StatusTone.brand);

    return FeatureCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              BrandMark(
                name: tracking.brandName,
                logoUrl: tracking.brandLogoUrl,
                color: theme.colorScheme.primary,
                size: 44,
              ),
              const SizedBox(width: AppSpace.md),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(tracking.brandName, style: theme.textTheme.titleMedium),
                    Ltr(
                      child: Text(
                        '#${tracking.code}',
                        style: theme.textTheme.bodySmall?.copyWith(
                          color: tokens.textMuted,
                          fontFeatures: AppTypography.tabular,
                        ),
                      ),
                    ),
                  ],
                ),
              ),
              IconButton(
                key: TrackingKeys.share,
                tooltip: 'customer.common.share'.tr(),
                onPressed: () => unawaited(_share(context)),
                icon: const Icon(Icons.ios_share_rounded),
              ),
            ],
          ),
          const SizedBox(height: AppSpace.lg),
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: StatusChip(
              label: tracking.statusLabel,
              tone: tone,
              live: !tracking.isFinal,
              large: true,
            ),
          ),
          const SizedBox(height: AppSpace.md),
          if (!tracking.isFinal && promised != null) ...[
            Text(
              tracking.type == OrderType.delivery
                  ? 'customer.tracking.arriving_in'.tr()
                  : 'customer.tracking.ready_in'.tr(),
              style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
            ),
            EtaText(
              key: TrackingKeys.eta,
              at: promised,
              minutesLabel: (m) => 'customer.common.minutes'.tr(args: ['$m']),
              dueLabel: 'customer.tracking.any_moment'.tr(),
              style: theme.textTheme.displaySmall?.copyWith(
                fontWeight: FontWeight.w700,
                color: theme.colorScheme.primary,
              ),
            ),
            Text(
              'customer.tracking.promised'.tr(args: [clockTime(promised)]),
              style: theme.textTheme.bodySmall?.copyWith(color: tokens.textMuted),
            ),
          ] else
            Text(
              failed
                  ? 'customer.tracking.failed_body'.tr()
                  : (tracking.isDelivered
                        ? 'customer.tracking.delivered_body'.tr()
                        : 'customer.tracking.waiting_body'.tr()),
              style: theme.textTheme.bodyLarge,
            ),
          if (!failed) ...[
            const SizedBox(height: AppSpace.lg),
            _StepBar(tracking: tracking),
          ],
        ],
      ),
    );
  }
}

/// The milestones as a segmented progress bar with the current one named.
class _StepBar extends StatelessWidget {
  const _StepBar({required this.tracking});

  final Tracking tracking;

  String _label(TrackingStep step) => switch (step) {
    TrackingStep.placed => 'customer.tracking.step.placed'.tr(),
    TrackingStep.accepted => 'customer.tracking.step.accepted'.tr(),
    TrackingStep.preparing => 'customer.tracking.step.preparing'.tr(),
    TrackingStep.ready => 'customer.tracking.step.ready'.tr(),
    TrackingStep.onTheWay => 'customer.tracking.step.on_the_way'.tr(),
    TrackingStep.delivered => 'customer.tracking.step.delivered'.tr(),
  };

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final steps = trackingSteps(tracking.type);
    final reached = trackingStepIndex(tracking.status, tracking.type);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Row(
          children: [
            for (var i = 0; i < steps.length; i++) ...[
              if (i > 0) const SizedBox(width: AppSpace.xs),
              Expanded(
                child: TweenAnimationBuilder<double>(
                  tween: Tween<double>(end: i <= reached ? 1.0 : 0.0),
                  duration: AppMotion.emphasis,
                  curve: AppMotion.standard,
                  builder: (context, value, _) => ClipRRect(
                    borderRadius: AppRadius.pillAll,
                    child: LinearProgressIndicator(
                      value: value,
                      minHeight: 6,
                      color: theme.colorScheme.primary,
                      backgroundColor: tokens.surfaceSunken,
                    ),
                  ),
                ),
              ),
            ],
          ],
        ),
        const SizedBox(height: AppSpace.sm),
        Row(
          children: [
            for (var i = 0; i < steps.length; i++)
              Expanded(
                child: Text(
                  _label(steps[i]),
                  textAlign: TextAlign.center,
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  style: theme.textTheme.labelSmall?.copyWith(
                    color: i <= reached ? theme.colorScheme.onSurface : tokens.textMuted,
                    fontWeight: i == reached ? FontWeight.w700 : null,
                  ),
                ),
              ),
          ],
        ),
      ],
    );
  }
}

class _PushOfferCard extends ConsumerStatefulWidget {
  const _PushOfferCard({required this.code});

  final String code;

  @override
  ConsumerState<_PushOfferCard> createState() => _PushOfferCardState();
}

class _PushOfferCardState extends ConsumerState<_PushOfferCard> {
  bool _busy = false;

  Future<void> _enable() async {
    setState(() => _busy = true);
    final push = ref.read(webPushProvider);
    final offers = ref.read(pushOfferProvider.notifier);
    final messenger = ScaffoldMessenger.of(context);
    final on = await push.optIn();
    offers.dismiss();
    messenger
      ..hideCurrentSnackBar()
      ..showSnackBar(
        SnackBar(
          content: Text(on ? 'customer.push.enabled'.tr() : 'customer.push.blocked'.tr()),
        ),
      );
  }

  Future<void> _later() async {
    final push = ref.read(webPushProvider);
    ref.read(pushOfferProvider.notifier).dismiss();
    await push.markOffered();
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return FeatureCard(
      key: TrackingKeys.pushOffer,
      title: 'customer.push.title'.tr(),
      icon: Icons.notifications_active_outlined,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text('customer.push.message'.tr(), style: theme.textTheme.bodyMedium),
          const SizedBox(height: AppSpace.md),
          Row(
            children: [
              Expanded(
                child: AppButton(
                  label: 'customer.tracking.push_later'.tr(),
                  variant: AppButtonVariant.ghost,
                  onPressed: _busy ? null : () => unawaited(_later()),
                ),
              ),
              const SizedBox(width: AppSpace.sm),
              Expanded(
                child: AppButton(
                  label: 'customer.push.enable'.tr(),
                  icon: Icons.notifications_rounded,
                  isLoading: _busy,
                  onPressed: () => unawaited(_enable()),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
}

class _RatePrompt extends ConsumerWidget {
  const _RatePrompt({required this.tracking});

  final Tracking tracking;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final order = ref.watch(orderDetailProvider(tracking.code)).value;
    if (order == null || !order.canRate) return const SizedBox.shrink();
    final theme = Theme.of(context);
    return FeatureCard(
      key: TrackingKeys.rate,
      title: 'customer.tracking.rate_title'.tr(),
      icon: Icons.star_rounded,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(
            'customer.tracking.rate_body'.tr(args: [tracking.brandName]),
            style: theme.textTheme.bodyMedium,
          ),
          const SizedBox(height: AppSpace.md),
          AppButton(
            label: 'customer.tracking.rate_action'.tr(),
            icon: Icons.star_outline_rounded,
            expand: true,
            onPressed: () async {
              final rating = await showRatingSheet(
                context,
                code: tracking.code,
                withDelivery: order.type == OrderType.delivery && order.driver != null,
                brandName: tracking.brandName,
                currency: tracking.currency,
              );
              if (rating != null) ref.invalidate(orderDetailProvider(tracking.code));
            },
          ),
        ],
      ),
    );
  }
}

class _DeliveryCodeCard extends StatelessWidget {
  const _DeliveryCodeCard({required this.code});

  final String code;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final primary = theme.colorScheme.primary;
    return FeatureCard(
      title: 'customer.tracking.code_title'.tr(),
      icon: Icons.lock_outline_rounded,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(
            'customer.tracking.code_body'.tr(),
            style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
          ),
          const SizedBox(height: AppSpace.lg),
          Ltr(
            child: FittedBox(
              fit: BoxFit.scaleDown,
              child: Row(
                key: TrackingKeys.code,
                mainAxisSize: MainAxisSize.min,
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                for (final digit in code.split(''))
                  Container(
                    margin: const EdgeInsets.symmetric(horizontal: AppSpace.xs),
                    width: 56,
                    height: 68,
                    alignment: Alignment.center,
                    decoration: BoxDecoration(
                      color: primary.withValues(alpha: 0.08),
                      borderRadius: AppRadius.mdAll,
                      border: Border.all(color: primary.withValues(alpha: 0.4)),
                    ),
                    child: Text(
                      digit,
                      style: theme.textTheme.displaySmall?.copyWith(
                        fontWeight: FontWeight.w700,
                        color: primary,
                        fontFeatures: AppTypography.tabular,
                      ),
                    ),
                  ),
              ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _DriverCard extends StatelessWidget {
  const _DriverCard({required this.driver});

  final DriverInfo driver;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final phone = driver.phone;
    final rating = driver.rating;
    final details = [
      if (driver.vehicle != null) 'customer.tracking.vehicle.${driver.vehicle}'.tr(),
      if (rating != null) '★ ${rating.toStringAsFixed(1)}',
    ].join(' · ');
    return FeatureCard(
      title: 'customer.tracking.driver_title'.tr(),
      icon: Icons.two_wheeler_rounded,
      child: Row(
        children: [
          CircleAvatar(
            radius: 24,
            backgroundColor: theme.colorScheme.primary.withValues(alpha: 0.12),
            child: Icon(Icons.person_rounded, color: theme.colorScheme.primary),
          ),
          const SizedBox(width: AppSpace.md),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  driver.name.isEmpty ? 'customer.tracking.driver'.tr() : driver.name,
                  style: theme.textTheme.titleMedium,
                ),
                if (details.isNotEmpty)
                  Text(
                    details,
                    style: theme.textTheme.bodySmall?.copyWith(color: tokens.textMuted),
                  ),
              ],
            ),
          ),
          if (phone != null)
            Flexible(
              child: AppButton(
                key: TrackingKeys.callDriver,
                label: 'customer.tracking.call'.tr(),
                icon: Icons.call_rounded,
                onPressed: () => unawaited(_call(phone)),
              ),
            ),
        ],
      ),
    );
  }
}

class _BranchCard extends StatelessWidget {
  const _BranchCard({required this.tracking});

  final Tracking tracking;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final phone = tracking.branchPhone;
    return FeatureCard(
      title: tracking.type == OrderType.pickup
          ? 'customer.tracking.pickup_from'.tr()
          : 'customer.tracking.prepared_by'.tr(),
      icon: Icons.storefront_rounded,
      child: Row(
        children: [
          Expanded(child: Text(tracking.branchName, style: theme.textTheme.titleMedium)),
          if (phone != null)
            Flexible(
              child: AppButton(
                key: TrackingKeys.callBranch,
                label: 'customer.tracking.call'.tr(),
                icon: Icons.call_rounded,
                variant: AppButtonVariant.secondary,
                onPressed: () => unawaited(_call(phone)),
              ),
            ),
        ],
      ),
    );
  }
}

Future<void> _call(String phone) async {
  final uri = Uri(scheme: 'tel', path: phone.replaceAll(RegExp(r'[^0-9+]'), ''));
  await launchUrl(uri);
}

class _TimelineCard extends StatelessWidget {
  const _TimelineCard({required this.tracking});

  final Tracking tracking;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final entries = tracking.timeline.reversed.toList();
    return FeatureCard(
      key: TrackingKeys.timeline,
      title: 'customer.tracking.timeline_title'.tr(),
      icon: Icons.timeline_rounded,
      child: Column(
        children: [
          for (final (index, entry) in entries.indexed)
            IntrinsicHeight(
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  SizedBox(
                    width: 24,
                    child: Column(
                      children: [
                        const SizedBox(height: 4),
                        Container(
                          width: 12,
                          height: 12,
                          decoration: BoxDecoration(
                            shape: BoxShape.circle,
                            color: index == 0 ? theme.colorScheme.primary : tokens.border,
                          ),
                        ),
                        if (index < entries.length - 1)
                          Expanded(child: Container(width: 2, color: tokens.border)),
                      ],
                    ),
                  ),
                  const SizedBox(width: AppSpace.sm),
                  Expanded(
                    child: Padding(
                      padding: const EdgeInsets.only(bottom: AppSpace.md),
                      child: Row(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Expanded(
                            child: Text(
                              entry.label,
                              style: index == 0
                                  ? theme.textTheme.titleSmall
                                  : theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
                            ),
                          ),
                          Ltr(
                            child: Text(
                              clockTime(entry.at),
                              style: theme.textTheme.bodySmall?.copyWith(
                                color: tokens.textMuted,
                                fontFeatures: AppTypography.tabular,
                              ),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                ],
              ),
            ),
        ],
      ),
    );
  }
}

class _OrderFacts extends StatelessWidget {
  const _OrderFacts({required this.tracking});

  final Tracking tracking;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: AppSpace.sm),
      child: Row(
        children: [
          Expanded(
            child: Text(
              'customer.tracking.items'.tr(args: ['${tracking.itemsCount}']),
              style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
            ),
          ),
          MoneyText(tracking.total, currency: tracking.currency, style: theme.textTheme.titleMedium),
        ],
      ),
    );
  }
}

/// Animates a map point between two positions.
class _LatLngTween extends Tween<LatLng> {
  _LatLngTween({required LatLng super.begin, required LatLng super.end});

  @override
  LatLng lerp(double t) {
    final a = begin!;
    final b = end!;
    return LatLng(
      a.latitude + (b.latitude - a.latitude) * t,
      a.longitude + (b.longitude - a.longitude) * t,
    );
  }
}

class _TrackingMap extends ConsumerStatefulWidget {
  const _TrackingMap({required this.tracking});

  final Tracking tracking;

  @override
  ConsumerState<_TrackingMap> createState() => _TrackingMapState();
}

class _TrackingMapState extends ConsumerState<_TrackingMap> {
  final _controller = MapController();
  LatLng? _lastDriver;

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  List<LatLng> _points(Tracking t) => [
    LatLng(t.branchLat, t.branchLng),
    if (t.hasDestination) LatLng(t.destLat!, t.destLng!),
    if (t.driver?.hasLocation ?? false) LatLng(t.driver!.lat!, t.driver!.lng!),
  ];

  CameraFit? _fit(List<LatLng> points) => points.toSet().length > 1
      ? CameraFit.coordinates(
          coordinates: points,
          padding: const EdgeInsets.all(56),
          maxZoom: 16,
        )
      : null;

  void _recenter() {
    final fit = _fit(_points(widget.tracking));
    if (fit != null) {
      _controller.fitCamera(fit);
    } else {
      _controller.move(LatLng(widget.tracking.branchLat, widget.tracking.branchLng), 15);
    }
  }

  @override
  Widget build(BuildContext context) {
    final tracking = widget.tracking;
    if (!ref.watch(mapTilesEnabledProvider)) {
      return const MapPlaceholder(key: TrackingKeys.map);
    }
    final tokens = AppTokens.of(context);
    final primary = Theme.of(context).colorScheme.primary;
    final branch = LatLng(tracking.branchLat, tracking.branchLng);
    final destination = tracking.hasDestination
        ? LatLng(tracking.destLat!, tracking.destLng!)
        : null;
    final driver = tracking.driver;
    final driverPoint = (driver?.hasLocation ?? false) ? LatLng(driver!.lat!, driver.lng!) : null;
    final from = _lastDriver ?? driverPoint;
    if (driverPoint != null) _lastDriver = driverPoint;

    return Stack(
      key: TrackingKeys.map,
      children: [
        FlutterMap(
          mapController: _controller,
          options: MapOptions(
            initialCenter: driverPoint ?? destination ?? branch,
            initialZoom: 14,
            initialCameraFit: _fit(_points(tracking)),
            interactionOptions: const InteractionOptions(
              flags: InteractiveFlag.all & ~InteractiveFlag.rotate,
            ),
          ),
          children: [
            appTileLayer(),
            if (destination != null)
              PolylineLayer(
                polylines: [
                  Polyline(
                    points: [if (driverPoint != null) driverPoint else branch, destination],
                    color: primary.withValues(alpha: 0.7),
                    strokeWidth: 4,
                  ),
                ],
              ),
            MarkerLayer(
              markers: [
                Marker(
                  point: branch,
                  width: 40,
                  height: 40,
                  child: MapPin(color: primary, icon: Icons.storefront_rounded, size: 40),
                ),
                if (destination != null)
                  Marker(
                    point: destination,
                    width: 40,
                    height: 40,
                    child: MapPin(color: tokens.info, icon: Icons.home_rounded, size: 40),
                  ),
              ],
            ),
            if (driverPoint != null && from != null)
              TweenAnimationBuilder<LatLng>(
                tween: _LatLngTween(begin: from, end: driverPoint),
                duration: const Duration(milliseconds: 1200),
                curve: Curves.easeInOut,
                builder: (context, point, _) => MarkerLayer(
                  markers: [
                    Marker(
                      point: point,
                      width: 48,
                      height: 48,
                      child: MapPin(
                        color: tokens.success,
                        icon: Icons.two_wheeler_rounded,
                        size: 48,
                      ),
                    ),
                  ],
                ),
              ),
          ],
        ),
        PositionedDirectional(
          end: AppSpace.md,
          bottom: AppSpace.xxl + AppSpace.md,
          child: Material(
            color: tokens.surfaceRaised,
            shape: const CircleBorder(),
            elevation: 3,
            child: IconButton(
              tooltip: 'customer.tracking.recenter'.tr(),
              onPressed: _recenter,
              icon: const Icon(Icons.center_focus_strong_rounded),
            ),
          ),
        ),
        PositionedDirectional(
          start: AppSpace.md,
          top: AppSpace.md,
          child: Material(
            color: tokens.surfaceRaised,
            shape: const CircleBorder(),
            elevation: 3,
            child: IconButton(
              tooltip: 'customer.tracking.back'.tr(),
              onPressed: () => goBackOr(context, AppRoutes.orders),
              icon: const Icon(Icons.arrow_back_rounded),
            ),
          ),
        ),
      ],
    );
  }
}

class _TrackingMissing extends StatelessWidget {
  const _TrackingMissing();

  @override
  Widget build(BuildContext context) {
    return Center(
      child: EmptyState(
        icon: Icons.search_off_rounded,
        title: 'customer.tracking.not_found'.tr(),
        message: 'customer.tracking.not_found_body'.tr(),
        actionLabel: 'customer.store.all_brands'.tr(),
        onAction: () => context.go(AppRoutes.foodCourt),
      ),
    );
  }
}

class _TrackingSkeleton extends StatelessWidget {
  const _TrackingSkeleton();

  @override
  Widget build(BuildContext context) {
    return SkeletonScope(
      child: ListView(
        children: [
          const Skeleton(height: 280, radius: 0),
          const SizedBox(height: AppSpace.lg),
          ContentFrame(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                const Skeleton(height: 200, radius: AppRadius.lg),
                const SizedBox(height: AppSpace.lg),
                for (var i = 0; i < 3; i++) ...[
                  const Skeleton(height: 72, radius: AppRadius.lg),
                  const SizedBox(height: AppSpace.md),
                ],
              ],
            ),
          ),
        ],
      ),
    );
  }
}
