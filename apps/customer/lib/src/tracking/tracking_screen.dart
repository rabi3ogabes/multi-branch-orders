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
import '../drive_thru/check_in_card.dart';
import '../orders/orders_providers.dart';
import '../orders/rating_sheet.dart';
import '../push/web_push.dart';
import '../session/session_controller.dart';
import '../shared/brand_theme.dart';
import '../shared/failure_text.dart';
import '../shared/formatters.dart';
import '../shared/ltr.dart';
import '../shared/map_tiles.dart';
import '../shared/soft_section.dart';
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
  static const headline = ValueKey('tracking.headline');
  static const help = ValueKey('tracking.help');
  static const courier = ValueKey('tracking.courier');
  static const progress = ValueKey('tracking.progress');
  static const enjoy = ValueKey('tracking.enjoy');
  static ValueKey<String> stage(int index) => ValueKey('tracking.stage.$index');
  static ValueKey<String> stageDone(int index) => ValueKey('tracking.stage.$index.done');
}

/// The three stages the page draws: 0 preparing, 1 on the way (ready, for
/// pickup), 2 delivered (collected). -1 for failed or unknown statuses.
int trackingStage(String status, OrderType type) {
  final step = trackingStepIndex(status, type);
  if (step < 0) return -1;
  if (step >= 4) return 2;
  if (step == 3) return 1;
  return 0;
}

/// The two-line headline for [status]: "Your order is" / "on the way".
/// Unknown statuses fall back to the server's [statusLabel]. A drive-thru
/// order that is ready says it in one line ("Ready, drive up"): the lead
/// comes back empty.
(String, String) trackingHeadline(String status, OrderType type, String statusLabel) {
  if (type == OrderType.driveThru && status == 'ready') {
    return ('', 'customer.drive_thru.ready_headline'.tr());
  }
  final pickup = type.isCollected;
  final state = switch (status) {
    'placed' || 'pending_acceptance' => 'received',
    'accepted' => 'accepted',
    'preparing' => 'preparing',
    'ready' => pickup ? 'ready' : 'packed',
    'driver_assigned' || 'driver_at_branch' => 'packed',
    'picked_up' || 'on_the_way' => 'on_the_way',
    'arrived' => 'arrived',
    'delivered' => pickup ? 'collected' : 'delivered',
    _ when failedStatuses.contains(status) => 'failed',
    _ => null,
  };
  final lead = switch (state) {
    'arrived' => 'lead_driver',
    'delivered' || 'collected' || 'failed' => 'lead_past',
    _ => 'lead',
  };
  return (
    'customer.tracking.headline.$lead'.tr(),
    state == null ? statusLabel : 'customer.tracking.headline.$state'.tr(),
  );
}

