import 'dart:async';

import 'package:core/core.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/data_providers.dart';
import '../data/models.dart';
import '../shared/failure_text.dart';
import '../shared/formatters.dart';
import '../shared/ltr.dart';
import '../shared/url_opener.dart';
import '../storefront/feature_kit.dart';
import 'orders_providers.dart';

/// Stable keys for tests.
abstract final class RatingKeys {
  static const submit = ValueKey('rating.submit');
  static ValueKey<String> foodStar(int n) => ValueKey('rating.food.$n');
  static ValueKey<String> deliveryStar(int n) => ValueKey('rating.delivery.$n');
  static const thanks = ValueKey('rating.thanks');
  static const apology = ValueKey('rating.apology');
  static const review = ValueKey('rating.review');
  static const coupon = ValueKey('rating.coupon');
  static const copyCoupon = ValueKey('rating.coupon.copy');
  static const done = ValueKey('rating.done');
}

/// Orders whose rating sheet already opened by itself this run (a
/// `?rate=1` link), so it opens once.
final autoRatingPromptsProvider = Provider<Set<String>>((ref) => <String>{});

/// Asks how the order was (C7). [withDelivery] adds the delivery stars, for
/// delivery orders that had a driver. Returns the saved rating, or null when
/// dismissed.
///
/// When the server follows up (a Google review invite after a great
/// rating, an apology coupon after a poor one), the sheet shows it before
/// closing.
Future<OrderRating?> showRatingSheet(
  BuildContext context, {
  required String code,
  required bool withDelivery,
  String? brandName,
  String currency = 'SAR',
}) {
  return showAppSheet<OrderRating>(
    context,
    builder: (_) => RatingForm(
      code: code,
      withDelivery: withDelivery,
      brandName: brandName,
      currency: currency,
    ),
  );
}

/// The rating form, then the server's follow-up if any. Pops with the saved
/// [OrderRating].
class RatingForm extends ConsumerStatefulWidget {
  const RatingForm({
    super.key,
    required this.code,
    required this.withDelivery,
    this.brandName,
    this.currency = 'SAR',
  });

  final String code;
  final bool withDelivery;
  final String? brandName;

  /// For a fixed-amount apology coupon.
  final String currency;

  @override
  ConsumerState<RatingForm> createState() => _RatingFormState();
}

class _RatingFormState extends ConsumerState<RatingForm> {
  final _comment = TextEditingController();
  int _food = 0;
  int _delivery = 0;
  final Set<String> _tags = {};
  bool _saving = false;
  String? _error;

  /// Set once saved, when the server asked for a follow-up.
  OrderRating? _saved;

  @override
  void dispose() {
    _comment.dispose();
    super.dispose();
  }

  bool get _ready => _food > 0 && (!widget.withDelivery || _delivery > 0);

