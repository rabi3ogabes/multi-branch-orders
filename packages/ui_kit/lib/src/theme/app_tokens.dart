import 'package:flutter/material.dart';

import '../tokens/app_colors.dart';

/// Semantic colours Material's [ColorScheme] doesn't cover. Read them with
/// `AppTokens.of(context)`.
@immutable
class AppTokens extends ThemeExtension<AppTokens> {
  const AppTokens({
    required this.success,
    required this.onSuccess,
    required this.successSoft,
    required this.warning,
    required this.onWarning,
    required this.warningSoft,
    required this.danger,
    required this.onDanger,
    required this.dangerSoft,
    required this.info,
    required this.onInfo,
    required this.infoSoft,
    required this.textMuted,
    required this.border,
    required this.surfaceRaised,
    required this.surfaceSunken,
    required this.skeletonBase,
    required this.skeletonHighlight,
  });

  final Color success;
  final Color onSuccess;
  final Color successSoft;
  final Color warning;
  final Color onWarning;
  final Color warningSoft;
  final Color danger;
  final Color onDanger;
  final Color dangerSoft;
  final Color info;
  final Color onInfo;
  final Color infoSoft;
  final Color textMuted;
  final Color border;
  final Color surfaceRaised;
  final Color surfaceSunken;
  final Color skeletonBase;
  final Color skeletonHighlight;

  static AppTokens of(BuildContext context) =>
      Theme.of(context).extension<AppTokens>() ?? AppTokens.light;

  static final AppTokens light = AppTokens(
    success: AppPalette.successLight,
    onSuccess: AppPalette.paper,
    successSoft: AppPalette.successLight.withValues(alpha: 0.12),
    warning: AppPalette.warningLight,
    onWarning: AppPalette.paper,
    warningSoft: AppPalette.warningLight.withValues(alpha: 0.14),
    danger: AppPalette.dangerLight,
    onDanger: AppPalette.paper,
    dangerSoft: AppPalette.dangerLight.withValues(alpha: 0.12),
    info: AppPalette.infoLight,
    onInfo: AppPalette.paper,
    infoSoft: AppPalette.infoLight.withValues(alpha: 0.12),
    textMuted: AppPalette.ink500,
    border: AppPalette.ink200,
    surfaceRaised: AppPalette.paper,
    surfaceSunken: AppPalette.ink100,
    skeletonBase: AppPalette.ink100,
    skeletonHighlight: AppPalette.ink50,
  );

  static final AppTokens dark = AppTokens(
    success: AppPalette.successDark,
    onSuccess: AppPalette.ink950,
    successSoft: AppPalette.successDark.withValues(alpha: 0.16),
    warning: AppPalette.warningDark,
    onWarning: AppPalette.ink950,
    warningSoft: AppPalette.warningDark.withValues(alpha: 0.16),
    danger: AppPalette.dangerDark,
    onDanger: AppPalette.ink950,
    dangerSoft: AppPalette.dangerDark.withValues(alpha: 0.16),
    info: AppPalette.infoDark,
    onInfo: AppPalette.ink950,
    infoSoft: AppPalette.infoDark.withValues(alpha: 0.16),
    textMuted: AppPalette.ink400,
    border: AppPalette.ink700,
    surfaceRaised: AppPalette.ink850,
    surfaceSunken: AppPalette.ink950,
    skeletonBase: AppPalette.ink800,
    skeletonHighlight: AppPalette.ink700,
  );

  @override
  AppTokens copyWith({
    Color? success,
    Color? onSuccess,
    Color? successSoft,
    Color? warning,
    Color? onWarning,
    Color? warningSoft,
    Color? danger,
    Color? onDanger,
    Color? dangerSoft,
    Color? info,
    Color? onInfo,
    Color? infoSoft,
    Color? textMuted,
    Color? border,
    Color? surfaceRaised,
    Color? surfaceSunken,
    Color? skeletonBase,
    Color? skeletonHighlight,
  }) {
    return AppTokens(
      success: success ?? this.success,
      onSuccess: onSuccess ?? this.onSuccess,
      successSoft: successSoft ?? this.successSoft,
      warning: warning ?? this.warning,
      onWarning: onWarning ?? this.onWarning,
      warningSoft: warningSoft ?? this.warningSoft,
      danger: danger ?? this.danger,
      onDanger: onDanger ?? this.onDanger,
      dangerSoft: dangerSoft ?? this.dangerSoft,
      info: info ?? this.info,
      onInfo: onInfo ?? this.onInfo,
      infoSoft: infoSoft ?? this.infoSoft,
      textMuted: textMuted ?? this.textMuted,
      border: border ?? this.border,
      surfaceRaised: surfaceRaised ?? this.surfaceRaised,
      surfaceSunken: surfaceSunken ?? this.surfaceSunken,
      skeletonBase: skeletonBase ?? this.skeletonBase,
      skeletonHighlight: skeletonHighlight ?? this.skeletonHighlight,
    );
  }

  @override
  AppTokens lerp(ThemeExtension<AppTokens>? other, double t) {
    if (other is! AppTokens) return this;
    Color l(Color a, Color b) => Color.lerp(a, b, t)!;
    return AppTokens(
      success: l(success, other.success),
      onSuccess: l(onSuccess, other.onSuccess),
      successSoft: l(successSoft, other.successSoft),
      warning: l(warning, other.warning),
      onWarning: l(onWarning, other.onWarning),
      warningSoft: l(warningSoft, other.warningSoft),
      danger: l(danger, other.danger),
      onDanger: l(onDanger, other.onDanger),
      dangerSoft: l(dangerSoft, other.dangerSoft),
      info: l(info, other.info),
      onInfo: l(onInfo, other.onInfo),
      infoSoft: l(infoSoft, other.infoSoft),
      textMuted: l(textMuted, other.textMuted),
      border: l(border, other.border),
      surfaceRaised: l(surfaceRaised, other.surfaceRaised),
      surfaceSunken: l(surfaceSunken, other.surfaceSunken),
      skeletonBase: l(skeletonBase, other.skeletonBase),
      skeletonHighlight: l(skeletonHighlight, other.skeletonHighlight),
    );
  }
}
