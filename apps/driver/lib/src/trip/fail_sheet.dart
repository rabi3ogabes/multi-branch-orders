import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/models.dart';

/// What the fail sheet collected.
@immutable
class FailInput {
  const FailInput(this.reason, {this.note});

  final FailReason reason;
  final String? note;
}

/// Translation key of a fail reason.
String failReasonKey(FailReason reason) => switch (reason) {
  FailReason.customerUnreachable => 'driver.fail.reason.customer_unreachable',
  FailReason.wrongAddress => 'driver.fail.reason.wrong_address',
  FailReason.refused => 'driver.fail.reason.refused',
  FailReason.other => 'driver.fail.reason.other',
};

IconData _reasonIcon(FailReason reason) => switch (reason) {
  FailReason.customerUnreachable => Icons.phone_disabled_rounded,
  FailReason.wrongAddress => Icons.wrong_location_rounded,
  FailReason.refused => Icons.do_not_disturb_on_rounded,
  FailReason.other => Icons.more_horiz_rounded,
};

/// Keys for widget tests.
abstract final class FailSheetKeys {
  static const note = ValueKey('fail-note');
  static const confirm = ValueKey('fail-confirm');

  static ValueKey<String> reason(FailReason reason) => ValueKey('fail-${reason.wire}');
}

/// "Problem": the delivery can't be completed. A reason is required, and a
/// note is required for "Other".
Future<FailInput?> showFailSheet(BuildContext context, {required String orderCode}) =>
    showAppSheet<FailInput>(
      context,
      title: 'driver.fail.title'.tr(args: [orderCode]),
      builder: (_) => const FailSheet(),
    );

class FailSheet extends StatefulWidget {
  const FailSheet({super.key});

  @override
  State<FailSheet> createState() => _FailSheetState();
}

class _FailSheetState extends State<FailSheet> {
  final TextEditingController _note = TextEditingController();
  FailReason? _reason;

  @override
  void initState() {
    super.initState();
    _note.addListener(_changed);
  }

  @override
  void dispose() {
    _note.dispose();
    super.dispose();
  }

  void _changed() => setState(() {});

  String? get _noteText {
    final text = _note.text.trim();
    return text.isEmpty ? null : text;
  }

  bool get _canConfirm =>
      _reason != null && (_reason != FailReason.other || _noteText != null);

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);

    return SingleChildScrollView(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(
            'driver.fail.hint'.tr(),
            style: theme.textTheme.bodyLarge?.copyWith(color: tokens.textMuted),
          ),
          const SizedBox(height: AppSpace.lg),
          for (final reason in FailReason.values) ...[
            _ReasonTile(
              key: FailSheetKeys.reason(reason),
              label: failReasonKey(reason).tr(),
              icon: _reasonIcon(reason),
              selected: _reason == reason,
              onTap: () => setState(() => _reason = reason),
            ),
            const SizedBox(height: AppSpace.sm),
          ],
          const SizedBox(height: AppSpace.sm),
          TextField(
            key: FailSheetKeys.note,
            controller: _note,
            minLines: 2,
            maxLines: 4,
            maxLength: 300,
            textCapitalization: TextCapitalization.sentences,
            decoration: InputDecoration(
              labelText: _reason == FailReason.other
                  ? 'driver.fail.note_required'.tr()
                  : 'driver.fail.note'.tr(),
              border: const OutlineInputBorder(borderRadius: AppRadius.lgAll),
            ),
          ),
          const SizedBox(height: AppSpace.lg),
          AppButton(
            key: FailSheetKeys.confirm,
            label: 'driver.fail.confirm'.tr(),
            icon: Icons.report_rounded,
            variant: AppButtonVariant.destructive,
            size: AppButtonSize.kitchen,
            expand: true,
            onPressed: _canConfirm
                ? () => Navigator.of(context).pop(FailInput(_reason!, note: _noteText))
                : null,
          ),
        ],
      ),
    );
  }
}

class _ReasonTile extends StatelessWidget {
  const _ReasonTile({
    super.key,
    required this.label,
    required this.icon,
    required this.selected,
    required this.onTap,
  });

  final String label;
  final IconData icon;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final color = selected ? tokens.danger : theme.colorScheme.onSurface;
    return Semantics(
      selected: selected,
      button: true,
      child: Material(
        color: selected ? tokens.dangerSoft : tokens.surfaceRaised,
        shape: RoundedRectangleBorder(
          borderRadius: AppRadius.lgAll,
          side: BorderSide(
            color: selected ? tokens.danger : tokens.border.withValues(alpha: 0.6),
            width: selected ? 2 : 1,
          ),
        ),
        child: InkWell(
          onTap: onTap,
          borderRadius: AppRadius.lgAll,
          child: ConstrainedBox(
            constraints: const BoxConstraints(minHeight: AppTouch.kitchen),
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: AppSpace.lg, vertical: AppSpace.md),
              child: Row(
                children: [
                  Icon(icon, color: color),
                  const SizedBox(width: AppSpace.md),
                  Expanded(
                    child: Text(label, style: theme.textTheme.titleMedium?.copyWith(color: color)),
                  ),
                  if (selected) Icon(Icons.check_circle_rounded, color: tokens.danger),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}