  Future<void> _submit() async {
    if (!_ready || _saving) return;
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      final rating = await ref
          .read(customerApiProvider)
          .rate(
            widget.code,
            foodStars: _food,
            deliveryStars: widget.withDelivery ? _delivery : null,
            tags: _tags.toList(),
            comment: _comment.text,
          );
      if (!mounted) return;
      unawaited(AppHaptics.success());
      if (rating.hasFollowUp) {
        // The sheet stays open; the order behind it shows the rating now,
        // even if the customer swipes the sheet away.
        ref.invalidate(orderDetailProvider(widget.code));
        setState(() {
          _saving = false;
          _saved = rating;
        });
        return;
      }
      Navigator.of(context).pop(rating);
    } on AppFailure catch (failure) {
      if (!mounted) return;
      setState(() {
        _saving = false;
        _error = failure is ConflictFailure
            ? 'customer.rating.already'.tr()
            : failureText(failure);
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final saved = _saved;
    return AnimatedSwitcher(
      duration: AppMotion.base,
      switchInCurve: AppMotion.standard,
      switchOutCurve: AppMotion.exit,
      child: saved == null
          ? KeyedSubtree(key: const ValueKey('rating.form'), child: _form(context))
          : RatingFollowUp(
              rating: saved,
              currency: widget.currency,
              onDone: () => Navigator.of(context).pop(saved),
            ),
    );
  }

  Widget _form(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final error = _error;
    return SingleChildScrollView(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        mainAxisSize: MainAxisSize.min,
        children: [
          Text(
            'customer.rating.title'.tr(),
            style: theme.textTheme.headlineSmall?.copyWith(
              fontWeight: FontWeight.w800,
              letterSpacing: -0.5,
            ),
          ),
          if (widget.brandName != null) ...[
            const SizedBox(height: AppSpace.xs),
            Text(
              'customer.rating.subtitle'.tr(args: [widget.brandName!]),
              style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
            ),
          ],
          const SizedBox(height: AppSpace.lg),
          _StarsField(
            label: 'customer.rating.food'.tr(),
            value: _food,
            keyFor: RatingKeys.foodStar,
            onChanged: (v) => setState(() => _food = v),
          ),
          if (widget.withDelivery) ...[
            const SizedBox(height: AppSpace.lg),
            _StarsField(
              label: 'customer.rating.delivery'.tr(),
              value: _delivery,
              keyFor: RatingKeys.deliveryStar,
              onChanged: (v) => setState(() => _delivery = v),
            ),
          ],
          const SizedBox(height: AppSpace.xl),
          Text(
            'customer.rating.tags_title'.tr(),
            style: theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700),
          ),
          const SizedBox(height: AppSpace.sm),
          Wrap(
            spacing: AppSpace.sm,
            runSpacing: AppSpace.sm,
            children: [
              for (final tag in OrderRating.knownTags)
                if (widget.withDelivery || !_deliveryOnlyTags.contains(tag))
                  FilterChip(
                    label: Text('customer.rating.tag.$tag'.tr()),
                    selected: _tags.contains(tag),
                    onSelected: (on) => setState(() => on ? _tags.add(tag) : _tags.remove(tag)),
                  ),
            ],
          ),
          const SizedBox(height: AppSpace.lg),
          TextField(
            controller: _comment,
            maxLength: 500,
            minLines: 2,
            maxLines: 4,
            textInputAction: TextInputAction.newline,
            decoration: InputDecoration(labelText: 'customer.rating.comment'.tr()),
          ),
          if (error != null) ...[
            const SizedBox(height: AppSpace.sm),
            Text(error, style: theme.textTheme.bodyMedium?.copyWith(color: tokens.danger)),
          ],
          const SizedBox(height: AppSpace.lg),
          AppButton(
            key: RatingKeys.submit,
            label: 'customer.rating.submit'.tr(),
            icon: Icons.send_rounded,
            size: AppButtonSize.large,
            expand: true,
            isLoading: _saving,
            onPressed: _ready ? _submit : null,
          ),
        ],
      ),
    );
  }
}

const _deliveryOnlyTags = {'fast', 'friendly', 'late'};

/// What follows a saved rating: a warm thank-you with an invitation to
/// review on Google ([OrderRating.reviewUrl]), or an apology with a coupon
/// to come back ([OrderRating.apologyCoupon]).
class RatingFollowUp extends ConsumerWidget {
  const RatingFollowUp({
    super.key,
    required this.rating,
    required this.onDone,
    this.currency = 'SAR',
  });

  final OrderRating rating;
  final VoidCallback onDone;
  final String currency;