/// `/t/:code?k=token`: public live tracking. Works for anyone with the
/// link (no sign-in): a big status headline with the ETA, a map with the
/// branch, the destination and the moving driver, the courier with a call
/// button, three-step progress, the delivery code shown big, the status
/// timeline, and share.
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
                  child: SoftCard(padding: EdgeInsets.zero, child: map),
                ),
                const SizedBox(width: AppSpace.xl),
                Expanded(
                  flex: 5,
                  child: RefreshIndicator(
                    onRefresh: refresh,
                    child: ListView(
                      padding: const EdgeInsets.only(bottom: AppSpace.xl),
                      children: [_TrackingPanel(tracking: tracking, trackingKey: trackingKey)],
                    ),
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
          padding: const EdgeInsets.only(top: AppSpace.sm, bottom: AppSpace.xxxl),
          children: [
            ContentFrame(
              child: _TrackingPanel(
                tracking: tracking,
                trackingKey: trackingKey,
                map: SoftCard(
                  padding: EdgeInsets.zero,
                  child: SizedBox(height: 240, child: map),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _TrackingPanel extends ConsumerWidget {
  const _TrackingPanel({required this.tracking, required this.trackingKey, this.map});

  final Tracking tracking;
  final TrackingKey trackingKey;

  /// The map, on phones, under the headline. Wide screens draw it beside.
  final Widget? map;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final signedIn = ref.watch(sessionControllerProvider.select((s) => s.signedIn));
    final pushFor = ref.watch(pushOfferProvider);
    final driver = tracking.driver;
    final delivery = tracking.type == OrderType.delivery;
    final failed = failedStatuses.contains(tracking.status);
    final map = this.map;
    const gap = SizedBox(height: AppSpace.lg);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _Header(tracking: tracking, trackingKey: trackingKey),
        const SizedBox(height: AppSpace.lg),
        _Headline(tracking: tracking),
        if (map != null) ...[const SizedBox(height: AppSpace.xl), map],
        // Drive-thru: the car and the two check-ins, first thing under the
        // status. The card spaces itself and stays empty until it can act.
        if (tracking.type == OrderType.driveThru && signedIn && !tracking.isFinal && !failed)
          DriveThruCheckInCard(
            code: tracking.code,
            arrived: tracking.customerArrived,
            tracking: trackingKey,
          ),
        if (driver != null && !tracking.isFinal) ...[gap, _CourierCard(driver: driver)],
        if (!delivery || driver == null) ...[gap, _BranchCard(tracking: tracking)],
        if (!failed) ...[
          gap,
          SoftCard(
            padding: const EdgeInsets.fromLTRB(AppSpace.lg, AppSpace.xl, AppSpace.lg, AppSpace.lg),
            child: TrackingProgress(
              key: TrackingKeys.progress,
              stage: trackingStage(tracking.status, tracking.type),
              labels: _stageLabels(tracking.type),
            ),
          ),
        ],
        if (tracking.deliveryCode != null && delivery) ...[
          gap,
          _DeliveryCodeCard(code: tracking.deliveryCode!),
        ],
        if (tracking.isDelivered) ...[gap, _EnjoyCard(brandName: tracking.brandName)],
        if (tracking.isDelivered && signedIn) _RatePrompt(tracking: tracking),
        if (pushFor == tracking.code) ...[gap, _PushOfferCard(code: tracking.code)],
        gap,
        _TimelineCard(tracking: tracking),
        gap,
        _OrderFacts(tracking: tracking),
      ],
    );
  }

  static List<String> _stageLabels(OrderType type) => [
    'customer.tracking.step.preparing'.tr(),
    if (type == OrderType.delivery) ...[
      'customer.tracking.step.on_the_way'.tr(),
      'customer.tracking.step.delivered'.tr(),
    ] else ...[
      if (type == OrderType.driveThru)
        'customer.drive_thru.step_ready'.tr()
      else
        'customer.tracking.step.ready'.tr(),
      'customer.tracking.stage_collected'.tr(),
    ],
  ];
}

/// Back on one side; share and help (a call to the restaurant) on the other.
class _Header extends StatelessWidget {
  const _Header({required this.tracking, required this.trackingKey});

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
    final phone = tracking.branchPhone;
    return Row(
      children: [
        RoundIconButton(
          icon: Icons.arrow_back_rounded,
          tooltip: 'customer.tracking.back'.tr(),
          onTap: () => goBackOr(context, AppRoutes.orders),
        ),
        const Spacer(),
        RoundIconButton(
          key: TrackingKeys.share,
          icon: Icons.ios_share_rounded,
          iconSize: 20,
          tooltip: 'customer.common.share'.tr(),
          onTap: () => unawaited(_share(context)),
        ),
        if (phone != null) ...[
          const SizedBox(width: AppSpace.sm),
          _HelpPill(onTap: () => unawaited(_call(phone))),
        ],
      ],
    );
  }
}

/// "Help": rings the restaurant.
class _HelpPill extends StatelessWidget {
  const _HelpPill({required this.onTap});

  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final hint = 'customer.tracking.help_hint'.tr();
    return Tooltip(
      message: hint,
      excludeFromSemantics: true,
      child: Pressable(
        key: TrackingKeys.help,
        onTap: onTap,
        scale: 0.94,
        semanticLabel: hint,
        child: ExcludeSemantics(
          child: Container(
            height: 44,
            padding: const EdgeInsetsDirectional.only(start: AppSpace.md, end: AppSpace.lg),
            decoration: BoxDecoration(
              color: fresh.card,
              borderRadius: FreshStyle.pill,
              boxShadow: fresh.cardShadow,
            ),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                Icon(Icons.support_agent_rounded, size: 20, color: fresh.ink),
                const SizedBox(width: AppSpace.sm),
                Text(
                  'customer.tracking.help'.tr(),
                  style: theme.textTheme.titleSmall?.copyWith(
                    color: fresh.ink,
                    fontWeight: FontWeight.w600,
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// "Your order is / on the way", then "Arriving in 12 min" (or what the
/// final status means).
class _Headline extends StatelessWidget {
  const _Headline({required this.tracking});

  final Tracking tracking;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final primary = theme.colorScheme.primary;
    final still = MediaQuery.disableAnimationsOf(context);
    final failed = failedStatuses.contains(tracking.status);
    final promised = tracking.promisedAt;
    final (lead, main) = trackingHeadline(tracking.status, tracking.type, tracking.statusLabel);
    final big = theme.textTheme.displaySmall?.copyWith(
      fontWeight: FontWeight.w800,
      letterSpacing: -1.2,
      height: 1.08,
      color: fresh.ink,
    );
    final line = theme.textTheme.bodyLarge?.copyWith(color: fresh.sub);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Semantics(
          key: TrackingKeys.headline,
          header: true,
          liveRegion: true,
          label: lead.isEmpty ? main : '$lead $main',
          child: ExcludeSemantics(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                if (lead.isNotEmpty) Text(lead, style: big),
                AnimatedSwitcher(
                  duration: still ? Duration.zero : AppMotion.slow,
                  switchInCurve: AppMotion.standard,
                  switchOutCurve: AppMotion.exit,
                  transitionBuilder: (child, animation) => FadeTransition(
                    opacity: animation,
                    child: SlideTransition(
                      position: Tween(
                        begin: const Offset(0, 0.25),
                        end: Offset.zero,
                      ).animate(animation),
                      child: child,
                    ),
                  ),
                  layoutBuilder: (current, previous) => Stack(
                    alignment: AlignmentDirectional.topStart,
                    children: [...previous, ?current],
                  ),
                  child: Text(
                    main,
                    key: ValueKey(main),
                    style: big?.copyWith(color: failed ? fresh.ink : primary),
                  ),
                ),
              ],
            ),
          ),
        ),
        const SizedBox(height: AppSpace.md),
        if (!tracking.isFinal && promised != null)
          Wrap(
            crossAxisAlignment: WrapCrossAlignment.center,
            spacing: AppSpace.xs,
            runSpacing: AppSpace.xxs,
            children: [
              Text(
                tracking.type == OrderType.delivery
                    ? 'customer.tracking.arriving_in'.tr()
                    : 'customer.tracking.ready_in'.tr(),
                style: line,
              ),
              EtaText(
                key: TrackingKeys.eta,
                at: promised,
                minutesLabel: (m) => 'customer.common.minutes'.tr(args: ['$m']),
                dueLabel: 'customer.tracking.any_moment'.tr(),
                style: line?.copyWith(color: primary, fontWeight: FontWeight.w800),
              ),
              Text(
                '·  ${'customer.tracking.promised'.tr(args: [clockTime(promised)])}',
                style: theme.textTheme.bodyMedium?.copyWith(color: fresh.sub),
              ),
            ],
          )
        else
          Text(
            failed
                ? 'customer.tracking.failed_body'.tr()
                : (tracking.isDelivered
                      ? (tracking.type == OrderType.driveThru
                            ? 'customer.drive_thru.collected'.tr()
                            : 'customer.tracking.delivered_body'.tr())
                      : 'customer.tracking.waiting_body'.tr()),
            style: line,
          ),
      ],
    );
  }
}

/// Preparing, on the way, delivered: dots joined by a line that fills as
/// the order moves. Reached stages carry a check; the current one pulses
/// gently (still when the system asks for less motion).
class TrackingProgress extends StatefulWidget {
  const TrackingProgress({super.key, required this.stage, required this.labels});

  /// From [trackingStage]: 0, 1 or 2 (2 means done).
  final int stage;

  /// One per stage.
  final List<String> labels;

  @override
  State<TrackingProgress> createState() => _TrackingProgressState();
}

class _TrackingProgressState extends State<TrackingProgress> with SingleTickerProviderStateMixin {
  late final AnimationController _pulse = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 1300),
  );
  bool _still = false;

  bool get _done => widget.stage >= widget.labels.length - 1;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _still = MediaQuery.maybeDisableAnimationsOf(context) ?? false;
    _syncPulse();
  }

  @override
  void didUpdateWidget(TrackingProgress oldWidget) {
    super.didUpdateWidget(oldWidget);
    _syncPulse();
  }

  void _syncPulse() {
    final live = !_still && !_done && widget.stage >= 0;
    if (live && !_pulse.isAnimating) {
      unawaited(_pulse.repeat(reverse: true));
    } else if (!live) {
      _pulse
        ..stop()
        ..value = 0;
    }
  }

  @override
  void dispose() {
    _pulse.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final labels = widget.labels;
    final stage = widget.stage;
    final last = labels.length - 1;

    String stateOf(int i) {
      if (i < stage || (i == stage && _done)) return 'customer.tracking.stage_done'.tr();
      if (i == stage) return 'customer.tracking.stage_now'.tr();
      return 'customer.tracking.stage_next'.tr();
    }

    double fillOf(int segment) {
      if (stage > segment) return 1;
      if (stage == segment && !_done) return 0.5;
      return 0;
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Row(
          children: [
            for (var i = 0; i <= last; i++) ...[
              if (i > 0) Expanded(child: _Line(fill: fillOf(i - 1), still: _still)),
              _Dot(
                key: TrackingKeys.stage(i),
                index: i,
                reached: i < stage || (i == stage && _done),
                current: i == stage && !_done,
                pulse: _pulse,
              ),
            ],
          ],
        ),
        const SizedBox(height: AppSpace.sm),
        Row(
          children: [
            for (var i = 0; i <= last; i++)
              Expanded(
                child: Semantics(
                  label: '${labels[i]}: ${stateOf(i)}',
                  child: ExcludeSemantics(
                    child: Text(
                      labels[i],
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      textAlign: i == 0
                          ? TextAlign.start
                          : (i == last ? TextAlign.end : TextAlign.center),
                      style: theme.textTheme.labelLarge?.copyWith(
                        color: i <= stage ? fresh.ink : fresh.sub,
                        fontWeight: i == stage ? FontWeight.w700 : FontWeight.w500,
                      ),
                    ),
                  ),
                ),
              ),
          ],
        ),
      ],
    );
  }
}

