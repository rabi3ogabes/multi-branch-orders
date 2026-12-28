import 'dart:async';

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import '../accept/accept_sheet.dart';
import '../accept/kitchen_button.dart';
import '../accept/order_actions.dart';
import '../accept/order_flows.dart';
import '../accept/prep_time.dart';
import '../board/board_controller.dart';
import '../board/board_order_card.dart';
import '../board/board_ticker.dart';
import '../board/order_summary.dart';
import '../board/order_timing.dart';
import '../data/models.dart';
import 'alarm_providers.dart';

/// Shows the new-order takeover above [child] while an order rings, and a
/// slim "muted" strip while the sound is paused.
///
/// Safe to nest: only the outermost [AlarmOverlay] draws, so it can wrap the
/// whole shell and the board at the same time.
class AlarmOverlay extends ConsumerWidget {
  const AlarmOverlay({super.key, required this.child, this.clock = DateTime.now});

  final Widget child;

  /// Injected so tests control time.
  final DateTime Function() clock;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    if (context.getInheritedWidgetOfExactType<_AlarmScope>() != null) return child;
    final alarm = ref.watch(alarmStateProvider);
    final featured = alarm.featured;
    final showTakeover = featured != null && !alarm.isMuted;

    return _AlarmScope(
      child: Stack(
        fit: StackFit.expand,
        children: [
          child,
          if (featured != null && alarm.isMuted)
            PositionedDirectional(
              top: AppSpace.sm,
              start: AppSpace.lg,
              end: AppSpace.lg,
              child: SafeArea(bottom: false, child: _MutedStrip(alarm: alarm)),
            ),
          AnimatedSwitcher(
            duration: AppMotion.base,
            switchInCurve: AppMotion.standard,
            switchOutCurve: AppMotion.exit,
            transitionBuilder: (child, animation) => FadeTransition(
              opacity: animation,
              child: ScaleTransition(
                scale: Tween<double>(begin: 0.98, end: 1).animate(animation),
                child: child,
              ),
            ),
            child: showTakeover
                // Its own clock: the board's one is below this overlay.
                ? BoardTicker(
                    key: const ValueKey('alarm-takeover'),
                    clock: clock,
                    child: AlarmTakeover(alarm: alarm),
                  )
                : const SizedBox.shrink(key: ValueKey('alarm-idle')),
          ),
        ],
      ),
    );
  }
}

class _AlarmScope extends InheritedWidget {
  const _AlarmScope({required super.child});

  @override
  bool updateShouldNotify(_AlarmScope oldWidget) => false;
}

/// The full-screen new-order card: the oldest ringing order large, huge
/// Accept (prep prefilled) and Reject, mute, and the other waiting orders.
///
/// Each order has its own accept: a slow reply for one never holds up the
/// next. A card takes taps only once it has been on screen for [settleTime],
/// so a second tap on the last order never answers the next one.
class AlarmTakeover extends ConsumerStatefulWidget {
  const AlarmTakeover({super.key, required this.alarm});

  static const Duration settleTime = Duration(milliseconds: 500);

  final AlarmSnapshot alarm;

  @override
  ConsumerState<AlarmTakeover> createState() => _AlarmTakeoverState();
}

