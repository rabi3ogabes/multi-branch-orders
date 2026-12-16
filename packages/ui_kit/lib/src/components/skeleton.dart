import 'package:flutter/material.dart';

import '../theme/app_tokens.dart';
import '../tokens/app_dimens.dart';

/// Shimmering placeholder shown while content loads. Match the real layout's
/// shapes so nothing jumps when data arrives.
///
/// Wrap a group of skeletons in one [SkeletonScope] so they shimmer in sync.
/// Shimmer stops when the OS "reduce motion" setting is on.
class Skeleton extends StatelessWidget {
  const Skeleton({
    super.key,
    this.width,
    required this.height,
    this.radius = AppRadius.sm,
  });

  /// A text-line placeholder.
  const Skeleton.line({super.key, this.width, this.height = 14})
    : radius = AppRadius.sm / 2;

  /// A circular placeholder (avatars, icons).
  const Skeleton.circle({super.key, required double size})
    : width = size,
      height = size,
      radius = AppRadius.pill;

  final double? width;
  final double height;
  final double radius;

  @override
  Widget build(BuildContext context) {
    final tokens = AppTokens.of(context);
    final animation = SkeletonScope.maybeOf(context);

    Widget box(Color color) => Container(
      width: width,
      height: height,
      decoration: BoxDecoration(
        color: color,
        borderRadius: BorderRadius.circular(radius),
      ),
    );

    if (animation == null) return box(tokens.skeletonBase);

    return AnimatedBuilder(
      animation: animation,
      builder: (context, _) {
        // Smooth back-and-forth pulse between base and highlight.
        final t = Curves.easeInOut.transform(
          animation.value <= 0.5 ? animation.value * 2 : (1 - animation.value) * 2,
        );
        return box(Color.lerp(tokens.skeletonBase, tokens.skeletonHighlight, t)!);
      },
    );
  }
}

/// Drives a shared shimmer animation for every [Skeleton] below it.
class SkeletonScope extends StatefulWidget {
  const SkeletonScope({super.key, required this.child});

  final Widget child;

  static Animation<double>? maybeOf(BuildContext context) =>
      context.dependOnInheritedWidgetOfExactType<_SkeletonInherited>()?.animation;

  @override
  State<SkeletonScope> createState() => _SkeletonScopeState();
}

class _SkeletonScopeState extends State<SkeletonScope> with SingleTickerProviderStateMixin {
  late final AnimationController _controller = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 1500),
  );

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (MediaQuery.disableAnimationsOf(context)) {
      _controller.stop();
    } else if (!_controller.isAnimating) {
      _controller.repeat();
    }
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Semantics(
      label: 'Loading',
      child: ExcludeSemantics(
        child: _SkeletonInherited(animation: _controller, child: widget.child),
      ),
    );
  }
}

class _SkeletonInherited extends InheritedWidget {
  const _SkeletonInherited({required this.animation, required super.child});

  final Animation<double> animation;

  @override
  bool updateShouldNotify(_SkeletonInherited old) => old.animation != animation;
}
