import 'dart:async';

import 'package:flutter/material.dart';

import '../tokens/app_typography.dart';

/// A live "arrives in N min" label that refreshes itself.
///
/// Localised text comes from the caller through [minutesLabel] and [dueLabel],
/// so the design system holds no hardcoded copy.
class EtaText extends StatefulWidget {
  const EtaText({
    super.key,
    required this.at,
    required this.minutesLabel,
    required this.dueLabel,
    this.style,
    this.clock = DateTime.now,
  });

  /// Target time (UTC or local; compared against [clock]).
  final DateTime at;

  /// e.g. `(m) => '$m min'` or `(m) => '$m د'`.
  final String Function(int minutes) minutesLabel;

  /// Shown once the time is reached, e.g. `Arriving now`.
  final String dueLabel;

  final TextStyle? style;
  final DateTime Function() clock;

  /// Minutes left, rounded up so "0:30 left" reads as 1 min, never 0 min.
  static int minutesLeft(DateTime at, DateTime now) {
    final seconds = at.difference(now).inSeconds;
    if (seconds <= 0) return 0;
    return (seconds / 60).ceil();
  }

  @override
  State<EtaText> createState() => _EtaTextState();
}

class _EtaTextState extends State<EtaText> {
  Timer? _timer;

  @override
  void initState() {
    super.initState();
    _timer = Timer.periodic(const Duration(seconds: 15), (_) {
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
    final minutes = EtaText.minutesLeft(widget.at, widget.clock());
    final base = widget.style ?? DefaultTextStyle.of(context).style;
    return Text(
      minutes == 0 ? widget.dueLabel : widget.minutesLabel(minutes),
      style: base.copyWith(fontFeatures: AppTypography.tabular),
    );
  }
}