class _Dot extends StatelessWidget {
  const _Dot({
    super.key,
    required this.index,
    required this.reached,
    required this.current,
    required this.pulse,
  });

  final int index;
  final bool reached;
  final bool current;
  final Animation<double> pulse;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final fresh = FreshStyle.of(context);
    final on = reached || current;
    final dot = AnimatedContainer(
      duration: MediaQuery.disableAnimationsOf(context) ? Duration.zero : AppMotion.slow,
      curve: AppMotion.standard,
      width: 30,
      height: 30,
      alignment: Alignment.center,
      decoration: BoxDecoration(
        color: on ? scheme.primary : fresh.tile,
        shape: BoxShape.circle,
        border: Border.all(color: fresh.card, width: 2),
        boxShadow: on
            ? [
                BoxShadow(
                  color: scheme.primary.withValues(alpha: 0.3),
                  blurRadius: 8,
                  offset: const Offset(0, 2),
                ),
              ]
            : null,
      ),
      child: reached
          ? Icon(
              Icons.check_rounded,
              key: TrackingKeys.stageDone(index),
              size: 17,
              color: scheme.onPrimary,
            )
          : Container(
              width: 8,
              height: 8,
              decoration: BoxDecoration(
                color: current ? scheme.onPrimary : fresh.sub.withValues(alpha: 0.5),
                shape: BoxShape.circle,
              ),
            ),
    );
    if (!current) return dot;
    return Stack(
      clipBehavior: Clip.none,
      alignment: Alignment.center,
      children: [
        AnimatedBuilder(
          animation: pulse,
          builder: (context, child) => Transform.scale(
            scale: 1 + 0.5 * pulse.value,
            child: Opacity(opacity: 0.35 * (1 - pulse.value), child: child),
          ),
          child: Container(
            width: 30,
            height: 30,
            decoration: BoxDecoration(color: scheme.primary, shape: BoxShape.circle),
          ),
        ),
        dot,
      ],
    );
  }
}