  Future<void> _review(BuildContext context, WidgetRef ref, String url) async {
    final messenger = ScaffoldMessenger.of(context);
    final open = ref.read(urlOpenerProvider);
    unawaited(AppHaptics.tap());
    var opened = false;
    try {
      opened = await open(Uri.parse(url));
    } on Object catch (error) {
      debugPrint('Rating: could not open the review page: $error');
    }
    if (opened) {
      if (context.mounted) onDone();
      return;
    }
    messenger
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text('customer.rating.open_failed'.tr())));
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final coupon = rating.apologyCoupon;
    final reviewUrl = rating.reviewUrl;
    final apology = coupon != null;
    final accent = apology ? theme.colorScheme.primary : tokens.warning;

    return SingleChildScrollView(
      key: apology ? RatingKeys.apology : RatingKeys.thanks,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        mainAxisSize: MainAxisSize.min,
        children: [
          const SizedBox(height: AppSpace.sm),
          Center(
            child: _Medallion(
              icon: apology ? Icons.favorite_rounded : Icons.star_rounded,
              color: accent,
            ),
          ),
          const SizedBox(height: AppSpace.lg),
          Text(
            apology ? 'customer.rating.apology_title'.tr() : 'customer.rating.thanks_title'.tr(),
            textAlign: TextAlign.center,
            style: theme.textTheme.headlineSmall,
          ),
          const SizedBox(height: AppSpace.sm),
          Text(
            apology ? 'customer.rating.apology_body'.tr() : 'customer.rating.thanks_body'.tr(),
            textAlign: TextAlign.center,
            style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
          ),
          if (coupon != null) ...[
            const SizedBox(height: AppSpace.xl),
            ApologyCouponCard(coupon: coupon, currency: currency),
          ],
          const SizedBox(height: AppSpace.xl),
          if (reviewUrl != null) ...[
            AppButton(
              key: RatingKeys.review,
              label: 'customer.rating.review'.tr(),
              icon: Icons.rate_review_rounded,
              size: AppButtonSize.large,
              expand: true,
              onPressed: () => unawaited(_review(context, ref, reviewUrl)),
            ),
            const SizedBox(height: AppSpace.sm),
          ],
          AppButton(
            key: RatingKeys.done,
            label: reviewUrl != null ? 'customer.rating.later'.tr() : 'customer.rating.done'.tr(),
            variant: reviewUrl != null ? AppButtonVariant.ghost : AppButtonVariant.primary,
            size: AppButtonSize.large,
            expand: true,
            onPressed: onDone,
          ),
        ],
      ),
    );
  }
}

/// A soft disc with [icon] that springs in.
class _Medallion extends StatelessWidget {
  const _Medallion({required this.icon, required this.color});

  final IconData icon;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return TweenAnimationBuilder<double>(
      tween: Tween(begin: 0.6, end: 1),
      duration: AppMotion.emphasis,
      curve: AppMotion.spring,
      builder: (context, scale, child) => Transform.scale(scale: scale, child: child),
      child: DecoratedBox(
        decoration: BoxDecoration(
          shape: BoxShape.circle,
          gradient: RadialGradient(
            colors: [color.withValues(alpha: 0.22), color.withValues(alpha: 0.08)],
          ),
          border: Border.all(color: color.withValues(alpha: 0.3)),
        ),
        child: SizedBox.square(
          dimension: 84,
          child: Icon(icon, size: 42, color: color),
        ),
      ),
    );
  }
}

/// The apology coupon: what it gives, its code with a copy button, and
/// until when it is valid.
class ApologyCouponCard extends StatefulWidget {
  const ApologyCouponCard({super.key, required this.coupon, this.currency = 'SAR'});

  final RewardCoupon coupon;
  final String currency;

  @override
  State<ApologyCouponCard> createState() => _ApologyCouponCardState();
}

class _ApologyCouponCardState extends State<ApologyCouponCard> {
  bool _copied = false;

