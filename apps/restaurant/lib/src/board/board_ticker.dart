import 'dart:async';

import 'package:flutter/widgets.dart';

/// One shared one-second clock for every timer on the board (instead of a
/// timer per card). Read it with [BoardTicker.nowOf]; widgets that do are
/// rebuilt every second.
class BoardTicker extends StatefulWidget {
  const BoardTicker({super.key, required this.child, this.clock = DateTime.now});

  final Widget child;
  final DateTime Function() clock;

  /// The current tick, or the wall clock when there is no ticker above
  /// (tests, previews).
  static DateTime nowOf(BuildContext context) {
    final scope = context.dependOnInheritedWidgetOfExactType<_TickerScope>();
    return scope?.notifier?.value ?? DateTime.now();
  }

  @override
  State<BoardTicker> createState() => _BoardTickerState();
}

class _BoardTickerState extends State<BoardTicker> {
  late final ValueNotifier<DateTime> _now = ValueNotifier<DateTime>(widget.clock());
  Timer? _timer;

  @override
  void initState() {
    super.initState();
    _timer = Timer.periodic(const Duration(seconds: 1), (_) => _now.value = widget.clock());
  }

  @override
  void dispose() {
    _timer?.cancel();
    _now.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => _TickerScope(notifier: _now, child: widget.child);
}

class _TickerScope extends InheritedNotifier<ValueNotifier<DateTime>> {
  const _TickerScope({required super.notifier, required super.child});
}
