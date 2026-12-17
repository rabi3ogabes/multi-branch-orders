import 'dart:async';

import 'package:core/core.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/data_providers.dart';
import '../data/models.dart';
import '../shared/failure_text.dart';

/// Stable keys for tests.
abstract final class RatingKeys {
  static const submit = ValueKey('rating.submit');
  static ValueKey<String> foodStar(int n) => ValueKey('rating.food.$n');
  static ValueKey<String> deliveryStar(int n) => ValueKey('rating.delivery.$n');
}

/// Asks how the order was (C7). [withDelivery] adds the delivery stars, for
/// delivery orders that had a driver. Returns the saved rating, or null when
/// dismissed.
Future<OrderRating?> showRatingSheet(
  BuildContext context, {
  required String code,
  required bool withDelivery,
  String? brandName,
}) {
  return showAppSheet<OrderRating>(
    context,
    title: 'customer.rating.title'.tr(),
    builder: (_) => RatingForm(code: code, withDelivery: withDelivery, brandName: brandName),
  );
}

/// The rating form. Pops with the saved [OrderRating].
class RatingForm extends ConsumerStatefulWidget {
  const RatingForm({super.key, required this.code, required this.withDelivery, this.brandName});

  final String code;
  final bool withDelivery;
  final String? brandName;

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
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final error = _error;
    return SingleChildScrollView(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        mainAxisSize: MainAxisSize.min,
        children: [
          if (widget.brandName != null)
            Text(
              'customer.rating.subtitle'.tr(args: [widget.brandName!]),
              style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
            ),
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
          Text('customer.rating.tags_title'.tr(), style: theme.textTheme.titleSmall),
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
            decoration: InputDecoration(
              labelText: 'customer.rating.comment'.tr(),
              border: const OutlineInputBorder(borderRadius: AppRadius.mdAll),
            ),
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
    final tokens = AppTokens.of(context);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(label, style: theme.textTheme.titleSmall),
        const SizedBox(height: AppSpace.xs),
        Wrap(
          children: [
            for (var n = 1; n <= 5; n++)
              IconButton(
                key: keyFor(n),
                tooltip: 'customer.rating.stars'.tr(args: ['$n']),
                iconSize: 34,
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
                    color: n <= value ? tokens.warning : tokens.textMuted,
                  ),
                ),
              ),
          ],
        ),
      ],
    );
  }
}