  Future<void> _copy() async {
    final messenger = ScaffoldMessenger.of(context);
    try {
      await Clipboard.setData(ClipboardData(text: widget.coupon.code));
    } on Object catch (error) {
      debugPrint('Rating: could not copy the code: $error');
      return;
    }
    unawaited(AppHaptics.success());
    if (!mounted) return;
    setState(() => _copied = true);
    messenger
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text('customer.rating.code_copied'.tr())));
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final primary = theme.colorScheme.primary;
    final coupon = widget.coupon;
    final expires = coupon.expiresAt;

    return Material(
      key: RatingKeys.coupon,
      color: primary.withValues(alpha: 0.07),
      shape: RoundedRectangleBorder(
        borderRadius: FreshStyle.cardRadius,
        side: BorderSide(color: primary.withValues(alpha: 0.18)),
      ),
      clipBehavior: Clip.antiAlias,
      child: Padding(
        padding: const EdgeInsets.all(AppSpace.lg),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              children: [
                Icon(Icons.local_offer_rounded, size: 20, color: primary),
                const SizedBox(width: AppSpace.sm),
                Expanded(
                  child: Text(
                    couponValueText(context, coupon, widget.currency),
                    style: theme.textTheme.titleMedium,
                  ),
                ),
              ],
            ),
            const SizedBox(height: AppSpace.md),
            Row(
              children: [
                Expanded(
                  child: Ltr(
                    child: SelectableText(
                      coupon.code,
                      style: theme.textTheme.headlineSmall?.copyWith(
                        letterSpacing: 3,
                        fontWeight: FontWeight.w700,
                        color: primary,
                        fontFeatures: AppTypography.tabular,
                      ),
                    ),
                  ),
                ),
                const SizedBox(width: AppSpace.sm),
                IconButton.filledTonal(
                  key: RatingKeys.copyCoupon,
                  tooltip: 'customer.rating.copy_code'.tr(),
                  onPressed: () => unawaited(_copy()),
                  icon: AnimatedSwitcher(
                    duration: AppMotion.fast,
                    child: Icon(
                      _copied ? Icons.check_rounded : Icons.copy_rounded,
                      key: ValueKey(_copied),
                    ),
                  ),
                ),
              ],
            ),
            if (expires != null) ...[
              const SizedBox(height: AppSpace.sm),
              Text(
                'customer.rating.valid_until'.tr(args: [shortDate(expires)]),
                style: theme.textTheme.bodySmall?.copyWith(color: tokens.textMuted),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

/// What [coupon] gives, e.g. "20% off your next order" or "Free delivery
/// on your next order".
String couponValueText(BuildContext context, RewardCoupon coupon, String currency) =>
    switch (coupon.type) {
      CouponType.percent => 'customer.coupon.percent'.tr(args: ['${coupon.value}']),
      CouponType.fixed => 'customer.coupon.fixed'.tr(
        args: [moneyLabel(context, coupon.value, currency)],
      ),
      CouponType.freeDelivery => 'customer.coupon.free_delivery'.tr(),
      CouponType.bogo => 'customer.coupon.bogo'.tr(),
      CouponType.other => 'customer.coupon.other'.tr(),
    };

class _StarsField extends StatelessWidget {
  const _StarsField({
    required this.label,
    required this.value,
    required this.keyFor,
    required this.onChanged,
  });

  final String label;
  final int value;
  final ValueKey<String> Function(int) keyFor;
  final ValueChanged<int> onChanged;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    return DecoratedBox(
      decoration: BoxDecoration(color: fresh.tileHi, borderRadius: FreshStyle.cardRadius),
      child: Padding(
        padding: const EdgeInsetsDirectional.fromSTEB(AppSpace.lg, AppSpace.md, AppSpace.sm, AppSpace.sm),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(label, style: theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700)),
            const SizedBox(height: AppSpace.xxs),
            Wrap(
              children: [
                for (var n = 1; n <= 5; n++)
                  IconButton(
                    key: keyFor(n),
                    tooltip: 'customer.rating.stars'.tr(args: ['$n']),
                    iconSize: 36,
                    constraints: const BoxConstraints(minWidth: 48, minHeight: 48),
                    onPressed: () {
                      unawaited(AppHaptics.tap());
                      onChanged(n);
                    },
                    icon: AnimatedSwitcher(
                      duration: AppMotion.fast,
                      transitionBuilder: (child, animation) =>
                          ScaleTransition(scale: animation, child: child),
                      child: Icon(
                        n <= value ? Icons.star_rounded : Icons.star_outline_rounded,
                        key: ValueKey(n <= value),
                        color: n <= value ? fresh.star : fresh.sub.withValues(alpha: 0.6),
                      ),
                    ),
                  ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}
