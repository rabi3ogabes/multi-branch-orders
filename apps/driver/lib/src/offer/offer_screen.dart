import 'dart:async';

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/models.dart';
import '../shared/failure_text.dart';
import '../shared/formatters.dart';
import '../shell/app_routes.dart';
import '../trip/address_text.dart';
import '../trip/toast.dart';
import 'offer_alert.dart';
import 'offer_controller.dart';
import 'offer_map.dart';

/// Keys for widget tests.
abstract final class OfferKeys {
  static const accept = ValueKey('offer-accept');
  static const decline = ValueKey('offer-decline');
  static const earnings = ValueKey('offer-earnings');
  static const cash = ValueKey('offer-cash');
}

/// The full-screen offer: what the trip pays, how far, how many orders, any
/// cash to collect, the branch and a mini map, with a countdown ring and two
/// big answers. Rings and vibrates until answered or closed.
class OfferScreen extends ConsumerStatefulWidget {
  const OfferScreen({super.key, required this.offerId});

  final int offerId;

  @override
  ConsumerState<OfferScreen> createState() => _OfferScreenState();
}

class _OfferScreenState extends ConsumerState<OfferScreen> {
  late final OfferAlert _alert;
  bool _left = false;

  @override
  void initState() {
    super.initState();
    _alert = ref.read(offerAlertProvider);
    WidgetsBinding.instance.addPostFrameCallback((_) => unawaited(_ensureOffer()));
  }

  @override
  void dispose() {
    unawaited(_alert.stop());
    super.dispose();
  }

  /// Opened from a notification before the offer was loaded: fetch it, or
  /// leave when it is already gone.
  Future<void> _ensureOffer() async {
    final controller = ref.read(offerControllerProvider.notifier);
    if (ref.read(offerControllerProvider).offer?.id != widget.offerId) {
      await controller.pollNow();
    }
    if (!mounted) return;
    final offer = ref.read(offerControllerProvider).offer;
    if (offer == null) {
      _leave(toast: 'driver.offer.unavailable'.tr());
    } else if (offer.id != widget.offerId) {
      // A newer offer replaced the one this link was for.
      unawaited(GoRouter.of(context).pushReplacement(AppRoutes.offerPath(offer.id)));
    } else {
      unawaited(_alert.start());
    }
  }

  void _onState(OfferState? previous, OfferState next) {
    if (next.offer?.id == widget.offerId && previous?.offer?.id != widget.offerId) {
      unawaited(_alert.start());
    }
    final closure = next.closure;
    if (closure == null || next.closedId != widget.offerId) return;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      ref.read(offerControllerProvider.notifier).acknowledgeClosure();
      _leave(toast: closure.toastKey?.tr(), toTrip: closure == OfferClosure.accepted);
    });
  }

  void _leave({String? toast, bool toTrip = false}) {
    if (_left) return;
    _left = true;
    unawaited(_alert.stop());
    if (toast != null) notifierFor(context)(toast);
    final router = GoRouter.of(context);
    if (toTrip) {
      unawaited(router.pushReplacement(AppRoutes.trip));
    } else if (router.canPop()) {
      router.pop();
    } else {
      router.go(AppRoutes.home);
    }
  }

  Future<void> _accept() async {
    unawaited(_alert.stop());
    final notify = notifierFor(context);
    final result = await ref.read(offerControllerProvider.notifier).accept();
    if (result case OfferAcceptFailed(:final failure)) {
      notify(failureText(failure));
      if (mounted && ref.read(offerControllerProvider).offer?.id == widget.offerId) {
        unawaited(_alert.start());
      }
    }
  }

  Future<void> _decline() async {
    unawaited(_alert.stop());
    await ref.read(offerControllerProvider.notifier).decline();
  }

  @override
  Widget build(BuildContext context) {
    ref.listen<OfferState>(offerControllerProvider, _onState);
    final state = ref.watch(offerControllerProvider);
    final offer = state.offer;

    return PopScope(
      // Answer explicitly: a stray back gesture must not lose the offer.
      canPop: false,
      child: Scaffold(
        body: SafeArea(
          child: AnimatedSwitcher(
            duration: AppMotion.base,
            switchInCurve: AppMotion.standard,
            switchOutCurve: AppMotion.exit,
            child: offer != null && offer.id == widget.offerId
                ? _OfferBody(
                    key: ValueKey(offer.id),
                    offer: offer,
                    state: state,
                    clock: ref.read(offerClockProvider),
                    onExpired: ref.read(offerControllerProvider.notifier).expireIfDue,
                    onAccept: () => unawaited(_accept()),
                    onDecline: () => unawaited(_decline()),
                  )
                : const Center(child: CircularProgressIndicator()),
          ),
        ),
      ),
    );
  }
}