/// The line between two dots, filled to [fill] in the brand colour.
class _Line extends StatelessWidget {
  const _Line({required this.fill, required this.still});

  final double fill;
  final bool still;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final fresh = FreshStyle.of(context);
    return Container(
      height: 4,
      margin: const EdgeInsets.symmetric(horizontal: AppSpace.xs),
      decoration: BoxDecoration(color: fresh.tile, borderRadius: FreshStyle.pill),
      child: TweenAnimationBuilder<double>(
        tween: Tween(end: fill),
        duration: still ? Duration.zero : const Duration(milliseconds: 700),
        curve: AppMotion.standard,
        builder: (context, value, _) => FractionallySizedBox(
          alignment: AlignmentDirectional.centerStart,
          widthFactor: value,
          child: DecoratedBox(
            decoration: BoxDecoration(
              borderRadius: FreshStyle.pill,
              gradient: LinearGradient(
                colors: [scheme.primary, Color.lerp(scheme.primary, scheme.secondary, 0.35)!],
              ),
            ),
          ),
        ),
      ),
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
    final fresh = FreshStyle.of(context);
    return SoftSection(
      key: TrackingKeys.pushOffer,
      title: 'customer.push.title'.tr(),
      icon: Icons.notifications_active_outlined,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(
            'customer.push.message'.tr(),
            style: theme.textTheme.bodyMedium?.copyWith(color: fresh.sub),
          ),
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
    final fresh = FreshStyle.of(context);
    return Padding(
      padding: const EdgeInsets.only(top: AppSpace.lg),
      child: SoftSection(
        key: TrackingKeys.rate,
        title: 'customer.tracking.rate_title'.tr(),
        icon: Icons.star_rounded,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text(
              'customer.tracking.rate_body'.tr(args: [tracking.brandName]),
              style: theme.textTheme.bodyMedium?.copyWith(color: fresh.sub),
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
      ),
    );
  }
}

/// "Enjoy your meal!": the warm close of a delivered order.
class _EnjoyCard extends StatelessWidget {
  const _EnjoyCard({required this.brandName});

  final String brandName;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final gold = theme.colorScheme.secondary;
    return SoftCard(
      key: TrackingKeys.enjoy,
      child: Row(
        children: [
          SoftIconDisc(
            icon: Icons.celebration_rounded,
            size: 52,
            color: Color.lerp(gold, Colors.black, 0.25),
            background: gold.withValues(alpha: 0.18),
          ),
          const SizedBox(width: AppSpace.md),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  'customer.tracking.delivered_body'.tr(),
                  style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800),
                ),
                const SizedBox(height: AppSpace.xxs),
                Text(
                  'customer.tracking.enjoy_body'.tr(args: [brandName]),
                  style: theme.textTheme.bodySmall?.copyWith(color: fresh.sub),
                ),
              ],
            ),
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
    final fresh = FreshStyle.of(context);
    final primary = theme.colorScheme.primary;
    return SoftSection(
      title: 'customer.tracking.code_title'.tr(),
      subtitle: 'customer.tracking.code_body'.tr(),
      icon: Icons.lock_outline_rounded,
      child: Ltr(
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
                    color: fresh.tileHi,
                    borderRadius: FreshStyle.thumbRadius,
                    border: Border.all(color: primary.withValues(alpha: 0.18)),
                  ),
                  child: Text(
                    digit,
                    style: theme.textTheme.displaySmall?.copyWith(
                      fontWeight: FontWeight.w800,
                      color: primary,
                      fontFeatures: AppTypography.tabular,
                    ),
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }
}

/// The courier: a round avatar, the name, the rating and vehicle, and a
/// round call button when the phone number is known.
class _CourierCard extends StatelessWidget {
  const _CourierCard({required this.driver});

  final DriverInfo driver;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final fresh = FreshStyle.of(context);
    final phone = driver.phone;
    final rating = driver.rating;
    final name = driver.name.trim().isEmpty ? 'customer.tracking.driver'.tr() : driver.name.trim();
    final vehicle = driver.vehicle;
    return SoftCard(
      key: TrackingKeys.courier,
      child: Row(
        children: [
          _Avatar(initial: driver.name.trim().isEmpty ? null : name.characters.first),
          const SizedBox(width: AppSpace.md),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  'customer.tracking.driver_title'.tr(),
                  style: theme.textTheme.labelMedium?.copyWith(color: fresh.sub),
                ),
                Text(
                  name,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700),
                ),
                if (rating != null || vehicle != null)
                  RatingLine(
                    rating: rating?.toStringAsFixed(1),
                    details: [if (vehicle != null) 'customer.tracking.vehicle.$vehicle'.tr()],
                    style: theme.textTheme.bodySmall?.copyWith(color: fresh.sub),
                  ),
              ],
            ),
          ),
          if (phone != null) ...[
            const SizedBox(width: AppSpace.sm),
            RoundIconButton(
              key: TrackingKeys.callDriver,
              icon: Icons.call_rounded,
              tooltip: 'customer.tracking.call'.tr(),
              fill: scheme.primary.withValues(alpha: 0.1),
              color: scheme.primary,
              onTap: () => unawaited(_call(phone)),
            ),
          ],
        ],
      ),
    );
  }
}

