import 'dart:async';
import 'dart:math' as math;

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/models.dart';
import '../shell/branch_status_pill.dart';
import 'session_controller.dart';

/// Shown when the user works at several branches and none is remembered
/// on this device (or they chose "switch branch").
class BranchPickerScreen extends ConsumerStatefulWidget {
  const BranchPickerScreen({super.key});

  @override
  ConsumerState<BranchPickerScreen> createState() => _BranchPickerScreenState();
}

class _BranchPickerScreenState extends ConsumerState<BranchPickerScreen> {
  bool _refreshing = false;
  int? _selecting;

  Future<void> _refresh() async {
    setState(() => _refreshing = true);
    await ref.read(sessionControllerProvider.notifier).refresh();
    if (mounted) setState(() => _refreshing = false);
  }

  Future<void> _select(StaffBranch branch) async {
    setState(() => _selecting = branch.id);
    unawaited(AppHaptics.success());
    await ref.read(sessionControllerProvider.notifier).selectBranch(branch);
    if (mounted) setState(() => _selecting = null);
  }

  @override
  Widget build(BuildContext context) {
    final session = ref.watch(sessionControllerProvider);
    final user = ref.watch(currentUserProvider);
    final branches = session is SessionChoosingBranch ? session.branches : const <StaffBranch>[];
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final textScale = math.max(1.0, MediaQuery.textScalerOf(context).scale(16) / 16);

    return Scaffold(
      body: SafeArea(
        child: Align(
          alignment: AlignmentDirectional.topCenter,
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 1100),
            child: CustomScrollView(
              slivers: [
                SliverPadding(
                  padding: const EdgeInsetsDirectional.fromSTEB(
                    AppSpace.xl,
                    AppSpace.xxl,
                    AppSpace.xl,
                    AppSpace.xl,
                  ),
                  sliver: SliverToBoxAdapter(
                    child: Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                'restaurant.branch_picker.title'.tr(),
                                style: theme.textTheme.headlineLarge,
                              ),
                              const SizedBox(height: AppSpace.sm),
                              Text(
                                user == null
                                    ? 'restaurant.branch_picker.subtitle'.tr()
                                    : 'restaurant.branch_picker.greeting'.tr(
                                        args: [user.displayName],
                                      ),
                                style: theme.textTheme.bodyLarge?.copyWith(
                                  color: tokens.textMuted,
                                ),
                              ),
                            ],
                          ),
                        ),
                        const SizedBox(width: AppSpace.lg),
                        AppButton(
                          label: 'restaurant.settings.sign_out'.tr(),
                          icon: Icons.logout_rounded,
                          variant: AppButtonVariant.ghost,
                          size: AppButtonSize.large,
                          onPressed: () =>
                              unawaited(ref.read(sessionControllerProvider.notifier).signOut()),
                        ),
                      ],
                    ),
                  ),
                ),
                if (branches.isEmpty)
                  SliverFillRemaining(
                    hasScrollBody: false,
                    child: EmptyState(
                      icon: Icons.storefront_rounded,
                      title: 'restaurant.branch_picker.empty_title'.tr(),
                      message: 'restaurant.branch_picker.empty_message'.tr(),
                      actionLabel: 'actions.retry'.tr(),
                      onAction: _refreshing ? null : () => unawaited(_refresh()),
                    ),
                  )
                else
                  SliverPadding(
                    padding: const EdgeInsetsDirectional.fromSTEB(
                      AppSpace.xl,
                      0,
                      AppSpace.xl,
                      AppSpace.xxl,
                    ),
                    sliver: SliverGrid(
                      gridDelegate: SliverGridDelegateWithMaxCrossAxisExtent(
                        maxCrossAxisExtent: 360,
                        // Grows with large text so the cards never clip.
                        mainAxisExtent: 200 * textScale,
                        crossAxisSpacing: AppSpace.lg,
                        mainAxisSpacing: AppSpace.lg,
                      ),
                      delegate: SliverChildBuilderDelegate(
                        (context, index) {
                          final branch = branches[index];
                          return _BranchCard(
                            branch: branch,
                            busy: _selecting == branch.id,
                            onTap: _selecting == null ? () => unawaited(_select(branch)) : null,
                          );
                        },
                        childCount: branches.length,
                      ),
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

class _BranchCard extends StatelessWidget {
  const _BranchCard({required this.branch, required this.busy, required this.onTap});

  final StaffBranch branch;
  final bool busy;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final accent = BrandColors.fromHex(
      primary: branch.brand.primaryColor ?? '',
    ).primary;

    return Semantics(
      button: true,
      label: '${branch.name}, ${branch.brand.name}',
      child: Material(
        color: tokens.surfaceRaised,
        shape: RoundedRectangleBorder(
          borderRadius: AppRadius.lgAll,
          side: BorderSide(color: tokens.border.withValues(alpha: 0.7)),
        ),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onTap,
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              // Brand colour strip on the leading edge.
              ColoredBox(color: accent, child: const SizedBox(width: 6)),
              Expanded(
                child: Padding(
                  padding: const EdgeInsets.all(AppSpace.lg),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          Expanded(
                            child: Text(
                              branch.brand.name,
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: theme.textTheme.labelLarge?.copyWith(color: tokens.textMuted),
                            ),
                          ),
                          if (busy)
                            const SizedBox.square(
                              dimension: 20,
                              child: CircularProgressIndicator(strokeWidth: 2.4),
                            ),
                        ],
                      ),
                      const SizedBox(height: AppSpace.xs),
                      Text(
                        branch.name,
                        maxLines: 2,
                        overflow: TextOverflow.ellipsis,
                        style: theme.textTheme.headlineSmall,
                      ),
                      const Spacer(),
                      Row(
                        children: [
                          Flexible(child: BranchStatusPill(branch: branch, large: false)),
                          const SizedBox(width: AppSpace.sm),
                          Expanded(
                            child: Text(
                              'restaurant.branch_picker.open_orders'.tr(
                                args: ['${branch.openOrders}'],
                              ),
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              textAlign: TextAlign.end,
                              style: theme.textTheme.bodySmall,
                            ),
                          ),
                        ],
                      ),
                      const SizedBox(height: AppSpace.sm),
                      Text(
                        branch.role.labelKey.tr(),
                        style: theme.textTheme.labelMedium?.copyWith(
                          color: theme.colorScheme.primary,
                        ),
                      ),
                    ],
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
