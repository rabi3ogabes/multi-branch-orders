import 'dart:async';
import 'dart:math' as math;

import 'package:flutter/widgets.dart';

import '../tokens/app_typography.dart';
import 'motion.dart';

/// Text whose number rolls like an odometer when it changes: each digit
/// that differs slides out and the new one slides in, up when the value
/// grows and down when it shrinks, the last digits first.
///
/// At rest it is one plain [Text], so it reads, wraps and tests like any
/// other label. Text around the number (a currency, "min") stays still; if
/// that text changes too the whole label rolls as one piece. Reduced motion
/// swaps the text at once.
class OdometerText extends StatefulWidget {
  const OdometerText(
    this.text, {
    super.key,
    this.style,
    this.duration = const Duration(milliseconds: 420),
    this.maxLines = 1,
  });

  final String text;
  final TextStyle? style;

  /// The whole roll, stagger included.
  final Duration duration;
  final int maxLines;

  @override
  State<OdometerText> createState() => _OdometerTextState();
}

/// A label split around its first number: "QAR " · "12.50" · "".
typedef _Parts = ({String head, String number, String tail});

_Parts _split(String text) {
  final match = RegExp(r'[0-9][0-9.,]*').firstMatch(text);
  if (match == null) return (head: text, number: '', tail: '');
  return (head: text.substring(0, match.start), number: match.group(0)!, tail: text.substring(match.end));
}

double _value(String number) => double.tryParse(number.replaceAll(',', '')) ?? 0;

class _OdometerTextState extends State<OdometerText> with SingleTickerProviderStateMixin {
  late final AnimationController _roll = AnimationController(vsync: this, duration: widget.duration);
  String? _from;

  @override
  void didUpdateWidget(OdometerText oldWidget) {
    super.didUpdateWidget(oldWidget);
    _roll.duration = widget.duration;
    if (oldWidget.text == widget.text) return;
    if (Motion.reduced(context)) {
      _from = null;
      _roll.value = 1;
      return;
    }
    _from = oldWidget.text;
    unawaited(_roll.forward(from: 0).whenComplete(() {
      if (mounted) setState(() => _from = null);
    }));
  }

  @override
  void dispose() {
    _roll.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final base = DefaultTextStyle.of(context).style.merge(widget.style).copyWith(fontFeatures: AppTypography.tabular);
    final from = _from;
    final plain = Text(widget.text, style: base, maxLines: widget.maxLines, overflow: TextOverflow.ellipsis);
    if (from == null) return plain;
    final a = _split(from);
    final b = _split(widget.text);
    final up = _value(b.number) >= _value(a.number);
    return Semantics(
      label: widget.text,
      child: ExcludeSemantics(
        child: AnimatedBuilder(
          animation: _roll,
          builder: (context, _) {
            final t = _roll.value;
            // Different words around the number: roll the label as one.
            if (a.head != b.head || a.tail != b.tail || a.number.isEmpty || b.number.isEmpty) {
              return _Wheel(from: from, to: widget.text, t: Motion.swift.transform(t), up: up, style: base);
            }
            final n = math.max(a.number.length, b.number.length);
            final oldDigits = a.number.padLeft(n, '\u0000');
            final newDigits = b.number.padLeft(n, '\u0000');
            return Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                if (b.head.isNotEmpty) Text(b.head, style: base),
                Row(
                  mainAxisSize: MainAxisSize.min,
                  textDirection: TextDirection.ltr,
                  children: [
                    for (var i = 0; i < n; i++)
                      if (oldDigits[i] == newDigits[i])
                        Text(newDigits[i], style: base)
                      else
                        _Wheel(
                          from: oldDigits[i] == '\u0000' ? '' : oldDigits[i],
                          to: newDigits[i] == '\u0000' ? '' : newDigits[i],
                          // The last digit leads, like a real counter.
                          t: Motion.span(t, (n - 1 - i) * 0.08, math.min(1, 0.6 + (n - 1 - i) * 0.08), Motion.swift),
                          up: up,
                          style: base,
                        ),
                  ],
                ),
                if (b.tail.isNotEmpty) Text(b.tail, style: base),
              ],
            );
          },
        ),
      ),
    );
  }
}

/// One slot of the counter: [from] leaves and [to] arrives as [t] runs.
class _Wheel extends StatelessWidget {
  const _Wheel({required this.from, required this.to, required this.t, required this.up, required this.style});

  final String from;
  final String to;
  final double t;
  final bool up;
  final TextStyle style;

  @override
  Widget build(BuildContext context) {
    final sign = up ? -1.0 : 1.0;
    return ClipRect(
      child: Stack(
        alignment: Alignment.center,
        children: [
          if (t < 1)
            FractionalTranslation(
              translation: Offset(0, sign * t),
              child: Opacity(opacity: (1 - t).clamp(0.0, 1.0), child: Text(from, style: style)),
            ),
          FractionalTranslation(
            translation: Offset(0, -sign * (1 - t)),
            child: Text(to, style: style),
          ),
        ],
      ),
    );
  }
}