/// A round avatar on a brand gradient: the first letter of the name, or a
/// person.
class _Avatar extends StatelessWidget {
  const _Avatar({this.initial});

  final String? initial;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final onColor = AppTheme.onColor(scheme.primary);
    final initial = this.initial;
    return Container(
      width: 56,
      height: 56,
      alignment: Alignment.center,
      decoration: BoxDecoration(
        shape: BoxShape.circle,
        gradient: LinearGradient(
          begin: AlignmentDirectional.topStart,
          end: AlignmentDirectional.bottomEnd,
          colors: [
            Color.lerp(scheme.primary, Colors.white, 0.12)!,
            Color.lerp(scheme.primary, Colors.black, 0.25)!,
          ],
        ),
        border: Border.all(color: scheme.secondary, width: 2),
      ),
      child: initial == null
          ? Icon(Icons.person_rounded, color: onColor, size: 28)
          : Text(
              initial.toUpperCase(),
              style: theme.textTheme.titleLarge?.copyWith(
                color: onColor,
                fontWeight: FontWeight.w800,
              ),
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
    final scheme = theme.colorScheme;
    final fresh = FreshStyle.of(context);
    final phone = tracking.branchPhone;
    return SoftCard(
      child: Row(
        children: [
          BrandMark(
            name: tracking.brandName,
            logoUrl: tracking.brandLogoUrl,
            color: scheme.primary,
            size: 52,
          ),
          const SizedBox(width: AppSpace.md),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  switch (tracking.type) {
                    OrderType.pickup => 'customer.tracking.pickup_from'.tr(),
                    OrderType.driveThru => 'customer.drive_thru.branch_title'.tr(),
                    OrderType.delivery => 'customer.tracking.prepared_by'.tr(),
                  },
                  style: theme.textTheme.labelMedium?.copyWith(color: fresh.sub),
                ),
                Text(
                  tracking.branchName,
                  style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700),
                ),
              ],
            ),
          ),
          if (phone != null) ...[
            const SizedBox(width: AppSpace.sm),
            RoundIconButton(
              key: TrackingKeys.callBranch,
              icon: Icons.call_rounded,
              tooltip: 'customer.tracking.call'.tr(),
              fill: scheme.primary.withValues(alpha: 0.1),
              color: scheme.primary,
              onTap: () => unawaited(_call(phone)),
            ),
          ],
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
    final fresh = FreshStyle.of(context);
    final entries = tracking.timeline.reversed.toList();
    return SoftSection(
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
                            color: index == 0 ? theme.colorScheme.primary : fresh.tile,
                            border: index == 0
                                ? null
                                : Border.all(color: fresh.sub.withValues(alpha: 0.35)),
                          ),
                        ),
                        if (index < entries.length - 1)
                          Expanded(child: Container(width: 2, color: fresh.line)),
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
                                  ? theme.textTheme.titleSmall?.copyWith(
                                      fontWeight: FontWeight.w700,
                                    )
                                  : theme.textTheme.bodyMedium?.copyWith(color: fresh.sub),
                            ),
                          ),
                          Ltr(
                            child: Text(
                              clockTime(entry.at),
                              style: theme.textTheme.bodySmall?.copyWith(
                                color: fresh.sub,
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

/// The brand, the order code, the item count and the total.
class _OrderFacts extends StatelessWidget {
  const _OrderFacts({required this.tracking});

  final Tracking tracking;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    return SoftCard(
      child: Row(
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
                Text(
                  tracking.brandName,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700),
                ),
                Wrap(
                  spacing: AppSpace.sm,
                  children: [
                    Ltr(
                      child: Text(
                        '#${tracking.code}',
                        style: theme.textTheme.bodySmall?.copyWith(
                          color: fresh.sub,
                          fontFeatures: AppTypography.tabular,
                        ),
                      ),
                    ),
                    Text(
                      'customer.tracking.items'.tr(args: ['${tracking.itemsCount}']),
                      style: theme.textTheme.bodySmall?.copyWith(color: fresh.sub),
                    ),
                  ],
                ),
              ],
            ),
          ),
          const SizedBox(width: AppSpace.sm),
          MoneyText(
            tracking.total,
            currency: tracking.currency,
            style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800),
          ),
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
    final fresh = FreshStyle.of(context);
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
                    color: primary.withValues(alpha: 0.75),
                    strokeWidth: 5,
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
          bottom: AppSpace.md,
          child: RoundIconButton(
            icon: Icons.center_focus_strong_rounded,
            tooltip: 'customer.tracking.recenter'.tr(),
            fill: fresh.card,
            shadow: true,
            onTap: _recenter,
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
        padding: const EdgeInsets.symmetric(vertical: AppSpace.sm),
        children: [
          ContentFrame(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                const Row(
                  children: [
                    Skeleton.circle(size: 44),
                    Spacer(),
                    Skeleton(width: 96, height: 44, radius: AppRadius.pill),
                  ],
                ),
                const SizedBox(height: AppSpace.xl),
                const Skeleton.line(width: 200, height: 34),
                const SizedBox(height: AppSpace.sm),
                const Skeleton.line(width: 160, height: 34),
                const SizedBox(height: AppSpace.lg),
                const Skeleton.line(width: 180),
                const SizedBox(height: AppSpace.xl),
                const Skeleton(height: 240, radius: 20),
                const SizedBox(height: AppSpace.lg),
                for (var i = 0; i < 2; i++) ...[
                  const Skeleton(height: 88, radius: 20),
                  const SizedBox(height: AppSpace.lg),
                ],
              ],
            ),
          ),
        ],
      ),
    );
  }
}
