import 'dart:async';

import 'package:core/core.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/data_providers.dart';
import '../data/models.dart';
import '../offline/offline_providers.dart';
import '../realtime/branch_event.dart';
import '../realtime/branch_feed.dart';
import '../session/session_controller.dart';
import '../shared/failure_text.dart';
import '../shell/branch_status_pill.dart';
import 'branch_controls.dart';

/// Opens the branch controls: busy mode, pause new orders, close today and
/// back to normal. Wire it to the status pill and the board toolbar.
Future<void> showBranchControlsSheet(BuildContext context) => showAppSheet<void>(
  context,
  title: 'restaurant.controls.title'.tr(),
  builder: (_) => const BranchControlsSheet(),
);

/// The live sheet body: follows the current branch (including automatic
/// busy / pause from the overload guard) and sends E5 directly.
///
/// Controls are never queued offline: a pause replayed late could stop
/// orders long after the rush, so offline the sheet explains and waits.
class BranchControlsSheet extends ConsumerStatefulWidget {
  const BranchControlsSheet({super.key});

  @override
  ConsumerState<BranchControlsSheet> createState() => _BranchControlsSheetState();
}

class _BranchControlsSheetState extends ConsumerState<BranchControlsSheet> {
  RunningControl? _running;
  String? _error;
  bool _changedAutomatically = false;

  @override
  Widget build(BuildContext context) {
    final branch = ref.watch(currentBranchProvider);
    final isManager = ref.watch(isManagerProvider);
    final online = ref.watch(isOnlineProvider);

    ref.listen<AsyncValue<BranchEvent>>(branchEventsProvider, (_, next) {
      // The shell applies the event to the session; here we only explain it.
      if (next case AsyncData(value: final BranchStatusChanged event)) {
        final automatic = event.reason != null && event.reason != 'manual';
        if (automatic != _changedAutomatically) {
          setState(() => _changedAutomatically = automatic);
        }
      }
    });

    if (branch == null) return const SizedBox.shrink();
    return SingleChildScrollView(
      child: BranchControlsPanel(
        branch: branch,
        isManager: isManager,
        online: online,
        running: _running,
        error: _error,
        changedAutomatically: _changedAutomatically,
        onAction: _run,
      ),
    );
  }

  Future<void> _run(BranchControl control, int? minutes) async {
    final branch = ref.read(currentBranchProvider);
    if (branch == null || _running != null) return;
    if (!ref.read(isOnlineProvider)) {
      setState(() => _error = 'restaurant.controls.offline'.tr());
      return;
    }
    if (control == BranchControl.closeToday) {
      final confirmed = await _confirmCloseToday();
      if (!confirmed || !mounted) return;
    }

    setState(() {
      _running = (control: control, minutes: minutes);
      _error = null;
    });
    final api = ref.read(restaurantApiProvider);
    final session = ref.read(sessionControllerProvider.notifier);
    final result = await api.branchControl(branch.id, control, minutes: minutes);
    if (!mounted) return;

    switch (result) {
      case Success(value: final updated):
        session.applyBranchUpdate(updated);
        unawaited(AppHaptics.success());
        final messenger = ScaffoldMessenger.maybeOf(context);
        Navigator.of(context).pop();
        messenger?.showSnackBar(
          SnackBar(content: Text(controlDoneKey(control).tr(args: ['${minutes ?? ''}']))),
        );
      case Failure(:final failure):
        unawaited(AppHaptics.error());
        setState(() {
          _running = null;
          _error = 'restaurant.controls.failed'.tr(args: [failureText(failure)]);
        });
        // A 403 or a conflict means our copy is stale: refresh the branch.
        if (failure is ForbiddenFailure || failure is ConflictFailure) {
          unawaited(session.refresh());
        }
    }
  }

  Future<bool> _confirmCloseToday() async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        icon: Icon(Icons.do_not_disturb_on_rounded, color: AppTokens.of(dialogContext).danger),
        title: Text('restaurant.controls.close_confirm_title'.tr()),
        content: Text('restaurant.controls.close_confirm_message'.tr()),
        actionsPadding: const EdgeInsets.all(AppSpace.lg),
        actions: [
          AppButton(
            label: 'actions.cancel'.tr(),
            variant: AppButtonVariant.secondary,
            size: AppButtonSize.large,
            onPressed: () => Navigator.of(dialogContext).pop(false),
          ),
          AppButton(
            key: const ValueKey('control-close-confirm'),
            label: 'restaurant.controls.close_confirm_action'.tr(),
            variant: AppButtonVariant.destructive,
            size: AppButtonSize.large,
            onPressed: () => Navigator.of(dialogContext).pop(true),
          ),
        ],
      ),
    );
    return confirmed ?? false;
  }
}