class _AlarmTakeoverState extends ConsumerState<AlarmTakeover>
    with SingleTickerProviderStateMixin {
  late final AnimationController _pulse = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 1100),
  );

  String? _prepFor;
  int _prep = kDefaultPrepMinutes;

  /// Orders whose accept is on its way, by code.
  final Set<String> _accepting = {};

  /// Runs while the card has just changed: taps don't count yet.
  Timer? _settling;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (MediaQuery.disableAnimationsOf(context)) {
      _pulse
        ..stop()
        ..value = 1;
    } else if (!_pulse.isAnimating) {
      unawaited(_pulse.repeat(reverse: true));
    }
  }

  @override
  void dispose() {
    _settling?.cancel();
    _pulse.dispose();
    super.dispose();
  }

  bool get _settled => !(_settling?.isActive ?? false);

  void _show(Order order) {
    _prepFor = order.code;
    _prep = initialPrepMinutes(order);
    _settling?.cancel();
    _settling = Timer(AlarmTakeover.settleTime, () {});
  }

  Future<void> _accept(Order order) async {
    if (!_settled) return;
    final notify = notifierFor(context);
    setState(() => _accepting.add(order.code));
    await ref.read(orderActionsProvider).accept(order, _prep, notify: notify);
    if (mounted) setState(() => _accepting.remove(order.code));
  }

  void _reject(Order order) {
    if (_settled) unawaited(startReject(context, ref, order));
  }

  @override
  Widget build(BuildContext context) {
    final alarm = widget.alarm;
    final order = alarm.featured;
    if (order == null) return const SizedBox.shrink();
    if (_prepFor != order.code) _show(order);
    final accepting = _accepting.contains(order.code);

    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final scheme = theme.colorScheme;
    final level = alarm.levelOf(order.code);
    final glow = switch (level) {
      0 => scheme.primary,
      1 => tokens.warning,
      _ => tokens.danger,
    };
    final wide = MediaQuery.sizeOf(context).width >= 720;
    final firstName = customerFirstName(order);

    final card = AnimatedBuilder(
      animation: _pulse,
      builder: (context, child) {
        final t = Curves.easeInOut.transform(_pulse.value);
        return DecoratedBox(
          decoration: BoxDecoration(
            color: tokens.surfaceRaised,
            borderRadius: AppRadius.xlAll,
            border: Border.all(color: glow.withValues(alpha: 0.55 + 0.45 * t), width: 3),
            boxShadow: [
              BoxShadow(
                color: glow.withValues(alpha: 0.18 + 0.22 * t),
                blurRadius: 24 + 24 * t,
                spreadRadius: 2 * t,
              ),
              ...AppShadows.lg,
            ],
          ),
          child: child,
        );
      },
      child: Padding(
        padding: EdgeInsetsDirectional.all(wide ? AppSpace.xxl : AppSpace.xl),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              children: [
                _BellBadge(pulse: _pulse, color: glow),
                const SizedBox(width: AppSpace.md),
                Expanded(
                  child: Text(
                    'restaurant.alarm.title'.tr(),
                    style: theme.textTheme.headlineSmall?.copyWith(color: glow),
                  ),
                ),
                _MuteButton(onPressed: () => ref.read(alarmControllerProvider).mute()),
              ],
            ),
            if (level >= 1) ...[
              const SizedBox(height: AppSpace.md),
              _EscalationBanner(level: level),
            ],
            const SizedBox(height: AppSpace.lg),
            Row(
              crossAxisAlignment: CrossAxisAlignment.end,
              children: [
                Expanded(
                  child: Text(
                    order.code,
                    maxLines: 1,
                    overflow: TextOverflow.fade,
                    softWrap: false,
                    style: (wide ? theme.textTheme.displayLarge : theme.textTheme.displayMedium)
                        ?.copyWith(
                          fontWeight: FontWeight.w800,
                          letterSpacing: 1,
                          fontFeatures: AppTypography.tabular,
                        ),
                  ),
                ),
                const SizedBox(width: AppSpace.md),
                MoneyText(
                  order.money.total,
                  currency: order.money.currency,
                  style: theme.textTheme.headlineMedium,
                ),
              ],
            ),
            const SizedBox(height: AppSpace.sm),
            Wrap(
              spacing: AppSpace.lg,
              runSpacing: AppSpace.xs,
              children: [
                _Fact(icon: typeIcon(order.type), text: typeLabelKey(order.type).tr()),
                _Fact(icon: channelIcon(order.channel), text: channelLabelKey(order.channel).tr()),
                if (firstName != null) _Fact(icon: Icons.person_rounded, text: firstName),
                _WaitingTime(order: order),
              ],
            ),
            const SizedBox(height: AppSpace.lg),
            _ItemsList(order: order),
            if (order.notes case final note?) ...[
              const SizedBox(height: AppSpace.md),
              OrderNoteBanner(note: note, large: true),
            ],
            const SizedBox(height: AppSpace.xl),
            PrepTimePicker(
              minutes: _prep,
              predicted: order.timing.predictedPrepMin,
              compact: !wide,
              onChanged: (value) => setState(() => _prep = value),
            ),
            const SizedBox(height: AppSpace.xl),
            Row(
              children: [
                Expanded(
                  flex: 2,
                  child: KitchenButton(
                    label: 'restaurant.accept.reject'.tr(),
                    icon: Icons.close_rounded,
                    tone: KitchenButtonTone.dangerOutline,
                    height: 80,
                    onPressed: accepting ? null : () => _reject(order),
                  ),
                ),
                const SizedBox(width: AppSpace.md),
                Expanded(
                  flex: 3,
                  child: KitchenButton(
                    label: 'restaurant.accept.confirm'.tr(args: ['$_prep']),
                    icon: Icons.check_rounded,
                    tone: KitchenButtonTone.success,
                    height: 80,
                    isLoading: accepting,
                    onPressed: () => unawaited(_accept(order)),
                  ),
                ),
              ],
            ),
            if (alarm.othersWaiting > 0) ...[
              const SizedBox(height: AppSpace.md),
              _OthersWaiting(
                count: alarm.othersWaiting,
                onNext: () => ref.read(alarmControllerProvider).focusNext(),
              ),
            ],
          ],
        ),
      ),
    );

    return Material(
      color: Colors.black.withValues(alpha: 0.72),
      child: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            padding: EdgeInsetsDirectional.all(wide ? AppSpace.xl : AppSpace.md),
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 760),
              child: Semantics(
                liveRegion: true,
                label: 'restaurant.alarm.semantics'.tr(args: [order.code]),
                child: card,
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class _BellBadge extends StatelessWidget {
  const _BellBadge({required this.pulse, required this.color});

  final Animation<double> pulse;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return AnimatedBuilder(
      animation: pulse,
      builder: (context, child) {
        final t = Curves.easeOut.transform(pulse.value);
        return Container(
          width: 56,
          height: 56,
          decoration: BoxDecoration(
            shape: BoxShape.circle,
            color: color.withValues(alpha: 0.14 + 0.14 * t),
          ),
          child: Transform.rotate(angle: (t - 0.5) * 0.25, child: child),
        );
      },
      child: Icon(Icons.notifications_active_rounded, size: 30, color: color),
    );
  }
}