class _OfferBody extends StatelessWidget {
  const _OfferBody({
    super.key,
    required this.offer,
    required this.state,
    required this.clock,
    required this.onExpired,
    required this.onAccept,
    required this.onDecline,
  });

  final Offer offer;
  final OfferState state;
  final DateTime Function() clock;
  final VoidCallback onExpired;
  final VoidCallback onAccept;
  final VoidCallback onDecline;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final brand = brandColor(offer.branch.brandColor);
    final locale = Localizations.localeOf(context).languageCode;
    final total = Duration(seconds: offer.timeoutS);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Expanded(
          child: SingleChildScrollView(
            padding: const EdgeInsets.fromLTRB(AppSpace.xl, AppSpace.lg, AppSpace.xl, AppSpace.lg),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          StatusChip(
                            label: 'driver.offer.title'.tr(),
                            tone: StatusTone.brand,
                            live: true,
                            large: true,
                          ),
                          const SizedBox(height: AppSpace.lg),
                          Text(
                            'driver.offer.you_earn'.tr(),
                            style: theme.textTheme.titleMedium?.copyWith(color: tokens.textMuted),
                          ),
                          const SizedBox(height: AppSpace.xs),
                          FittedBox(
                            fit: BoxFit.scaleDown,
                            alignment: AlignmentDirectional.centerStart,
                            child: Text(
                              formatMoney(offer.earnings, offer.currency, locale: locale),
                              key: OfferKeys.earnings,
                              style: theme.textTheme.displayLarge?.copyWith(
                                fontFeatures: AppTypography.tabular,
                              ),
                            ),
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(width: AppSpace.lg),
                    CountdownRing(
                      total: total,
                      startedAt: offer.expiresAt.subtract(total),
                      clock: clock,
                      onCompleted: onExpired,
                      size: 88,
                      strokeWidth: 7,
                    ),
                  ],
                ),
                const SizedBox(height: AppSpace.xl),
                _BranchRow(branch: offer.branch, brand: brand),
                const SizedBox(height: AppSpace.lg),
                _Stats(offer: offer),
                if (offer.cashToCollect > 0) ...[
                  const SizedBox(height: AppSpace.lg),
                  _CashBanner(
                    key: OfferKeys.cash,
                    text: 'driver.offer.cash_to_collect'.tr(
                      args: [formatMoney(offer.cashToCollect, offer.currency, locale: locale)],
                    ),
                  ),
                ],
                const SizedBox(height: AppSpace.lg),
                OfferMiniMap(offer: offer, brand: brand),
                if (offer.stops.isNotEmpty) ...[
                  const SizedBox(height: AppSpace.lg),
                  Text('driver.offer.drop_offs'.tr(), style: theme.textTheme.titleSmall),
                  const SizedBox(height: AppSpace.sm),
                  Wrap(
                    spacing: AppSpace.sm,
                    runSpacing: AppSpace.sm,
                    children: [
                      for (final stop in offer.stops)
                        StatusChip(
                          label:
                              '${stop.sequence} · '
                              '${zoneText(stop.area) ?? 'driver.offer.area_unknown'.tr()}',
                          icon: Icons.place_rounded,
                        ),
                    ],
                  ),
                ],
              ],
            ),
          ),
        ),
        DecoratedBox(
          decoration: BoxDecoration(
            color: theme.colorScheme.surface,
            border: Border(top: BorderSide(color: tokens.border.withValues(alpha: 0.6))),
          ),
          child: Padding(
            padding: const EdgeInsets.fromLTRB(AppSpace.xl, AppSpace.lg, AppSpace.xl, AppSpace.lg),
            child: Row(
              children: [
                Expanded(
                  child: AppButton(
                    key: OfferKeys.decline,
                    label: 'driver.offer.decline'.tr(),
                    variant: AppButtonVariant.secondary,
                    size: AppButtonSize.kitchen,
                    expand: true,
                    isLoading: state.isDeclining,
                    onPressed: state.isBusy ? null : onDecline,
                  ),
                ),
                const SizedBox(width: AppSpace.md),
                Expanded(
                  flex: 2,
                  child: AppButton(
                    key: OfferKeys.accept,
                    label: 'driver.offer.accept'.tr(),
                    icon: Icons.check_rounded,
                    size: AppButtonSize.kitchen,
                    expand: true,
                    isLoading: state.isAccepting,
                    onPressed: state.isBusy ? null : onAccept,
                  ),
                ),
              ],
            ),
          ),
        ),
      ],
    );
  }
}