/// The control currently being sent.
typedef RunningControl = ({BranchControl control, int? minutes});

/// The controls laid out for [branch]. Stateless and provider-free, so it is
/// widget-tested on its own.
class BranchControlsPanel extends StatelessWidget {
  const BranchControlsPanel({
    super.key,
    required this.branch,
    required this.isManager,
    required this.online,
    required this.onAction,
    this.running,
    this.error,
    this.changedAutomatically = false,
  });

  final StaffBranch branch;
  final bool isManager;
  final bool online;
  final RunningControl? running;
  final String? error;
  final bool changedAutomatically;
  final void Function(BranchControl control, int? minutes) onAction;

  @override
  Widget build(BuildContext context) {
    final controls = availableControls(isManager: isManager);
    final enabled = online && running == null;
    final status = branch.status;
    final errorText = error;

    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _StatusHeadline(branch: branch),
        if (changedAutomatically) ...[
          const SizedBox(height: AppSpace.md),
          _Notice(
            tone: StatusTone.info,
            icon: Icons.auto_mode_rounded,
            text: 'restaurant.controls.auto_changed'.tr(),
          ),
        ],
        if (!online) ...[
          const SizedBox(height: AppSpace.md),
          _Notice(
            key: const ValueKey('control-offline'),
            tone: StatusTone.warning,
            icon: Icons.cloud_off_rounded,
            text: 'restaurant.controls.offline'.tr(),
          ),
        ],
        if (errorText != null && online) ...[
          const SizedBox(height: AppSpace.md),
          _Notice(tone: StatusTone.danger, icon: Icons.error_outline_rounded, text: errorText),
        ],
        for (final control in controls)
          if (control.needsMinutes) ...[
            const SizedBox(height: AppSpace.xl),
            _SectionTitle(
              title: 'restaurant.controls.${control.wire}_title'.tr(),
              hint: 'restaurant.controls.${control.wire}_hint'.tr(),
            ),
            const SizedBox(height: AppSpace.md),
            Row(
              children: [
                for (final minutes in control.allowedMinutes) ...[
                  if (minutes != control.allowedMinutes.first) const SizedBox(width: AppSpace.sm),
                  Expanded(
                    child: _ChoiceButton(
                      key: ValueKey('control-${control.wire}-$minutes'),
                      label: 'restaurant.controls.${control.wire}_option'.tr(args: ['$minutes']),
                      selected: isControlActive(branch, control, minutes: minutes),
                      loading: running?.control == control && running?.minutes == minutes,
                      onPressed: enabled ? () => onAction(control, minutes) : null,
                    ),
                  ),
                ],
              ],
            ),
          ],
        const SizedBox(height: AppSpace.xl),
        if (controls.contains(BranchControl.closeToday)) ...[
          AppButton(
            key: const ValueKey('control-close_today'),
            label: 'restaurant.controls.close_today'.tr(),
            icon: Icons.do_not_disturb_on_rounded,
            variant: AppButtonVariant.destructive,
            size: AppButtonSize.kitchen,
            expand: true,
            isLoading: running?.control == BranchControl.closeToday,
            onPressed: enabled && status != BranchStatus.closed
                ? () => onAction(BranchControl.closeToday, null)
                : null,
          ),
          const SizedBox(height: AppSpace.sm),
        ],
        AppButton(
          key: const ValueKey('control-open'),
          label: 'restaurant.controls.back_to_normal'.tr(),
          icon: Icons.check_circle_rounded,
          size: AppButtonSize.kitchen,
          expand: true,
          isLoading: running?.control == BranchControl.open,
          onPressed: enabled && status != BranchStatus.open
              ? () => onAction(BranchControl.open, null)
              : null,
        ),
      ],
    );
  }
}

class _StatusHeadline extends StatelessWidget {
  const _StatusHeadline({required this.branch});

