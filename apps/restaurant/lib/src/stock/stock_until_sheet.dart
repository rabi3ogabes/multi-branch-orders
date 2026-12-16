import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/models.dart';

/// Asks how long [itemName] stays sold out. Null when dismissed.
Future<StockUntil?> showStockUntilSheet(BuildContext context, {required String itemName}) {
  return showAppSheet<StockUntil>(
    context,
    title: 'restaurant.stock.until_title'.tr(args: [itemName]),
    builder: (sheetContext) => Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _UntilChoice(
          key: const ValueKey('stock-until-tomorrow'),
          icon: Icons.wb_twilight_rounded,
          title: 'restaurant.stock.until_tomorrow'.tr(),
          hint: 'restaurant.stock.until_tomorrow_hint'.tr(),
          onTap: () => Navigator.of(sheetContext).pop(StockUntil.tomorrow),
        ),
        const SizedBox(height: AppSpace.sm),
        _UntilChoice(
          key: const ValueKey('stock-until-manual'),
          icon: Icons.pan_tool_rounded,
          title: 'restaurant.stock.until_manual'.tr(),
          hint: 'restaurant.stock.until_manual_hint'.tr(),
          onTap: () => Navigator.of(sheetContext).pop(StockUntil.manual),
        ),
        const SizedBox(height: AppSpace.lg),
        AppButton(
          label: 'actions.cancel'.tr(),
          variant: AppButtonVariant.ghost,
          size: AppButtonSize.large,
          expand: true,
          onPressed: () => Navigator.of(sheetContext).pop(),
        ),
      ],
    ),
  );
}

class _UntilChoice extends StatelessWidget {
  const _UntilChoice({
    super.key,
    required this.icon,
    required this.title,
    required this.hint,
    required this.onTap,
  });

  final IconData icon;
  final String title;
  final String hint;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    return Material(
      color: tokens.surfaceRaised,
      shape: RoundedRectangleBorder(
        borderRadius: AppRadius.lgAll,
        side: BorderSide(color: tokens.border),
      ),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: ConstrainedBox(
          constraints: const BoxConstraints(minHeight: 80),
          child: Padding(
            padding: const EdgeInsetsDirectional.fromSTEB(
              AppSpace.lg,
              AppSpace.md,
              AppSpace.lg,
              AppSpace.md,
            ),
            child: Row(
              children: [
                Container(
                  width: 48,
                  height: 48,
                  decoration: BoxDecoration(
                    color: theme.colorScheme.primary.withValues(alpha: 0.12),
                    borderRadius: AppRadius.mdAll,
                  ),
                  child: Icon(icon, color: theme.colorScheme.primary),
                ),
                const SizedBox(width: AppSpace.lg),
                Expanded(
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(title, style: theme.textTheme.titleMedium),
                      const SizedBox(height: AppSpace.xxs),
                      Text(
                        hint,
                        style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
                      ),
                    ],
                  ),
                ),
                const SizedBox(width: AppSpace.sm),
                Icon(Icons.chevron_right_rounded, color: tokens.textMuted),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