class _BranchRow extends StatelessWidget {
  const _BranchRow({required this.branch, required this.brand});

  final TripBranch branch;
  final Color brand;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    return Row(
      children: [
        Container(
          width: 48,
          height: 48,
          decoration: BoxDecoration(color: brand, borderRadius: AppRadius.mdAll),
          child: Icon(Icons.storefront_rounded, color: AppTheme.onColor(brand)),
        ),
        const SizedBox(width: AppSpace.md),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(branch.brand, style: theme.textTheme.titleLarge),
              Text(
                branch.address == null ? branch.name : '${branch.name} · ${branch.address}',
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
              ),
            ],
          ),
        ),
      ],
    );
  }
}

class _Stats extends StatelessWidget {
  const _Stats({required this.offer});

  final Offer offer;

  @override
  Widget build(BuildContext context) {
    final tiles = [
      _StatTile(
        icon: Icons.directions_bike_rounded,
        label: 'driver.offer.to_branch'.tr(),
        value: 'driver.common.minutes'.tr(args: ['${offer.etaToBranchMin}']),
      ),
      _StatTile(
        icon: Icons.route_rounded,
        label: 'driver.offer.trip_distance'.tr(),
        value: 'driver.common.km'.tr(args: [formatKm(offer.pickupToDropKm)]),
      ),
      _StatTile(
        icon: Icons.shopping_bag_rounded,
        label: 'driver.offer.orders'.tr(),
        value: '${offer.ordersCount}',
      ),
      _StatTile(
        icon: Icons.timeline_rounded,
        label: 'driver.offer.total_distance'.tr(),
        value: 'driver.common.km'.tr(args: [formatKm(offer.totalKm)]),
      ),
    ];
    return LayoutBuilder(
      builder: (context, constraints) {
        final columns = constraints.maxWidth >= 520 ? 4 : 2;
        final width = (constraints.maxWidth - AppSpace.sm * (columns - 1)) / columns;
        return Wrap(
          spacing: AppSpace.sm,
          runSpacing: AppSpace.sm,
          children: [for (final tile in tiles) SizedBox(width: width, child: tile)],
        );
      },
    );
  }
}

class _StatTile extends StatelessWidget {
  const _StatTile({required this.icon, required this.label, required this.value});

  final IconData icon;
  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    return Semantics(
      label: '$label: $value',
      excludeSemantics: true,
      child: Container(
        padding: const EdgeInsets.all(AppSpace.md),
        decoration: BoxDecoration(
          color: tokens.surfaceRaised,
          borderRadius: AppRadius.mdAll,
          border: Border.all(color: tokens.border.withValues(alpha: 0.6)),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Icon(icon, size: 16, color: tokens.textMuted),
                const SizedBox(width: AppSpace.xs),
                Expanded(
                  child: Text(
                    label,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: theme.textTheme.labelMedium?.copyWith(color: tokens.textMuted),
                  ),
                ),
              ],
            ),
            const SizedBox(height: AppSpace.xs),
            Text(
              value,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: theme.textTheme.headlineSmall?.copyWith(fontFeatures: AppTypography.tabular),
            ),
          ],
        ),
      ),
    );
  }
}

class _CashBanner extends StatelessWidget {
  const _CashBanner({super.key, required this.text});

  final String text;

  @override
  Widget build(BuildContext context) {
    final tokens = AppTokens.of(context);
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: AppSpace.lg, vertical: AppSpace.md),
      decoration: BoxDecoration(color: tokens.warningSoft, borderRadius: AppRadius.mdAll),
      child: Row(
        children: [
          Icon(Icons.payments_rounded, color: tokens.warning),
          const SizedBox(width: AppSpace.md),
          Expanded(
            child: Text(
              text,
              style: Theme.of(
                context,
              ).textTheme.titleMedium?.copyWith(color: tokens.warning),
            ),
          ),
        ],
      ),
    );
  }
}