class _MuteButton extends StatelessWidget {
  const _MuteButton({required this.onPressed});

  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) {
    final tokens = AppTokens.of(context);
    final theme = Theme.of(context);
    return SizedBox(
      height: 56,
      child: TextButton.icon(
        onPressed: () {
          unawaited(AppHaptics.tap());
          onPressed();
        },
        icon: const Icon(Icons.volume_off_rounded),
        label: Text('restaurant.alarm.mute'.tr()),
        style: TextButton.styleFrom(
          foregroundColor: theme.colorScheme.onSurface,
          backgroundColor: tokens.surfaceSunken,
          padding: const EdgeInsets.symmetric(horizontal: AppSpace.lg),
          shape: const RoundedRectangleBorder(borderRadius: AppRadius.pillAll),
          textStyle: theme.textTheme.labelLarge,
        ),
      ),
    );
  }
}

class _EscalationBanner extends StatelessWidget {
  const _EscalationBanner({required this.level});

  final int level;

  @override
  Widget build(BuildContext context) {
    final tokens = AppTokens.of(context);
    final theme = Theme.of(context);
    final manager = level >= 2;
    final (Color fg, Color bg) = manager
        ? (tokens.onDanger, tokens.danger)
        : (tokens.warning, tokens.warningSoft);
    return Container(
      padding: const EdgeInsetsDirectional.fromSTEB(
        AppSpace.md,
        AppSpace.sm + AppSpace.xxs,
        AppSpace.md,
        AppSpace.sm + AppSpace.xxs,
      ),
      decoration: BoxDecoration(color: bg, borderRadius: AppRadius.mdAll),
      child: Row(
        children: [
          Icon(
            manager ? Icons.campaign_rounded : Icons.hourglass_bottom_rounded,
            color: fg,
          ),
          const SizedBox(width: AppSpace.sm),
          Expanded(
            child: Text(
              manager
                  ? 'restaurant.alarm.manager_alerted'.tr()
                  : 'restaurant.alarm.waiting_long'.tr(),
              style: theme.textTheme.titleSmall?.copyWith(color: fg),
            ),
          ),
        ],
      ),
    );
  }
}

class _Fact extends StatelessWidget {
  const _Fact({required this.icon, required this.text});

  final IconData icon;
  final String text;

  @override
  Widget build(BuildContext context) {
    final tokens = AppTokens.of(context);
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Icon(icon, size: 22, color: tokens.textMuted),
        const SizedBox(width: AppSpace.xs),
        Text(text, style: Theme.of(context).textTheme.titleMedium),
      ],
    );
  }
}

/// How long the customer has been waiting, counted every second.
///
/// The only part of the card that changes each second, and a semantics node
/// of its own: the card is a live region, so a screen reader would otherwise
/// read the whole order out again on every tick.
class _WaitingTime extends ConsumerWidget {
  const _WaitingTime({required this.order});

