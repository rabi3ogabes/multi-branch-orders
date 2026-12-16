import 'dart:math' as math;

import 'package:flutter/material.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/models.dart';
import 'manager_logic.dart';

/// Orders per hour as soft bars, drawn with a [CustomPainter] (no chart
/// package). The busiest hour is solid and labelled with its count.
///
/// Pass hours through [normalizeByHour] first. Screen readers get
/// [semanticLabel] instead of the drawing. Time reads left to right in
/// every language, so the painter is direction-independent.
class HourlyOrdersChart extends StatelessWidget {
  const HourlyOrdersChart({
    super.key,
    required this.hours,
    required this.semanticLabel,
    this.height = 184,
  });

  final List<KpiHour> hours;
  final String semanticLabel;
  final double height;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final labelStyle = (theme.textTheme.labelSmall ?? const TextStyle(fontSize: 11)).copyWith(
      color: tokens.textMuted,
      fontFeatures: AppTypography.tabular,
    );
    final valueStyle = (theme.textTheme.labelMedium ?? const TextStyle(fontSize: 13)).copyWith(
      color: theme.colorScheme.onSurface,
      fontFeatures: AppTypography.tabular,
    );

    return Semantics(
      label: semanticLabel,
      excludeSemantics: true,
      child: SizedBox(
        height: height,
        width: double.infinity,
        child: CustomPaint(
          painter: HourlyBarsPainter(
            hours: hours,
            barColor: theme.colorScheme.primary.withValues(alpha: 0.42),
            peakColor: theme.colorScheme.primary,
            gridColor: tokens.border,
            labelStyle: labelStyle,
            valueStyle: valueStyle,
          ),
        ),
      ),
    );
  }
}

class HourlyBarsPainter extends CustomPainter {
  HourlyBarsPainter({
    required this.hours,
    required this.barColor,
    required this.peakColor,
    required this.gridColor,
    required this.labelStyle,
    required this.valueStyle,
  });

  final List<KpiHour> hours;
  final Color barColor;
  final Color peakColor;
  final Color gridColor;
  final TextStyle labelStyle;
  final TextStyle valueStyle;

  static const double _labelBand = 22;
  static const double _valueBand = 22;

  @override
  void paint(Canvas canvas, Size size) {
    final baseline = size.height - _labelBand;
    final chartHeight = baseline - _valueBand;
    final gridPaint = Paint()
      ..color = gridColor
      ..strokeWidth = 1;

    // Quiet guides at the top, middle and base.
    for (final fraction in const [0.0, 0.5, 1.0]) {
      final y = baseline - chartHeight * fraction;
      canvas.drawLine(Offset(0, y), Offset(size.width, y), gridPaint..strokeWidth = fraction == 0 ? 1.2 : 0.6);
    }
    if (hours.isEmpty || chartHeight <= 0) return;

    final maxOrders = hours.fold<int>(0, (max, h) => math.max(max, h.orders));
    final peak = peakHour(hours);
    final slot = size.width / hours.length;
    final barWidth = math.min(slot * 0.62, 36.0);
    final labelEvery = math.max(1, (hours.length / 8).ceil());
    final barPaint = Paint();

    for (var i = 0; i < hours.length; i++) {
      final entry = hours[i];
      final centerX = slot * i + slot / 2;
      final ratio = maxOrders == 0 ? 0.0 : entry.orders / maxOrders;
      final barHeight = entry.orders > 0 ? math.max(ratio * chartHeight, 4.0) : 0.0;
      final isPeak = identical(entry, peak);

      if (barHeight > 0) {
        final rect = Rect.fromLTWH(centerX - barWidth / 2, baseline - barHeight, barWidth, barHeight);
        final radius = Radius.circular(math.min(8.0, barWidth / 2));
        canvas.drawRRect(
          RRect.fromRectAndCorners(rect, topLeft: radius, topRight: radius),
          barPaint..color = isPeak ? peakColor : barColor,
        );
      }
      if (isPeak) {
        _text(canvas, '${entry.orders}', valueStyle, Offset(centerX, baseline - barHeight - 4), above: true);
      }
      if (i % labelEvery == 0) {
        _text(canvas, hourLabel(entry.hour).substring(0, 2), labelStyle, Offset(centerX, baseline + 5));
      }
    }
  }

  void _text(Canvas canvas, String text, TextStyle style, Offset anchor, {bool above = false}) {
    final painter = TextPainter(
      text: TextSpan(text: text, style: style),
      textDirection: TextDirection.ltr,
      maxLines: 1,
    )..layout();
    final dy = above ? anchor.dy - painter.height : anchor.dy;
    painter
      ..paint(canvas, Offset(anchor.dx - painter.width / 2, dy))
      ..dispose();
  }

  @override
  bool shouldRepaint(HourlyBarsPainter oldDelegate) =>
      !identical(oldDelegate.hours, hours) ||
      oldDelegate.barColor != barColor ||
      oldDelegate.peakColor != peakColor ||
      oldDelegate.gridColor != gridColor ||
      oldDelegate.labelStyle != labelStyle ||
      oldDelegate.valueStyle != valueStyle;
}