  final StaffBranch branch;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final status = branch.status;
    final (Color color, Color soft, IconData icon) = switch (status) {
      BranchStatus.open => (tokens.success, tokens.successSoft, Icons.check_circle_rounded),
      BranchStatus.busy => (
        tokens.warning,
        tokens.warningSoft,
        Icons.local_fire_department_rounded,
      ),
      BranchStatus.paused => (tokens.info, tokens.infoSoft, Icons.pause_circle_rounded),
      BranchStatus.closed => (tokens.danger, tokens.dangerSoft, Icons.do_not_disturb_on_rounded),
      BranchStatus.unknown => (tokens.textMuted, tokens.surfaceSunken, Icons.help_outline_rounded),
    };

    return Semantics(
      liveRegion: true,
      child: Container(
        padding: const EdgeInsets.all(AppSpace.lg),
        decoration: BoxDecoration(color: soft, borderRadius: AppRadius.lgAll),
        child: Row(
          children: [
            Container(
              width: 56,
              height: 56,
              decoration: BoxDecoration(
                color: color.withValues(alpha: 0.18),
                shape: BoxShape.circle,
              ),
              child: Icon(icon, size: 30, color: color),
            ),
            const SizedBox(width: AppSpace.lg),
            Expanded(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    branchStatusLabel(branch),
                    style: theme.textTheme.headlineSmall?.copyWith(color: color),
                  ),
                  const SizedBox(height: AppSpace.xxs),
                  Text(
                    statusDescriptionKey(status).tr(args: ['${branch.busyExtraMinutes}']),
                    style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _SectionTitle extends StatelessWidget {
  const _SectionTitle({required this.title, required this.hint});

  final String title;
  final String hint;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Semantics(header: true, child: Text(title, style: theme.textTheme.titleLarge)),
        const SizedBox(height: AppSpace.xxs),
        Text(
          hint,
          style: theme.textTheme.bodyMedium?.copyWith(color: AppTokens.of(context).textMuted),
        ),
      ],
    );
  }
}

class _ChoiceButton extends StatelessWidget {
  const _ChoiceButton({
    super.key,
    required this.label,
    required this.selected,
    required this.loading,
    required this.onPressed,
  });

  final String label;
  final bool selected;
  final bool loading;
  final VoidCallback? onPressed;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final tokens = AppTokens.of(context);
    final disabled = onPressed == null;
    final background = selected ? scheme.primary : tokens.surfaceRaised;
    final foreground = selected
        ? scheme.onPrimary
        : (disabled ? tokens.textMuted : scheme.onSurface);

    return Semantics(
      button: true,
      selected: selected,
      enabled: !disabled,
      label: label,
      excludeSemantics: true,
      child: Material(
        color: background,
        shape: RoundedRectangleBorder(
          borderRadius: AppRadius.mdAll,
          side: BorderSide(color: selected ? scheme.primary : tokens.border),
        ),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: disabled || loading
              ? null
              : () {
                  unawaited(AppHaptics.tap());
                  onPressed?.call();
                },
          child: SizedBox(
            height: AppTouch.kitchen,
            child: Center(
              child: loading
                  ? SizedBox.square(
                      dimension: 22,
                      child: CircularProgressIndicator(strokeWidth: 2.4, color: foreground),
                    )
                  : Padding(
                      padding: const EdgeInsets.symmetric(horizontal: AppSpace.sm),
                      child: Text(
                        label,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: theme.textTheme.titleMedium?.copyWith(color: foreground),
                      ),
                    ),
            ),
          ),
        ),
      ),
    );
  }
}

class _Notice extends StatelessWidget {
  const _Notice({super.key, required this.tone, required this.icon, required this.text});

  final StatusTone tone;
  final IconData icon;
  final String text;

  @override
  Widget build(BuildContext context) {
    final tokens = AppTokens.of(context);
    final (Color fg, Color bg) = switch (tone) {
      StatusTone.warning => (tokens.warning, tokens.warningSoft),
      StatusTone.danger => (tokens.danger, tokens.dangerSoft),
      StatusTone.success => (tokens.success, tokens.successSoft),
      StatusTone.info || StatusTone.brand || StatusTone.neutral => (tokens.info, tokens.infoSoft),
    };
    return Semantics(
      liveRegion: true,
      child: Container(
        padding: const EdgeInsets.all(AppSpace.md),
        decoration: BoxDecoration(color: bg, borderRadius: AppRadius.mdAll),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Icon(icon, color: fg, size: 22),
            const SizedBox(width: AppSpace.md),
            Expanded(
              child: Text(text, style: Theme.of(context).textTheme.bodyMedium?.copyWith(color: fg)),
            ),
          ],
        ),
      ),
    );
  }
}