  final Order order;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    // The same correction as on the board card, for tablets whose clock drifts.
    final skew = ref.watch(
      boardControllerProvider.select((board) => board.entryFor(order.code)?.skew),
    );
    final waited = elapsedSincePlaced(
      order,
      BoardTicker.nowOf(context),
      skew: skew ?? Duration.zero,
    );
    return Semantics(
      container: true,
      child: _Fact(
        icon: Icons.timer_outlined,
        text: 'restaurant.alarm.waiting_for'.tr(args: [OrderCard.formatElapsed(waited)]),
      ),
    );
  }
}

class _ItemsList extends StatelessWidget {
  const _ItemsList({required this.order});

  static const int _maxLines = 8;

  final Order order;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final items = order.items;
    final shown = items.length > _maxLines ? items.take(_maxLines - 1).toList() : items;
    final hidden = items.length - shown.length;
    return Container(
      padding: const EdgeInsetsDirectional.all(AppSpace.md),
      decoration: BoxDecoration(color: tokens.surfaceSunken, borderRadius: AppRadius.mdAll),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          for (final item in shown)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: AppSpace.xxs),
              child: Text(itemLine(item), style: theme.textTheme.titleMedium),
            ),
          if (hidden > 0)
            Text(
              'restaurant.alarm.more_items'.tr(args: ['$hidden']),
              style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
            ),
        ],
      ),
    );
  }
}

class _OthersWaiting extends StatelessWidget {
  const _OthersWaiting({required this.count, required this.onNext});

  final int count;
  final VoidCallback onNext;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    return Material(
      color: tokens.warningSoft,
      borderRadius: AppRadius.mdAll,
      child: InkWell(
        borderRadius: AppRadius.mdAll,
        onTap: () {
          unawaited(AppHaptics.tap());
          onNext();
        },
        child: ConstrainedBox(
          constraints: const BoxConstraints(minHeight: 56),
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: AppSpace.lg),
            child: Row(
              children: [
                Icon(Icons.layers_rounded, color: tokens.warning),
                const SizedBox(width: AppSpace.sm),
                Expanded(
                  child: Text(
                    'restaurant.alarm.others_waiting'.tr(args: ['$count']),
                    style: theme.textTheme.titleSmall?.copyWith(color: tokens.warning),
                  ),
                ),
                Text(
                  'restaurant.alarm.next'.tr(),
                  style: theme.textTheme.labelLarge?.copyWith(color: tokens.warning),
                ),
                const SizedBox(width: AppSpace.xs),
                Icon(Icons.arrow_forward_rounded, color: tokens.warning, size: 20),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// Shown while the sound is paused: how many wait, when it rings again, and
/// a way back to the takeover.
class _MutedStrip extends ConsumerStatefulWidget {
  const _MutedStrip({required this.alarm});

  final AlarmSnapshot alarm;

  @override
  ConsumerState<_MutedStrip> createState() => _MutedStripState();
}

class _MutedStripState extends ConsumerState<_MutedStrip> {
  Timer? _timer;

  @override
  void initState() {
    super.initState();
    _timer = Timer.periodic(const Duration(seconds: 1), (_) {
      if (mounted) setState(() {});
    });
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final until = widget.alarm.mutedUntil;
    final seconds = until == null
        ? 0
        : (until.difference(DateTime.now()).inMilliseconds / 1000).ceil().clamp(0, 999);
    final count = widget.alarm.ringing.length;

    return Material(
      color: tokens.warning,
      borderRadius: AppRadius.lgAll,
      elevation: 6,
      child: InkWell(
        borderRadius: AppRadius.lgAll,
        onTap: () => ref.read(alarmControllerProvider).unmute(),
        child: ConstrainedBox(
          constraints: const BoxConstraints(minHeight: AppTouch.kitchen),
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: AppSpace.lg),
            child: Row(
              children: [
                Icon(Icons.notifications_paused_rounded, color: tokens.onWarning),
                const SizedBox(width: AppSpace.md),
                Expanded(
                  child: Text(
                    'restaurant.alarm.muted'.tr(args: ['$count', '$seconds']),
                    style: theme.textTheme.titleMedium?.copyWith(color: tokens.onWarning),
                  ),
                ),
                Text(
                  'restaurant.alarm.open'.tr(),
                  style: theme.textTheme.labelLarge?.copyWith(
                    color: tokens.onWarning,
                    fontWeight: FontWeight.w800,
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
